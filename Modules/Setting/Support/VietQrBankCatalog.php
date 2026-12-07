<?php

namespace Modules\Setting\Support;

class VietQrBankCatalog
{
    private static ?array $cachedPayload = null;

    /**
     * Load full payload (metadata + banks) from database/data/vietqr_banks.json.
     */
    public static function payload(): array
    {
        if (self::$cachedPayload !== null) {
            return self::$cachedPayload;
        }

        $path = database_path('data/vietqr_banks.json');
        if (!is_file($path)) {
            return [
                'source' => 'https://api.vietqr.io/v2/banks',
                'fetched_at' => null,
                'banks' => [],
            ];
        }

        $decoded = json_decode((string) file_get_contents($path), true);
        self::$cachedPayload = is_array($decoded) ? $decoded : ['banks' => []];

        return self::$cachedPayload;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function all(): array
    {
        $payload = self::payload();
        return isset($payload['banks']) && is_array($payload['banks']) ? $payload['banks'] : [];
    }

    /**
     * @return array<int, string>
     */
    public static function bins(): array
    {
        return array_values(array_filter(array_map(
            static fn (array $bank) => isset($bank['bin']) ? (string) $bank['bin'] : null,
            self::all()
        )));
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function findByBin(?string $bin): ?array
    {
        if ($bin === null || trim($bin) === '') {
            return null;
        }

        $needle = trim($bin);
        foreach (self::all() as $bank) {
            if (isset($bank['bin']) && (string) $bank['bin'] === $needle) {
                return $bank;
            }
        }

        return null;
    }
}
