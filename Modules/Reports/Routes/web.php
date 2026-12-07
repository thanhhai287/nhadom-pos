<?php

use Illuminate\Support\Facades\Route;

Route::group(['middleware' => 'auth'], function () {
    // 4 Core Reports (T28)
    Route::get('/reports/end-of-day', 'ReportsController@endOfDay')
        ->name('reports.end-of-day');
    Route::get('/reports/end-of-day/export', 'ReportsController@exportEndOfDay')
        ->name('reports.end-of-day.export');

    Route::get('/reports/sales', 'ReportsController@sales')
        ->name('reports.sales');
    Route::get('/reports/sales/export', 'ReportsController@exportSales')
        ->name('reports.sales.export');

    Route::get('/reports/profit-loss', 'ReportsController@profitLoss')
        ->name('reports.profit-loss');
    Route::get('/reports/profit-loss/export', 'ReportsController@exportProfitLoss')
        ->name('reports.profit-loss.export');

    Route::get('/reports/inventory-movement', 'ReportsController@inventoryMovement')
        ->name('reports.inventory-movement');
    Route::get('/reports/inventory-movement/export', 'ReportsController@exportInventoryMovement')
        ->name('reports.inventory-movement.export');

    // Tax Revenue by Industry Group Report (T30)
    Route::get('/reports/tax-revenue', 'ReportsController@taxRevenue')
        ->name('reports.tax-revenue');
    Route::get('/reports/tax-revenue/export', 'ReportsController@exportTaxRevenue')
        ->name('reports.tax-revenue.export');

    // Household Business Ledger Framework (LedgerTemplate - T31)
    Route::get('/reports/hkd-ledger', 'ReportsController@hkdLedger')
        ->name('reports.hkd-ledger');
    Route::get('/reports/hkd-ledger/export', 'ReportsController@exportHkdLedger')
        ->name('reports.hkd-ledger.export');
    Route::get('/reports/hkd-ledger/pdf', 'ReportsController@pdfHkdLedger')
        ->name('reports.hkd-ledger.pdf');
    Route::get('/reports/hkd-ledger/print', 'ReportsController@printHkdLedger')
        ->name('reports.hkd-ledger.print');
    Route::get('/reports/hkd-ledger/tax-declaration-export', 'ReportsController@exportTaxDeclarationSummary')
        ->name('reports.hkd-ledger.tax-declaration-export');

    // Legacy Report Routes (Gate-checked & redirected / Vietnameseized)
    Route::get('/profit-loss-report', 'ReportsController@profitLossReport')
        ->name('profit-loss-report.index');
    Route::get('/payments-report', 'ReportsController@paymentsReport')
        ->name('payments-report.index');
    Route::get('/sales-report', 'ReportsController@salesReport')
        ->name('sales-report.index');
    Route::get('/purchases-report', 'ReportsController@purchasesReport')
        ->name('purchases-report.index');
    Route::get('/sales-return-report', 'ReportsController@salesReturnReport')
        ->name('sales-return-report.index');
    Route::get('/purchases-return-report', 'ReportsController@purchasesReturnReport')
        ->name('purchases-return-report.index');
});
