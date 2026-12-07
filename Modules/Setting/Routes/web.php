<?php

Route::group(['middleware' => 'auth'], function () {
    // Mail Settings
    Route::patch('/settings/smtp', 'SettingController@updateSmtp')->name('settings.smtp.update');
    // VietQR Bank Settings
    Route::patch('/settings/vietqr', 'SettingController@updateVietQr')->name('settings.vietqr.update');
    // Receipt Print Settings
    Route::patch('/settings/receipt', 'SettingController@updateReceipt')->name('settings.receipt.update');
    // POS & Shift Operation Settings
    Route::patch('/settings/pos', 'SettingController@updatePos')->name('settings.pos.update');
    // Cashbook Payment Account Mapping Settings
    Route::patch('/settings/cashbook', 'SettingController@updateCashbook')->name('settings.cashbook.update');
    // Default Credit Limit Settings
    Route::patch('/settings/credit-limit', 'SettingController@updateCreditLimit')->name('settings.credit-limit.update');
    // Loyalty Points Settings (T24)
    Route::patch('/settings/loyalty', 'SettingController@updateLoyalty')->name('settings.loyalty.update');
    // General Settings
    Route::get('/settings', 'SettingController@index')->name('settings.index');
    Route::patch('/settings', 'SettingController@update')->name('settings.update');
    // Units
    Route::resource('units', 'UnitsController')->except('show');
});
