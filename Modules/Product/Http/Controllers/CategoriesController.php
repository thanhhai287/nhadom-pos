<?php

namespace Modules\Product\Http\Controllers;

use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Modules\Product\Entities\Category;
use Modules\Product\DataTables\ProductCategoriesDataTable;
use Modules\Product\Http\Requests\StoreCategoryRequest;
use Modules\Product\Http\Requests\UpdateCategoryRequest;
use Modules\Setting\Entities\TaxIndustryGroup;

class CategoriesController extends Controller
{
    public $category;

    public function index(ProductCategoriesDataTable $dataTable) {
        abort_if(Gate::denies('access_product_categories'), 403);

        return $dataTable->render('product::categories.index');
    }


    public function store(StoreCategoryRequest $request) {
        abort_if(Gate::denies('access_product_categories'), 403);

        $validated = $request->validated();

        Category::create([
            'category_code' => $validated['category_code'],
            'category_name' => $validated['category_name'],
            'tax_industry_group_id' => $validated['tax_industry_group_id'] ?? null,
        ]);

        toast('Đã tạo danh mục sản phẩm!', 'success');

        return redirect()->back();
    }


    public function edit($id) {
        abort_if(Gate::denies('access_product_categories'), 403);

        $category = Category::findOrFail($id);
        $taxIndustryGroups = Schema::hasTable('tax_industry_groups')
            ? TaxIndustryGroup::query()
                ->where(function ($q) use ($category) {
                    $q->where('is_active', true);
                    if (!empty($category->tax_industry_group_id)) {
                        $q->orWhere('id', $category->tax_industry_group_id);
                    }
                })
                ->orderByDesc('is_default')
                ->orderBy('code')
                ->get()
            : collect();

        return view('product::categories.edit', compact('category', 'taxIndustryGroups'));
    }


    public function update(UpdateCategoryRequest $request, $id) {
        abort_if(Gate::denies('access_product_categories'), 403);

        $validated = $request->validated();

        Category::findOrFail($id)->update([
            'category_code' => $validated['category_code'],
            'category_name' => $validated['category_name'],
            'tax_industry_group_id' => $validated['tax_industry_group_id'] ?? null,
        ]);

        toast('Đã cập nhật danh mục sản phẩm!', 'info');

        return redirect()->route('product-categories.index');
    }


    public function destroy($id) {
        abort_if(Gate::denies('access_product_categories'), 403);

        $category = Category::findOrFail($id);

        if ($category->products()->exists()) {
            return back()->withErrors('Can\'t delete because there are products associated with this category.');
        }

        $category->delete();

        toast('Product Category Deleted!', 'warning');

        return redirect()->route('product-categories.index');
    }


}
