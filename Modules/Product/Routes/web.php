<?php

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
*/

Route::group(['middleware' => 'auth'], function () {
    // Print Barcode
    Route::get('/products/print-barcode', 'BarcodeController@printBarcode')->name('barcode.print');
    Route::match(['get', 'post'], '/products/print-barcode/sheet', 'BarcodeController@renderSheet')->name('barcode.sheet');

    // Excel Import & Export for Products
    Route::get('/products/import', 'ProductExcelController@index')->name('products.import.index');
    Route::get('/products/import/template', 'ProductExcelController@template')->name('products.import.template');
    Route::post('/products/import/preview', 'ProductExcelController@preview')->name('products.import.preview');
    Route::post('/products/import/commit', 'ProductExcelController@commit')->name('products.import.commit');
    Route::get('/products/export', 'ProductExcelController@export')->name('products.export');

    // Stock Card (Thẻ kho)
    Route::get('/products/stock-card', 'StockCardController@index')->name('products.stock-card.index');
    Route::get('/products/{product}/stock-card', 'StockCardController@show')->name('products.stock-card');

    // Price Lists (Bảng giá / Giá sỉ)
    Route::resource('price-lists', 'PriceListController')->except('show');

    // Product CRUD & Online Storefront Toggle
    Route::patch('/products/{product}/toggle-online', 'ProductController@toggleOnline')->name('products.toggle-online');
    Route::resource('products', 'ProductController');

    // Product Category
    Route::resource('product-categories', 'CategoriesController')->except('create', 'show');
});
