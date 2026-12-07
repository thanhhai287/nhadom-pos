<?php

namespace App\Http\Livewire;

use Illuminate\Support\Collection;
use Livewire\Component;
use Modules\Product\Entities\Product;

class SearchProduct extends Component
{
    public $query;
    public $search_results;
    public $how_many;

    public function mount()
    {
        $this->query = '';
        $this->how_many = 8;
        $this->search_results = Collection::empty();
    }

    public function render()
    {
        return view('livewire.search-product');
    }

    public function updatedQuery()
    {
        $term = trim((string) $this->query);
        if ($term === '') {
            $this->search_results = Collection::empty();
            return;
        }

        $this->search_results = Product::with(['units', 'activeVariants'])
            ->where(function ($builder) use ($term) {
                $builder->where('product_name', 'like', '%' . $term . '%')
                    ->orWhere('product_code', 'like', '%' . $term . '%')
                    ->orWhere('product_barcode', 'like', '%' . $term . '%')
                    ->orWhereHas('units', function ($unitQuery) use ($term) {
                        $unitQuery->where('barcode', 'like', '%' . $term . '%');
                    })
                    ->orWhereHas('variants', function ($varQuery) use ($term) {
                        $varQuery->where('is_active', true)
                            ->where(function ($sub) use ($term) {
                                $sub->where('sku', 'like', '%' . $term . '%')
                                    ->orWhere('barcode', 'like', '%' . $term . '%')
                                    ->orWhere('variant_label', 'like', '%' . $term . '%');
                            });
                    });
            })
            ->take($this->how_many)
            ->get();
    }

    public function loadMore()
    {
        $this->how_many += 5;
        $this->updatedQuery();
    }

    public function resetQuery()
    {
        $this->query = '';
        $this->how_many = 8;
        $this->search_results = Collection::empty();
    }

    public function selectProduct($productId)
    {
        $id = is_array($productId) ? (int) ($productId['id'] ?? 0) : (int) $productId;
        $product = Product::with(['units', 'activeVariants'])->find($id);
        if ($product) {
            $this->emit('productSelected', $product->toArray());
        }
    }
}
