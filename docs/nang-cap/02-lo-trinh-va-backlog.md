# 02 — Lộ trình nâng cấp & backlog

Tài liệu này dựa trên [01-khao-sat-va-danh-gia.md](01-khao-sat-va-danh-gia.md). Mỗi hạng mục có mã task (T01, T02…). Mã này trùng với kịch bản giao cho Gemini trong [03-kich-ban-gemini.md](03-kich-ban-gemini.md).

## Nguyên tắc chung

1. **Sửa nền trước, thêm tính năng sau.** Giai đoạn 0 là bắt buộc. Nếu xây trên nền tiền bị tràn số và tồn kho không trừ, mọi báo cáo về sau đều sai.
2. **Giữ stack hiện tại:** Laravel 10, nwidart modules, Blade/CoreUI, Vue 3 cho POS. **Không** viết lại sang framework khác. POS sẽ được tách thành nhiều component Vue. Trang quản trị được Việt hóa và làm gọn dần.
3. **Tiền: giữ quy ước ×100, đổi cột sang `BIGINT`.** Accessor giữ nguyên nên ít phải sửa code, và hết tràn số.
4. **Mọi thay đổi tồn kho đi qua một service duy nhất** (`StockService`) và được ghi vào thẻ kho `stock_movements`.
5. **Mọi dòng tiền đi qua sổ quỹ** (`CashbookService`), áp dụng từ khi có module sổ quỹ.
6. **Server là nguồn sự thật về giá.** Client chỉ gửi `product_id`, số lượng và mã giảm giá. Server tự tính lại tiền.
7. **Mỗi task phải có feature test**, chạy trên DB test riêng `nhadom_test`.
8. **Ngưỡng thuế và mẫu biểu nằm trong cấu hình.** Tích hợp bên ngoài (ngân hàng, hóa đơn điện tử, vận chuyển) viết theo kiểu **adapter**.

## Tổng quan các giai đoạn

| GĐ | Tên | Mục tiêu | Task | Ước lượng* |
|---|---|---|---|---|
| 0 | Nền móng & sửa lỗi nghiêm trọng | Dữ liệu đúng, an toàn, có test | T01–T07 | 1–2 tuần |
| 1 | POS chuẩn Việt Nam | Bán nhanh, VietQR, in K80, ca bán hàng, trả hàng | T08–T15b | 2–3 tuần |
| 2 | Hàng hóa & kho | Thẻ kho, đơn vị quy đổi, biến thể, kiểm kho, Excel | T16–T21 | 2–3 tuần |
| 3 | Khách hàng, công nợ, sổ quỹ | Sổ quỹ, công nợ, tích điểm, khuyến mãi | T22–T26 | 2–3 tuần |
| 4 | Báo cáo & dashboard | Chủ quán nắm tình hình trong 10 giây | T27–T29 | 1–2 tuần |
| 5 | Thuế & hóa đơn điện tử cho hộ kinh doanh (HKD) | Tuân thủ quy định 2026 | T30–T32 | 2 tuần + thời gian làm việc với nhà cung cấp HĐĐT |
| 6 | UI/UX tổng thể & PWA | Giao diện đồng bộ, dùng tốt trên điện thoại | T33–T36 | 1–2 tuần (chạy song song được từ GĐ 2) |
| 7 | Đa kênh (tùy chọn) | Danh mục online, vận chuyển | T37–T38 | Tùy phạm vi |

\*Ước lượng cho một agent làm tuần tự, đã tính thời gian bạn review. Nên giao **mỗi lần một task**, review và merge xong rồi mới giao task tiếp theo.

---

## Giai đoạn 0 — Nền móng & sửa lỗi nghiêm trọng

| Task | Nội dung | Ưu tiên | Phụ thuộc |
|---|---|---|---|
| **T01** | **Hạ tầng test:** DB `nhadom_test`, `.env.testing`, factory cho Product/Category/Customer, smoke test. Seed khách lẻ id=1 tên "Khách lẻ". | P0 | – |
| **T02** | **Cấu hình VN và dọn repo:** timezone `Asia/Ho_Chi_Minh`, locale `vi`, thư mục `resources/lang/vi`. Xóa các file `.zip` khỏi git, sửa `modules_statuses.json`, gỡ `laravel-mix`. | P0 | T01 |
| **T03** | **Migration tiền và schema:** mọi cột tiền sang **BIGINT**. Thêm migration cho 3 cột giảm giá của products, dùng `hasColumn` để không lỗi trên DB đang chạy. `sales.date` đổi sang `datetime`. Test với đơn 50.000.000đ. | P0 | T01 |
| **T04** | **Viết lại `storeSale`** thành `PosCheckoutController` + `PosCheckoutRequest` + `SaleService`. Yêu cầu chi tiết bên dưới bảng. | P0 | T03 |
| **T05** | **Sửa lỗi `Pos.vue`:** `quantityItem`, parse tiền, side-effect trong computed, `localStorage.clear`, key `item.note`, `requestDevice`. Không reload trang sau thanh toán; hiện màn hình "Thanh toán thành công". Định dạng tiền bằng `Intl.NumberFormat('vi-VN')`. | P0 | T04 |
| **T06** | **API sản phẩm cho POS:** `GET /api/pos/products` (JSON, eager load media, cache, trả sẵn giá đã giảm). Bỏ lớp Livewire trung gian. | P1 | T04 |
| **T07** | **Nhật ký thao tác** bằng `spatie/laravel-activitylog` cho Sale, Product, Payment. Có trang xem nhật ký dành cho quản lý. | P1 | T01 |

Yêu cầu của T04:
- Kiểm Gate `create_pos_sales` và validate đầu vào.
- Server tự tính giá, kể cả giảm giá theo sản phẩm.
- `sub_total` = giá × số lượng.
- Lưu ghi chú dòng và đúng phương thức thanh toán.
- Trừ tồn kho trong transaction có `lockForUpdate`.
- Trả về JSON `{sale_id, reference, print_url}`.

**Tiêu chí hoàn thành GĐ 0:**
- `migrate:fresh --seed` chạy sạch.
- Đơn 30 triệu được lưu đúng.
- Tồn kho giảm đúng sau khi bán.
- Sửa giá ở client không ảnh hưởng tới đơn.
- Test xanh.

## Giai đoạn 1 — POS chuẩn Việt Nam

| Task | Nội dung | Tham khảo |
|---|---|---|
| **T08** | **Tách `Pos.vue`** thành `ProductGrid`, `ProductSearch`, `CartPanel`, `CartLine`, `CheckoutModal`, `PaymentSuccess`. State nằm trong composable `useCart()`. Bỏ inline style, chuyển sang SCSS + CSS variables. | KiotViet / Sapo |
| **T09** | **Tìm kiếm, quét mã vạch, phím tắt:**<br>• Ô tìm theo tên/mã/barcode, luôn sẵn focus.<br>• Máy quét USB: mỗi lần quét cộng thêm 1.<br>• Điện thoại quét bằng camera.<br>• Phím tắt: F2 tìm, F4 chọn khách, F9 thanh toán, Esc đóng. | KiotViet F4/F6 |
| **T10** | **Nhiều hóa đơn song song** dạng tab: "Hóa đơn 1, 2, +". Lưu localStorage. Đóng tab đang có hàng thì hỏi xác nhận. | KiotViet |
| **T11** | **Khách hàng trên POS:**<br>• Mặc định "Khách lẻ". Tìm theo SĐT/tên, tạo nhanh chỉ cần tên + SĐT.<br>• Bảng customers: SĐT unique và chuẩn hóa; email/city/country chuyển nullable.<br>• Địa chỉ theo đơn vị hành chính 2 cấp (tỉnh/xã) áp dụng từ 01/07/2025. | KiotViet, Sapo |
| **T12** | **Chiết khấu & thanh toán nâng cao:**<br>• Chiết khấu dòng và cả đơn (VNĐ hoặc %), cần quyền riêng.<br>• Kết hợp nhiều phương thức trong 1 đơn.<br>• Nút tiền gợi ý theo tổng tiền.<br>• Khách đã chọn có thể ghi nợ phần còn thiếu. | Cả 3 |
| **T13** | **VietQR động:**<br>• Cài đặt tài khoản nhận tiền.<br>• Sinh QR kèm số tiền và nội dung = mã đơn, qua `img.vietqr.io` (không cần API key).<br>• Hiện QR trong modal thanh toán và in lên hóa đơn.<br>• Tự xác nhận khi tiền về: adapter `BankWebhookProvider`, webhook có chữ ký, idempotent. | KiotViet "QR ting ting", Sổ Bán Hàng VietQR Pro |
| **T14** | **In hóa đơn K57/K80/A4 bằng trình duyệt** (`@media print`):<br>• Có logo, thông tin cửa hàng, QR, **số tiền bằng chữ**.<br>• Tùy chọn tự in sau thanh toán.<br>• Trang cài đặt mẫu in.<br>• Giữ nút "Sao chép ảnh hóa đơn" để gửi Zalo. | Cả 3 |
| **T15** | **Ca bán hàng:**<br>• Mở ca nhập tiền đầu ca. Tùy chọn bắt buộc mở ca mới được bán.<br>• Kết ca: nhập tiền đếm thực tế, hệ thống tính chênh lệch.<br>• Phiếu bàn giao ca chia theo phương thức thanh toán; in được; khóa sau khi đóng. | KiotViet, Sapo |
| **T15b** | **Trả hàng từ POS:** bật lại SalesReturn, trả theo hóa đơn gốc, cộng lại tồn kho, ghi nhận hoàn tiền. | Cả 3 |

## Giai đoạn 2 — Hàng hóa & kho

| Task | Nội dung |
|---|---|
| **T16** | **Thẻ kho:**<br>• Bảng `stock_movements`: product_id, type, qty có dấu, qty_before, qty_after, unit_cost, reference, user_id.<br>• `StockService` là nơi duy nhất thay đổi tồn kho.<br>• Chuyển Sale, Purchase, Adjustment và các luồng trả hàng sang dùng service.<br>• Thêm trang "Thẻ kho" xem theo sản phẩm. |
| **T17** | **Đơn vị quy đổi:**<br>• Bảng `product_units`: tên đơn vị, hệ số, giá, barcode.<br>• Tồn kho lưu theo đơn vị cơ bản.<br>• POS và màn nhập hàng cho chọn đơn vị. |
| **T18** | **Biến thể:**<br>• Bảng `product_variants`: sku, barcode, attributes JSON, giá, giá vốn, tồn.<br>• Tạo hàng loạt từ thuộc tính (Màu × Size).<br>• POS cho chọn biến thể. |
| **T19** | **Kiểm kho và xuất hủy:**<br>• Phiếu kiểm đi từ nháp đến hoàn thành.<br>• Quét mã để đếm, hệ thống tính chênh lệch.<br>• Bấm "cân bằng kho" để ghi vào thẻ kho.<br>• Thêm luồng xuất hủy. |
| **T20** | **Excel và tem mã vạch:**<br>• Nhập/xuất Excel cho sản phẩm và khách hàng, có file mẫu tiếng Việt.<br>• Bật lại chức năng in tem mã vạch, mẫu tem 2 và 3 cột. |
| **T21** | **Giá và cảnh báo tồn:**<br>• Giá sỉ / bảng giá theo nhóm khách.<br>• Giá vốn bình quân gia quyền khi nhập hàng.<br>• Cảnh báo tồn thấp. |
| (tùy chọn) | **Lô / hạn sử dụng** (FEFO). Chỉ cần nếu shop bán thực phẩm hoặc mỹ phẩm. |

## Giai đoạn 3 — Khách hàng, công nợ, sổ quỹ, khuyến mãi

| Task | Nội dung |
|---|---|
| **T22** | **Sổ quỹ:**<br>• Các quỹ: tiền mặt, từng tài khoản ngân hàng, ví điện tử.<br>• Phiếu thu/chi, có cờ "hạch toán vào kết quả kinh doanh".<br>• Chuyển tiền giữa các quỹ.<br>• Bán hàng, nhập hàng, trả hàng và thu nợ **tự sinh phiếu**.<br>• Gộp module Expense vào sổ quỹ. |
| **T23** | **Công nợ khách hàng và nhà cung cấp:**<br>• Thu nợ phân bổ vào hóa đơn cũ nhất trước.<br>• Hạn mức nợ, chọn cảnh báo hoặc chặn bán.<br>• Lịch nhắc nợ.<br>• Nút "Gửi nhắc nợ": copy tin nhắn kèm link công nợ công khai (signed URL) có VietQR để khách tự trả. |
| **T24** | **Nhóm khách hàng và tích điểm:**<br>• Quy đổi X đồng = 1 điểm và 1 điểm = Y đồng.<br>• Cấu hình không tích điểm cho đơn có giảm giá.<br>• Trả hàng thì trừ lại điểm.<br>• Hạng thành viên. |
| **T25** | **Khuyến mãi:**<br>• Loại: theo hóa đơn (chia bậc), theo sản phẩm/danh mục, mua X tặng Y.<br>• Điều kiện: khung giờ/thứ/ngày, nhóm khách, giới hạn lượt.<br>• Cấu hình có cho cộng dồn hay không.<br>• POS hiện biểu tượng 🎁 gợi ý khuyến mãi phù hợp. |
| **T26** | **Voucher / mã giảm giá** dùng tại POS. |

## Giai đoạn 4 — Báo cáo & dashboard

| Task | Nội dung |
|---|---|
| **T27** | **Dashboard mới:**<br>• Thẻ "Hôm nay" so với hôm qua.<br>• Biểu đồ 7 ngày và 30 ngày.<br>• Top sản phẩm, top khách.<br>• Khối cảnh báo: hàng sắp hết, nợ quá hạn, ca chưa đóng. |
| **T28** | **Báo cáo** (đều xuất được Excel):<br>• Cuối ngày (in được khổ K80).<br>• Bán hàng.<br>• Lãi lỗ.<br>• Xuất nhập tồn. |
| **T29** | **Phân quyền:**<br>• Seed sẵn vai trò Quản lý / Thu ngân / Thủ kho.<br>• Việt hóa tên các quyền.<br>• Bật lại menu của các module đã được kiểm thử. |

## Giai đoạn 5 — Thuế & hóa đơn điện tử cho HKD

> Trước khi làm, **xác minh với kế toán** các mẫu sổ và ngưỡng doanh thu hiện hành. Xem mục 3 của file 01.

| Task | Nội dung |
|---|---|
| **T30** | **Thông tin thuế:**<br>• MST, loại hình kinh doanh, nhóm ngành, tỷ lệ % thuế GTGT và TNCN (đều là cấu hình).<br>• Theo dõi doanh thu lũy kế năm, cảnh báo khi gần ngưỡng. |
| **T31** | **Sổ sách HKD:**<br>• Dựng sổ doanh thu từ dữ liệu bán hàng.<br>• Xuất Excel/PDF.<br>• Mẫu biểu tách riêng để dễ cập nhật khi luật thay đổi. |
| **T32** | **Hóa đơn điện tử:**<br>• Interface `EInvoiceProvider` và bảng `e_invoices`.<br>• Adapter cho 1 nhà cung cấp thật, chạy qua queue có retry.<br>• In mã tra cứu lên hóa đơn K80.<br>• **Bắt buộc có tài khoản sandbox của nhà cung cấp.** |

## Giai đoạn 6 — UI/UX tổng thể & PWA

| Task | Nội dung |
|---|---|
| **T33** | **Design tokens:**<br>• Biến CSS cho màu, khoảng cách, bo góc, cỡ chữ.<br>• Nút chạm tối thiểu 44px.<br>• Phông chữ hiển thị tốt tiếng Việt.<br>• Tương phản đạt WCAG AA. |
| **T34** | **Việt hóa toàn bộ trang quản trị:**<br>• DataTables tiếng Việt.<br>• Định dạng ngày `d/m/Y H:i`, tiền `1.234.000 ₫`.<br>• Menu theo nghiệp vụ: Bán hàng · Hàng hóa · Kho · Khách hàng · Sổ quỹ · Báo cáo · Cài đặt. |
| **T35** | **PWA cho POS:**<br>• Manifest và service worker.<br>• Hàng đợi đơn offline trong IndexedDB.<br>• Idempotency key để không tạo trùng đơn khi đồng bộ lại. |
| **T36** | **Onboarding và màn hình phụ:**<br>• Checklist 3 bước cho người dùng mới.<br>• Trạng thái rỗng có hướng dẫn.<br>• Màn hình phụ cho khách xem giỏ hàng + QR, đồng bộ qua `BroadcastChannel`. |

## Giai đoạn 7 — Đa kênh (tùy chọn, làm sau cùng)

| Task | Nội dung |
|---|---|
| **T37** | **Danh mục / cửa hàng online:**<br>• Trang công khai cho khách đặt hàng, thanh toán COD hoặc VietQR.<br>• Đơn về trạng thái "chờ xác nhận". |
| **T38** | **Vận chuyển:**<br>• Adapter `ShippingProvider` cho 1 hãng (GHN hoặc GHTK).<br>• Báo phí, tạo vận đơn, nhận webhook trạng thái.<br>• Đối soát COD. |

Kết nối Shopee / TikTok Shop / Lazada và chat hợp nhất **không khuyến nghị tự làm**: chi phí duy trì cao và phải được sàn duyệt ứng dụng.

---

## Quyết định cần bạn chốt trước khi giao task

| # | Câu hỏi | Ảnh hưởng | Gợi ý |
|---|---|---|---|
| D1 | Dịch vụ tự xác nhận chuyển khoản: SePay, Casso hay PayOS? Hay tạm chưa cần? | T13 | Làm trước phần QR có sẵn số tiền qua img.vietqr.io (miễn phí, thu ngân tự bấm xác nhận). Thêm webhook sau. |
| D2 | Nhà cung cấp hóa đơn điện tử? | T32 | Chọn bên có API sandbox và gói giá nhỏ. |
| D3 | Shop có cần biến thể, lô/hạn sử dụng, serial không? | T17, T18 | Chỉ làm phần thật sự cần. |
| D4 | Có nhiều chi nhánh hoặc nhiều kho không? | T16 | Nếu sắp mở chi nhánh, thêm cột `warehouse_id` ngay từ T16. |
| D5 | Màu thương hiệu, logo, phông chữ? | T33 | – |
