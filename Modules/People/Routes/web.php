<?php

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
*/

Route::group(['middleware' => 'auth'], function () {
    // POS Customer & 2-Level Vietnam Location API
    Route::get('/app/pos/customers', 'PosCustomerController@index')->name('app.pos.customers.index');
    Route::post('/app/pos/customers', 'PosCustomerController@store')->name('app.pos.customers.store');
    Route::get('/app/pos/locations/provinces', 'PosCustomerController@provinces')->name('app.pos.locations.provinces');
    Route::get('/app/pos/locations/provinces/{code}/wards', 'PosCustomerController@wards')->name('app.pos.locations.wards');

    // Customers & Suppliers CRUD
    Route::resource('customers', 'CustomersController');
    Route::resource('suppliers', 'SuppliersController');
});
