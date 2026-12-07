<?php

namespace Modules\Product\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Product\Entities\Category;
use Modules\Product\Entities\Product;
use Modules\Product\Entities\StockMovement;

class ProductExcelService
{
    public const PREVIEW_CACHE_TTL_MINUTES = 30;

    public function __construct(
        private readonly StockService $stockService
    ) {
    }

    /**
     * Parse and validate an uploaded product Excel file without mutating the database.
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
                'file' => ['File Excel trống hoặc chưa có dòng dữ liệu sản phẩm nào dưới dòng tiêu đề.'],
            ]);
        }

        $headerMap = $this->resolveHeaderMap((array) $sheet[0]);
        if (!isset($headerMap['product_code']) || !isset($headerMap['product_name'])) {
            throw ValidationException::withMessages([
                'file' => ['File Excel không đúng mẫu tiếng Việt (thiếu cột "Mã sản phẩm" hoặc "Tên sản phẩm"). Vui lòng tải file mẫu để nhập.'],
            ]);
        }

        $existingProductsByCode = Product::without(['media'])
            ->whereNotNull('product_code')
            ->get(['id', 'product_code', 'product_name'])
            ->keyBy(fn (Product $p) => mb_strtolower(trim((string) $p->product_code), 'UTF-8'));

        $existingCategoriesByName = Category::query()
            ->get(['id', 'category_name', 'category_code'])
            ->keyBy(fn (Category $c) => mb_strtolower(trim((string) $c->category_name), 'UTF-8'));

        $validRows = [];
        $errors = [];
        $seenCodesInFile = [];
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

            $code = $this->cellString($rowArray, $headerMap['product_code'] ?? null);
            $barcode = $this->cellString($rowArray, $headerMap['product_barcode'] ?? null);
            $name = $this->cellString($rowArray, $headerMap['product_name'] ?? null);
            $categoryName = $this->cellString($rowArray, $headerMap['category_name'] ?? null);
            $unit = $this->cellString($rowArray, $headerMap['product_unit'] ?? null) ?: 'Cái';
            $rawCost = $this->cellRaw($rowArray, $headerMap['product_cost'] ?? null);
            $rawPrice = $this->cellRaw($rowArray, $headerMap['product_price'] ?? null);
            $rawQty = $this->cellRaw($rowArray, $headerMap['product_quantity'] ?? null);
            $rawAlert = $this->cellRaw($rowArray, $headerMap['product_stock_alert'] ?? null);
            $note = $this->cellString($rowArray, $headerMap['product_note'] ?? null);

            if ($code === null) {
                $rowMessages[] = 'Mã sản phẩm không được để trống.';
            } elseif (mb_strlen($code) > 255) {
                $rowMessages[] = 'Mã sản phẩm không được vượt quá 255 ký tự.';
            } else {
                $lowerCode = mb_strtolower($code, 'UTF-8');
                if (isset($seenCodesInFile[$lowerCode])) {
                    $rowMessages[] = sprintf(
                        'Mã sản phẩm "%s" bị trùng với dòng %d trong cùng file Excel.',
                        $code,
                        $seenCodesInFile[$lowerCode]
                    );
                } else {
                    $seenCodesInFile[$lowerCode] = $excelRowNumber;
                }
            }

            if ($name === null) {
                $rowMessages[] = 'Tên sản phẩm không được để trống.';
            } elseif (mb_strlen($name) > 255) {
                $rowMessages[] = 'Tên sản phẩm không được vượt quá 255 ký tự.';
            }

            if ($categoryName === null) {
                $rowMessages[] = 'Danh mục sản phẩm không được để trống.';
            }

            $costVnd = $this->parseNonNegativeMoney($rawCost);
            if ($costVnd === null) {
                $rowMessages[] = 'Giá vốn không hợp lệ (phải là số nguyên >= 0).';
            }

            $priceVnd = $this->parseNonNegativeMoney($rawPrice);
            if ($priceVnd === null) {
                $rowMessages[] = 'Giá bán không hợp lệ (phải là số nguyên >= 0).';
            }

            $openingQty = $this->parseNonNegativeInt($rawQty, 0);
            if ($openingQty === null) {
                $rowMessages[] = 'Tồn đầu kỳ không hợp lệ (phải là số nguyên >= 0).';
            }

            $stockAlert = $this->parseNonNegativeInt($rawAlert, 0);
            if ($stockAlert === null) {
                $rowMessages[] = 'Mức cảnh báo tồn không hợp lệ (phải là số nguyên >= 0).';
            }

            if (!empty($rowMessages)) {
                $errors[] = [
                    'row' => $excelRowNumber,
                    'messages' => $rowMessages,
                    'summary' => sprintf('Dòng %d: %s', $excelRowNumber, implode(' ', $rowMessages)),
                ];
                continue;
            }

            $lowerCode = mb_strtolower((string) $code, 'UTF-8');
            $existingProduct = $existingProductsByCode->get($lowerCode);
            $isDuplicate = $existingProduct !== null;
            if ($isDuplicate) {
                $duplicateCount++;
            }

            $lowerCat = mb_strtolower((string) $categoryName, 'UTF-8');
            $existingCategory = $existingCategoriesByName->get($lowerCat);

            $validRows[] = [
                'row' => $excelRowNumber,
                'product_code' => $code,
                'product_barcode' => $barcode,
                'product_name' => $name,
                'category_name' => $categoryName,
                'category_id' => $existingCategory?->id,
                'is_new_category' => $existingCategory === null,
                'product_unit' => $unit,
                'product_cost' => $costVnd,
                'product_price' => $priceVnd,
                'opening_quantity' => $openingQty,
                'product_stock_alert' => $stockAlert,
                'product_note' => $note,
                'is_duplicate' => $isDuplicate,
                'existing_product_id' => $existingProduct?->id,
                'existing_product_name' => $existingProduct?->product_name,
            ];
        }

        if ($totalDataRows === 0) {
            throw ValidationException::withMessages([
                'file' => ['File Excel không có dòng dữ liệu hợp lệ nào.'],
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
     * Commit a previewed (or directly uploaded) product import inside a DB transaction.
     * Opening stock for newly created products is strictly recorded via StockService (TYPE_OPENING).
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
                'preview_token' => ['Phiên xem trước file Excel đã hết hạn hoặc không tồn tại. Vui lòng tải lại file để xem trước.'],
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
                'file' => ['Không có dòng sản phẩm hợp lệ nào để nhập.'],
            ]);
        }

        $stats = DB::transaction(function () use ($validRows, $duplicateMode, $userId): array {
            $created = 0;
            $updated = 0;
            $skipped = 0;

            $categoryCache = Category::query()
                ->get(['id', 'category_name'])
                ->mapWithKeys(fn (Category $c) => [mb_strtolower(trim($c->category_name), 'UTF-8') => $c->id])
                ->all();

            foreach ($validRows as $row) {
                $catKey = mb_strtolower(trim((string) $row['category_name']), 'UTF-8');
                if (!isset($categoryCache[$catKey])) {
                    $newCat = Category::create([
                        'category_code' => 'DM-' . strtoupper(Str::random(5)),
                        'category_name' => trim((string) $row['category_name']),
                    ]);
                    $categoryCache[$catKey] = (int) $newCat->id;
                }
                $categoryId = $categoryCache[$catKey];

                /** @var Product|null $existing */
                $existing = Product::without(['media'])
                    ->where('product_code', $row['product_code'])
                    ->lockForUpdate()
                    ->first();

                if ($existing !== null) {
                    if ($duplicateMode === 'skip') {
                        $skipped++;
                        continue;
                    }

                    $updateData = [
                        'category_id' => $categoryId,
                        'product_name' => $row['product_name'],
                        'product_unit' => $row['product_unit'] ?: 'Cái',
                        'product_cost' => (int) $row['product_cost'],
                        'product_price' => (int) $row['product_price'],
                        'product_stock_alert' => (int) $row['product_stock_alert'],
                    ];

                    if ($row['product_barcode'] !== null && $row['product_barcode'] !== '') {
                        $updateData['product_barcode'] = $row['product_barcode'];
                    }
                    if ($row['product_note'] !== null && $row['product_note'] !== '') {
                        $updateData['product_note'] = $row['product_note'];
                    }

                    $existing->update($updateData);
                    $updated++;
                    continue;
                }

                $newProduct = Product::create([
                    'category_id' => $categoryId,
                    'product_code' => $row['product_code'],
                    'product_barcode' => $row['product_barcode'],
                    'product_barcode_symbology' => 'C128',
                    'product_name' => $row['product_name'],
                    'product_unit' => $row['product_unit'] ?: 'Cái',
                    'product_quantity' => 0,
                    'product_cost' => (int) $row['product_cost'],
                    'product_price' => (int) $row['product_price'],
                    'product_stock_alert' => (int) $row['product_stock_alert'],
                    'product_note' => $row['product_note'],
                ]);

                $openingQty = (int) ($row['opening_quantity'] ?? 0);
                if ($openingQty > 0) {
                    $this->stockService->move(
                        product: $newProduct,
                        quantityDelta: $openingQty,
                        type: StockMovement::TYPE_OPENING,
                        reference: $newProduct,
                        note: 'Tồn kho đầu kỳ khi nhập sản phẩm từ Excel',
                        unitCostVnd: (int) $row['product_cost'],
                        userId: $userId
                    );
                }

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
            'product_code' => ['ma_san_pham', 'ma_sp', 'product_code', 'code', 'sku'],
            'product_barcode' => ['ma_vach', 'barcode', 'product_barcode'],
            'product_name' => ['ten_san_pham', 'ten_sp', 'product_name', 'name'],
            'category_name' => ['danh_muc', 'phan_loai', 'nhom_hang', 'category', 'category_name'],
            'product_unit' => ['don_vi_tinh', 'don_vi', 'dvt', 'unit', 'product_unit'],
            'product_cost' => ['gia_von', 'cost', 'product_cost'],
            'product_price' => ['gia_ban', 'gia', 'price', 'product_price'],
            'product_quantity' => ['ton_dau_ky', 'ton_kho', 'so_luong', 'quantity', 'product_quantity'],
            'product_stock_alert' => ['canh_bao_ton', 'muc_canh_bao_ton', 'ton_toi_thieu', 'stock_alert', 'product_stock_alert'],
            'product_note' => ['ghi_chu', 'mo_ta', 'note', 'product_note'],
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
    private function cellRaw(array $row, ?int $index): mixed
    {
        if ($index === null || !array_key_exists($index, $row)) {
            return null;
        }

        return $row[$index];
    }

    /**
     * @param array<int, mixed> $row
     */
    private function cellString(array $row, ?int $index): ?string
    {
        $raw = $this->cellRaw($row, $index);
        if ($raw === null) {
            return null;
        }
        $trimmed = trim((string) $raw);

        return $trimmed === '' ? null : $trimmed;
    }

    private function parseNonNegativeMoney(mixed $raw): ?int
    {
        if ($raw === null || trim((string) $raw) === '') {
            return null;
        }

        if (is_int($raw) || is_float($raw)) {
            $num = (float) $raw;
            return ($num >= 0 && floor($num) == $num) ? (int) $num : ($num >= 0 ? (int) round($num) : null);
        }

        $cleaned = preg_replace('/[\s₫đ,.]/iu', '', trim((string) $raw));
        if ($cleaned === null || $cleaned === '' || !preg_match('/^\d+$/', $cleaned)) {
            return null;
        }

        return (int) $cleaned;
    }

    private function parseNonNegativeInt(mixed $raw, int $defaultWhenEmpty = 0): ?int
    {
        if ($raw === null || trim((string) $raw) === '') {
            return $defaultWhenEmpty;
        }

        if (is_int($raw)) {
            return $raw >= 0 ? $raw : null;
        }

        if (is_float($raw)) {
            return ($raw >= 0 && floor($raw) == $raw) ? (int) $raw : null;
        }

        $trimmed = trim((string) $raw);
        if (!preg_match('/^\d+$/', $trimmed)) {
            return null;
        }

        return (int) $trimmed;
    }

    private function cacheKey(string $token, ?int $userId): string
    {
        return sprintf('excel_import.products.%d.%s', (int) ($userId ?? 0), $token);
    }
}
