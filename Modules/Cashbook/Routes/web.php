<?php

use Illuminate\Support\Facades\Route;

Route::group(['middleware' => 'auth'], function () {
    Route::get('/cashbook', 'CashbookController@index')->name('cashbook.index');
    Route::post('/cashbook/vouchers', 'CashbookController@storeVoucher')->name('cashbook.vouchers.store');
    Route::post('/cashbook/transfers', 'CashbookController@storeTransfer')->name('cashbook.transfers.store');
    Route::post('/cashbook/vouchers/{voucher}/void', 'CashbookController@voidVoucher')->name('cashbook.vouchers.void');
    Route::get('/cashbook/vouchers/{voucher}/print', 'CashbookController@printVoucher')->name('cashbook.vouchers.print');

    Route::get('/cashbook/accounts', 'CashAccountController@index')->name('cashbook.accounts.index');
    Route::post('/cashbook/accounts', 'CashAccountController@store')->name('cashbook.accounts.store');
    Route::patch('/cashbook/accounts/{account}', 'CashAccountController@update')->name('cashbook.accounts.update');
});
