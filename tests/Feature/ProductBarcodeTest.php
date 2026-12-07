<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Modules\Product\Entities\Category;
use Modules\Product\Entities\Product;
use Modules\Sale\Services\PosCatalogService;
use Tests\TestCase;

class ProductBarcodeTest extends TestCase
{
    use RefreshDatabase;

    public function test_products_table_has_nullable_indexed_product_barcode_column(): void
    {
        $this->assertTrue(Schema::hasColumn('products', 'product_barcode'));

        $product = Product::factory()->create([
            'product_barcode' => null,
        ]);

        $this->assertNull($product->fresh()->product_barcode);
    }

    public function test_admin_can_create_and_update_product_with_barcode_and_pos_catalog_returns_it(): void
    {
        $this->actingAsAdmin();

        $category = Category::factory()->create([
            'category_name' => 'Đồ uống đóng chai',
        ]);

        $storeResponse = $this->post(route('products.store'), [
            'product_name' => 'Nước suối Aquafina 500ml',
            'product_code' => 'AQUA-500',
            'product_barcode' => '8934588012112',
            'category_id' => $category->id,
            'product_cost' => 3500,
            'product_price' => 6000,
            'product_note' => 'Chai 500ml',
        ]);

        $storeResponse->assertRedirect(route('products.index'));

        $product = Product::query()->where('product_code', 'AQUA-500')->firstOrFail();
        $this->assertSame('8934588012112', $product->product_barcode);

        PosCatalogService::clearAllCache();

        $catalogResponse = $this->getJson(route('app.pos.products'))->assertOk();
        $catalogItem = collect($catalogResponse->json('data'))->firstWhere('id', $product->id);

        $this->assertNotNull($catalogItem);
        $this->assertSame('AQUA-500', $catalogItem['product_code']);
        $this->assertSame('8934588012112', $catalogItem['product_barcode']);
        $this->assertSame('8934588012112', $catalogItem['barcode']);

        // Update product barcode to empty -> falls back to product_code for barcode
        $updateResponse = $this->patch(route('products.update', $product->id), [
            'product_name' => 'Nước suối Aquafina 500ml',
            'product_code' => 'AQUA-500',
            'product_barcode' => '',
            'category_id' => $category->id,
            'product_cost' => 3500,
            'product_price' => 6500,
        ]);

        $updateResponse->assertRedirect(route('products.index'));
        $this->assertNull($product->fresh()->product_barcode);

        $updatedCatalog = $this->getJson(route('app.pos.products'))->assertOk();
        $updatedItem = collect($updatedCatalog->json('data'))->firstWhere('id', $product->id);
        $this->assertNull($updatedItem['product_barcode']);
        $this->assertSame('AQUA-500', $updatedItem['barcode']);
        $this->assertSame(6500, $updatedItem['effective_price']);
    }
}
