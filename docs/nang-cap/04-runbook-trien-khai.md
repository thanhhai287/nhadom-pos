# Runbook triển khai bản nâng cấp lên máy chủ thật (production)

Áp dụng cho nhánh `feat/nang-cap-toan-dien` (T01–T38 và các bản sửa lỗi sau review). Làm **lần lượt từng bước**. Không bỏ bước sao lưu.

> Quy ước: `php artisan ...` chạy trong thư mục ứng dụng. Nếu dùng container thì chạy `podman compose exec -T app php artisan ...` (hoặc `docker compose exec -T app ...`).

## 0. Chuẩn bị (trước giờ triển khai)

1. Chọn giờ vắng khách, báo nhân viên **đồng bộ hết đơn offline** trên các máy POS. Khi đồng bộ xong, màn hình POS không còn báo "đơn chờ đồng bộ". Đồng thời **thanh toán hoặc huỷ hết các tab giỏ hàng đang mở**: bản mới tách giỏ hàng theo từng nhân viên, nên giỏ cũ (chưa gắn nhân viên) sẽ bị bỏ ở lần mở POS đầu tiên. Đơn offline cũ chưa gắn nhân viên sẽ được ghi cho người đồng bộ.
2. Kiểm tra máy chủ: PHP ≥ 8.1, có `ext-gd`/`ext-intl`/`ext-zip`, MySQL 8, Node 18+ (nếu tự build tài sản; mặc định `public/build` đã có sẵn trong git).
3. Đọc `.env.example` để biết các biến môi trường mới và thêm chúng vào `.env` của máy chủ. Thường gồm: cấu hình VietQR, webhook ngân hàng, GHN/GHTK, hoá đơn điện tử, `TRUSTED_PROXIES`. **Không** sao chép `.env` từ máy dev.

## 1. Sao lưu (bắt buộc)

```bash
php artisan down --retry=60                      # bật chế độ bảo trì
mysqldump --single-transaction --routines --triggers -u <user> -p <db> > backup_$(date +%F_%H%M).sql
tar czf storage_$(date +%F_%H%M).tgz storage/app # ảnh sản phẩm, tệp tải lên
```

Kiểm tra file `.sql` có dung lượng hợp lý, rồi chép một bản ra ngoài máy chủ.

## 2. Kiểm tra dữ liệu trước khi migrate

Chạy các truy vấn dưới đây trong MySQL. Tất cả **chỉ đọc**.

```sql
-- 2.1 Khách hàng id = 1 phải là "Khách lẻ". POS dùng id 1 cho khách vãng lai.
SELECT id, customer_name, customer_phone FROM customers WHERE id = 1;

-- 2.2 Cột giảm giá cũ: nếu là INT thì migration mới sẽ tự đổi sang BIGINT và nhân ×100.
SELECT COLUMN_NAME, DATA_TYPE FROM information_schema.COLUMNS
 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'products' AND COLUMN_NAME LIKE '%discount%';

-- 2.3 Mã hoá đơn bán trùng. Nếu có, migration sẽ BỎ QUA việc tạo chỉ mục UNIQUE (chỉ ghi cảnh báo vào log);
--     nên xử lý trùng rồi chạy lại migration 2026_12_08_110001.
SELECT reference, COUNT(*) c FROM sales GROUP BY reference HAVING c > 1;
```

Nếu id 1 **không phải** khách lẻ, dừng lại và xử lý trước, ví dụ chuyển khách hàng đó sang id khác. Nếu không, mọi đơn POS sẽ bị gán cho khách hàng đó.

## 3. Cập nhật mã nguồn và thư viện

```bash
git fetch && git checkout <nhánh/tag phát hành>
composer install --no-dev --optimize-autoloader
# public/build đã được commit; chỉ build lại nếu có sửa JS/SCSS ngay trên máy chủ:
# npm ci && npm run build
```

## 4. Migrate cơ sở dữ liệu

```bash
php artisan migrate --force
```

Một số migration sửa cột trên bảng lớn (`sales`, `stock_movements`) có thể khoá bảng vài giây đến vài phút. Vì vậy chỉ chạy khi đang ở chế độ bảo trì.

Các migration của đợt sửa lỗi (`2026_12_08_1xxxxx`) đều an toàn với dữ liệu có sẵn:

| Migration | Tác dụng |
|---|---|
| `110001` | Chỉ mục UNIQUE cho `sales.reference` (bỏ qua nếu dữ liệu đang trùng) |
| `120001` | `bank_transactions`: UNIQUE theo (provider, external_id) |
| `120002` | Không cho xoá đơn bán đã có hoá đơn điện tử (khoá ngoại RESTRICT) |
| `130001` | Trạng thái "đã đếm" cho dòng kiểm kho; phiếu đã cân bằng được đánh dấu đã đếm |
| `130002` | Không cho xoá sản phẩm đã có thẻ kho / kiểm kho / xuất huỷ. Tạo lại khoá ngoại nên **khoá ghi bảng `stock_movements`** trong lúc chạy (lâu nếu bảng lớn) |
| `130003` | Nếu `products.product_discount_amount` còn là INT (đồng) thì đổi sang BIGINT ×100. **Không hoàn tác được**, đã là BIGINT thì bỏ qua |
| `130004` | Thêm cột chi tiết hoàn tiền cho phiếu trả hàng |
| `140001` | Quyền mới `view_all_sales`, tự cấp cho các vai trò đang có quyền sửa/xoá đơn bán |
| `140002` | Bộ đếm số phiếu thu/chi (khởi tạo từ số lớn nhất hiện có) |
| `140003` | Chỉ mục theo ngày cho báo cáo |
| `140004` | Không cho xoá nhân viên đã có ca làm việc |

## 5. Seed dữ liệu cấu hình (CHỈ các seeder an toàn)

Các seeder đã được viết lại để chạy lặp an toàn: chỉ thêm quyền hoặc vai trò còn thiếu, không thu hồi quyền đã chỉnh tay, không đặt lại mật khẩu Super Admin. Dù vậy, trên production chỉ nên chạy đúng các seeder dưới đây, không chạy `php artisan db:seed` toàn bộ.

```bash
php artisan db:seed --class="Modules\\User\\Database\\Seeders\\PermissionsTableSeeder" --force
php artisan db:seed --class="Modules\\User\\Database\\Seeders\\SampleRolesSeeder" --force
php artisan db:seed --class="Modules\\People\\Database\\Seeders\\VietnamAdministrativeSeeder" --force
php artisan db:seed --class="Modules\\People\\Database\\Seeders\\WalkInCustomerSeeder" --force
php artisan db:seed --class="Modules\\Cashbook\\Database\\Seeders\\CashbookDatabaseSeeder" --force
```

Sau khi seed, vào **Người dùng → Vai trò** và kiểm tra quyền của từng vai trò, nhất là quyền mới `view_all_sales` và `view_cost_and_profit`. Bỏ quyền xem giá vốn ở vai trò Thu ngân nếu không muốn họ thấy.

## 6. Chạy các lệnh chuyển đổi dữ liệu (đều idempotent)

Mỗi lệnh chạy lại nhiều lần vẫn an toàn. Chạy đúng thứ tự:

```bash
php artisan stock:backfill-opening       # tạo tồn đầu kỳ cho thẻ kho
php artisan cashbook:migrate-expenses    # chuyển chi phí cũ sang Sổ quỹ (phiếu chi)
php artisan debt:recalculate             # tính lại công nợ khách hàng / nhà cung cấp
```

## 7. Làm mới cache và bật lại hệ thống

```bash
php artisan storage:link        # nếu chưa có
php artisan optimize:clear
php artisan config:cache && php artisan route:cache && php artisan view:cache
php artisan up
```

## 8. Lịch chạy tự động (cron)

Thêm vào crontab của user chạy web (một dòng duy nhất):

```cron
* * * * * cd /đường/dẫn/ứng-dụng && php artisan schedule:run >> /dev/null 2>&1
```

Lịch này chạy nâng hạng nhóm khách hàng lúc 01:00 (bỏ qua khách ở nhóm tắt "tự động nâng hạng") và dọn nhật ký hoạt động cũ hơn `ACTIVITY_LOG_RETENTION_DAYS` ngày (mặc định 365) lúc 02:30.

## 9. Máy chủ web

- Nginx phải **chặn thực thi PHP trong `/storage/`**. Xem khối `location ^~ /storage/` trong `docker/nginx/default.conf` và áp dụng tương tự cho cấu hình máy chủ thật.
- Trả `/sw.js` với header `Cache-Control: no-cache` (xem khối `location = /sw.js`) để máy POS nhận bản cập nhật ngay.
- Nếu đặt sau reverse proxy hoặc CDN, khai báo `TRUSTED_PROXIES` trong `.env`.
- Bật HTTPS. PWA/Service Worker và camera quét mã vạch chỉ chạy trên HTTPS.

## 9b. Thay đổi hành vi cần báo nhân viên

- **Đơn bán:** chỉ sửa được ghi chú. Xoá đơn sẽ hoàn kho, hoàn điểm, voucher và khuyến mãi, và huỷ phiếu thu. Không xoá được đơn đã có phiếu trả hàng, vận đơn hoặc hoá đơn điện tử.
- **Trả hàng:** chỉ tạo từ hoá đơn gốc. Tiền hoàn trừ công nợ trước, rồi hoàn điểm đã dùng, cuối cùng mới hoàn tiền mặt/chuyển khoản (không vượt số đã trả).
- **Kiểm kho:** chỉ dòng đã tick "Đã đếm" được cân bằng, và theo chênh lệch, nên bán hàng trong lúc kiểm vẫn đúng.
- **Sản phẩm đã có giao dịch:** không xoá được. Hãy ẩn sản phẩm (tắt bán online, đổi tên "Ngừng kinh doanh").
- **Chi phí:** module Chi phí cũ chỉ còn xem. Mọi khoản chi nhập ở Sổ quỹ (phiếu chi).
- **Thu ngân:** không thấy giá vốn, chỉ thấy đơn của mình (trừ khi có quyền `view_all_sales`), không thấy số liệu doanh thu trên trang chủ.
- **Tài khoản ngừng hoạt động:** bị đăng xuất ngay ở lần thao tác tiếp theo.

## 10. Kiểm tra sau triển khai (10 phút)

1. Đăng nhập bằng Super Admin và một tài khoản Thu ngân.
2. POS: bán 1 đơn tiền mặt, 1 đơn chuyển khoản (VietQR), 1 đơn ghi nợ. Kiểm tra tồn kho giảm, Sổ quỹ có phiếu thu, công nợ khách tăng đúng.
3. Trả hàng từ hoá đơn: tồn kho tăng lại, tiền hoàn không vượt số đã trả.
4. Báo cáo doanh thu hôm nay khớp các đơn vừa tạo.
5. Đăng nhập bằng Thu ngân và kiểm tra **không** thấy giá vốn/lợi nhuận và không vào được trang Người dùng/Vai trò.
6. Nếu dùng webhook PayOS: gửi một webhook thử từ trang quản trị PayOS và kiểm tra đơn được xác nhận. Cách kiểm chữ ký PayOS mới chưa được đối chiếu với giao dịch thật.
7. Xoá các đơn thử (kho, điểm, phiếu thu sẽ tự hoàn).

## 11. Khôi phục khi có sự cố

```bash
php artisan down
mysql -u <user> -p <db> < backup_<thời-điểm>.sql
git checkout <phiên bản cũ> && composer install --no-dev
php artisan optimize:clear && php artisan up
```

Các máy POS có thể còn bản Service Worker mới trong bộ nhớ đệm. Nhờ nhân viên tải lại trang bằng Ctrl+Shift+R.
