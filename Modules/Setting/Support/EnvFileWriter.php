<?php

namespace Modules\Setting\Support;

use InvalidArgumentException;

/**
 * Ghi an toàn các cặp KEY=value vào file .env.
 *
 * - Không bao giờ ghi ký tự điều khiển (xuống dòng, CR, NUL...) nên không thể chèn thêm biến mới.
 * - Giá trị chỉ gồm ký tự an toàn được ghi trần (vd. MAIL_PORT=587).
 * - Giá trị khác được bọc nháy đơn (phpdotenv đọc nguyên văn, không nội suy ${...}); nếu giá trị có
 *   nháy đơn thì bọc nháy kép và escape \ và ", đồng thời từ chối chuỗi ${ để tránh nội suy biến.
 * - Thay đúng dòng `KEY=...` (mọi lần xuất hiện), nếu chưa có thì thêm vào cuối file.
 */
final class EnvFileWriter
{
    private const KEY_PATTERN = '/\A[A-Z][A-Z0-9_]*\z/';

    private const SAFE_UNQUOTED_PATTERN = '/\A[A-Za-z0-9._@\/:+-]+\z/';

    public static function isWritableValue(string $value): bool
    {
        if (preg_match('/[\x00-\x1F\x7F]/', $value) === 1) {
            return false;
        }

        return !(str_contains($value, "'") && str_contains($value, '${'));
    }

    public static function formatValue(string $value): string
    {
        if (!self::isWritableValue($value)) {
            throw new InvalidArgumentException('Giá trị cấu hình chứa ký tự không được phép.');
        }

        if ($value === '') {
            return '';
        }

        if (preg_match(self::SAFE_UNQUOTED_PATTERN, $value) === 1) {
            return $value;
        }

        if (!str_contains($value, "'")) {
            return "'" . $value . "'";
        }

        return '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], $value) . '"';
    }

    /**
     * @param array<string, string> $values
     */
    public static function put(string $path, array $values): void
    {
        $contents = is_file($path) ? (string) file_get_contents($path) : '';

        foreach ($values as $key => $value) {
            if (preg_match(self::KEY_PATTERN, (string) $key) !== 1) {
                throw new InvalidArgumentException('Tên biến môi trường không hợp lệ.');
            }

            $line = $key . '=' . self::formatValue((string) $value);
            $pattern = '/^' . preg_quote((string) $key, '/') . '=.*$/m';

            if (preg_match($pattern, $contents) === 1) {
                $contents = (string) preg_replace_callback($pattern, static fn (): string => $line, $contents);
            } else {
                if ($contents !== '' && !str_ends_with($contents, "\n")) {
                    $contents .= "\n";
                }
                $contents .= $line . "\n";
            }
        }

        if (file_put_contents($path, $contents, LOCK_EX) === false) {
            throw new \RuntimeException('Không thể ghi file cấu hình môi trường.');
        }
    }
}
