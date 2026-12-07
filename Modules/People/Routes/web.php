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

    // Excel Import & Export for Customers
    Route::get('/customers/import', 'CustomerExcelController@index')->name('customers.import.index');
    Route::get('/customers/import/template', 'CustomerExcelController@template')->name('customers.import.template');
    Route::post('/customers/import/preview', 'CustomerExcelController@preview')->name('customers.import.preview');
    Route::post('/customers/import/commit', 'CustomerExcelController@commit')->name('customers.import.commit');
    Route::get('/customers/export', 'CustomerExcelController@export')->name('customers.export');

    // Customers & Suppliers CRUD
    Route::resource('customers', 'CustomersController');
    Route::resource('suppliers', 'SuppliersController');
});
