<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Product\Entities\Category;
use Modules\Product\Entities\Product;
use Modules\Upload\Support\DropzoneFile;
use Tests\TestCase;

/**
 * Hồi quy cho lỗ hổng upload Dropzone: tải file tùy ý (.php), path traversal khi gắn
 * ảnh sản phẩm (document[]) và xóa file tùy ý qua dropzone/delete.
 */
class UploadSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');
    }

    public function test_dropzone_upload_requires_product_permission(): void
    {
        $this->actingAsCashier();

        $this->postJson(route('dropzone.upload'), [
            'file' => UploadedFile::fake()->image('anh.png'),
        ])->assertForbidden();
    }

    public function test_dropzone_rejects_non_image_files_including_php(): void
    {
        $this->actingAsAdmin();

        $this->postJson(route('dropzone.upload'), [
            'file' => UploadedFile::fake()->createWithContent('shell.php', '<?php echo "x";'),
        ])->assertStatus(422);

        // File thật trên đĩa (không phải fake) để MIME được đoán theo NỘI DUNG như khi upload thật:
        // nội dung PHP đổi tên thành .png vẫn bị từ chối.
        $path = tempnam(sys_get_temp_dir(), 'upl');
        file_put_contents($path, '<?php echo "x";');
        $disguised = new UploadedFile($path, 'anh.png', null, null, true);

        $this->postJson(route('dropzone.upload'), ['file' => $disguised])->assertStatus(422);
        @unlink($path);

        $this->assertSame([], Storage::disk('local')->allFiles(DropzoneFile::DIRECTORY));
    }

    public function test_dropzone_upload_stores_image_under_server_generated_name(): void
    {
        $this->actingAsAdmin();

        $response = $this->postJson(route('dropzone.upload'), [
            'file' => UploadedFile::fake()->image('ten-goc"><img src=x>.png'),
        ])->assertOk();

        $name = $response->json('name');

        $this->assertTrue(DropzoneFile::isSafeName($name));
        $this->assertStringEndsWith('.png', $name);
        Storage::disk('local')->assertExists(DropzoneFile::DIRECTORY . '/' . $name);
    }

    public function test_dropzone_delete_cannot_escape_temp_directory(): void
    {
        $this->actingAsAdmin();

        Storage::disk('local')->put('bi-mat.txt', 'khong duoc xoa');
        Storage::disk('local')->put('public/1/anh.jpg', 'anh that');

        $this->postJson(route('dropzone.delete'), ['file_name' => '../../bi-mat.txt'])->assertOk();
        $this->postJson(route('dropzone.delete'), ['file_name' => '../public/1/anh.jpg'])->assertOk();

        Storage::disk('local')->assertExists('bi-mat.txt');
        Storage::disk('local')->assertExists('public/1/anh.jpg');
    }

    public function test_product_store_ignores_traversal_and_unknown_document_names(): void
    {
        $this->actingAsAdmin();

        Storage::disk('local')->put('bi-mat.txt', 'khong duoc doc');

        $upload = $this->postJson(route('dropzone.upload'), [
            'file' => UploadedFile::fake()->image('anh.jpg'),
        ])->assertOk();
        $validName = $upload->json('name');

        $category = Category::factory()->create();

        $this->post(route('products.store'), [
            'product_name' => 'Nước suối',
            'product_code' => 'NS-01',
            'category_id' => $category->id,
            'product_cost' => 3000,
            'product_price' => 5000,
            'document' => [
                '../../bi-mat.txt',
                '/etc/passwd',
                'khong-ton-tai.jpg',
                $validName,
            ],
        ])->assertRedirect(route('products.index'));

        $product = Product::query()->where('product_code', 'NS-01')->firstOrFail();

        $media = $product->getMedia('images');
        $this->assertCount(1, $media);
        $this->assertSame($validName, $media->first()->file_name);

        // File nằm ngoài thư mục tạm không bị di chuyển/xóa.
        Storage::disk('local')->assertExists('bi-mat.txt');
    }
}
