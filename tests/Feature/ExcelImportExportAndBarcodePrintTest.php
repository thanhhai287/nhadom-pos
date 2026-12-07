<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Facades\Excel;
use Modules\People\Entities\Customer;
use Modules\People\Entities\Province;
use Modules\Product\Entities\Category;
use Modules\Product\Entities\Product;
use Modules\Product\Entities\ProductUnit;
use Modules\Product\Entities\ProductVariant;
use Modules\Product\Entities\StockMovement;
use Modules\Product\Services\ProductVariantService;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class ExcelImportExportAndBarcodePrintTest extends TestCase
{
    use RefreshDatabase;

    private array $tempFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $path) {
            if (is_string($path) && is_file($path)) {
                @unlink($path);
            }
        }
        $this->tempFiles = [];

        parent::tearDown();
    }

    public function test_product_excel_template_and_valid_import_records_opening_stock_via_stock_service(): void
    {
        $this->actingAsCashier();
        $this->get(route('products.import.index'))->assertStatus(403);

        $admin = $this->createAdminUser(['name' => 'Admin Nhập Excel']);
        $this->actingAs($admin);

        // 1. Download template .xlsx
        $tplRes = $this->get(route('products.import.template'));
        $tplRes->assertOk();
        $tplRows = $this->readXlsxResponseRows($tplRes);
        $this->assertSame('Mã sản phẩm', $tplRows[0][0]);
        $this->assertSame('Tên sản phẩm', $tplRows[0][2]);

        // 2. Preview valid file -> 0 DB writes during preview
        Category::factory()->create(['category_name' => 'Đồ uống']);
        $upload = $this->makeXlsxUpload(
            'nhap-san-pham.xlsx',
            ['Mã sản phẩm', 'Mã vạch', 'Tên sản phẩm', 'Danh mục', 'Đơn vị tính', 'Giá vốn', 'Giá bán', 'Tồn đầu kỳ', 'Cảnh báo tồn', 'Ghi chú'],
            [
                ['CF-EXCEL-01', '8936000010001', 'Cà phê Arabica Cầu Đất', 'Đồ uống', 'Gói', 85000, 135000, 24, 5, 'Lô mới'],
                ['BANH-EXCEL-02', '8936000010002', 'Bánh hạnh nhân Đà Lạt', 'Bánh đặc sản', 'Hộp', 40000, 68000, 0, 3, 'Tồn đầu = 0'],
            ]
        );

        $countBefore = Product::count();
        $previewRes = $this->postJson(route('products.import.preview'), [
            'file' => $upload,
        ]);
        $previewRes->assertOk()
            ->assertJsonCount(2, 'data.valid_rows')
            ->assertJsonCount(0, 'data.errors');

        $this->assertSame($countBefore, Product::count(), 'Preview must not write to products table.');

        $token = $previewRes->json('data.token');

        // 3. Commit using preview_token
        $commitRes = $this->postJson(route('products.import.commit'), [
            'preview_token' => $token,
            'duplicate_mode' => 'skip',
        ]);
        $commitRes->assertOk()
            ->assertJsonPath('stats.created', 2)
            ->assertJsonPath('stats.updated', 0)
            ->assertJsonPath('stats.skipped', 0);

        $coffee = Product::where('product_code', 'CF-EXCEL-01')->firstOrFail();
        $this->assertSame(85000, (int) $coffee->product_cost);
        $this->assertSame(135000, (int) $coffee->product_price);
        $this->assertSame(24, (int) $coffee->product_quantity);

        // Verify opening stock recorded strictly via StockService (TYPE_OPENING)
        $movements = StockMovement::where('product_id', $coffee->id)->get();
        $this->assertCount(1, $movements);
        $this->assertSame(StockMovement::TYPE_OPENING, $movements->first()->type);
        $this->assertSame(24, $movements->first()->quantity);
        $this->assertSame(24, (int) StockMovement::where('product_id', $coffee->id)->sum('quantity'));

        // Product with opening_quantity = 0 has 0 quantity and 0 opening movements
        $cookie = Product::where('product_code', 'BANH-EXCEL-02')->firstOrFail();
        $this->assertSame(0, (int) $cookie->product_quantity);
        $this->assertSame(0, StockMovement::where('product_id', $cookie->id)->count());
    }

    public function test_product_excel_import_reports_exact_row_errors_and_handles_duplicate_skip_and_update(): void
    {
        $admin = $this->createAdminUser();
        $this->actingAs($admin);

        // 1. File with errors on row 3 (missing product_name & negative price) and row 4 (duplicate code inside file)
        $badUpload = $this->makeXlsxUpload(
            'san-pham-loi.xlsx',
            ['Mã sản phẩm', 'Mã vạch', 'Tên sản phẩm', 'Danh mục', 'Đơn vị tính', 'Giá vốn', 'Giá bán', 'Tồn đầu kỳ'],
            [
                ['SP-OK-01', '', 'Trà đào cam sả', 'Đồ uống', 'Ly', 12000, 29000, 10], // Row 2: valid
                ['SP-ERR-02', '', '', 'Đồ uống', 'Ly', 'abc', -5000, 10],              // Row 3: invalid
                ['SP-OK-01', '', 'Trùng mã dòng 2', 'Đồ uống', 'Ly', 10000, 20000, 5], // Row 4: duplicate in file
            ]
        );

        $previewBad = $this->postJson(route('products.import.preview'), ['file' => $badUpload]);
        $previewBad->assertOk()
            ->assertJsonCount(1, 'data.valid_rows')
            ->assertJsonCount(2, 'data.errors');

        $errorSummaries = collect($previewBad->json('data.errors'))->pluck('summary')->implode("\n");
        $this->assertStringContainsString('Dòng 3:', $errorSummaries);
        $this->assertStringContainsString('Dòng 4:', $errorSummaries);

        // Attempting to commit a token with row errors is rejected with 422
        $this->postJson(route('products.import.commit'), [
            'preview_token' => $previewBad->json('data.token'),
            'duplicate_mode' => 'skip',
        ])->assertStatus(422);

        // 2. Duplicate product_code handling: skip vs update
        $cat = Category::factory()->create(['category_name' => 'Trà sữa']);
        $existing = Product::factory()->create([
            'category_id' => $cat->id,
            'product_code' => 'TS-TRUYEN-THONG',
            'product_name' => 'Trà sữa truyền thống cũ',
            'product_cost' => 10000,
            'product_price' => 25000,
            'product_quantity' => 18,
        ]);

        // Mode = skip
        $dupFile1 = $this->makeXlsxUpload(
            'dup-skip.xlsx',
            ['Mã sản phẩm', 'Tên sản phẩm', 'Danh mục', 'Đơn vị tính', 'Giá vốn', 'Giá bán', 'Tồn đầu kỳ'],
            [
                ['TS-TRUYEN-THONG', 'Trà sữa truyền thống MỚI', 'Trà sữa', 'Ly', 14000, 32000, 99],
                ['TS-MATCHA-NEW', 'Trà sữa Matcha Nhật', 'Trà sữa', 'Ly', 16000, 35000, 12],
            ]
        );

        $this->postJson(route('products.import.commit'), [
            'file' => $dupFile1,
            'duplicate_mode' => 'skip',
        ])->assertOk()
            ->assertJsonPath('stats.created', 1)
            ->assertJsonPath('stats.skipped', 1)
            ->assertJsonPath('stats.updated', 0);

        $this->assertSame('Trà sữa truyền thống cũ', $existing->fresh()->product_name);
        $this->assertSame(25000, (int) $existing->fresh()->product_price);
        $this->assertSame(18, (int) $existing->fresh()->product_quantity);

        // Mode = update
        $dupFile2 = $this->makeXlsxUpload(
            'dup-update.xlsx',
            ['Mã sản phẩm', 'Tên sản phẩm', 'Danh mục', 'Đơn vị tính', 'Giá vốn', 'Giá bán', 'Tồn đầu kỳ'],
            [
                ['TS-TRUYEN-THONG', 'Trà sữa truyền thống ĐÃ CẬP NHẬT', 'Trà sữa', 'Ly', 14000, 32000, 99],
            ]
        );

        $this->postJson(route('products.import.commit'), [
            'file' => $dupFile2,
            'duplicate_mode' => 'update',
        ])->assertOk()
            ->assertJsonPath('stats.created', 0)
            ->assertJsonPath('stats.updated', 1)
            ->assertJsonPath('stats.skipped', 0);

        $refreshed = $existing->fresh();
        $this->assertSame('Trà sữa truyền thống ĐÃ CẬP NHẬT', $refreshed->product_name);
        $this->assertSame(14000, (int) $refreshed->product_cost);
        $this->assertSame(32000, (int) $refreshed->product_price);
        // Live stock & stock movements remain intact!
        $this->assertSame(18, (int) $refreshed->product_quantity);
        $this->assertSame(18, (int) StockMovement::where('product_id', $refreshed->id)->sum('quantity'));
    }

    public function test_customer_excel_import_normalizes_phones_catches_invalid_phones_and_handles_duplicates(): void
    {
        $admin = $this->createAdminUser();
        $this->actingAs($admin);

        // Existing customer with normalized phone 0909111222
        $existingCustomer = Customer::create([
            'customer_name' => 'Chị Lan Cũ',
            'customer_phone' => '0909111222',
            'phone_normalized' => '0909111222',
            'address' => 'Quận 3',
        ]);

        // 1. Preview file with invalid phone on row 3
        $invalidFile = $this->makeXlsxUpload(
            'khach-loi.xlsx',
            ['Tên khách hàng', 'Số điện thoại', 'Email', 'Địa chỉ'],
            [
                ['Anh Minh Hợp Lệ', '+84 912 888 999', 'minh@example.com', 'Quận 1'], // Row 2
                ['Khách SĐT Sai', '0123456789', '', 'Quận 5'],                         // Row 3: invalid 01 prefix
            ]
        );

        $badPreview = $this->postJson(route('customers.import.preview'), ['file' => $invalidFile]);
        $badPreview->assertOk()
            ->assertJsonCount(1, 'data.valid_rows')
            ->assertJsonCount(1, 'data.errors');
        $this->assertStringContainsString('Dòng 3:', $badPreview->json('data.errors.0.summary'));

        // 2. Valid file with +84 / dotted phone formats + duplicate phone in 'skip' then 'update'
        $validFileSkip = $this->makeXlsxUpload(
            'khach-skip.xlsx',
            ['Tên khách hàng', 'Số điện thoại', 'Email', 'Địa chỉ'],
            [
                ['Chị Lan Mới (Bị Skip)', '+84 909.111.222', 'lan@new.vn', 'Quận 7'],
                ['Anh Hoàng Mới', '0987-654-321', 'hoang@nhadom.vn', 'Thủ Đức'],
            ]
        );

        $previewOk = $this->postJson(route('customers.import.preview'), ['file' => $validFileSkip]);
        $previewOk->assertOk()
            ->assertJsonPath('data.duplicate_count', 1)
            ->assertJsonPath('data.valid_rows.0.phone_normalized', '0909111222')
            ->assertJsonPath('data.valid_rows.1.phone_normalized', '0987654321');

        $this->postJson(route('customers.import.commit'), [
            'preview_token' => $previewOk->json('data.token'),
            'duplicate_mode' => 'skip',
        ])->assertOk()
            ->assertJsonPath('stats.created', 1)
            ->assertJsonPath('stats.skipped', 1);

        $this->assertSame('Chị Lan Cũ', $existingCustomer->fresh()->customer_name);
        $this->assertDatabaseHas('customers', [
            'customer_name' => 'Anh Hoàng Mới',
            'phone_normalized' => '0987654321',
        ]);

        // Now commit with 'update'
        $validFileUpdate = $this->makeXlsxUpload(
            'khach-update.xlsx',
            ['Tên khách hàng', 'Số điện thoại', 'Email', 'Địa chỉ'],
            [
                ['Chị Lan Đã Cập Nhật', '84909111222', 'lan@updated.vn', 'Phú Nhuận'],
            ]
        );

        $this->postJson(route('customers.import.commit'), [
            'file' => $validFileUpdate,
            'duplicate_mode' => 'update',
        ])->assertOk()
            ->assertJsonPath('stats.updated', 1);

        $this->assertSame('Chị Lan Đã Cập Nhật', $existingCustomer->fresh()->customer_name);
        $this->assertSame('Phú Nhuận', $existingCustomer->fresh()->address);
    }

    public function test_product_and_customer_excel_exports_apply_selected_filters_accurately(): void
    {
        $admin = $this->createAdminUser();
        $this->actingAs($admin);

        $catTea = Category::factory()->create(['category_name' => 'Trà']);
        $catCake = Category::factory()->create(['category_name' => 'Bánh']);

        Product::factory()->create([
            'category_id' => $catTea->id,
            'product_code' => 'TRA-SEN-LOW',
            'product_name' => 'Trà sen Tây Hồ',
            'product_quantity' => 3,
            'product_stock_alert' => 5,
        ]);
        Product::factory()->create([
            'category_id' => $catTea->id,
            'product_code' => 'TRA-DAO-OK',
            'product_name' => 'Trà đào túi lọc',
            'product_quantity' => 30,
            'product_stock_alert' => 5,
        ]);
        Product::factory()->create([
            'category_id' => $catCake->id,
            'product_code' => 'BANH-MOCHI-LOW',
            'product_name' => 'Bánh Mochi Nhật',
            'product_quantity' => 2,
            'product_stock_alert' => 5,
        ]);

        // Filter products by category_id = Trà AND stock_filter = low => only TRA-SEN-LOW exported!
        $prodExportRes = $this->get(route('products.export', [
            'category_id' => $catTea->id,
            'stock_filter' => 'low',
        ]));
        $prodExportRes->assertOk();
        $prodRows = $this->readXlsxResponseRows($prodExportRes);

        $this->assertCount(2, $prodRows); // 1 header + 1 matching product
        $this->assertSame('TRA-SEN-LOW', $prodRows[1][0]);

        // Customers export filtered by province_code & keyword
        Province::firstOrCreate(['code' => '79'], ['name' => 'Thành phố Hồ Chí Minh', 'type' => 'Thành phố Trung ương']);
        Province::firstOrCreate(['code' => '01'], ['name' => 'Thành phố Hà Nội', 'type' => 'Thành phố Trung ương']);

        Customer::create([
            'customer_name' => 'Khách Sài Gòn VIP',
            'customer_phone' => '0903111222',
            'phone_normalized' => '0903111222',
            'province_code' => '79',
        ]);
        Customer::create([
            'customer_name' => 'Khách Hà Nội',
            'customer_phone' => '0904222333',
            'phone_normalized' => '0904222333',
            'province_code' => '01',
        ]);

        $custExportRes = $this->get(route('customers.export', [
            'province_code' => '79',
            'q' => 'VIP',
        ]));
        $custExportRes->assertOk();
        $custRows = $this->readXlsxResponseRows($custExportRes);

        $this->assertCount(2, $custRows); // 1 header + 1 matching customer
        $this->assertSame('Khách Sài Gòn VIP', $custRows[1][0]);
        $this->assertSame('0903111222', (string) $custRows[1][1]);
    }

    public function test_barcode_sticker_printing_renders_2_and_3_columns_for_35x22_and_50x30_with_variants_and_units(): void
    {
        $this->actingAsCashier();
        $this->get(route('barcode.print'))->assertStatus(403);

        $admin = $this->createAdminUser();
        $this->actingAs($admin);

        $drink = Product::factory()->create([
            'product_name' => 'Sữa tươi trân châu',
            'product_code' => 'STTC-01',
            'product_barcode' => '8938505974192',
            'product_price' => 25000,
            'product_unit' => 'Chai',
        ]);

        $boxUnit = ProductUnit::create([
            'product_id' => $drink->id,
            'unit_name' => 'Lốc',
            'ratio' => 6,
            'price' => 140000,
            'barcode' => '8938505974208',
        ]);

        $shirt = Product::factory()->create([
            'product_name' => 'Áo thun đồng phục',
            'product_code' => 'AO-DP',
            'product_price' => 120000,
            'product_cost' => 75000,
            'product_quantity' => 0,
        ]);

        app(ProductVariantService::class)->syncVariantsForProduct(
            product: $shirt,
            submittedAttributes: [['name' => 'Size', 'values' => ['M', 'L']]],
            submittedVariants: [
                ['sku' => 'AO-DP-M', 'barcode' => '8939990001112', 'variant_label' => 'Size: M', 'price' => 120000, 'cost' => 75000, 'quantity' => 5, 'is_active' => 1],
                ['sku' => 'AO-DP-L', 'barcode' => '8939990001129', 'variant_label' => 'Size: L', 'price' => 130000, 'cost' => 75000, 'quantity' => 5, 'is_active' => 1],
            ],
            userId: $admin->id
        );
        $variantM = ProductVariant::where('sku', 'AO-DP-M')->firstOrFail();

        $this->get(route('barcode.print'))
            ->assertOk()
            ->assertSee('In tem mã vạch')
            ->assertSee('35x22mm')
            ->assertSee('50x30mm');

        // 1. Render 2-column 35x22mm sheet
        $sheet2Col = $this->post(route('barcode.sheet'), [
            'columns' => 2,
            'paper_size' => '35x22',
            'items' => [
                ['product_id' => $drink->id, 'quantity' => 2],
                ['product_id' => $drink->id, 'product_unit_id' => $boxUnit->id, 'quantity' => 1],
            ],
        ]);

        $sheet2Col->assertOk()
            ->assertSee('barcode-grid--cols-2', false)
            ->assertSee('barcode-sticker--35x22', false)
            ->assertSee('width: 35mm;', false)
            ->assertSee('height: 22mm;', false)
            ->assertSee('Sữa tươi trân châu')
            ->assertSee('Sữa tươi trân châu (Lốc)')
            ->assertSee('25.000 ₫')
            ->assertSee('140.000 ₫')
            ->assertSee('8938505974192')
            ->assertSee('8938505974208')
            ->assertSee('<svg', false);

        // 2. Render 3-column 50x30mm sheet for variant
        $sheet3Col = $this->post(route('barcode.sheet'), [
            'columns' => 3,
            'paper_size' => '50x30',
            'items' => [
                ['product_id' => $shirt->id, 'variant_id' => $variantM->id, 'quantity' => 3],
            ],
        ]);

        $sheet3Col->assertOk()
            ->assertSee('barcode-grid--cols-3', false)
            ->assertSee('barcode-sticker--50x30', false)
            ->assertSee('width: 50mm;', false)
            ->assertSee('height: 30mm;', false)
            ->assertSee('Áo thun đồng phục - Size: M')
            ->assertSee('120.000 ₫')
            ->assertSee('8939990001112')
            ->assertSee('<svg', false);
    }

    /**
     * @param array<int, string> $headings
     * @param array<int, array<int, mixed>> $rows
     */
    private function makeXlsxUpload(string $filename, array $headings, array $rows): UploadedFile
    {
        $export = new class($headings, $rows) implements FromArray, WithHeadings {
            public function __construct(
                private readonly array $h,
                private readonly array $r
            ) {
            }

            public function headings(): array
            {
                return $this->h;
            }

            public function array(): array
            {
                return $this->r;
            }
        };

        $binary = Excel::raw($export, \Maatwebsite\Excel\Excel::XLSX);
        $tmpPath = tempnam(sys_get_temp_dir(), 'nhadom_xlsx_') . '.xlsx';
        file_put_contents($tmpPath, $binary);
        $this->tempFiles[] = $tmpPath;

        return new UploadedFile(
            $tmpPath,
            $filename,
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );
    }

    /**
     * @return array<int, array<int, mixed>>
     */
    private function readXlsxResponseRows($response): array
    {
        $baseResponse = $response->baseResponse;
        if (method_exists($baseResponse, 'getFile')) {
            $filePath = $baseResponse->getFile()->getPathname();
            $spreadsheet = IOFactory::load($filePath);
        } else {
            $tmpPath = tempnam(sys_get_temp_dir(), 'nhadom_read_') . '.xlsx';
            file_put_contents($tmpPath, $response->streamedContent());
            $this->tempFiles[] = $tmpPath;
            $spreadsheet = IOFactory::load($tmpPath);
        }

        return $spreadsheet->getActiveSheet()->toArray();
    }
}
