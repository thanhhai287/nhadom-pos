# Hạ tầng kiểm thử (PHPUnit & `nhadom_test`)

Tài liệu hướng dẫn thiết lập và chạy kiểm thử tự động an toàn cho **Nha Dom POS**, đảm bảo tách biệt hoàn toàn với cơ sở dữ liệu phát triển (`nhadom`).

## 1. Tạo cơ sở dữ liệu `nhadom_test`

Chạy lệnh sau để khởi tạo database `nhadom_test` trong container `db` và cấp quyền cho user ứng dụng (sử dụng biến môi trường nội bộ của container, không lộ mật khẩu ra terminal):

```bash
podman compose exec -T db sh -c 'mysql -u root -p"$MYSQL_ROOT_PASSWORD" -e "CREATE DATABASE IF NOT EXISTS \`nhadom_test\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; GRANT ALL PRIVILEGES ON \`nhadom_test\`.* TO '\''$MYSQL_USER'\''@'\''%'\''; FLUSH PRIVILEGES;"'
```

## 2. Cấu hình `.env.testing`

1. Sao chép từ mẫu `.env.testing.example` (hoặc từ `.env`) sang `.env.testing`:
   ```bash
   cp .env.testing.example .env.testing
   podman compose exec -T app php artisan key:generate --env=testing
   ```
   *(Lưu ý: chỉnh `DB_USERNAME` và `DB_PASSWORD` trong `.env.testing` khớp với container `db` nếu bạn đã đổi mật khẩu mặc định trong `.env`.)*

2. Các giá trị bắt buộc trong `.env.testing`:
   - `DB_CONNECTION=mysql`
   - `DB_DATABASE=nhadom_test`
   - `CACHE_DRIVER=array`
   - `SESSION_DRIVER=array`
   - `QUEUE_CONNECTION=sync`
   - `MAIL_MAILER=array`

3. Lớp bảo vệ thứ hai đã được đặt cứng trong `phpunit.xml`:
   ```xml
   <server name="DB_CONNECTION" value="mysql"/>
   <server name="DB_DATABASE" value="nhadom_test"/>
   ```

## 3. Chạy kiểm thử

```bash
# Chạy toàn bộ test suite (chỉ tác động lên nhadom_test)
podman compose exec -T app php artisan test

# Chạy một file hoặc filter cụ thể
podman compose exec -T app php artisan test --filter=SmokeTest

# Kiểm tra migrate + seed sạch từ đầu trên môi trường test
podman compose exec -T app php artisan migrate:fresh --seed --env=testing
```

> **Cảnh báo an toàn:** Tuyệt đối **KHÔNG** chạy `migrate:fresh` hoặc `db:wipe` mà không có `--env=testing`, nhằm bảo vệ dữ liệu trên DB `nhadom`.
