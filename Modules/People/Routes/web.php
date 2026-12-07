<?php

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
*/

// Public Signed Customer Debt Statement with VietQR (no sequential IDs; HMAC-signed + 7-day expiry)
Route::get('/cong-no/{token}', 'PublicCustomerDebtController@show')
    ->middleware('signed')
    ->where('token', '[A-Za-z0-9\-]{20,64}')
    ->name('public.customer-debt.show');

Route::group(['middleware' => 'auth'], function () {
    // Debt Management, Aging Report, FIFO Collection/Payment & Reminders (T23)
    Route::get('/debts', 'DebtController@index')->name('debts.index');
    Route::get('/debts/customers/{customer}', 'DebtController@showCustomer')->name('debts.customers.show');
    Route::post('/debts/customers/{customer}/collect', 'DebtController@collectCustomer')->name('debts.customers.collect');
    Route::post('/debts/customers/{customer}/adjust', 'DebtController@adjustCustomer')->name('debts.customers.adjust');
    Route::post('/debts/customers/{customer}/reminder', 'DebtController@reminder')->name('debts.customers.reminder');

    Route::get('/debts/suppliers/{supplier}', 'DebtController@showSupplier')->name('debts.suppliers.show');
    Route::post('/debts/suppliers/{supplier}/pay', 'DebtController@paySupplier')->name('debts.suppliers.pay');
    Route::post('/debts/suppliers/{supplier}/adjust', 'DebtController@adjustSupplier')->name('debts.suppliers.adjust');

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

    // Customer Groups (Nhóm khách hàng)
    Route::get('/customer-groups', 'CustomerGroupController@index')->name('customer-groups.index');
    Route::post('/customer-groups', 'CustomerGroupController@store')->name('customer-groups.store');
    Route::patch('/customer-groups/{customerGroup}', 'CustomerGroupController@update')->name('customer-groups.update');
    Route::delete('/customer-groups/{customerGroup}', 'CustomerGroupController@destroy')->name('customer-groups.destroy');

    // Customer Loyalty Manual Adjustment (T24)
    Route::post('/customers/{customer}/loyalty/adjust', 'CustomerLoyaltyController@adjust')->name('customers.loyalty.adjust');

    // Customers & Suppliers CRUD
    Route::resource('customers', 'CustomersController');
    Route::resource('suppliers', 'SuppliersController');
});
