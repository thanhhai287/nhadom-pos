<?php

namespace Modules\Sale\Support;

class SensitiveDataMasker
{
    public const REDACTED = '***REDACTED***';

    private const SENSITIVE_PATTERNS = [
        'token',
        'secret',
        'password',
        'passwd',
        'apikey',
        'authorization',
        'privatekey',
        'signature',
        'accesskey',
        'credential',
    ];

    /**
     * Recursively mask sensitive fields in arrays / JSON payloads.
     *
     * @param mixed $payload
     * @return mixed
     */
    public static function mask(mixed $payload): mixed
    {
        if (is_object($payload)) {
            $payload = json_decode((string) json_encode($payload), true);
        }

        if (!is_array($payload)) {
            return $payload;
        }

        $masked = [];
        foreach ($payload as $key => $value) {
            if (is_string($key) && self::isSensitiveKey($key)) {
                $masked[$key] = self::REDACTED;
                continue;
            }

            if (is_array($value) || is_object($value)) {
                $masked[$key] = self::mask($value);
                continue;
            }

            if (is_string($value) && preg_match('/\ABearer\s+\S+/i', trim($value)) === 1) {
                $masked[$key] = self::REDACTED;
                continue;
            }

            $masked[$key] = $value;
        }

        return $masked;
    }

    public static function isSensitiveKey(string $key): bool
    {
        $normalized = strtolower((string) preg_replace('/[^a-zA-Z0-9]/', '', $key));
        if ($normalized === '') {
            return false;
        }

        foreach (self::SENSITIVE_PATTERNS as $needle) {
            if (str_contains($normalized, $needle)) {
                return true;
            }
        }

        return false;
    }
}
