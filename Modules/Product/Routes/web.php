<?php

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
*/

Route::group(['middleware' => 'auth'], function () {
    //Print Barcode
    Route::get('/products/print-barcode', 'BarcodeController@printBarcode')->name('barcode.print');
    //Stock Card (Thẻ kho)
    Route::get('/products/stock-card', 'StockCardController@index')->name('products.stock-card.index');
    Route::get('/products/{product}/stock-card', 'StockCardController@show')->name('products.stock-card');
    //Product
    Route::resource('products', 'ProductController');
    //Product Category
    Route::resource('product-categories', 'CategoriesController')->except('create', 'show');
});
