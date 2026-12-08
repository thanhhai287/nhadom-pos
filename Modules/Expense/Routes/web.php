<?php

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Module Chi phí cũ đã ngừng ghi (T22): mọi khoản chi được lập bằng Phiếu chi trên Sổ quỹ để
| luôn khớp số dư quỹ và báo cáo. Chỉ giữ lại trang xem danh sách (chỉ đọc) để tra cứu dữ liệu cũ;
| dữ liệu cũ được chuyển sang Sổ quỹ bằng lệnh `php artisan cashbook:migrate-expenses`.
|
*/

Route::group(['middleware' => 'auth'], function () {
    Route::get('/expenses', 'ExpenseController@index')->name('expenses.index');
});
