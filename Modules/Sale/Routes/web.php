<?php

// Public signed bank webhook endpoint (exempt from auth and CSRF, rate-limited)
Route::post('/webhooks/bank/{provider}', 'BankWebhookController@handle')
    ->middleware('throttle:60,1')
    ->name('webhooks.bank.handle');

Route::group(['middleware' => 'auth'], function () {

    //POS
    Route::get('/app/pos', 'PosController@index')->name('app.pos.index');
    Route::post('/app/pos', 'PosController@store')->name('app.pos.store');
    Route::get('/app/pos/products', 'PosCatalogController@products')->name('app.pos.products');
    Route::get('/app/pos/categories', 'PosCatalogController@categories')->name('app.pos.categories');
    Route::post('/app/pos/checkout', 'PosCheckoutController@store')->name('app.pos.checkout');
    Route::get('/app/pos/payment-status/{paymentRef}', 'BankWebhookController@paymentStatus')->name('app.pos.payment-status');

    // Direct browser receipt printing (K57 / K80 / A4)
    Route::get('/sales/{sale}/receipt', 'SaleReceiptController@show')->name('sales.receipt');

    //Generate PDF (legacy compatibility)
    Route::get('/sales/pdf/{id}', function ($id) {
        $sale = \Modules\Sale\Entities\Sale::findOrFail($id);
        $customer = \Modules\People\Entities\Customer::findOrFail($sale->customer_id);

        $pdf = \PDF::loadView('sale::print', [
            'sale' => $sale,
            'customer' => $customer,
        ])->setPaper('a4');

        return $pdf->stream('sale-'. $sale->reference .'.pdf');
    })->name('sales.pdf');

    Route::get('/sales/pos/pdf/{id}', function ($id) {
        $sale = \Modules\Sale\Entities\Sale::findOrFail($id);

        $pdf = \PDF::loadView('sale::print-pos', [
            'sale' => $sale,
        ])->setPaper('a7')
            ->setOption('margin-top', 8)
            ->setOption('margin-bottom', 8)
            ->setOption('margin-left', 5)
            ->setOption('margin-right', 5);

        return $pdf->stream('sale-'. $sale->reference .'.pdf');
    })->name('sales.pos.pdf');

    //Sales
    Route::resource('sales', 'SaleController');

    //Payments
    Route::get('/sale-payments/{sale_id}', 'SalePaymentsController@index')->name('sale-payments.index');
    Route::get('/sale-payments/{sale_id}/create', 'SalePaymentsController@create')->name('sale-payments.create');
    Route::post('/sale-payments/store', 'SalePaymentsController@store')->name('sale-payments.store');
    Route::get('/sale-payments/{sale_id}/edit/{salePayment}', 'SalePaymentsController@edit')->name('sale-payments.edit');
    Route::patch('/sale-payments/update/{salePayment}', 'SalePaymentsController@update')->name('sale-payments.update');
    Route::delete('/sale-payments/destroy/{salePayment}', 'SalePaymentsController@destroy')->name('sale-payments.destroy');

    // @deprecated Use route('app.pos.checkout') (POST /app/pos/checkout) instead.
    Route::post('/store-sale', 'PosCheckoutController@storeLegacy')->name('store-sale');
});
