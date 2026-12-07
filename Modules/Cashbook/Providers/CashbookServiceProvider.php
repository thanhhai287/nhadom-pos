<?php

namespace Modules\Cashbook\Providers;

use Illuminate\Support\ServiceProvider;
use Modules\Cashbook\Console\MigrateExpensesToCashbookCommand;
use Modules\Cashbook\Services\CashbookPaymentSyncService;
use Modules\Purchase\Entities\Purchase;
use Modules\Purchase\Entities\PurchasePayment;
use Modules\PurchasesReturn\Entities\PurchaseReturn;
use Modules\PurchasesReturn\Entities\PurchaseReturnPayment;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\SalePayment;
use Modules\SalesReturn\Entities\SaleReturn;
use Modules\SalesReturn\Entities\SaleReturnPayment;

class CashbookServiceProvider extends ServiceProvider
{
    protected $moduleName = 'Cashbook';

    protected $moduleNameLower = 'cashbook';

    public function boot(): void
    {
        $this->registerConfig();
        $this->registerViews();
        $this->loadMigrationsFrom(module_path($this->moduleName, 'Database/Migrations'));
        $this->commands([
            MigrateExpensesToCashbookCommand::class,
        ]);

        $this->registerPaymentHooks();
    }

    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
    }

    protected function registerPaymentHooks(): void
    {
        SalePayment::created(static function (SalePayment $payment): void {
            app(CashbookPaymentSyncService::class)->syncSalePayment($payment);
        });
        SalePayment::updated(static function (SalePayment $payment): void {
            app(CashbookPaymentSyncService::class)->syncSalePayment($payment);
        });
        SalePayment::deleted(static function (SalePayment $payment): void {
            app(CashbookPaymentSyncService::class)->deleteSalePayment($payment);
        });
        Sale::deleting(static function (Sale $sale): void {
            app(CashbookPaymentSyncService::class)->handleSaleDeleting($sale);
        });

        PurchasePayment::created(static function (PurchasePayment $payment): void {
            app(CashbookPaymentSyncService::class)->syncPurchasePayment($payment);
        });
        PurchasePayment::updated(static function (PurchasePayment $payment): void {
            app(CashbookPaymentSyncService::class)->syncPurchasePayment($payment);
        });
        PurchasePayment::deleted(static function (PurchasePayment $payment): void {
            app(CashbookPaymentSyncService::class)->deletePurchasePayment($payment);
        });
        Purchase::deleting(static function (Purchase $purchase): void {
            app(CashbookPaymentSyncService::class)->handlePurchaseDeleting($purchase);
        });

        SaleReturnPayment::created(static function (SaleReturnPayment $payment): void {
            app(CashbookPaymentSyncService::class)->syncSaleReturnPayment($payment);
        });
        SaleReturnPayment::updated(static function (SaleReturnPayment $payment): void {
            app(CashbookPaymentSyncService::class)->syncSaleReturnPayment($payment);
        });
        SaleReturnPayment::deleted(static function (SaleReturnPayment $payment): void {
            app(CashbookPaymentSyncService::class)->deleteSaleReturnPayment($payment);
        });
        SaleReturn::deleting(static function (SaleReturn $saleReturn): void {
            app(CashbookPaymentSyncService::class)->handleSaleReturnDeleting($saleReturn);
        });

        PurchaseReturnPayment::created(static function (PurchaseReturnPayment $payment): void {
            app(CashbookPaymentSyncService::class)->syncPurchaseReturnPayment($payment);
        });
        PurchaseReturnPayment::updated(static function (PurchaseReturnPayment $payment): void {
            app(CashbookPaymentSyncService::class)->syncPurchaseReturnPayment($payment);
        });
        PurchaseReturnPayment::deleted(static function (PurchaseReturnPayment $payment): void {
            app(CashbookPaymentSyncService::class)->deletePurchaseReturnPayment($payment);
        });
        PurchaseReturn::deleting(static function (PurchaseReturn $purchaseReturn): void {
            app(CashbookPaymentSyncService::class)->handlePurchaseReturnDeleting($purchaseReturn);
        });
    }

    protected function registerConfig(): void
    {
        $this->publishes([
            module_path($this->moduleName, 'Config/config.php') => config_path($this->moduleNameLower . '.php'),
        ], 'config');
        $this->mergeConfigFrom(
            module_path($this->moduleName, 'Config/config.php'),
            $this->moduleNameLower
        );
    }

    public function registerViews(): void
    {
        $viewPath = resource_path('views/modules/' . $this->moduleNameLower);
        $sourcePath = module_path($this->moduleName, 'Resources/views');

        $this->publishes([
            $sourcePath => $viewPath,
        ], ['views', $this->moduleNameLower . '-module-views']);

        $this->loadViewsFrom(array_merge($this->getPublishableViewPaths(), [$sourcePath]), $this->moduleNameLower);
    }

    private function getPublishableViewPaths(): array
    {
        $paths = [];
        foreach (\Config::get('view.paths') as $path) {
            if (is_dir($path . '/modules/' . $this->moduleNameLower)) {
                $paths[] = $path . '/modules/' . $this->moduleNameLower;
            }
        }
        return $paths;
    }
}
