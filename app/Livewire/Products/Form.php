<?php

namespace App\Livewire\Products;

use App\Models\Product;
use App\Services\ImageUploadService;
use App\Services\ProductService;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Layout('components.layouts.app')]
class Form extends Component
{
    use WithFileUploads;

    #[Locked]
    public ?int $productId = null;

    public string $sku = '';

    public string $name = '';

    public string $unit = 'kg'; // 'kg' or 'ekor'

    public string $stock = '0';

    public string $min_stock = '5';

    public string $average_cost = '0';

    public string $selling_price = '0';

    public $image = null;

    public ?string $existingImageUrl = null;

    public bool $is_active = true;

    public function mount(?int $id = null): void
    {
        $this->authorize('owner');

        if ($id) {
            $product = Product::findOrFail($id);
            $this->productId = $product->id;
            $this->sku = (string) ($product->sku ?? '');
            $this->name = $product->name;
            $this->unit = $product->unit;
            $this->stock = (string) $product->stock;
            $this->min_stock = (string) $product->min_stock;
            $this->average_cost = (string) $product->average_cost;
            $this->selling_price = (string) $product->selling_price;
            $this->existingImageUrl = $product->image_url;
            $this->is_active = (bool) $product->is_active;
        }
    }

    public function removeImage(): void
    {
        $this->image = null;
    }

    public function save(ProductService $productService, ImageUploadService $imageUploadService): mixed
    {
        $this->authorize('owner');

        $this->validate([
            'sku' => 'nullable|string|max:50|unique:products,sku,'.($this->productId ?? 'NULL'),
            'name' => 'required|string|max:255',
            'unit' => 'required|in:kg,ekor',
            'stock' => 'required|numeric|min:0',
            'min_stock' => 'required|numeric|min:0',
            'average_cost' => 'nullable|numeric|min:0',
            'selling_price' => 'required|numeric|min:0',
            'image' => 'nullable|image|max:5120',
            'is_active' => 'boolean',
        ], [
            'name.required' => 'Nama produk wajib diisi.',
            'selling_price.required' => 'Harga jual wajib diisi.',
            'image.image' => 'File harus berupa gambar.',
            'image.max' => 'Ukuran gambar maksimal 5MB.',
        ]);

        $data = [
            'sku' => $this->sku ?: null,
            'name' => $this->name,
            'unit' => $this->unit,
            'stock' => (float) $this->stock,
            'min_stock' => (float) $this->min_stock,
            'average_cost' => (float) $this->average_cost,
            'selling_price' => (float) $this->selling_price,
            'is_active' => $this->is_active,
        ];

        $oldImage = null;
        if ($this->productId) {
            $product = Product::findOrFail($this->productId);
            $oldImage = $product->image;
        }

        if ($this->image) {
            $data['image'] = $imageUploadService->storeAsWebp($this->image, 'products', 'public');
        }

        if ($this->productId) {
            $productService->updateProduct($product, $data);
            if ($this->image && $oldImage && $oldImage !== ($data['image'] ?? null)) {
                $imageUploadService->deleteIfLocal($oldImage, 'public');
            }
            session()->flash('success', "Produk {$product->name} berhasil diperbarui.");
        } else {
            $product = $productService->createProduct($data);
            session()->flash('success', "Produk {$product->name} berhasil ditambahkan.");
        }

        return redirect()->route('products.index');
    }

    public function render(): View
    {
        return view('livewire.products.form');
    }
}
