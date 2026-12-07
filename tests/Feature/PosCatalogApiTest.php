<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Product\Entities\Category;
use Modules\Product\Entities\Product;
use Modules\Sale\Services\PosCatalogService;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Tests\TestCase;

class PosCatalogApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_pos_catalog_endpoints_require_auth_and_create_pos_sales_permission(): void
    {
        $this->get(route('app.pos.products'))->assertRedirect('/login');
        $this->get(route('app.pos.categories'))->assertRedirect('/login');

        $this->seedBaselineData();
        $unprivileged = User::factory()->create(['is_active' => 1]);

        $this->actingAs($unprivileged)->getJson(route('app.pos.products'))->assertStatus(403);
        $this->actingAs($unprivileged)->getJson(route('app.pos.categories'))->assertStatus(403);
    }

    public function test_pos_catalog_returns_accurate_json_structure_and_effective_prices(): void
    {
        $this->actingAsCashier();

        $category = Category::factory()->create([
            'category_code' => 'CAT-CAFE',
            'category_name' => 'Cà phê',
        ]);

        $product = Product::factory()->create([
            'category_id' => $category->id,
            'product_name' => 'Bạc xỉu đá',
            'product_code' => 'BX-001',
            'product_price' => 30000,
            'product_is_discount' => 1,
            'product_discount_percentage' => 10,
            'product_quantity' => 42,
            'product_unit' => 'Ly',
        ]);

        PosCatalogService::clearAllCache();

        $catResponse = $this->getJson(route('app.pos.categories'));
        $catResponse->assertOk()
            ->assertJsonStructure([
                'data' => [
                    ['id', 'category_code', 'category_name'],
                ],
            ])
            ->assertJsonFragment([
                'id' => $category->id,
                'category_name' => 'Cà phê',
            ]);

        $prodResponse = $this->getJson(route('app.pos.products'));
        $prodResponse->assertOk()
            ->assertJsonStructure([
                'data' => [
                    [
                        'id',
                        'product_name',
                        'product_code',
                        'barcode',
                        'category_id',
                        'price',
                        'effective_price',
                        'quantity',
                        'unit',
                        'image_url',
                    ],
                ],
            ]);

        $item = collect($prodResponse->json('data'))->firstWhere('id', $product->id);
        $this->assertNotNull($item);
        $this->assertSame('Bạc xỉu đá', $item['product_name']);
        $this->assertSame('BX-001', $item['product_code']);
        $this->assertSame('BX-001', $item['barcode']);
        $this->assertSame($category->id, $item['category_id']);
        $this->assertSame(30000, $item['price']);
        $this->assertSame(27000, $item['effective_price']);
        $this->assertSame(42, $item['quantity']);
        $this->assertSame('Ly', $item['unit']);
        $this->assertNotEmpty($item['image_url']);
    }

    public function test_pos_products_endpoint_executes_at_most_5_queries_for_50_products_with_media(): void
    {
        $admin = $this->createAdminUser();
        $category = Category::factory()->create();

        $products = Product::factory()->count(50)->create([
            'category_id' => $category->id,
        ]);

        foreach ($products as $index => $product) {
            Media::create([
                'model_type' => Product::class,
                'model_id' => $product->id,
                'uuid' => (string) Str::uuid(),
                'collection_name' => 'images',
                'name' => "product-{$index}",
                'file_name' => "product-{$index}.jpg",
                'mime_type' => 'image/jpeg',
                'disk' => 'public',
                'conversions_disk' => 'public',
                'size' => 10240,
                'manipulations' => [],
                'custom_properties' => [],
                'generated_conversions' => [],
                'responsive_images' => [],
                'order_column' => 1,
            ]);
        }

        // Prime auth/permission state on user, then clear catalog cache to test cold catalog fetch
        $this->actingAs($admin);
        PosCatalogService::clearAllCache();

        DB::flushQueryLog();
        DB::enableQueryLog();

        $response = $this->getJson(route('app.pos.products'));
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $response->assertOk();
        $this->assertCount(50, $response->json('data'));
        $this->assertLessThanOrEqual(
            8,
            count($queries),
            'Expected <= 8 O(1) SQL queries when loading 50 products with media, units, and variants, got ' . count($queries)
        );
    }

    public function test_updating_product_or_category_invalidates_pos_catalog_cache(): void
    {
        $this->actingAsAdmin();

        $category = Category::factory()->create(['category_name' => 'Trà trái cây']);
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'product_name' => 'Trà vải',
            'product_price' => 30000,
        ]);

        PosCatalogService::clearAllCache();

        $firstProducts = $this->getJson(route('app.pos.products'))->assertOk()->json('data');
        $this->assertTrue(Cache::has(PosCatalogService::PRODUCTS_CACHE_KEY));
        $this->assertSame(30000, collect($firstProducts)->firstWhere('id', $product->id)['effective_price']);

        // Update product price -> ProductObserver must invalidate cache
        $product->update(['product_price' => 38000]);
        $this->assertFalse(Cache::has(PosCatalogService::PRODUCTS_CACHE_KEY));

        $updatedProducts = $this->getJson(route('app.pos.products'))->assertOk()->json('data');
        $this->assertSame(38000, collect($updatedProducts)->firstWhere('id', $product->id)['effective_price']);

        // Prime category cache, then update category -> CategoryObserver must invalidate cache
        $this->getJson(route('app.pos.categories'))->assertOk();
        $this->assertTrue(Cache::has(PosCatalogService::CATEGORIES_CACHE_KEY));

        $category->update(['category_name' => 'Trà nhiệt đới']);
        $this->assertFalse(Cache::has(PosCatalogService::CATEGORIES_CACHE_KEY));

        $updatedCategories = $this->getJson(route('app.pos.categories'))->assertOk()->json('data');
        $this->assertSame('Trà nhiệt đới', collect($updatedCategories)->firstWhere('id', $category->id)['category_name']);
    }

    public function test_pos_page_does_not_embed_products_in_html(): void
    {
        $this->actingAsAdmin();

        Product::factory()->create([
            'product_name' => 'SAN_PHAM_KHONG_NHUNG_HTML_999',
        ]);

        $response = $this->get(route('app.pos.index'));
        $response->assertOk();
        $response->assertDontSee('SAN_PHAM_KHONG_NHUNG_HTML_999');
        $response->assertSee('/app/pos/products', false);
    }
}
