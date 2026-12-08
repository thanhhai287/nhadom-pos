<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Trusted proxies
    |--------------------------------------------------------------------------
    |
    | Danh sách IP/CIDR của reverse proxy được phép gửi header X-Forwarded-*
    | (IP thật của khách, HTTPS...). Đọc bởi App\Http\Middleware\TrustProxies.
    |
    | - Để trống (mặc định): không tin proxy nào. Phù hợp khi nginx trong docker
    |   chuyển thẳng tới PHP-FPM (REMOTE_ADDR đã là IP thật của khách).
    | - Đặt danh sách, vd. "10.0.0.0/8,172.16.0.0/12" khi có proxy/CDN phía trước
    |   (Caddy, Traefik, Cloudflare Tunnel...), để rate limit và URL HTTPS đúng.
    | - "*" chỉ dùng khi ứng dụng KHÔNG thể bị truy cập trực tiếp mà luôn đi qua proxy.
    |
    */
    'proxies' => env('TRUSTED_PROXIES') ?: null,
];
