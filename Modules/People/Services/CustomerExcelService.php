<?php

namespace Modules\People\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;
use Modules\People\Entities\Customer;
use Modules\People\Entities\Province;
use Modules\People\Entities\Ward;

class CustomerExcelService
{
    public const PREVIEW_CACHE_TTL_MINUTES = 30;

    /**
     * Preview and validate customer Excel file using PhoneNormalizer (T11) without touching DB.
     *
     * @return array{
     *     token: string,
     *     total_rows: int,
     *     valid_rows: array<int, array<string, mixed>>,
     *     duplicate_count: int,
     *     errors: array<int, array{row: int, messages: array<int, string>, summary: string}>
     * }
     */
    public function preview(UploadedFile $file, ?int $userId = null): array
    {
        $sheets = Excel::toArray(null, $file);
        $sheet = $sheets[0] ?? [];

        if (count($sheet) < 2) {
            throw ValidationException::withMessages([
                'file' => ['File Excel trống hoặc chưa có dòng dữ liệu khách hàng nào dưới dòng tiêu đề.'],
            ]);
        }

        $headerMap = $this->resolveHeaderMap((array) $sheet[0]);
        if (!isset($headerMap['customer_name']) || !isset($headerMap['customer_phone'])) {
            throw ValidationException::withMessages([
                'file' => ['File Excel không đúng mẫu tiếng Việt (thiếu cột "Tên khách hàng" hoặc "Số điện thoại"). Vui lòng tải file mẫu để nhập.'],
            ]);
        }

        $existingByPhone = Customer::query()
            ->whereNotNull('phone_normalized')
            ->get(['id', 'customer_name', 'phone_normalized'])
            ->keyBy('phone_normalized');

        $provincesByCode = Province::query()->get(['code', 'name'])->keyBy('code');
        $wardsByCode = Ward::query()->get(['code', 'province_code', 'name'])->keyBy('code');

        $validRows = [];
        $errors = [];
        $seenPhonesInFile = [];
        $duplicateCount = 0;
        $totalDataRows = 0;

        foreach (array_slice($sheet, 1) as $zeroIdx => $rawRow) {
            $rowArray = (array) $rawRow;
            if ($this->isRowBlank($rowArray)) {
                continue;
            }

            $totalDataRows++;
            $excelRowNumber = $zeroIdx + 2;
            $rowMessages = [];

            $name = $this->cellString($rowArray, $headerMap['customer_name'] ?? null);
            $rawPhone = $this->cellString($rowArray, $headerMap['customer_phone'] ?? null);
            $email = $this->cellString($rowArray, $headerMap['customer_email'] ?? null);
            $gender = $this->cellString($rowArray, $headerMap['gender'] ?? null);
            $birthday = $this->cellString($rowArray, $headerMap['birthday'] ?? null);
            $provinceCode = $this->cellString($rowArray, $headerMap['province_code'] ?? null);
            $wardCode = $this->cellString($rowArray, $headerMap['ward_code'] ?? null);
            $address = $this->cellString($rowArray, $headerMap['address'] ?? null);
            $note = $this->cellString($rowArray, $headerMap['note'] ?? null);

            if ($name === null) {
                $rowMessages[] = 'Tên khách hàng không được để trống.';
            } elseif (mb_strlen($name) > 255) {
                $rowMessages[] = 'Tên khách hàng không được vượt quá 255 ký tự.';
            }

            $normalizedPhone = '';
            if ($rawPhone === null) {
                $rowMessages[] = 'Vui lòng nhập số điện thoại.';
            } else {
                $candidateRaw = $rawPhone;
                // Handle numeric Excel cell where leading zero of 10-digit VN mobile was stripped (e.g. 909123456)
                if (preg_match('/^[35789]\d{8}$/', $candidateRaw)) {
                    $candidateRaw = '0' . $candidateRaw;
                }

                $normalizedPhone = PhoneNormalizer::normalize($candidateRaw);
                if (!PhoneNormalizer::isValid($normalizedPhone)) {
                    $rowMessages[] = sprintf(
                        'Số điện thoại "%s" không hợp lệ (hỗ trợ di động 10 số đầu 03/05/07/08/09 hoặc máy bàn đầu 02).',
                        $rawPhone
                    );
                } elseif (isset($seenPhonesInFile[$normalizedPhone])) {
                    $rowMessages[] = sprintf(
                        'Số điện thoại "%s" bị trùng với dòng %d trong cùng file Excel.',
                        $normalizedPhone,
                        $seenPhonesInFile[$normalizedPhone]
                    );
                } else {
                    $seenPhonesInFile[$normalizedPhone] = $excelRowNumber;
                }
            }

            if ($email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                $rowMessages[] = sprintf('Email "%s" không đúng định dạng.', $email);
            }

            $resolvedProvince = null;
            $resolvedWard = null;

            if ($provinceCode !== null) {
                $paddedProv = strlen($provinceCode) === 1 ? '0' . $provinceCode : $provinceCode;
                $resolvedProvince = $provincesByCode->get($provinceCode) ?? $provincesByCode->get($paddedProv);
                if ($resolvedProvince === null && $provincesByCode->isNotEmpty()) {
                    $rowMessages[] = sprintf('Mã Tỉnh/Thành "%s" không tồn tại.', $provinceCode);
                }
            }

            if ($wardCode !== null) {
                $paddedWard = str_pad($wardCode, 5, '0', STR_PAD_LEFT);
                $resolvedWard = $wardsByCode->get($wardCode) ?? $wardsByCode->get($paddedWard);
                if ($resolvedWard === null && $wardsByCode->isNotEmpty()) {
                    $rowMessages[] = sprintf('Mã Xã/Phường "%s" không tồn tại.', $wardCode);
                } elseif ($resolvedWard !== null && $resolvedProvince !== null && $resolvedWard->province_code !== $resolvedProvince->code) {
                    $rowMessages[] = 'Mã Xã/Phường không thuộc Tỉnh/Thành tương ứng.';
                } elseif ($resolvedWard !== null && $resolvedProvince === null) {
                    $resolvedProvince = $provincesByCode->get($resolvedWard->province_code);
                }
            }

            $normalizedGender = $this->normalizeGender($gender);
            $normalizedBirthday = $this->normalizeBirthday($birthday);
            if ($birthday !== null && $normalizedBirthday === null) {
                $rowMessages[] = sprintf('Ngày sinh "%s" không đúng định dạng YYYY-MM-DD hoặc DD/MM/YYYY.', $birthday);
            }

            if (!empty($rowMessages)) {
                $errors[] = [
                    'row' => $excelRowNumber,
                    'messages' => $rowMessages,
                    'summary' => sprintf('Dòng %d: %s', $excelRowNumber, implode(' ', $rowMessages)),
                ];
                continue;
            }

            $existingCustomer = $existingByPhone->get($normalizedPhone);
            $isDuplicate = $existingCustomer !== null;
            if ($isDuplicate) {
                $duplicateCount++;
            }

            $validRows[] = [
                'row' => $excelRowNumber,
                'customer_name' => $name,
                'raw_phone' => $rawPhone,
                'phone_normalized' => $normalizedPhone,
                'customer_email' => $email,
                'gender' => $normalizedGender,
                'birthday' => $normalizedBirthday,
                'province_code' => $resolvedProvince?->code,
                'province_name' => $resolvedProvince?->name,
                'ward_code' => $resolvedWard?->code,
                'ward_name' => $resolvedWard?->name,
                'address' => $address,
                'note' => $note,
                'is_duplicate' => $isDuplicate,
                'existing_customer_id' => $existingCustomer?->id,
                'existing_customer_name' => $existingCustomer?->customer_name,
            ];
        }

        if ($totalDataRows === 0) {
            throw ValidationException::withMessages([
                'file' => ['File Excel không có dòng dữ liệu khách hàng nào.'],
            ]);
        }

        $token = (string) Str::uuid();
        $result = [
            'token' => $token,
            'total_rows' => $totalDataRows,
            'valid_rows' => $validRows,
            'duplicate_count' => $duplicateCount,
            'errors' => $errors,
        ];

        Cache::put(
            $this->cacheKey($token, $userId),
            $result,
            now()->addMinutes(self::PREVIEW_CACHE_TTL_MINUTES)
        );

        return $result;
    }

    /**
     * Commit previewed or directly uploaded customer Excel rows.
     *
     * @return array{created: int, updated: int, skipped: int}
     */
    public function commit(
        ?string $previewToken,
        ?UploadedFile $file,
        string $duplicateMode = 'skip',
        ?int $userId = null
    ): array {
        if (!in_array($duplicateMode, ['skip', 'update'], true)) {
            $duplicateMode = 'skip';
        }

        $preview = null;
        if ($previewToken !== null && trim($previewToken) !== '') {
            $preview = Cache::get($this->cacheKey(trim($previewToken), $userId));
        }

        if ($preview === null && $file !== null) {
            $preview = $this->preview($file, $userId);
        }

        if (!is_array($preview)) {
            throw ValidationException::withMessages([
                'preview_token' => ['Phiên xem trước file Excel khách hàng đã hết hạn hoặc không tồn tại. Vui lòng tải lại file.'],
            ]);
        }

        if (!empty($preview['errors'])) {
            $summaries = array_map(static fn (array $e) => $e['summary'], $preview['errors']);
            throw ValidationException::withMessages([
                'file' => $summaries,
            ]);
        }

        $validRows = (array) ($preview['valid_rows'] ?? []);
        if (empty($validRows)) {
            throw ValidationException::withMessages([
                'file' => ['Không có dòng khách hàng hợp lệ nào để nhập.'],
            ]);
        }

        $stats = DB::transaction(function () use ($validRows, $duplicateMode): array {
            $created = 0;
            $updated = 0;
            $skipped = 0;

            foreach ($validRows as $row) {
                $phone = (string) $row['phone_normalized'];

                /** @var Customer|null $existing */
                $existing = Customer::query()
                    ->where('phone_normalized', $phone)
                    ->lockForUpdate()
                    ->first();

                if ($existing !== null) {
                    if ($duplicateMode === 'skip') {
                        $skipped++;
                        continue;
                    }

                    $updatePayload = [
                        'customer_name' => $row['customer_name'],
                        'customer_phone' => $phone,
                        'phone_normalized' => $phone,
                    ];

                    if ($row['customer_email'] !== null) {
                        $updatePayload['customer_email'] = $row['customer_email'];
                    }
                    if ($row['gender'] !== null) {
                        $updatePayload['gender'] = $row['gender'];
                    }
                    if ($row['birthday'] !== null) {
                        $updatePayload['birthday'] = $row['birthday'];
                    }
                    if ($row['province_code'] !== null) {
                        $updatePayload['province_code'] = $row['province_code'];
                        $updatePayload['city'] = $row['province_name'] ?? $existing->city;
                    }
                    if ($row['ward_code'] !== null) {
                        $updatePayload['ward_code'] = $row['ward_code'];
                    }
                    if ($row['address'] !== null) {
                        $updatePayload['address'] = $row['address'];
                    }
                    if ($row['note'] !== null) {
                        $updatePayload['note'] = $row['note'];
                    }

                    $existing->update($updatePayload);
                    $updated++;
                    continue;
                }

                Customer::create([
                    'customer_name' => $row['customer_name'],
                    'customer_phone' => $phone,
                    'phone_normalized' => $phone,
                    'customer_email' => $row['customer_email'],
                    'gender' => $row['gender'],
                    'birthday' => $row['birthday'],
                    'province_code' => $row['province_code'],
                    'ward_code' => $row['ward_code'],
                    'city' => $row['province_name'],
                    'country' => 'Việt Nam',
                    'address' => $row['address'],
                    'note' => $row['note'],
                ]);
                $created++;
            }

            return [
                'created' => $created,
                'updated' => $updated,
                'skipped' => $skipped,
            ];
        });

        if ($previewToken !== null && trim($previewToken) !== '') {
            Cache::forget($this->cacheKey(trim($previewToken), $userId));
        }

        return $stats;
    }

    /**
     * @param array<int, mixed> $headerRow
     * @return array<string, int>
     */
    private function resolveHeaderMap(array $headerRow): array
    {
        $aliases = [
            'customer_name' => ['ten_khach_hang', 'ten_kh', 'ho_ten', 'customer_name', 'name'],
            'customer_phone' => ['so_dien_thoai', 'sdt', 'dien_thoai', 'phone', 'customer_phone'],
            'customer_email' => ['email', 'customer_email'],
            'gender' => ['gioi_tinh', 'gender'],
            'birthday' => ['ngay_sinh', 'sinh_nhat', 'birthday'],
            'province_code' => ['ma_tinh_thanh', 'ma_tinh', 'province_code'],
            'ward_code' => ['ma_xa_phuong', 'ma_phuong_xa', 'ma_xa', 'ward_code'],
            'address' => ['dia_chi', 'address'],
            'note' => ['ghi_chu', 'note'],
        ];

        $map = [];
        foreach ($headerRow as $colIndex => $rawHeader) {
            $slug = $this->normalizeHeaderSlug((string) ($rawHeader ?? ''));
            if ($slug === '') {
                continue;
            }
            foreach ($aliases as $canonical => $acceptedSlugs) {
                if (!isset($map[$canonical]) && in_array($slug, $acceptedSlugs, true)) {
                    $map[$canonical] = (int) $colIndex;
                    break;
                }
            }
        }

        return $map;
    }

    private function normalizeHeaderSlug(string $value): string
    {
        $replaced = str_replace(['đ', 'Đ'], ['d', 'd'], trim($value));
        $ascii = Str::lower(Str::ascii($replaced));
        $asciiClean = preg_replace('/\([^)]*\)/', '', $ascii) ?? $ascii;

        return trim(preg_replace('/[^a-z0-9]+/', '_', $asciiClean) ?? '', '_');
    }

    private function normalizeGender(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }
        $lower = mb_strtolower(trim($raw), 'UTF-8');
        if (in_array($lower, ['male', 'nam'], true)) {
            return 'male';
        }
        if (in_array($lower, ['female', 'nu', 'nữ'], true)) {
            return 'female';
        }
        if (in_array($lower, ['other', 'khac', 'khác'], true)) {
            return 'other';
        }

        return null;
    }

    private function normalizeBirthday(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }
        $trimmed = trim($raw);
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $trimmed, $m)) {
            return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $trimmed : null;
        }
        if (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/', $trimmed, $m)) {
            $day = (int) $m[1];
            $month = (int) $m[2];
            $year = (int) $m[3];
            return checkdate($month, $day, $year)
                ? sprintf('%04d-%02d-%02d', $year, $month, $day)
                : null;
        }

        return null;
    }

    /**
     * @param array<int, mixed> $row
     */
    private function isRowBlank(array $row): bool
    {
        foreach ($row as $cell) {
            if ($cell !== null && trim((string) $cell) !== '') {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<int, mixed> $row
     */
    private function cellString(array $row, ?int $index): ?string
    {
        if ($index === null || !array_key_exists($index, $row) || $row[$index] === null) {
            return null;
        }
        $trimmed = trim((string) $row[$index]);

        return $trimmed === '' ? null : $trimmed;
    }

    private function cacheKey(string $token, ?int $userId): string
    {
        return sprintf('excel_import.customers.%d.%s', (int) ($userId ?? 0), $token);
    }
}
