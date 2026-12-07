<?php

namespace Modules\People\Services;

use Illuminate\Validation\ValidationException;

class PhoneNormalizer
{
    public const MOBILE_REGEX = '/^0(3|5|7|8|9)\d{8}$/';
    public const LANDLINE_REGEX = '/^02\d{8,9}$/';

    /**
     * Normalize raw Vietnamese phone input:
     * - Trim & strip spaces, dots, hyphens, parentheses
     * - Convert leading +84 or 84 (when followed by valid 9-10 digits) to 0
     */
    public static function normalize(?string $raw): string
    {
        if ($raw === null) {
            return '';
        }

        $cleaned = preg_replace('/[\s.\-()]+/u', '', trim($raw)) ?? '';
        if ($cleaned === '') {
            return '';
        }

        if (preg_match('/^\+840((?:[35789]\d{8})|(?:2\d{8,9}))$/', $cleaned, $matches)) {
            return '0' . $matches[1];
        }

        if (preg_match('/^\+?84((?:[35789]\d{8})|(?:2\d{8,9}))$/', $cleaned, $matches)) {
            return '0' . $matches[1];
        }

        return $cleaned;
    }

    /**
     * Check whether a normalized phone matches Vietnamese mobile or 02 landline format.
     */
    public static function isValid(string $normalized): bool
    {
        return (bool) (
            preg_match(self::MOBILE_REGEX, $normalized)
            || preg_match(self::LANDLINE_REGEX, $normalized)
        );
    }

    /**
     * Return normalized phone if valid, or null if blank/invalid (safe for backfills).
     */
    public static function tryNormalize(?string $raw): ?string
    {
        $normalized = self::normalize($raw);

        return self::isValid($normalized) ? $normalized : null;
    }

    /**
     * Normalize and validate phone number or throw a 422 ValidationException in Vietnamese.
     */
    public static function normalizeOrFail(?string $raw, string $field = 'customer_phone'): string
    {
        $normalized = self::normalize($raw);

        if ($normalized === '') {
            throw ValidationException::withMessages([
                $field => ['Vui lòng nhập số điện thoại.'],
            ]);
        }

        if (!self::isValid($normalized)) {
            throw ValidationException::withMessages([
                $field => ['Số điện thoại không hợp lệ (hỗ trợ di động 10 số đầu 03/05/07/08/09 hoặc máy bàn đầu 02).'],
            ]);
        }

        return $normalized;
    }
}
