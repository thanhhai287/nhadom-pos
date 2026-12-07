<?php

namespace Modules\People\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class VietnamAdministrativeSeeder extends Seeder
{
    /**
     * Seed 34 provinces/cities and 3,321 wards/communes/special zones
     * under Vietnam's 2-level administrative model effective 01/07/2025.
     */
    public function run(): void
    {
        $jsonPath = database_path('data/vn_units_2025.json');
        if (!is_file($jsonPath)) {
            throw new RuntimeException("Không tìm thấy dữ liệu hành chính tại {$jsonPath}");
        }

        $decoded = json_decode((string) file_get_contents($jsonPath), true);
        if (!is_array($decoded) || !isset($decoded['provinces']) || !is_array($decoded['provinces'])) {
            throw new RuntimeException('Cấu trúc file database/data/vn_units_2025.json không hợp lệ.');
        }

        $now = now()->format('Y-m-d H:i:s');
        $provinceRows = [];
        $wardRows = [];

        foreach ($decoded['provinces'] as $province) {
            $provinceCode = (string) $province['code'];
            $provinceRows[] = [
                'code' => $provinceCode,
                'name' => (string) $province['name'],
                'type' => isset($province['type']) ? (string) $province['type'] : null,
                'codename' => isset($province['codename']) ? (string) $province['codename'] : null,
                'created_at' => $now,
                'updated_at' => $now,
            ];

            foreach ($province['wards'] ?? [] as $ward) {
                $wardRows[] = [
                    'code' => (string) $ward['code'],
                    'province_code' => $provinceCode,
                    'name' => (string) $ward['name'],
                    'type' => isset($ward['type']) ? (string) $ward['type'] : null,
                    'codename' => isset($ward['codename']) ? (string) $ward['codename'] : null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        if (!empty($provinceRows)) {
            DB::table('provinces')->upsert(
                $provinceRows,
                ['code'],
                ['name', 'type', 'codename', 'updated_at']
            );
        }

        foreach (array_chunk($wardRows, 800) as $chunk) {
            DB::table('wards')->upsert(
                $chunk,
                ['code'],
                ['province_code', 'name', 'type', 'codename', 'updated_at']
            );
        }
    }
}
