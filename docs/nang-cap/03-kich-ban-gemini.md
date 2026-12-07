# 03 — Kịch bản giao việc cho Gemini Agents

File này gồm các prompt để dán vào Gemini CLI, theo thứ tự task T01 → T38 trong [02-lo-trinh-va-backlog.md](02-lo-trinh-va-backlog.md).

## Cách dùng

1. **Mở Gemini CLI tại thư mục gốc repo** (`gemini`). Gemini tự đọc `GEMINI.md`, trong đó có môi trường Podman, các lệnh và quy ước của dự án.
2. **Mỗi phiên Gemini chỉ làm một task.** Thứ tự dán:
   - **KHỐI A** (quy tắc chung) trước.
   - Khối của task cần làm sau.

   Muốn khỏi dán KHỐI A mỗi lần: thêm dòng `@docs/nang-cap/00-quy-tac-agent.md` vào cuối `GEMINI.md`. Gemini CLI hỗ trợ import file bằng `@`. File `00-quy-tac-agent.md` có nội dung giống hệt KHỐI A.
3. **Review rồi mới giao task tiếp.** Khi Gemini xong:
   - Bạn xem diff (`git diff main...`) và chạy thử ứng dụng.
   - Nên dán **KHỐI R** vào một phiên mới (Gemini hoặc Claude) để review chéo.
   - Đạt thì merge, rồi giao task tiếp theo.
4. **Không chạy song song hai task chạm cùng file.**
5. **Chạy không tương tác:** cú pháp dưới đây chưa được xác minh. Kiểm tra bằng `gemini --help` với phiên bản đang cài.
   ```bash
   gemini -p "$(cat docs/nang-cap/00-quy-tac-agent.md; echo; sed -n '/^### T01/,/^### T02/p' docs/nang-cap/03-kich-ban-gemini.md)"
   ```
   Không bật chế độ tự duyệt mọi lệnh (`--yolo`) cho task có migration.

---

## KHỐI A — Quy tắc chung (dán trước mọi task)

```text
Bạn là kỹ sư Laravel/Vue làm việc trên repo nhadom-pos. Repo là fork của Triangle POS, dùng Laravel 10, nwidart modules, Livewire 2, và Vue 3 cho màn POS. Người dùng là một cửa hàng bán lẻ ở Việt Nam.

TRƯỚC KHI CODE:
- Đọc các file:
  - GEMINI.md: môi trường Podman, lệnh, quy ước.
  - CLAUDE.md: kiến trúc.
  - docs/nang-cap/01-khao-sat-va-danh-gia.md: các lỗi hiện tại.
  - docs/nang-cap/02-lo-trinh-va-backlog.md: lộ trình.
- Đọc kỹ mọi file liên quan tới task trước khi sửa. Không đoán cấu trúc.
- Nếu task mâu thuẫn với code thực tế, hoặc cần quyết định nghiệp vụ: DỪNG LẠI và hỏi. Không tự bịa.

MÔI TRƯỜNG:
- PHP, Composer, MySQL chạy trong Podman: `podman compose exec app <lệnh>`. Node/Vite chạy trên host: `npm run build`.
- Test chạy trên DB riêng `nhadom_test`, được tạo ở task T01.
- TUYỆT ĐỐI KHÔNG chạy migrate:fresh, db:wipe hay RefreshDatabase trên DB `nhadom`.

QUY ƯỚC BẮT BUỘC:
1. Git
   - Tạo branch `feat/<mã-task>-<mô-tả-ngắn>` từ main.
   - Commit nhỏ. Message tiếng Anh theo conventional commits.
   - Không push, không merge, không sửa lịch sử git.
2. Tiền
   - Lưu dạng số nguyên nhân 100. Sau T03, mọi cột tiền là BIGINT.
   - Mở entity ra xem accessor nào chia 100. Product có cả set và get mutator. Sale và Purchase chỉ có get mutator.
   - Cột tiền mới phải là BIGINT và theo đúng quy ước này.
3. Vị trí code
   - Code mới đặt trong module phù hợp (`Modules/<Name>`), theo layout có sẵn.
   - Logic nghiệp vụ đặt trong lớp Service (`Modules/<Name>/Services`). Controller chỉ điều phối.
4. Endpoint ghi dữ liệu phải có đủ:
   - FormRequest.
   - `abort_if(Gate::denies('<quyền>'), 403)`.
   - Quyền mới khai báo trong `Modules/User/Database/Seeders/PermissionsTableSeeder.php`.
5. Thao tác thay đổi tiền hoặc tồn kho
   - Chạy trong `DB::transaction`.
   - Dùng `lockForUpdate` khi đọc tồn kho để ghi lại.
6. Service tập trung
   - Từ T16: mọi thay đổi tồn kho đi qua `StockService`.
   - Từ T22: mọi dòng tiền đi qua `CashbookService`.
7. Không tin giá, tổng tiền hay giảm giá do client gửi. Server phải tính lại.
8. Thời gian: sau T02, timezone ứng dụng là Asia/Ho_Chi_Minh. Dùng `now()`. Không truyền timezone thủ công.
9. Giao diện
   - Tiếng Việt có dấu, câu ngắn, rõ nghĩa.
   - Tiền dạng `1.234.000 ₫`: server dùng `format_currency()`, client dùng `Intl.NumberFormat('vi-VN')`.
   - Ngày dạng `d/m/Y H:i`.
10. Query mới phải chạy được với MySQL 8 bật `ONLY_FULL_GROUP_BY`. Tránh N+1 query.
11. Migration
   - Phải có `down()` đúng.
   - Không sửa migration cũ; luôn tạo migration mới.
   - Phải an toàn khi bảng đã có dữ liệu thật.
12. Viết feature test PHPUnit (`tests/Feature/...`) cho luồng chính và các ca lỗi quan trọng. Dùng factory.
13. Có sửa Vue, JS hoặc SCSS thì chạy `npm run build` và commit cả thư mục `public/build/`.
14. Package, cấu hình, secret
   - Không thêm package nếu không cần. Nếu thêm, nêu lý do trong báo cáo.
   - Không sửa `.env`. Không in secret ra output.
15. Phạm vi: CHỈ làm đúng task được giao. Gặp lỗi khác thì ghi vào mục "Phát hiện thêm", không tự sửa.

KIỂM TRA KHI XONG:
- `podman compose exec app php artisan test` → xanh.
- `podman compose exec app php artisan migrate:fresh --seed --env=testing` → chạy sạch.
- `npm run build` → thành công (nếu có sửa frontend).
- Tự thao tác thử luồng chính trên http://127.0.0.1:8000. Nếu không làm được, ghi rõ "chưa kiểm thử tay".

BÁO CÁO CUỐI (viết tiếng Việt):
1. Tóm tắt những gì đã làm.
2. Các file đã thay đổi.
3. Migration mới và cách rollback.
4. Quyền mới.
5. Kết quả test (output rút gọn).
6. Hướng dẫn kiểm thử tay, từng bước.
7. Phát hiện thêm, rủi ro, việc còn lại.
```

---

## KHỐI R — Review (dán vào phiên mới sau khi task xong)

```text
Bạn là reviewer khó tính cho repo nhadom-pos.

Đọc trước: GEMINI.md, CLAUDE.md, docs/nang-cap/00-quy-tac-agent.md, và mô tả task <MÃ TASK> trong docs/nang-cap/03-kich-ban-gemini.md.

Review diff `git diff main...HEAD`. Chỉ báo lỗi thật, không nhận xét style.

Ưu tiên kiểm tra:
- Đã đủ tiêu chí nghiệm thu của task chưa.
- Tiền: có chỗ quên nhân/chia 100 không; có dùng float không; có cột tiền nào chưa phải BIGINT không.
- Tồn kho và tiền: có transaction và lockForUpdate không; có race condition không; bấm gửi 2 lần có tạo trùng đơn không.
- Bảo mật: thiếu Gate, thiếu validate, tin giá từ client, XSS do `{!! !!}`, mass assignment, CSRF, IDOR.
- Migration: có down() không; có an toàn với dữ liệu cũ không.
- Test có kiểm tra hành vi thật không, hay chỉ assert mã 200.
- Query N+1. Query vi phạm ONLY_FULL_GROUP_BY.
- Chuỗi giao diện còn tiếng Anh, hoặc tiếng Việt sai chính tả.

Với mỗi lỗi, ghi: file:dòng, mô tả, kịch bản gây lỗi, cách sửa.
Kết luận cuối: ĐẠT hoặc CẦN SỬA.
```

---

# GIAI ĐOẠN 0 — Nền móng & sửa lỗi nghiêm trọng

### T01 — Hạ tầng test & dữ liệu nền

```text
TASK T01: Dựng hạ tầng test an toàn và dữ liệu seed tối thiểu.

Bối cảnh:
- phpunit.xml đang để comment phần cấu hình DB test, nên `php artisan test` chạy thẳng vào DB `nhadom` thật.
- DatabaseSeeder không seed khách hàng, nhưng POS cần khách id=1.

Việc cần làm:
1. Tạo database `nhadom_test`.
   - Đọc compose.yaml để biết cách lấy thông tin root MySQL. Không in mật khẩu ra output.
   - Cấp quyền trên `nhadom_test` cho user mà ứng dụng dùng.
   - Ghi lại các lệnh vào docs/nang-cap/README-test.md.
2. Tạo `.env.testing` với các giá trị: DB_DATABASE=nhadom_test, CACHE_DRIVER=array, SESSION_DRIVER=array, QUEUE_CONNECTION=sync, MAIL_MAILER=array.
   - Đưa `.env.testing` vào .gitignore.
   - Tạo kèm `.env.testing.example`.
   - Trong phpunit.xml, đặt thêm `DB_DATABASE=nhadom_test` làm lớp bảo vệ thứ hai.
3. Helper cho test:
   - Hàm tạo user super admin có đủ quyền (chạy PermissionsTableSeeder).
   - `actingAsAdmin()`.
   - `actingAsCashier()`: vai trò chỉ có quyền bán hàng.
4. Factory cho Category, Product, Customer, Supplier.
   - Đặt theo chuẩn nwidart trong `Modules/<Name>/Database/factories`.
   - Giá viết bằng VND nguyên, ví dụ 25000.
5. Seeder "Khách lẻ":
   - Khách id=1, tên "Khách lẻ".
   - Gọi từ DatabaseSeeder.
   - Dùng `firstOrCreate`, chạy lại nhiều lần không tạo trùng.
6. Smoke test:
   - Trang login trả về 200.
   - Admin vào được /home và /app/pos.
   - Khách vãng lai bị chuyển về trang login.
   - Assert DB đang dùng đúng là `nhadom_test`.
7. Xóa hai file ExampleTest stub.

Không được làm:
- Sửa logic nghiệp vụ.
- Chạy migrate:fresh trên DB `nhadom`.

Nghiệm thu:
- Test xanh và chỉ chạm DB `nhadom_test`.
- Nếu `migrate:fresh --seed --env=testing` lỗi vì thiếu các cột giảm giá của products: ghi vào "Phát hiện thêm". Lỗi này sẽ sửa ở T03.
```

### T02 — Cấu hình Việt Nam & dọn repo

```text
TASK T02: Chuẩn hóa cấu hình cho Việt Nam và dọn file rác.

Việc cần làm:
1. Sửa config/app.php:
   - timezone: 'Asia/Ho_Chi_Minh'
   - locale: 'vi'
   - fallback_locale: 'en'
   - faker_locale: 'vi_VN'
   Đặt Carbon locale 'vi' trong AppServiceProvider.
2. Tạo bản dịch tiếng Việt:
   - resources/lang/vi/ gồm validation.php, auth.php, passwords.php, pagination.php.
   - vi.json cho các chuỗi `__()`.
   - Thêm 'attributes' tiếng Việt cho các trường hay dùng.
3. Bỏ cách đặt timezone thủ công:
   - Gỡ `Carbon::now('Asia/Ho_Chi_Minh')` thừa.
   - Gỡ chỗ gán tay created_at/updated_at.
   - Chỉ sửa cách lấy thời gian, không sửa logic khác.
4. Dọn file backup:
   - `git rm` các file: app/Http.zip, app/Http/Livewire.zip, Modules/Product.zip, Modules/Sale.zip, public/build.zip, resources/views.zip.
   - Thêm `*.zip` vào .gitignore.
5. Xóa mục "SaleReturn" trong modules_statuses.json.
6. Gỡ `laravel-mix` nếu không còn dùng.
   - Kiểm tra trước: có còn webpack.mix.js ở thư mục gốc không.
   - Sau khi gỡ: chạy `npm install` rồi `npm run build`.
7. Viết test:
   - Kiểm tra `config('app.timezone')`.
   - Kiểm tra validation trả thông báo tiếng Việt.

Lưu ý: dữ liệu cũ đã được lưu theo giờ Việt Nam. Hãy xác minh lại trong code, rồi ghi kết luận vào báo cáo.

Nghiệm thu:
- Test xanh.
- Trang đăng nhập báo lỗi bằng tiếng Việt.
- Repo không còn file .zip.
```

### T03 — Migration tiền BIGINT & sửa schema lệch

```text
TASK T03: Sửa tràn số tiền và đưa schema về khớp với code.

Bối cảnh:
- Các cột tiền đang là INT signed 32-bit, lưu giá trị × 100. Giá trị tối đa vì thế khoảng 21.474.836đ.
- DB_STRICT=false nên MySQL âm thầm cắt giá trị vượt ngưỡng, không báo lỗi.
- Code dùng 3 cột giảm giá trong bảng products nhưng không có migration nào tạo chúng.
- Cột sales.date kiểu DATE nên mất giờ bán.

Việc cần làm:
1. Lập danh sách MỌI cột tiền trong toàn bộ migration. Đưa danh sách này vào báo cáo.
2. Tạo MỘT migration mới đổi tất cả các cột đó sang BIGINT bằng `->bigInteger()->change()`.
   - Kiểm tra đã có doctrine/dbal chưa.
   - Giữ nguyên default và nullable.
   - down() đổi ngược về integer.
3. Tạo migration thêm 3 cột giảm giá cho products. Bọc bằng `Schema::hasColumn` để không lỗi trên DB đang chạy.
   - product_is_discount: tinyInteger, default 0
   - product_discount_percentage: integer, default 0
   - product_discount_amount: bigInteger, lưu × 100, default 0
   Đọc mutator trong Product để xác nhận product_discount_amount có lưu × 100 thật không, ghi kết luận vào báo cáo.
4. Đổi sales.date sang datetime, và các bảng khác nếu bị cùng lỗi.
   - Dữ liệu cũ thành giờ 00:00.
   - Kiểm tra mọi view/DataTable dùng `date` vẫn hiển thị đúng.
5. Viết test:
   - Sale có total_amount 50.000.000đ đọc lại đúng.
   - Product có giá 30.000.000đ đọc lại đúng.
   - migrate:fresh --seed --env=testing chạy sạch.
   - migrate:rollback chạy được.

Cảnh báo: migration này sẽ chạy trên DB thật. Trong báo cáo phải ghi rõ "sao lưu DB trước khi migrate", kèm lệnh mysqldump chạy qua podman.

Nghiệm thu:
- Không còn cột tiền kiểu INT.
- Cài mới từ đầu không lỗi.
- Test xanh.
```

### T04 — Viết lại luồng thanh toán POS (an toàn, trừ tồn kho)

```text
TASK T04: Thay SaleController@storeSale bằng một luồng checkout an toàn.

Đọc trước:
- Modules/Sale/Http/Controllers/SaleController.php, từ dòng 236
- Modules/Sale/Routes/web.php
- Pos.vue, hàm saleStore
- app/Http/Livewire/Pos/ProductList.php

Hiện trạng lỗi:
- Lưu giá do client gửi lên.
- Không trừ tồn kho.
- Không có Gate, không validate.
- sub_total sai.
- product_code đang lưu tên sản phẩm.
- SalePayment luôn ghi 'Cash'.
- Gọi toast() trong endpoint trả JSON.

Việc cần làm:
1. Thêm quyền `create_pos_sales`, gán cho super admin.
2. Tạo PosCheckoutRequest với payload:
   {
     "items": [{"product_id": int, "quantity": int>=1, "note": string|null}],
     "customer_id": int|null,
     "payment_method": "cash"|"bank_transfer",
     "paid_amount": int (VND, KHÔNG nhân 100),
     "client_uuid": uuid
   }
   Tối đa 200 dòng.
3. Viết SaleService::checkout(array $data, User $user): Sale.
   a. Giao dịch và giá
      - Chạy toàn bộ trong một DB::transaction.
      - Đọc products bằng `whereIn(...)->lockForUpdate()`.
      - Giá lấy từ DB, có tính giảm giá sản phẩm.
      - Chuyển logic giảm giá trong ProductList.php thành `Product::getEffectivePrice()`. ProductList gọi lại hàm này.
   b. Chi tiết đơn (SaleDetails)
      - product_code: mã thật của sản phẩm.
      - price: giá gốc.
      - unit_price: giá sau giảm.
      - product_discount_amount: phần chênh lệch.
      - sub_total = unit_price × quantity.
      - note: thêm cột `note` vào sale_details bằng migration mới.
   c. Tổng tiền: server tự tính. Nếu paid_amount nhỏ hơn tổng → trả 422 với thông báo tiếng Việt.
   d. Trừ tồn kho
      - Thêm setting `allow_negative_stock`, mặc định true.
      - true: vẫn bán khi không đủ tồn, ghi log cảnh báo.
      - false: trả 422 kèm tên sản phẩm thiếu.
   e. SalePayment ghi đúng phương thức. Dùng giá trị 'Cash' / 'Bank Transfer' như dữ liệu cũ.
   f. Chống tạo trùng: thêm cột sales.client_uuid (unique, nullable). Nếu uuid đã tồn tại, trả về đơn cũ.
   g. Nếu customer_id là null thì dùng khách id=1.
4. Tạo PosCheckoutController, trả JSON 201: {sale_id, reference, total, change, print_url}. Không gọi toast().
5. Route mới: POST /app/pos/checkout, name `app.pos.checkout`. Route `/store-sale` cũ trỏ sang controller mới qua một adapter đổi payload, đánh dấu @deprecated.
6. Sửa hàm saleStore trong Pos.vue để gọi endpoint mới.
7. Feature test:
   - Tổng, sub_total, tồn kho, payment_method đều đúng.
   - Client gửi giá giả thì bị bỏ qua.
   - unit_price đúng khi sản phẩm đang giảm giá.
   - Không có quyền → 403.
   - Gửi trùng uuid → chỉ có 1 đơn.
   - Trả thiếu tiền → 422.
   - Tồn không đủ khi allow_negative_stock=false → 422, tồn kho giữ nguyên.
   - Đơn 40.000.000đ lưu đúng.

Nghiệm thu:
- Test xanh.
- Bán thử thì tồn kho giảm.
- Sửa giá bằng DevTools không ảnh hưởng tới đơn.
```

### T05 — Sửa lỗi giao diện POS & màn hình thanh toán thành công

```text
TASK T05: Sửa lỗi trong resources/components/Pos.vue. Chưa tách component (việc đó làm ở T08).

Việc cần làm:
1. `quantityItem` phải bằng tổng quantity các dòng.
   - Bỏ việc ghi localStorage bên trong computed.
   - Thay bằng `watch(shopItems, …, {deep: true})`, lưu vào key `nhadom.pos.cart.v1`.
2. `formattedPaid.set`: dùng `replace(/\D/g, '')`. Nhập "1.000.000" phải ra 1000000.
3. Xóa computed `requestDevice`.
4. Sửa key `'item.note'` thành `note: ''`. Gửi note lên server.
5. Sau thanh toán thành công:
   - KHÔNG gọi `localStorage.clear()`, KHÔNG gọi `location.reload()`.
   - Chỉ xóa key giỏ hàng.
   - Hiện màn hình "Thanh toán thành công" gồm: mã đơn, tổng tiền, tiền thừa, và các nút [In hóa đơn], [Sao chép ảnh hóa đơn], [Đơn mới] (phím Enter).
6. Khi gặp lỗi mạng hoặc lỗi 422:
   - Hiện thông báo tiếng Việt ngay trong modal, không dùng alert().
   - Nút Xác nhận có trạng thái loading và chặn bấm hai lần.
7. Định dạng tiền bằng `Intl.NumberFormat('vi-VN')`.
8. Nút tiền nhanh tính theo tổng tiền:
   - Gợi ý: tròn nghìn kế tiếp, tròn 10k, tròn 50k, tròn 100k, 200k, 500k.
   - Bỏ giá trị trùng. Tối đa 6 nút.
   - Luôn có nút "Đủ tiền".
9. Khi mở modal thanh toán, ô "Khách trả" mặc định bằng tổng tiền.

Nghiệm thu:
- Build thành công.
- Bán 3 đơn liên tiếp không phải reload trang.
- Nhập 1.000.000 tính tiền thừa đúng.
- Các key localStorage khác vẫn còn nguyên.
```

### T06 — API sản phẩm cho POS

```text
TASK T06: Thay việc nhúng toàn bộ sản phẩm vào HTML bằng API JSON.

1. `GET /app/pos/products` (yêu cầu auth và Gate).
   - Trả về: id, product_name, product_code, barcode, category_id, price, effective_price, quantity, unit, image_url.
   - Eager load ảnh, không N+1 query.
2. `GET /app/pos/categories`.
3. Cache 5 phút. Xóa cache qua observer khi Product hoặc Category thay đổi.
4. Pos.vue gọi API khi mount, có skeleton loading. Không truyền products qua props nữa.
5. Test:
   - Định dạng JSON đúng.
   - Không quá 5 query khi có 50 sản phẩm có ảnh.
   - Sửa sản phẩm thì cache bị xóa.

Nghiệm thu: với 2000 sản phẩm tạo từ factory, màn POS vẫn tải nhanh.
```

### T07 — Nhật ký thao tác

```text
TASK T07: Ghi nhật ký thao tác.

1. Cài spatie/laravel-activitylog (bản hỗ trợ Laravel 10).
2. Ghi log created/updated/deleted cho Product, Sale, SalePayment, Customer, User, Role.
   - Bật logOnlyDirty.
   - Không ghi password vào log.
3. Thêm trang "Nhật ký hoạt động":
   - Yêu cầu quyền `access_activity_log`.
   - Lọc theo người dùng, đối tượng, ngày.
   - Mỗi dòng ghi bằng tiếng Việt: ai – làm gì – lúc nào – thay đổi gì.
4. Test:
   - Sửa giá thì log có cả giá cũ và giá mới.
   - User không có quyền → 403.
```

---

# GIAI ĐOẠN 1 — POS chuẩn Việt Nam

### T08 — Tái cấu trúc POS thành component

```text
TASK T08: Tách Pos.vue (khoảng 790 dòng) thành các component nhỏ. Giữ nguyên hành vi.

Cấu trúc đích:
resources/js/pos/
  PosApp.vue
  components/ProductGrid.vue, ProductCard.vue, CategoryBar.vue, ProductSearch.vue,
             CartPanel.vue, CartLine.vue, CheckoutModal.vue, PaymentSuccess.vue
  composables/useCart.js, useMedia.js, useMoney.js
  api.js     (axios, CSRF lấy từ thẻ meta, không dùng $.ajax)
  pos.scss   (CSS variables, không inline style)

Yêu cầu:
- Viết bằng `<script setup>`.
- Chỉ một template, responsive bằng CSS. Không lặp template theo từng breakpoint.
- Nút bấm cao tối thiểu 44px.
- Không dùng jQuery.
- Thêm Vitest và @vue/test-utils.
  - Test cho useCart và useMoney.
  - Thêm script `npm run test:js`.

Nghiệm thu:
- Mọi luồng của T05 vẫn chạy đúng.
- Test JS xanh.
- Build thành công.
- Báo cáo mô tả bố cục trên desktop, tablet, mobile.
```

### T09 — Tìm kiếm, quét mã vạch, phím tắt

```text
TASK T09: Cho phép bán bằng bàn phím và máy quét.

1. Ô tìm kiếm
   - Luôn tự focus.
   - Tìm theo tên không dấu (chuẩn hóa NFD, đổi "đ" thành "d"), theo mã, theo barcode.
   - Hiện tối đa 20 kết quả.
   - Dùng mũi tên lên/xuống để chọn, Enter để thêm.
2. Máy quét USB
   - Chuỗi ký tự gõ cách nhau dưới 50ms và kết thúc bằng Enter được coi là quét mã.
   - Tìm mã khớp chính xác, thêm 1 sản phẩm, kêu "bíp" (dùng WebAudio).
   - Không tìm thấy thì hiện toast tiếng Việt.
3. Quét bằng camera trên điện thoại
   - Dùng @zxing/browser hoặc html5-qrcode, nêu lý do chọn.
   - Quét liên tục, rung máy khi thêm được sản phẩm.
4. Phím tắt
   - F2: tìm kiếm. F4: chọn khách. F9 hoặc Ctrl+Enter: thanh toán. Esc: đóng.
   - +/-: tăng/giảm số lượng. Delete: xóa dòng.
   - Phím "?": mở bảng phím tắt.
5. Thêm cột `product_barcode` vào products nếu chưa có: nullable, có index, hiện trên form sản phẩm.
6. Viết test JS cho hàm bỏ dấu và bộ nhận diện máy quét.
```

### T10 — Nhiều hóa đơn song song

```text
TASK T10: Cho phép mở nhiều hóa đơn cùng lúc dưới dạng tab.

- Tab "Hóa đơn 1", "Hóa đơn 2" và nút "+", tối đa 10 tab.
- Mỗi tab có giỏ hàng, khách và ghi chú riêng.
- Lưu localStorage với key `nhadom.pos.tabs.v1`. Chuyển dữ liệu từ key cũ `cart.v1` sang.
- Đóng tab còn hàng thì hỏi xác nhận.
- Thanh toán xong thì làm trống tab đó.
- Phím tắt: Ctrl+1..9 để chuyển tab, Ctrl+T để thêm tab. Nếu trình duyệt chặn tổ hợp nào thì đổi sang Alt.
- Mỗi tab có client_uuid riêng.
- Viết test Vitest.
```

### T11 — Khách hàng trên POS & chuẩn hóa dữ liệu khách

```text
TASK T11: Chọn hoặc tạo khách ngay trên POS, và chuẩn hóa bảng customers.

Backend:
1. Migration cho customers:
   - email, city, country chuyển sang nullable.
   - Thêm: phone_normalized (unique), gender, birthday, province_code, ward_code, note, customer_group_id.
   - Địa chỉ chỉ còn 2 cấp: tỉnh và xã. Cấp huyện đã bỏ từ 01/07/2025.
2. Chuẩn hóa số điện thoại:
   - Đổi đầu +84 hoặc 84 thành 0. Bỏ khoảng trắng và dấu chấm.
   - Kiểm tra bằng regex `^0(3|5|7|8|9)\d{8}$`, hoặc số máy bàn bắt đầu bằng 02.
   - Không cho trùng.
3. Dữ liệu tỉnh/xã:
   - Seed từ file JSON đặt trong repo.
   - TỰ TÌM nguồn dữ liệu mở cập nhật sau 01/07/2025 (34 tỉnh/thành). Ghi nguồn và ngày lấy vào báo cáo.
   - Nếu không chắc về nguồn: DỪNG lại và hỏi.
4. API (có Gate):
   - `GET /app/pos/customers?q=`
   - `POST /app/pos/customers`
5. Sửa form trong module People. Bật lại menu Khách hàng và Nhà cung cấp.

POS:
6. Ô khách hàng:
   - Mặc định là "Khách lẻ". F4 để focus.
   - Gõ SĐT hoặc tên để hiện gợi ý.
   - Không thấy khách thì hiện nút "+ Thêm khách".
7. Gửi customer_id khi checkout.

Test:
- Chuẩn hóa nhiều định dạng SĐT.
- Trùng SĐT → 422.
- Tìm khách.
- Checkout có chọn khách.
```

### T12 — Chiết khấu, nhiều phương thức thanh toán, ghi nợ

```text
TASK T12: Thanh toán linh hoạt.

Backend:
1. Thêm quyền `pos_discount` và `pos_sell_on_credit`.
2. Mở rộng payload checkout:
   - items[].discount = {type: 'amount'|'percent', value}
   - order_discount = {type, value}
   - payments = [{method: 'cash'|'bank_transfer'|'card'|'ewallet', amount}]
   Vẫn nhận được payload cũ.
3. Thứ tự tính tiền: giá hiệu lực → chiết khấu dòng → tổng hàng → chiết khấu đơn → tổng phải trả.
   - Làm tròn tới đồng.
   - Chiết khấu không được vượt giá trị.
   - Chiết khấu % chỉ từ 0 đến 100.
4. Thanh toán:
   - Mỗi phương thức tạo một SalePayment.
   - Tiền thừa chỉ tính trên tiền mặt. Lưu vào cột sales.change_amount (bigint, × 100).
   - Nếu due > 0: đơn phải có khách thật và user phải có quyền ghi nợ. Thiếu một trong hai điều kiện → 422.
5. Lưu discount_amount và discount_percentage của đơn.

POS:
6. Dòng hàng sửa được số lượng, chiết khấu và ghi chú. Có thêm ô chiết khấu cho cả đơn.
7. Modal thanh toán:
   - Danh sách phương thức, có nút "+ Thêm phương thức".
   - Hiện "Còn thiếu" hoặc "Tiền thừa".
   - Checkbox "Ghi nợ phần còn thiếu".
8. Ẩn các chức năng user không có quyền dùng.

Test:
- Các tổ hợp chiết khấu.
- Đơn dùng nhiều phương thức.
- Ghi nợ khi có và không có quyền.
- Chiết khấu vượt giá trị → 422.
- Tiền thừa chỉ tính từ tiền mặt.
```

### T13 — VietQR động (+ tự xác nhận khi tiền về)

```text
TASK T13: VietQR có sẵn số tiền, và chuẩn bị cho việc tự xác nhận tiền về.

Phần A — QR (làm ngay):
1. Cài đặt "Tài khoản nhận tiền": mã BIN, số tài khoản, tên chủ tài khoản (IN HOA, không dấu), tài khoản mặc định.
   - Danh sách ngân hàng lấy từ api.vietqr.io/v2/banks, lưu thành file JSON, ghi nguồn và ngày lấy.
   - KHÔNG tự gõ tay mã BIN.
2. Viết helper `vietqr_image_url(...)` trả về URL dạng:
   https://img.vietqr.io/image/{BIN}-{ACCOUNT}-{template}.png?amount=…&addInfo=…&accountName=…
   Phần addInfo chỉ gồm ký tự ASCII, tối đa 25 ký tự.
3. Modal thanh toán:
   - Hiện mã QR, số tiền, nội dung chuyển khoản, tên tài khoản.
   - Nút [Đã nhận tiền] để thu ngân xác nhận tay.
   - Mã tham chiếu tạo từ client_uuid (ví dụ "ND" + 8 ký tự), lưu vào cột sales.payment_ref.
4. Có cài đặt tắt QR. Nếu không tải được ảnh QR thì hiện thông tin tài khoản dạng chữ.

Phần B — Tự xác nhận (chỉ làm khi chủ shop đã chọn nhà cung cấp; nếu chưa có thì DỪNG sau phần A và báo lại):
5. Interface `BankWebhookProvider`. Bảng bank_transactions, trong đó external_id là unique.
6. Route POST /webhooks/bank/{provider}:
   - Không qua auth, miễn CSRF.
   - Có rate limit.
   - Kiểm tra chữ ký.
   - Idempotent.
7. Đối soát:
   - Khớp payment_ref và số tiền thì đánh dấu đã nhận.
   - POS hỏi lại trạng thái mỗi 3 giây, tối đa 5 phút.
8. Viết adapter cho nhà cung cấp được chọn (SePay / Casso / PayOS), làm theo tài liệu chính thức.

Test:
- URL QR đúng định dạng.
- Sai chữ ký → 401.
- Webhook gửi trùng không bị xử lý lại.
- Lệch số tiền thì không tự khớp.
```

### T14 — In hóa đơn K57/K80/A4 & số tiền bằng chữ

```text
TASK T14: In hóa đơn trực tiếp từ trình duyệt.

1. Helper `so_tien_bang_chu(int $vnd)`.
   - Xử lý đúng các cách đọc: "linh/lẻ", "mốt", "lăm", "mươi", và hàng tỷ.
   - Ít nhất 20 unit test.
2. Cài đặt mẫu in:
   - Khổ giấy: K57, K80, A4.
   - Bật/tắt logo, địa chỉ, SĐT, QR, lời cảm ơn.
   - Bật/tắt tự động in.
3. Route GET /sales/{sale}/receipt?size=k80.
   - Dùng CSS `@page`, font hiển thị đúng dấu tiếng Việt.
   - Thêm `?autoprint=1` để tự in.
4. Nội dung hóa đơn:
   - Thông tin cửa hàng.
   - Tiêu đề "HÓA ĐƠN BÁN HÀNG", mã đơn, ngày giờ, thu ngân, khách hàng.
   - Bảng hàng, chiết khấu, tổng tiền.
   - Từng phương thức thanh toán, tiền thừa, số còn nợ.
   - Số tiền bằng chữ, mã QR.
5. Trên POS, in qua iframe ẩn.
6. Các nút và menu chuyển sang mẫu in mới, nhưng giữ route PDF cũ.
7. Kiểm quyền access_sales.

Nghiệm thu: in thử khổ 80mm, chữ không vỡ dấu và không tràn lề.
```

### T15 — Ca bán hàng

```text
TASK T15: Ca bán hàng.

1. Bảng cash_shifts: user_id, opened_at, opening_cash, closed_at, counted_cash, expected_cash, difference, note, status. Thêm cột sales.cash_shift_id.
2. Setting `require_shift`, mặc định false.
3. Mở ca: nhập tiền đầu ca. Mỗi user chỉ có một ca đang mở. Khi require_shift bật mà chưa mở ca thì chặn thanh toán.
4. Đơn bán được gắn vào ca đang mở của user.
5. Kết ca:
   - Hiện tổng thu theo từng phương thức.
   - Tiền mặt dự kiến = tiền đầu ca + tiền mặt thu − tiền thừa trả khách − tiền mặt hoàn trả.
   - Nhập tiền đếm thực tế; báo chênh lệch.
   - Ca đã đóng thì không sửa được.
6. In phiếu bàn giao ca khổ K80 và A4.
7. Phân quyền xem: quản lý xem tất cả các ca, thu ngân chỉ xem ca của mình.
8. Test các ca trên.
```

### T15b — Trả hàng từ hóa đơn

```text
TASK T15b: Trả hàng theo hóa đơn gốc.

1. Đánh giá module SalesReturn: tận dụng hay viết lại, nêu lý do.
2. Luồng trả hàng:
   - Tìm hóa đơn.
   - Chọn số lượng trả. Không vượt số đã mua trừ đi số đã trả trước đó.
   - Nhập lý do.
   - Hoàn tiền mặt / chuyển khoản, hoặc trừ vào công nợ.
3. Cộng lại tồn kho. Tiền hoàn tính theo giá thực bán, có phân bổ chiết khấu của đơn.
4. Tiền mặt hoàn trả được ghi vào ca đang mở.
5. Thêm quyền create_sale_returns. Bật lại menu trả hàng.
6. Test:
   - Trả một phần đơn.
   - Trả quá số lượng → 422.
   - Tồn kho đúng sau khi trả.
   - Tiền hoàn đúng khi đơn có chiết khấu.
```

---

# GIAI ĐOẠN 2 — Hàng hóa & kho

### T16 — Thẻ kho & StockService

```text
TASK T16: Một nguồn dữ liệu duy nhất cho tồn kho.

1. Bảng stock_movements gồm:
   - product_id; variant_id và warehouse_id (nullable)
   - type: sale, sale_return, purchase, purchase_return, adjustment, stocktake, write_off, opening
   - quantity (có dấu), quantity_before, quantity_after
   - unit_cost (bigint, lưu × 100)
   - reference (morph), note, user_id, created_at
   - Index (product_id, created_at)
2. StockService gồm:
   - `move(...)`: phải gọi bên trong transaction, tự lockForUpdate.
   - `setTo(...)`: dùng cho kiểm kho.
3. Grep `product_quantity` trên toàn repo. Chuyển mọi chỗ sửa tồn kho sang StockService. Liệt kê các chỗ đã chuyển trong báo cáo.
4. Command `stock:backfill-opening`: tạo bản ghi tồn đầu kỳ. Chạy nhiều lần không tạo trùng.
5. Trang "Thẻ kho" theo sản phẩm, cột: ngày, loại (tiếng Việt), chứng từ, nhập, xuất, tồn.
6. Test:
   - Mỗi luồng tạo đúng movement.
   - Tổng các movement bằng tồn kho hiện tại.
   - Hai request bán đồng thời không làm sai tồn. Nếu không test được tình huống này, giải thích lý do.
```

### T17 — Đơn vị quy đổi

```text
TASK T17: Bán và nhập hàng theo nhiều đơn vị.

1. Bảng product_units: product_id, unit_name, ratio (≥1), price (bigint × 100), barcode (unique, nullable), is_default_sale, is_default_purchase.
   - Đơn vị cơ bản có ratio 1, tạo tự động.
2. Form sản phẩm có bảng con để quản lý đơn vị.
3. POS: có ô chọn đơn vị; quét barcode của đơn vị nào thì thêm đúng đơn vị đó; giá tính theo đơn vị.
4. Thêm unit_name và unit_ratio vào sale_details và purchase_details. Tồn kho thay đổi = quantity × ratio, đi qua StockService.
5. Tồn kho hiển thị dạng "2 thùng 3 lốc 5 lon".
6. Test:
   - Bán 1 thùng (ratio 24) thì tồn giảm 24.
   - Quét barcode của thùng.
   - Nhập hàng theo thùng.
```

### T18 — Biến thể sản phẩm

```text
TASK T18: Sản phẩm có thuộc tính (Màu, Size).

CHỈ làm khi chủ shop xác nhận cần. Chưa có xác nhận thì DỪNG và hỏi.

1. Tạo các bảng product_attributes, product_attribute_values, product_variants.
   - product_variants: sku unique, barcode, attributes JSON, price, cost, quantity, is_active.
2. Form sản phẩm:
   - Chọn thuộc tính, hệ thống sinh ra mọi tổ hợp.
   - Sửa giá, SKU, barcode hàng loạt.
3. Tồn kho tính theo từng biến thể. Tồn của sản phẩm cha bằng tổng tồn các biến thể.
4. POS: chọn biến thể bằng chip; quét barcode của biến thể thì thêm đúng biến thể đó.
5. Thêm variant_id và variant_label vào sale_details và purchase_details.
6. Viết test đầy đủ.
```

### T19 — Kiểm kho & xuất hủy

```text
TASK T19: Kiểm kho.

1. Đánh giá module Adjustment: mở rộng hay thay thế, nêu lý do.
2. Phiếu kiểm kho:
   - Trạng thái: Nháp → Đã cân bằng hoặc Đã hủy.
   - Thêm hàng bằng cách quét, chọn theo danh mục, hoặc chọn tất cả.
   - Mỗi dòng: tồn hệ thống, số đếm thực tế, chênh lệch, giá trị chênh lệch.
3. Giao diện đếm trên điện thoại: mỗi lần quét tăng 1.
4. Nút "Cân bằng kho" gọi StockService::setTo và khóa phiếu.
5. Phiếu xuất hủy: ghi lý do, trừ kho, sinh phiếu chi vào sổ quỹ nếu T22 đã xong (chưa xong thì để TODO).
6. Bật lại menu. Thêm các quyền access_, create_, approve_stocktakes.
7. Test:
   - Cân bằng kho đúng.
   - Phiếu đã cân bằng thì bị khóa.
   - Có bán hàng trong lúc đang kiểm kho: báo cách xử lý trong báo cáo.
```

### T20 — Excel & in tem mã vạch

```text
TASK T20: Nhập/xuất Excel và in tem mã vạch.

1. Nhập sản phẩm bằng maatwebsite/excel.
   - Dùng file mẫu tiếng Việt.
   - Có bước xem trước, báo lỗi theo từng dòng.
   - Gặp mã trùng: người dùng chọn cập nhật hoặc bỏ qua.
   - Tồn đầu kỳ ghi qua StockService.
2. Xuất Excel sản phẩm và khách hàng, áp đúng bộ lọc đang chọn.
3. Nhập khách hàng, chuẩn hóa SĐT như ở T11.
4. In tem mã vạch:
   - Bật lại module Barcode.
   - Mẫu 2 cột và 3 cột, khổ 35x22mm và 50x30mm.
   - Tem gồm tên, giá, barcode.
5. Test: file hợp lệ, file có lỗi, file có mã trùng.
```

### T21 — Giá sỉ, giá vốn bình quân, cảnh báo tồn

```text
TASK T21: Giá sỉ, giá vốn bình quân, cảnh báo tồn.

1. Bảng giá:
   - Bảng price_lists và price_list_items, áp dụng theo nhóm khách và thời gian hiệu lực.
   - POS tự áp giá, hiện nhãn "Giá sỉ".
   - Server tự tính lại giá.
2. Giá vốn bình quân:
   - Công thức: (tồn cũ × giá vốn cũ + SL nhập × giá nhập) / tổng tồn mới.
   - Có setting chọn giá vốn cố định hoặc bình quân.
3. Thêm cột sale_details.cost_price, lưu giá vốn tại thời điểm bán.
4. Cảnh báo tồn: bộ lọc "Sắp hết" và "Hết hàng"; dashboard hiện số sản phẩm sắp hết.
5. Test:
   - Giá vốn bình quân qua 3 lần nhập.
   - cost_price lưu đúng.
   - Giá sỉ áp đúng nhóm khách.
```

---

# GIAI ĐOẠN 3 — Khách hàng, công nợ, sổ quỹ, khuyến mãi

### T22 — Sổ quỹ

```text
TASK T22: Sổ quỹ (module mới Cashbook).

1. Các bảng:
   - cash_accounts: quỹ tiền mặt, ngân hàng, ví; có số dư đầu kỳ.
   - cash_voucher_types: loại phiếu thu/chi, cờ ảnh hưởng lãi lỗ. Seed các loại tiếng Việt.
   - cash_vouchers:
     - code dạng PT-/PC-, kind, type_id, cash_account_id
     - amount (bigint, × 100)
     - counterparty (morph), reference (morph)
     - note, user_id, cash_shift_id, voucher_date, affects_pnl
2. CashbookService: record, transfer (sinh 2 phiếu), balance.
3. Tự sinh phiếu từ SalePayment, PurchasePayment, hoàn tiền và thu nợ.
   - Map phương thức thanh toán sang quỹ trong phần cài đặt.
   - Hủy chứng từ gốc thì hủy phiếu (soft delete, có log).
4. Gộp Expense: viết command chuyển dữ liệu sang phiếu chi, chạy nhiều lần không trùng. Thay menu Expense bằng menu "Sổ quỹ".
5. Màn hình sổ quỹ:
   - Lọc dữ liệu.
   - Hiện tồn đầu kỳ, tổng thu, tổng chi, tồn cuối kỳ.
   - Tạo phiếu thủ công, in khổ A5.
6. Kết ca (T15) lấy tiền mặt dự kiến từ sổ quỹ.
7. Test:
   - Số dư đúng sau mọi luồng.
   - Command chuyển dữ liệu không tạo trùng.
```

### T23 — Công nợ khách hàng & nhà cung cấp

```text
TASK T23: Công nợ và nhắc nợ.

1. Công nợ khách = tổng due_amount − các khoản điều chỉnh.
   - Lưu sẵn vào customers.debt_amount.
   - Có command tính lại.
2. Thu nợ:
   - Phân bổ vào hóa đơn cũ nhất trước.
   - Tạo SalePayment cho từng hóa đơn được trả.
   - Sinh phiếu thu.
3. Hạn mức nợ:
   - Hai loại: theo số tiền, theo số ngày.
   - Hai chế độ: cảnh báo hoặc chặn.
   - POS kiểm tra hạn mức khi ghi nợ.
4. Nhắc nợ:
   - Trường next_reminder_at.
   - Danh sách khách đến hạn nhắc.
   - Nút "Gửi nhắc nợ" tạo tin nhắn tiếng Việt kèm link `URL::temporarySignedRoute`, hạn 7 ngày.
   - Trang của link hiện số nợ, các hóa đơn còn nợ, và VietQR đúng số tiền nợ.
   - Có nút copy tin nhắn và nút mở Zalo.
   - Trang chỉ hiện dữ liệu của đúng khách đó. URL không chứa id tuần tự.
5. Làm tương tự cho công nợ nhà cung cấp, sinh phiếu chi.
6. Báo cáo công nợ, nhóm theo tuổi nợ: 0–30, 31–60, trên 60 ngày.
7. Test:
   - Phân bổ khoản thu nợ.
   - Chặn bán khi vượt hạn mức.
   - Link hết hạn hoặc bị sửa → 403.
```

### T24 — Nhóm khách & tích điểm

```text
TASK T24: Nhóm khách và tích điểm.

1. customer_groups: chiết khấu mặc định, điều kiện tự động lên nhóm. Job chạy hằng đêm.
2. Cài đặt tích điểm:
   - X đồng = 1 điểm. 1 điểm = Y đồng.
   - Không tích điểm cho đơn có chiết khấu.
   - Không tích điểm cho phần trả bằng điểm.
3. Lịch sử điểm (loyalty_transactions) và số điểm hiện tại (customers.points).
4. POS:
   - Hiện điểm của khách.
   - Cho dùng điểm làm phương thức thanh toán.
   - Cộng điểm sau khi checkout.
5. Trả hàng thì trừ điểm. Điều chỉnh điểm thủ công phải có quyền.
6. Hóa đơn in thêm điểm.
7. Test: cộng, trừ, đổi điểm, trả hàng, làm tròn.
```

### T25 — Khuyến mãi

```text
TASK T25: Bộ máy khuyến mãi.

1. Bảng promotions:
   - Ba loại: order_discount, product_discount, buy_x_get_y.
   - rules lưu dạng JSON.
   - Điều kiện: khung giờ, thứ trong tuần, nhóm khách, giới hạn lượt dùng, cờ stackable, priority.
2. PromotionEngine:
   - Viết bằng PHP thuần, unit test kỹ.
   - Input: giỏ hàng. Output: các khuyến mãi hợp lệ và số tiền giảm.
   - Khi không cho cộng dồn, chọn khuyến mãi có lợi nhất cho khách.
   - Mô tả thuật toán trong báo cáo.
3. SaleService gọi engine:
   - Client chỉ gửi promotion_id, server kiểm tra lại.
   - Lưu vào bảng sale_promotions.
   - Hàng tặng có giá 0 nhưng vẫn trừ kho.
4. POS hiện biểu tượng 🎁, tự áp các khuyến mãi auto_apply.
5. Trang quản lý khuyến mãi bằng tiếng Việt.
6. Test:
   - Từng loại khuyến mãi.
   - Khung giờ, nhóm khách.
   - Giới hạn lượt dùng, kể cả khi nhiều đơn chạy đồng thời.
   - Có và không cộng dồn.
```

### T26 — Voucher / mã giảm giá

```text
TASK T26: Mã giảm giá (voucher).

1. Bảng vouchers:
   - code unique, không phân biệt hoa thường.
   - Giới hạn lượt dùng tổng và theo từng khách.
   - Thời hạn, giá trị đơn tối thiểu.
2. Sinh mã hàng loạt, xuất ra Excel.
3. POS có ô nhập mã. Server kiểm tra mã qua PromotionEngine.
4. Đếm lượt dùng có lockForUpdate.
5. Test:
   - Mã hết hạn, mã hết lượt.
   - Đơn chưa đạt giá trị tối thiểu.
   - Cùng một mã dùng đồng thời.
```

---

# GIAI ĐOẠN 4 — Báo cáo & dashboard

### T27 — Dashboard mới

```text
TASK T27: Viết lại dashboard (HomeController và home.blade.php).

1. Thẻ "Hôm nay" so với hôm qua:
   - Doanh thu thuần, số đơn, lãi gộp, tiền mặt, khách mới.
   - Mỗi thẻ có ↑ hoặc ↓ và %.
2. Biểu đồ 7 ngày và 30 ngày, giá trị định dạng VND.
3. Top 10 sản phẩm và top 10 khách hàng trong tháng.
4. Khối "Cần chú ý":
   - Hàng sắp hết.
   - Nợ quá hạn.
   - Ca chưa đóng.
   - Đơn còn nợ.
   - Khuyến mãi sắp hết hạn.
5. Viết lại raw SQL cho đúng ONLY_FULL_GROUP_BY. Chạy thử với DB_STRICT=true trong môi trường test.
6. Phân quyền theo vai trò: thu ngân không thấy số lãi.
7. Cache 60 giây. Test số liệu.
```

### T28 — Báo cáo

```text
TASK T28: Bộ báo cáo (module Reports). Bật lại menu báo cáo.

1. Báo cáo cuối ngày:
   - Lọc theo ngày, nhân viên, ca.
   - Thực thu theo từng phương thức, thu nợ, phiếu chi.
   - In khổ K80 và A4.
2. Báo cáo bán hàng theo thời gian, sản phẩm, danh mục, nhân viên, khách hàng.
3. Báo cáo lãi lỗ = doanh thu thuần − giá vốn − chi phí.
4. Báo cáo xuất nhập tồn, tính từ stock_movements.
5. Mọi báo cáo có:
   - Bộ lọc ngày, mặc định tháng này.
   - Xuất Excel.
   - Kiểm tra quyền.
6. Rà soát app/Http/Livewire/Reports: Việt hóa phần còn dùng, thay thế phần không dùng.
7. Test số liệu với dữ liệu xác định trước.
```

### T29 — Vai trò mẫu & dọn menu

```text
TASK T29: Vai trò mẫu và menu.

1. Việt hóa tên hiển thị của các quyền. Giữ nguyên tên kỹ thuật.
2. Seed 3 vai trò:
   - "Quản lý"
   - "Thu ngân": POS, khách hàng, đơn và ca của chính mình.
   - "Thủ kho": hàng hóa, nhập hàng, kiểm kho. Không thấy giá vốn và lãi.
3. Trang phân quyền nhóm quyền theo nghiệp vụ, có checkbox "chọn cả nhóm".
4. Sửa menu.blade.php:
   - Xóa các khối code đã comment.
   - Nhóm menu: Bán hàng · Hàng hóa · Kho · Khách hàng · Sổ quỹ · Báo cáo · Cài đặt.
   - Chỉ hiện mục user có quyền.
5. Test: thu ngân không vào được trang giá vốn, báo cáo lãi lỗ, quản lý user.
```

---

# GIAI ĐOẠN 5 — Thuế & hóa đơn điện tử cho hộ kinh doanh

> Trước khi giao các task này, chủ shop cần cung cấp:
> - Loại hình kinh doanh (hộ kinh doanh hay doanh nghiệp).
> - Ngành nghề.
> - Mẫu sổ đang áp dụng.
> - Nhà cung cấp hóa đơn điện tử và tài khoản sandbox.

### T30 — Thông tin thuế & theo dõi ngưỡng doanh thu

```text
TASK T30: Thông tin thuế và cảnh báo ngưỡng doanh thu.

1. Cài đặt thông tin thuế:
   - MST: 10 số, hoặc 13 số dạng xxxxxxxxxx-xxx.
   - Loại hình, phương pháp tính thuế, ngành nghề chính.
   - Tỷ lệ % GTGT và TNCN theo ngành. Để ở dạng cấu hình, KHÔNG hard-code.
   - Ngưỡng cảnh báo doanh thu (cấu hình), kèm ghi chú văn bản pháp lý.
2. Thêm trường "nhóm ngành thuế" cho sản phẩm và danh mục.
3. Widget doanh thu lũy kế năm, cảnh báo khi đạt 80% và 100% ngưỡng.
4. Báo cáo doanh thu theo nhóm ngành, theo tháng và quý, kèm số thuế ước tính. Ghi rõ "tham khảo".
5. Không đưa khẳng định pháp lý nào vào giao diện.
```

### T31 — Sổ sách hộ kinh doanh

```text
TASK T31: Sổ sách hộ kinh doanh.

CHỈ làm khi đã có mẫu sổ hiện hành. Chưa có thì DỪNG và hỏi.

1. Mỗi mẫu sổ là một class implement interface LedgerTemplate, gồm columns() và rows(period). Dữ liệu lấy từ sales, sale_returns, cash_vouchers.
2. Xuất Excel đúng bố cục của mẫu, và xuất PDF.
3. Xuất dữ liệu tổng hợp phục vụ tờ khai thuế. Chỉ xuất XML eTax khi có XSD chính thức.
4. Test: số liệu trong sổ khớp với báo cáo bán hàng.
```

### T32 — Hóa đơn điện tử

```text
TASK T32: Hóa đơn điện tử.

CHỈ làm khi đã có nhà cung cấp và tài khoản sandbox. Làm theo tài liệu API chính thức, không đoán.

1. Interface EInvoiceProvider gồm: issue, cancel, replace, lookup, status.
2. Bảng e_invoices:
   - sale_id, provider, template_code, series, number
   - lookup_code, lookup_url, status
   - request/response (đã che thông tin nhạy cảm), error_message, issued_at
3. Adapter cho nhà cung cấp được chọn.
   - Secret để trong .env, không commit.
   - Job phát hành có retry và idempotent.
4. Cách phát hành:
   - Tự động khi thanh toán, hoặc phát hành hàng loạt cuối ngày.
   - Người mua mặc định là "Người mua không lấy hóa đơn".
   - POS có form nhập MST và tên người mua.
5. Hóa đơn K80 in mã tra cứu kèm QR.
6. Đơn đã phát hành hóa đơn thì không cho sửa hoặc xóa.
7. Test bằng HTTP fake: thành công, lỗi mạng, lỗi nghiệp vụ, gọi trùng.
```

---

# GIAI ĐOẠN 6 — UI/UX tổng thể & PWA

### T33 — Design tokens & giao diện đồng bộ

```text
TASK T33: Design tokens và giao diện thống nhất.

1. File _tokens.scss chứa CSS variables:
   - Màu: primary mặc định #0e873f; success, warning, danger; neutral 50–900.
   - Bo góc, đổ bóng.
   - Khoảng cách: 4, 8, 12, 16, 24, 32.
   - Cỡ chữ: 14, 16, 18, 22, 28.
   - Chiều cao control: 44px.
2. Font "Be Vietnam Pro", tự host qua @fontsource, không dùng CDN.
3. Ghi đè biến của CoreUI/Bootstrap 4. Dùng chung token với POS.
4. Kiểm tra độ tương phản đạt WCAG AA, liệt kê các cặp màu đã kiểm.
5. Tạo các Blade component: <x-page-header>, <x-money>, <x-status-badge>, <x-empty-state>.
6. Không thay đổi logic.
```

### T34 — Việt hóa & sắp xếp trang quản trị

```text
TASK T34: Việt hóa và sắp xếp trang quản trị.

1. Chuyển toàn bộ chuỗi tiếng Anh sang __() + lang/vi. Viết script liệt kê chuỗi còn sót và đưa kết quả vào báo cáo.
2. DataTables:
   - File ngôn ngữ tiếng Việt đặt trong public, không lấy từ CDN.
   - Tiền và ngày định dạng kiểu Việt Nam.
   - Cột thao tác gom vào dropdown.
3. Form dài chia nhóm, nhóm "Nâng cao" thu gọn. Ô nhập tiền tự định dạng khi gõ.
4. Breadcrumb, tiêu đề, toast đều bằng tiếng Việt.
5. Kiểm tra các trang danh sách ở màn hình rộng 360px.
```

### T35 — PWA & bán offline

```text
TASK T35: PWA và bán hàng offline.

1. Cài vite-plugin-pwa.
   - Tên ứng dụng do chủ shop chọn, mặc định "Nha Dom POS".
   - Cache tài nguyên tĩnh.
   - KHÔNG cache các trang HTML có CSRF token.
2. Lưu danh sách sản phẩm và danh mục vào IndexedDB.
3. Hàng đợi đơn offline:
   - Lưu đơn kèm client_uuid.
   - Hiện badge "N đơn chờ đồng bộ".
   - Có mạng thì gửi lần lượt từng đơn.
   - Khi offline chỉ cho thanh toán tiền mặt.
4. Lúc đồng bộ, nếu giá đã thay đổi: server tính lại và trả về phần chênh lệch, UI báo cho thu ngân. Mô tả cách xử lý trong báo cáo.
5. Xử lý trường hợp phiên đăng nhập hoặc CSRF token hết hạn.
6. Test:
   - Vitest cho hàng đợi.
   - Feature test gửi trùng uuid.
```

### T36 — Onboarding & màn hình phụ cho khách

```text
TASK T36: Onboarding và màn hình phụ cho khách.

1. Checklist "Bắt đầu" gồm 3 bước, tự đánh dấu khi hoàn thành:
   - Nhập thông tin cửa hàng và tài khoản nhận tiền.
   - Thêm sản phẩm đầu tiên.
   - Bán đơn hàng đầu tiên.
2. Trạng thái rỗng có hướng dẫn cho các danh sách chính.
3. Màn hình cho khách tại route /app/pos/customer-display.
   - Nhận dữ liệu từ POS qua BroadcastChannel.
   - Hiện giỏ hàng, tổng tiền, mã QR, lời cảm ơn.
   - Chữ lớn, nền tối.
4. Không cần backend mới.
```

---

# GIAI ĐOẠN 7 — Đa kênh (tùy chọn)

### T37 — Cửa hàng online đơn giản

```text
TASK T37: Cửa hàng online đơn giản.

1. Trang /shop:
   - Danh sách sản phẩm có cờ is_online, kèm tìm kiếm.
   - Giỏ hàng lưu localStorage.
   - Đặt hàng gồm tên, SĐT, địa chỉ 2 cấp.
   - Thanh toán COD hoặc VietQR.
2. Đơn online:
   - Có channel='online', status='pending', chưa trừ kho.
   - Màn "Đơn đặt hàng" để xác nhận (lúc này mới trừ kho), hủy, hoặc hoàn thành.
3. Chống spam bằng rate limit và honeypot. Thêm SEO và Open Graph để chia sẻ link lên Zalo/Facebook.
4. Báo đơn mới trên trang quản trị.
```

### T38 — Vận chuyển

```text
TASK T38: Tích hợp vận chuyển.

CHỈ làm khi đã có hãng vận chuyển và tài khoản sandbox.

1. Interface ShippingProvider gồm: quote, createShipment, cancel, track, parseWebhook. Thêm bảng shipments.
2. Viết adapter cho GHN hoặc GHTK theo tài liệu chính thức.
3. Trên đơn hàng: báo phí, tạo vận đơn, in nhãn, theo dõi trạng thái qua webhook.
4. Đối soát COD, sinh phiếu thu vào sổ quỹ.
5. Test bằng HTTP fake.
```
