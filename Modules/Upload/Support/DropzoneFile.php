<?php

namespace Modules\Upload\Support;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Tên và đường dẫn file tạm do Dropzone tải lên (storage/app/temp/dropzone).
 *
 * Tên file luôn do server sinh ra (chuỗi ngẫu nhiên + phần mở rộng ảnh), nên
 * mọi tên nhận lại từ client phải khớp đúng mẫu này trước khi được dùng để
 * đọc, xóa hay gắn vào media library. Điều này chặn path traversal
 * (`../../.env`) và việc gắn file không phải ảnh.
 */
final class DropzoneFile
{
    public const DIRECTORY = 'temp/dropzone';

    public const ALLOWED_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp'];

    private const NAME_PATTERN = '/\A[A-Za-z0-9]{40}\.(jpg|jpeg|png|webp)\z/';

    public static function generateName(string $extension): string
    {
        return Str::random(40) . '.' . strtolower($extension);
    }

    public static function isSafeName(mixed $name): bool
    {
        return is_string($name) && preg_match(self::NAME_PATTERN, $name) === 1;
    }

    /**
     * Trả về đường dẫn tuyệt đối của file tạm nếu tên hợp lệ và file tồn tại.
     */
    public static function existingPath(mixed $name): ?string
    {
        if (!self::isSafeName($name)) {
            return null;
        }

        $relative = self::DIRECTORY . '/' . $name;

        return Storage::exists($relative) ? Storage::path($relative) : null;
    }

    public static function delete(mixed $name): bool
    {
        if (!self::isSafeName($name)) {
            return false;
        }

        return Storage::delete(self::DIRECTORY . '/' . $name);
    }
}
