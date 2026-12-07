<?php

// Public Online Storefront (/shop — T37)
Route::get('/shop', 'ShopController@index')->name('shop.index');
Route::get('/shop/locations/wards', 'ShopController@wards')->name('shop.locations.wards');
Route::post('/shop/orders', 'ShopController@storeOrder')
    ->middleware('throttle:shop-orders')
    ->name('shop.orders.store');
Route::get('/shop/orders/{public_token}', 'ShopController@orderSuccess')->name('shop.orders.show');

// Public signed bank webhook endpoint (exempt from auth and CSRF, rate-limited)
Route::post('/webhooks/bank/{provider}', 'BankWebhookController@handle')
    ->middleware('throttle:60,1')
    ->name('webhooks.bank.handle');

// Public signed shipping carrier webhook endpoint (T38: GHN / GHTK, exempt from auth and CSRF, rate-limited)
Route::post('/webhooks/shipping/{provider}', 'ShippingWebhookController@handle')
    ->middleware('throttle:60,1')
    ->name('webhooks.shipping.handle');

// Lightweight CSRF refresh endpoint for POS offline sync (returns 401 JSON when session expired)
Route::get('/app/pos/csrf-token', 'PosController@csrfToken')
    ->name('app.pos.csrf-token');

Route::group(['middleware' => 'auth'], function () {

    //POS
    Route::get('/app/pos', 'PosController@index')->name('app.pos.index');
    Route::get('/app/pos/customer-display', 'PosController@customerDisplay')->name('app.pos.customer-display');
    Route::post('/app/pos', 'PosController@store')->name('app.pos.store');
    Route::get('/app/pos/products', 'PosCatalogController@products')->name('app.pos.products');
    Route::get('/app/pos/categories', 'PosCatalogController@categories')->name('app.pos.categories');
    Route::get('/app/pos/price-lists', 'PosCatalogController@priceLists')->name('app.pos.price-lists');
    Route::get('/app/pos/promotions', 'PosCatalogController@promotions')->name('app.pos.promotions');
    Route::post('/app/pos/vouchers/validate', 'PosVoucherController@validateCode')->name('app.pos.vouchers.validate');
    Route::post('/app/pos/pricing/quote', 'PosCatalogController@quotePricing')->name('app.pos.pricing.quote');
    Route::post('/app/pos/checkout', 'PosCheckoutController@store')->name('app.pos.checkout');
    Route::get('/app/pos/payment-status/{paymentRef}', 'BankWebhookController@paymentStatus')->name('app.pos.payment-status');
    Route::get('/app/pos/shift/current', 'CashShiftController@currentJson')->name('app.pos.shift.current');
    Route::post('/app/pos/shift/open', 'CashShiftController@openJson')->name('app.pos.shift.open');
    Route::post('/app/pos/shift/{shift}/close', 'CashShiftController@closeJson')->name('app.pos.shift.close');

    // Promotions Management (T25)
    Route::get('/promotions', 'PromotionController@index')->name('promotions.index');
    Route::get('/promotions/create', 'PromotionController@create')->name('promotions.create');
    Route::post('/promotions', 'PromotionController@store')->name('promotions.store');
    Route::get('/promotions/{promotion}/edit', 'PromotionController@edit')->name('promotions.edit');
    Route::match(['put', 'patch'], '/promotions/{promotion}', 'PromotionController@update')->name('promotions.update');
    Route::patch('/promotions/{promotion}/toggle', 'PromotionController@toggle')->name('promotions.toggle');
    Route::delete('/promotions/{promotion}', 'PromotionController@destroy')->name('promotions.destroy');

    // Vouchers Management, Bulk Generation & Excel Export (T26)
    Route::get('/vouchers', 'VoucherController@index')->name('vouchers.index');
    Route::post('/vouchers', 'VoucherController@store')->name('vouchers.store');
    Route::post('/vouchers/bulk', 'VoucherController@generateBulk')->name('vouchers.bulk');
    Route::get('/vouchers/export', 'VoucherController@export')->name('vouchers.export');
    Route::match(['put', 'patch'], '/vouchers/{voucher}', 'VoucherController@update')->name('vouchers.update');
    Route::patch('/vouchers/{voucher}/toggle', 'VoucherController@toggle')->name('vouchers.toggle');
    Route::delete('/vouchers/{voucher}', 'VoucherController@destroy')->name('vouchers.destroy');

    // E-Invoices Management & End-of-Day Batch Issuance (T32)
    Route::get('/e-invoices', 'EInvoiceController@index')->name('einvoices.index');
    Route::post('/e-invoices/sales/{sale}/issue', 'EInvoiceController@issue')->name('einvoices.issue');
    Route::post('/e-invoices/batch-issue', 'EInvoiceController@batchIssue')->name('einvoices.batch-issue');
    Route::post('/e-invoices/{einvoice}/cancel', 'EInvoiceController@cancel')->name('einvoices.cancel');

    // Online Orders Management (T37)
    Route::get('/online-orders', 'OnlineOrderController@index')->name('online-orders.index');
    Route::get('/online-orders/{sale}', 'OnlineOrderController@show')->name('online-orders.show');
    Route::post('/online-orders/{sale}/confirm', 'OnlineOrderController@confirm')->name('online-orders.confirm');
    Route::post('/online-orders/{sale}/cancel', 'OnlineOrderController@cancel')->name('online-orders.cancel');
    Route::post('/online-orders/{sale}/complete', 'OnlineOrderController@complete')->name('online-orders.complete');

    // Shipments, Carrier Labels & COD Reconciliation (T38)
    Route::get('/shipments', 'ShipmentController@index')->name('shipments.index');
    Route::post('/shipments/quote', 'ShipmentController@quote')->name('shipments.quote');
    Route::post('/sales/{sale}/shipments/quote', 'ShipmentController@quote')->name('sales.shipments.quote');
    Route::post('/sales/{sale}/shipments', 'ShipmentController@store')->name('sales.shipments.store');
    Route::post('/shipments/{shipment}/sync', 'ShipmentController@sync')->name('shipments.sync');
    Route::post('/shipments/{shipment}/cancel', 'ShipmentController@cancel')->name('shipments.cancel');
    Route::get('/shipments/{shipment}/label', 'ShipmentController@label')->name('shipments.label');
    Route::post('/shipments/{shipment}/reconcile-cod', 'ShipmentController@reconcileCod')->name('shipments.reconcile-cod');

    // Cash Shifts Management & Handover Slips
    Route::get('/cash-shifts', 'CashShiftController@index')->name('cash-shifts.index');
    Route::post('/cash-shifts', 'CashShiftController@store')->name('cash-shifts.store');
    Route::get('/cash-shifts/{shift}', 'CashShiftController@show')->name('cash-shifts.show');
    Route::post('/cash-shifts/{shift}/close', 'CashShiftController@close')->name('cash-shifts.close');
    Route::get('/cash-shifts/{shift}/print', 'CashShiftController@print')->name('cash-shifts.print');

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
