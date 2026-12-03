<?php

namespace Tests\Feature;

use App\Livewire\Products\Form as ProductForm;
use App\Models\Product;
use App\Models\User;
use App\Services\ImageUploadService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class ImageUploadWebpTest extends TestCase
{
    use RefreshDatabase;

    public function test_uploaded_file_is_converted_to_webp_and_resized(): void
    {
        Storage::fake('public');

        $service = app(ImageUploadService::class);
        $file = UploadedFile::fake()->image('ayam-karkas.jpg', 2000, 1000);

        $storedPath = $service->storeAsWebp($file, 'products', 'public', 80, 1200);

        $this->assertStringStartsWith('products/', $storedPath);
        $this->assertStringEndsWith('.webp', $storedPath);
        Storage::disk('public')->assertExists($storedPath);

        $binary = Storage::disk('public')->get($storedPath);
        $this->assertStringStartsWith('RIFF', $binary);
        $this->assertSame('WEBP', substr($binary, 8, 4));

        $dimensions = getimagesizefromstring($binary);
        $this->assertNotFalse($dimensions);
        $this->assertSame(1200, $dimensions[0]);
        $this->assertSame(600, $dimensions[1]);
    }

    public function test_base64_image_is_converted_to_webp(): void
    {
        Storage::fake('public');

        $img = imagecreatetruecolor(200, 150);
        ob_start();
        imagepng($img);
        $pngBytes = ob_get_clean();
        imagedestroy($img);

        $dataUri = 'data:image/png;base64,'.base64_encode($pngBytes);

        $service = app(ImageUploadService::class);
        $storedPath = $service->storeBase64AsWebp($dataUri, 'products', 'public');

        $this->assertNotNull($storedPath);
        $this->assertStringEndsWith('.webp', $storedPath);
        Storage::disk('public')->assertExists($storedPath);

        $binary = Storage::disk('public')->get($storedPath);
        $this->assertStringStartsWith('RIFF', $binary);
        $this->assertSame('WEBP', substr($binary, 8, 4));
    }

    public function test_product_api_converts_image_to_webp_and_deletes_old_image_on_update(): void
    {
        Storage::fake('public');

        $owner = User::factory()->create(['role' => 'owner']);

        $createRes = $this->actingAs($owner, 'sanctum')->post('/api/v1/products', [
            'name' => 'Dada Fillet WebP',
            'unit' => 'kg',
            'selling_price' => 45000,
            'image' => UploadedFile::fake()->image('dada.png', 800, 600),
        ]);

        $createRes->assertCreated();
        $productId = $createRes->json('data.id');
        $firstPath = $createRes->json('data.image');

        $this->assertStringEndsWith('.webp', $firstPath);
        Storage::disk('public')->assertExists($firstPath);

        $updateRes = $this->actingAs($owner, 'sanctum')->post("/api/v1/products/{$productId}", [
            '_method' => 'PUT',
            'name' => 'Dada Fillet WebP',
            'unit' => 'kg',
            'selling_price' => 46000,
            'image' => UploadedFile::fake()->image('dada-baru.jpg', 900, 600),
        ]);

        $updateRes->assertOk();
        $secondPath = Product::findOrFail($productId)->image;

        $this->assertStringEndsWith('.webp', $secondPath);
        $this->assertNotSame($firstPath, $secondPath);
        Storage::disk('public')->assertExists($secondPath);
        Storage::disk('public')->assertMissing($firstPath);
    }

    public function test_livewire_product_form_converts_uploaded_image_to_webp(): void
    {
        Storage::fake('public');

        $owner = User::factory()->create(['role' => 'owner']);

        Livewire::actingAs($owner)
            ->test(ProductForm::class)
            ->set('name', 'Paha Atas WebP')
            ->set('unit', 'kg')
            ->set('stock', '10')
            ->set('min_stock', '2')
            ->set('selling_price', '38000')
            ->set('image', UploadedFile::fake()->image('paha.jpg', 1600, 1200))
            ->call('save')
            ->assertHasNoErrors();

        $product = Product::where('name', 'Paha Atas WebP')->firstOrFail();

        $this->assertNotNull($product->image);
        $this->assertStringEndsWith('.webp', $product->image);
        $this->assertStringEndsWith('.webp', (string) $product->image_url);
        Storage::disk('public')->assertExists($product->image);

        $firstImage = $product->image;

        Livewire::actingAs($owner)
            ->test(ProductForm::class, ['id' => $product->id])
            ->set('image', UploadedFile::fake()->image('paha-v2.png', 1000, 1000))
            ->call('save')
            ->assertHasNoErrors();

        $product->refresh();

        $this->assertStringEndsWith('.webp', $product->image);
        $this->assertNotSame($firstImage, $product->image);
        Storage::disk('public')->assertExists($product->image);
        Storage::disk('public')->assertMissing($firstImage);
    }
}
