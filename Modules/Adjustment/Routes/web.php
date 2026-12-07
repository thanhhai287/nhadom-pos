<?php

/*
|--------------------------------------------------------------------------
| Web Routes — Inventory Adjustments, Stocktakes & Write-offs
|--------------------------------------------------------------------------
*/

Route::group(['middleware' => 'auth'], function () {
    // Legacy Product Adjustments
    Route::resource('adjustments', 'AdjustmentController');

    // Stocktakes (Kiểm kho)
    Route::get('/stocktakes', 'StocktakeController@index')->name('stocktakes.index');
    Route::get('/stocktakes/create', 'StocktakeController@create')->name('stocktakes.create');
    Route::post('/stocktakes', 'StocktakeController@store')->name('stocktakes.store');
    Route::get('/stocktakes/{stocktake}', 'StocktakeController@show')->name('stocktakes.show');
    Route::patch('/stocktakes/{stocktake}', 'StocktakeController@update')->name('stocktakes.update');
    Route::delete('/stocktakes/{stocktake}', 'StocktakeController@destroy')->name('stocktakes.destroy');
    Route::post('/stocktakes/{stocktake}/scan', 'StocktakeController@scan')->name('stocktakes.scan');
    Route::post('/stocktakes/{stocktake}/items', 'StocktakeController@addItem')->name('stocktakes.items.store');
    Route::patch('/stocktakes/{stocktake}/items/{item}', 'StocktakeController@updateItem')->name('stocktakes.items.update');
    Route::delete('/stocktakes/{stocktake}/items/{item}', 'StocktakeController@removeItem')->name('stocktakes.items.destroy');
    Route::post('/stocktakes/{stocktake}/balance', 'StocktakeController@balance')->name('stocktakes.balance');
    Route::post('/stocktakes/{stocktake}/cancel', 'StocktakeController@cancel')->name('stocktakes.cancel');

    // Stock Write-offs (Xuất hủy)
    Route::get('/write-offs', 'StockWriteOffController@index')->name('write-offs.index');
    Route::get('/write-offs/create', 'StockWriteOffController@create')->name('write-offs.create');
    Route::post('/write-offs', 'StockWriteOffController@store')->name('write-offs.store');
    Route::get('/write-offs/{writeOff}', 'StockWriteOffController@show')->name('write-offs.show');
});
