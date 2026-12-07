# 01 — Khảo sát đối thủ & đánh giá hiện trạng nhadom-pos

Ngày khảo sát: 07/12/2026.

Nguồn:
- kiotviet.vn: trang tính năng, bảng giá, hướng dẫn sử dụng.
- sapo.vn và help.sapo.vn.
- sobanhang.com: trang tính năng, bảng giá, App Store.
- github.com/thanhhai287/Viet-ERP: đã đọc trực tiếp mã nguồn.

Độ tin cậy:
- Thông tin tính năng lấy từ trang chính thức của từng sản phẩm.
- Các mốc pháp lý về thuế và hóa đơn của hộ kinh doanh lấy từ trang đối thủ và báo chí, **chưa đối chiếu văn bản gốc**. Cần kiểm tra lại với kế toán hoặc trên thuvienphapluat.vn trước khi lập trình ngưỡng cụ thể.

---

## 1. Tóm tắt

- **KiotViet và Sapo** là chuẩn tham chiếu cho bán lẻ tại quầy. Hai sản phẩm có chung phần lõi:
  - VietQR động, tự xác nhận khi tiền về
  - Kết hợp nhiều phương thức thanh toán trong một đơn
  - Ca bán hàng, sổ quỹ, công nợ
  - Tích điểm, khuyến mãi theo điều kiện
  - Đơn vị quy đổi, kiểm kho
  - Báo cáo cuối ngày
  - Hóa đơn điện tử từ máy tính tiền, sổ sách hộ kinh doanh (HKD)
- **Sổ Bán Hàng** nhắm tới cửa hàng rất nhỏ, dùng chủ yếu trên điện thoại. Những điểm đáng học:
  - Bán nhanh: chỉ cần gõ tên và giá
  - Sổ nợ có nhắc nợ qua Zalo và link trả nợ online
  - Sổ thu chi chia theo nguồn tiền
  - Công cụ thuế cho HKD
  - Onboarding 3 bước
- **Viet-ERP** là monorepo TypeScript/Next.js và **không có module POS**. Phần "tuân thủ Việt Nam" phần lớn là stub và có lỗi:
  - VietQR không theo chuẩn EMVCo
  - Mã BIN ngân hàng sai
  - Nhà cung cấp hóa đơn điện tử chỉ là giả lập

  **Không nên port mã.** Chỉ mượn ý tưởng thiết kế (xem mục 5).

---

## 2. Ma trận tính năng

Ký hiệu: ✅ có · ⚠️ có nhưng lỗi hoặc chưa hoàn chỉnh · ❌ chưa có · 🔒 có mã nhưng đang ẩn khỏi menu

| Nhóm | Tính năng | KiotViet | Sapo | Sổ Bán Hàng | nhadom-pos |
|---|---|---|---|---|---|
| **Bán hàng (POS)** | Lưới sản phẩm theo danh mục | ✅ | ✅ | ✅ | ✅ |
| | Quét mã vạch (máy quét hoặc camera) | ✅ | ✅ | ✅ | ❌ |
| | Tìm sản phẩm theo tên/mã | ✅ | ✅ | ✅ | ❌ |
| | Nhiều hóa đơn song song (tab) | ✅ | ✅ | – | ❌ |
| | Phím tắt (F4 chọn khách, F6 đổi chế độ nhập…) | ✅ | ✅ | – | ❌ |
| | Bán nhanh sản phẩm ngoài danh mục | ✅ | – | ✅ | ❌ |
| | Chiết khấu dòng / cả đơn (VNĐ hoặc %) | ✅ | ✅ | ✅ | ⚠️ chỉ giảm cố định theo sản phẩm |
| | Chọn khách theo SĐT, tạo khách ngay khi bán | ✅ | ✅ | ✅ | ❌ luôn là khách id=1 |
| | Ghi chú dòng | ✅ | ✅ | ✅ | ⚠️ nhập được nhưng không lưu |
| | Tiền mặt / chuyển khoản | ✅ | ✅ | ✅ | ⚠️ phiếu thu luôn ghi "Cash" |
| | Kết hợp nhiều phương thức trong 1 đơn | ✅ | ✅ | – | ❌ |
| | VietQR động có sẵn số tiền | ✅ | ✅ | ✅ | ❌ |
| | Tự xác nhận khi tiền về (webhook ngân hàng) | ✅ | ✅ | ✅ | ❌ |
| | Ghi nợ phần còn thiếu | ✅ | ✅ | ✅ | ❌ |
| | In K57/K80, mẫu in tùy chỉnh, tự động in | ✅ | ✅ | ✅ | ⚠️ PDF A7 qua wkhtmltopdf + ảnh html2canvas |
| | Màn hình phụ hướng về khách | ✅ | ✅ | – | ❌ |
| | Bán offline, đồng bộ khi có mạng | ✅ | ✅ | ✅ | ❌ |
| | Trả hàng / đổi hàng | ✅ | ✅ | ✅ | 🔒 |
| **Ca bán hàng** | Mở ca (tiền đầu ca), kết ca (đếm tiền, báo lệch quỹ) | ✅ | ✅ | ✅ | ❌ |
| **Hàng hóa** | Biến thể (màu, size…) | ✅ | ✅ | ✅ | ❌ |
| | Đơn vị quy đổi (lon / lốc / thùng) | ✅ | ✅ | ✅ | ❌ đơn vị chỉ là chuỗi |
| | Giá sỉ / bảng giá theo nhóm khách | ✅ | ✅ | ✅ | ❌ |
| | Combo | ✅ | ✅ | ✅ | ❌ |
| | Lô, hạn sử dụng | ✅ | ✅ | ❌ | ❌ |
| | Serial / IMEI | ✅ | ✅ | ❌ | ❌ |
| | In tem mã vạch | ✅ | ✅ | ✅ | 🔒 |
| | Nhập / xuất Excel | ✅ | ✅ | ⚠️ | ❌ |
| | Giá vốn bình quân | ✅ | ✅ | – | ❌ giá vốn cố định |
| **Kho** | Nhập hàng từ nhà cung cấp | ✅ | ✅ | ✅ | ✅ Purchase |
| | Trừ tồn khi bán tại POS | ✅ | ✅ | ✅ | ❌ **lỗi nghiêm trọng** |
| | Thẻ kho (lịch sử xuất nhập) | ✅ | ✅ | ✅ | ❌ |
| | Kiểm kho / cân bằng kho | ✅ | ✅ | ✅ | 🔒 Adjustment |
| | Cảnh báo tồn thấp | ✅ | ✅ | ✅ | ⚠️ có trường dữ liệu, chưa có cảnh báo |
| | Xuất hủy, chuyển kho, nhiều chi nhánh | ✅ | ✅ | ⚠️ | ❌ |
| **Khách hàng** | Hồ sơ khách (SĐT duy nhất), lịch sử mua | ✅ | ✅ | ✅ | 🔒 đang bắt buộc email, country |
| | Nhóm khách | ✅ | ✅ | ⚠️ | ❌ |
| | Công nợ khách, hạn mức nợ | ✅ | ✅ | ✅ | ❌ |
| | Nhắc nợ, link trả nợ online | ✅ | ✅ | ✅ | ❌ |
| | Tích điểm, đổi điểm, hạng thành viên | ✅ | ✅ | ✅ | ❌ |
| | Zalo ZNS / SMS | ✅ | ✅ | ⚠️ chia sẻ qua Zalo | ❌ |
| **Nhà cung cấp** | Công nợ nhà cung cấp | ✅ | ✅ | ✅ | ⚠️ theo từng phiếu nhập |
| **Tài chính** | Sổ quỹ (tiền mặt / ngân hàng / ví) | ✅ | ✅ | ✅ | ❌ |
| | Phiếu thu/chi thủ công và tự sinh | ✅ | ✅ | ✅ | ⚠️ Expense đang ẩn |
| **Khuyến mãi** | Theo hóa đơn, theo sản phẩm, mua X tặng Y | ✅ | ✅ | ✅ | ❌ |
| | Theo khung giờ / ngày / nhóm khách, giới hạn lượt | ✅ | ✅ | – | ❌ |
| | Voucher / mã giảm giá | ✅ | ✅ | ✅ | ❌ |
| **Báo cáo** | Cuối ngày (theo phương thức thanh toán) | ✅ | ✅ | ✅ | ❌ |
| | Lãi lỗ, xuất nhập tồn, theo nhân viên | ✅ | ✅ | ✅ | 🔒 một phần |
| | Dashboard (hôm nay so với hôm qua, cảnh báo) | ✅ | ✅ | ✅ | ⚠️ dashboard gốc tiếng Anh |
| **Nhân viên** | Vai trò mẫu (thu ngân, kho, quản lý) | ✅ | ✅ | ✅ | ⚠️ có spatie, chưa có vai trò mẫu |
| | Nhật ký thao tác | ✅ | ✅ | – | ❌ |
| | Chấm công, hoa hồng | ✅ | ⚠️ | ✅ | ❌ |
| **Thuế & HĐĐT** | Hóa đơn điện tử từ máy tính tiền | ✅ | ✅ | ✅ | ❌ |
| | Sổ sách HKD (S2a-HKD…), tờ khai 01/CNKD | ✅ | ✅ | ✅ | ❌ |
| | Theo dõi doanh thu lũy kế, cảnh báo ngưỡng | – | – | ✅ | ❌ |
| **Đa kênh** | Website / danh mục online | ✅ | ✅ | ✅ | ❌ |
| | Vận chuyển GHN/GHTK/Viettel Post…, đối soát COD | ✅ | ✅ | ⚠️ | ❌ |
| | Shopee / TikTok Shop / Lazada | ✅ | ✅ | ✅ | ❌ |
| | Chat hợp nhất Facebook / Zalo | ✅ | ✅ | ✅ | ❌ |

Giá tham khảo (VNĐ/tháng):
- KiotViet: 270k – 490k
- Sapo: 170k – 999k
- Sổ Bán Hàng: 160k – 700k

KiotViet miễn phí hóa đơn điện tử và sổ sách HKD ở mọi gói. Cửa hàng Việt Nam hiện coi đây là tính năng mặc định.

---

## 3. Bối cảnh pháp lý cho hộ kinh doanh (cần xác minh)

| Văn bản | Nội dung theo nguồn đã đọc | Hiệu lực / ghi chú |
|---|---|---|
| Nghị quyết 198/2025/QH15 | Bỏ thuế khoán, HKD chuyển sang tự kê khai | Từ 01/01/2026 |
| Nghị định 70/2025/NĐ-CP | HKD có doanh thu từ 1 tỷ/năm phải dùng hóa đơn điện tử khởi tạo từ máy tính tiền | Từ giữa năm 2025; các nguồn ghi lệch ngày (01/06 hoặc 01/07) |
| Nghị định 68/2026 | Ngưỡng doanh thu không chịu thuế 500 triệu/năm | Chưa xác minh |
| Nghị định 141/2026 | Nâng ngưỡng trên lên 1 tỷ/năm | Chưa xác minh |
| Mẫu sổ HKD | Sổ S2a-HKD, S2b-HKD, S3a-HKD và tờ khai 01/CNKD | Theo KiotViet |
| Thông tư 152/2025/TT-BTC | Thay Thông tư 88/2021 về sổ sách HKD | Theo Sổ Bán Hàng |

**Hệ quả cho thiết kế:**
- Mọi ngưỡng và mẫu biểu phải nằm trong **cấu hình**, không hard-code.
- Dữ liệu bán hàng phải đủ để dựng sổ HKD: ngày giờ bán, doanh thu theo nhóm ngành, thuế suất.
- Hóa đơn điện tử nên viết theo kiểu adapter để có thể đổi nhà cung cấp (VNPT, Viettel, MISA, M-Invoice…).

---

## 4. Đánh giá hiện trạng mã nguồn nhadom-pos

### 4.1 Lỗi nghiêm trọng (sửa trước mọi tính năng mới)

| # | Vấn đề | Vị trí | Hậu quả |
|---|---|---|---|
| C1 | **Cột tiền kiểu `int` (signed 32-bit) và lưu ×100**, nên giá trị tối đa khoảng **21.474.836 VNĐ**. | Mọi migration có cột tiền: `sales`, `sale_details`, `products`, `purchases`… | `config/database.php` đặt `DB_STRICT=false`, nên MySQL **âm thầm cắt** giá trị đơn trên ~21,4 triệu, không báo lỗi. Số liệu sai mà không ai biết. |
| C2 | **`storeSale` tin giá do client gửi lên.** `product_price` từ trình duyệt được lưu thẳng, không đối chiếu với DB. | `Modules/Sale/Http/Controllers/SaleController.php:236` | Có thể sửa giá qua DevTools hoặc localStorage. |
| C3 | **Không trừ tồn kho khi bán tại POS.** | Như trên | Tồn kho sai, cảnh báo tồn vô dụng. |
| C4 | **`/store-sale` không kiểm quyền và không validate:** không có `Gate`, không có FormRequest. | `SaleController@storeSale`, `Modules/Sale/Routes/web.php:57` | Mọi user đăng nhập đều tạo được đơn. Dữ liệu rác lọt vào DB. |
| C5 | **Chi tiết đơn ghi sai:** `sub_total` bằng đơn giá (không nhân số lượng), `product_code` bằng tên sản phẩm, `unit_price` = 0, ghi chú dòng bị bỏ. | `SaleController.php:262-276` | Báo cáo, in hóa đơn và trả hàng đều tính sai. |
| C6 | **Phiếu thu luôn ghi `payment_method = 'Cash'`**, kể cả khi khách chọn chuyển khoản. | `SaleController.php:285` | Báo cáo theo phương thức thanh toán và đối soát quỹ đều sai. |
| C7 | **Schema lệch:** code dùng `product_is_discount`, `product_discount_percentage`, `product_discount_amount` nhưng **không có migration**. | `ProductController.php:64`, `UpdateProductRequest.php:31` | Cài mới bằng `migrate --seed` sẽ lỗi, không tái lập được môi trường. |
| C8 | **`sales.date` kiểu `date`, mất giờ bán.** `config/app.php` đặt timezone `Asia/Dhaka`, locale `en`. | Migration bảng sales; `config/app.php:70,83` | Không làm được báo cáo theo ca hay khung giờ. Giờ hệ thống lệch 1 tiếng so với Việt Nam. |

### 4.2 Lỗi ở màn hình POS (`resources/components/Pos.vue`)

- **`quantityItem` tính sai số lượng.** Lỗi thứ tự toán tử trong `quantity += quantity + item.quantity > 1 ? …`. Computed này còn **ghi localStorage**, là side-effect không được phép trong computed.
- **`formattedPaid.set` parse sai số tiền.** `replace('.', '')` chỉ xóa dấu chấm đầu tiên, nên gõ "1.000.000" sẽ ra 1.000.
- **`requestDevice` nằm sai chỗ.** Đây là hàm async đặt trong `computed`, không có tác dụng.
- **Key `'item.note'` gõ sai**, nên `note` không reactive.
- **`localStorage.clear()` xóa toàn bộ localStorage của domain**, không chỉ giỏ hàng. Sau đó `location.reload()` làm trang tải lại chậm.
- **Phản hồi kém.** Lỗi hiện bằng `alert()`, không có trạng thái loading hay màn hình thành công. Server gọi `toast()` trong một endpoint trả JSON nên không hiển thị gì.
- **Mã khó bảo trì.** 790 dòng trong một file, inline style khắp nơi, template lặp lại theo từng breakpoint.
- **Thiếu tính năng cơ bản:** quét mã vạch, tìm kiếm, phím tắt, nhiều tab hóa đơn.

### 4.3 Hiệu năng

- `App\Http\Livewire\Pos\ProductList::render()` gọi `Product::all()` rồi `getFirstMediaUrl()` cho từng sản phẩm, gây lỗi N+1.
- Toàn bộ sản phẩm được nhúng vào HTML dưới dạng props, sẽ chậm khi có vài nghìn sản phẩm.
- Nên thay bằng endpoint JSON có cache.

### 4.4 Vệ sinh repo và cấu hình

- **File `.zip` sao lưu đang commit vào git:** `app/Http.zip`, `app/Http/Livewire.zip`, `Modules/Product.zip`, `Modules/Sale.zip`, `public/build.zip`, `resources/views.zip`.
- **`modules_statuses.json` có mục thừa** `"SaleReturn": true`, không có module tương ứng.
- **Chưa có bản tiếng Việt:** chỉ có `resources/lang/en`, giao diện trộn Anh–Việt.
- **Nhiều menu bị comment** trong `resources/views/layouts/menu.blade.php`: khách hàng, chi phí, báo cáo, cài đặt, trả hàng, kiểm kho. Code của các module này vẫn còn nhưng chưa Việt hóa và chưa kiểm thử.
- **Không có test thật.** `phpunit.xml` chạy thẳng trên DB của `.env`.
- **`DatabaseSeeder` không seed khách hàng id=1**, trong khi POS bắt buộc phải có khách này.
- **`laravel-mix` vẫn nằm trong devDependencies** dù dự án đã chuyển sang Vite.

### 4.5 UI/UX

- **Không nhất quán.** Trang quản trị dùng CoreUI 3 / Bootstrap 4. POS là Vue với inline style. Màu `#0e873f` hard-code. Không có design token.
- **Nút tiền nhanh cố định** (50k/100k/200k/500k). KiotViet và Sapo gợi ý theo tổng tiền: tổng 137.000 thì gợi ý 140k / 150k / 200k / 500k.
- **Định dạng tiền chưa thống nhất.** Server dùng `format_currency`, client tự viết `formatPrice`. Nên chuyển client sang `Intl.NumberFormat('vi-VN')`.
- **Thiếu phản hồi sau thao tác:**
  - Không có màn hình "Thanh toán thành công" kèm nút In / Chia sẻ / Đơn mới.
  - Không có trạng thái rỗng và trạng thái lỗi rõ ràng.
- **Trải nghiệm mobile còn yếu:**
  - Nút bấm nhỏ.
  - Modal thanh toán chiếm 45% chiều ngang trên desktop.
  - Chưa có PWA.
- **Trang quản trị:**
  - DataTables còn tiếng Anh, form dài, chưa có onboarding.
  - Dashboard chưa trả lời được bốn câu hỏi của chủ quán: hôm nay bán bao nhiêu, lãi bao nhiêu, ai đang nợ, hàng nào sắp hết.

---

## 5. Ý tưởng mượn từ Viet-ERP (chỉ mượn thiết kế, không copy mã)

| Ý tưởng trong Viet-ERP | Áp dụng vào nhadom |
|---|---|
| `ProductVariant`: sku, barcode, attributes dạng JSON, giá và tồn riêng | Bảng `product_variants` |
| `InventoryLog`: type, số lượng có dấu, tồn trước/sau, reference, actor | Bảng `stock_movements` (thẻ kho) |
| `Promotion`: PERCENTAGE / FIXED / BUY_X_GET_Y, minOrder, maxDiscount, usageLimit, lịch chạy | Module khuyến mãi |
| `numberToWordsVN` | Helper `so_tien_bang_chu()` dùng trên hóa đơn |
| Interface nhà cung cấp HĐĐT: issue / cancel / replace / lookup / getStatus | Interface `EInvoiceProvider` bằng PHP |
| Hệ thống tài khoản TT200 (111, 112, 131, 156, 511, 632…) | Seed loại phiếu thu/chi (tùy chọn) |

**Không dùng lại:**
- VietQR: thiếu CRC16 và cấu trúc EMVCo, mã BIN sai.
- Các provider HĐĐT: chỉ là stub.
- Giảm trừ gia cảnh thuế TNCN: mức đã cũ.
