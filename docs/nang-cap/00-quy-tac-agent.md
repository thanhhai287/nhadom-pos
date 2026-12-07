# 00 — Quy tắc chung cho agent (bản giống KHỐI A trong 03-kich-ban-gemini.md)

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
