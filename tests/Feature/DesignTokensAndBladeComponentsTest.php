<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

class DesignTokensAndBladeComponentsTest extends TestCase
{
    use RefreshDatabase;

    public function test_shared_blade_components_render_vietnamese_ui_accurately(): void
    {
        $this->seedBaselineData();

        // 1. <x-page-header>
        $headerHtml = Blade::render(
            '<x-page-header title="Danh sách sản phẩm" subtitle="Quản lý tồn kho và giá bán" icon="bi bi-box-seam">'
            . '<x-slot name="actions"><a href="/products/create" class="btn btn-primary">Thêm sản phẩm</a></x-slot>'
            . '</x-page-header>'
        );
        $this->assertStringContainsString('nd-page-header', $headerHtml);
        $this->assertStringContainsString('Danh sách sản phẩm', $headerHtml);
        $this->assertStringContainsString('Quản lý tồn kho và giá bán', $headerHtml);
        $this->assertStringContainsString('bi bi-box-seam', $headerHtml);
        $this->assertStringContainsString('Thêm sản phẩm', $headerHtml);

        // 2. <x-money>
        $positiveMoney = Blade::render('<x-money :amount="1250000" :colored="true" :signed="true" />');
        $this->assertStringContainsString('nd-money--positive', $positiveMoney);
        $this->assertStringContainsString('+1.250.000 ₫', $positiveMoney);

        $negativeMoney = Blade::render('<x-money :amount="-45000" :colored="true" />');
        $this->assertStringContainsString('nd-money--negative', $negativeMoney);
        $this->assertStringContainsString('-45.000 ₫', $negativeMoney);

        $zeroMoney = Blade::render('<x-money :amount="0" :colored="true" />');
        $this->assertStringContainsString('nd-money--zero', $zeroMoney);
        $this->assertStringContainsString('0 ₫', $zeroMoney);

        // 3. <x-status-badge>
        $statusExpectations = [
            'Paid' => ['Đã thanh toán', 'nd-status-badge--success'],
            'Partial' => ['Thanh toán một phần', 'nd-status-badge--warning'],
            'Unpaid' => ['Chưa thanh toán', 'nd-status-badge--danger'],
            'Completed' => ['Hoàn thành', 'nd-status-badge--success'],
            'Pending' => ['Chờ xử lý', 'nd-status-badge--info'],
            'Shipped' => ['Đang giao', 'nd-status-badge--primary'],
            'Draft' => ['Nháp', 'nd-status-badge--secondary'],
            'Balanced' => ['Đã cân bằng', 'nd-status-badge--success'],
            'Cancelled' => ['Đã hủy', 'nd-status-badge--danger'],
        ];

        foreach ($statusExpectations as $raw => [$expectedText, $expectedClass]) {
            $badgeHtml = Blade::render('<x-status-badge :status="$status" />', ['status' => $raw]);
            $this->assertStringContainsString($expectedText, $badgeHtml, "Status {$raw} failed Vietnamese label check");
            $this->assertStringContainsString($expectedClass, $badgeHtml, "Status {$raw} failed variant class check");
        }

        // 4. <x-empty-state>
        $emptyHtml = Blade::render(
            '<x-empty-state icon="bi bi-cart-x" title="Chưa có đơn hàng nào" '
            . 'description="Hãy mở màn hình POS để tạo đơn bán đầu tiên." '
            . 'action-label="Mở màn hình POS" action-url="/app/pos" />'
        );
        $this->assertStringContainsString('nd-empty-state', $emptyHtml);
        $this->assertStringContainsString('bi bi-cart-x', $emptyHtml);
        $this->assertStringContainsString('Chưa có đơn hàng nào', $emptyHtml);
        $this->assertStringContainsString('Hãy mở màn hình POS để tạo đơn bán đầu tiên.', $emptyHtml);
        $this->assertStringContainsString('Mở màn hình POS', $emptyHtml);
        $this->assertStringContainsString('href="/app/pos"', $emptyHtml);
    }

    public function test_compiled_vite_assets_bundle_self_hosted_be_vietnam_pro_and_brand_tokens_with_no_google_fonts_cdn(): void
    {
        $manifestPath = public_path('build/manifest.json');
        $this->assertFileExists($manifestPath);

        $manifest = json_decode((string) file_get_contents($manifestPath), true);
        $this->assertIsArray($manifest);
        $this->assertArrayHasKey('resources/sass/app.scss', $manifest);

        $cssFile = public_path('build/' . $manifest['resources/sass/app.scss']['file']);
        $this->assertFileExists($cssFile);

        $cssContent = (string) file_get_contents($cssFile);
        $compactCss = str_replace(' ', '', $cssContent);
        $this->assertStringContainsString('--nd-primary:#0e873f', $compactCss);
        $this->assertStringContainsString('--nd-bg-body:#edf2ef', $compactCss);
        $this->assertStringContainsString('--nd-border-frame:#b6c4d2', $compactCss);
        $this->assertStringContainsString('--nd-border-interactive:#8493a5', $compactCss);
        $this->assertStringContainsString('--nd-control-height:44px', $compactCss);
        $this->assertStringContainsString('Be Vietnam Pro', $cssContent);
        $this->assertStringContainsString('be-vietnam-pro-vietnamese-400-normal', $cssContent);
        $this->assertStringContainsString('be-vietnam-pro-vietnamese-700-normal', $cssContent);
        $this->assertStringContainsString('bootstrap-icons', $cssContent);
        $this->assertNotEmpty(
            glob(public_path('build/assets/bootstrap-icons*.woff2')),
            'Expected self-hosted bootstrap-icons.woff2 in public/build/assets/'
        );

        // Ensure zero Google Fonts or external Bootstrap Icons CDN references remain in any Blade view
        $scanDirs = [resource_path('views'), base_path('Modules')];
        foreach ($scanDirs as $dir) {
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir));
            foreach ($iterator as $file) {
                if (!$file->isFile() || !str_ends_with($file->getFilename(), '.blade.php')) {
                    continue;
                }
                $contents = (string) file_get_contents($file->getPathname());
                $this->assertStringNotContainsString(
                    'fonts.googleapis.com',
                    $contents,
                    'External Google Fonts CDN link found in ' . $file->getPathname()
                );
                $this->assertStringNotContainsString(
                    'fonts.gstatic.com',
                    $contents,
                    'External Google Fonts preconnect found in ' . $file->getPathname()
                );
                $this->assertStringNotContainsString(
                    'cdn.jsdelivr.net/npm/bootstrap-icons',
                    $contents,
                    'External Bootstrap Icons CDN link found in ' . $file->getPathname()
                );
            }
        }
    }
}
