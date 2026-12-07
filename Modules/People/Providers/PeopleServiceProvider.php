<?php

namespace Modules\People\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Database\Eloquent\Factory;

class PeopleServiceProvider extends ServiceProvider
{
    /**
     * @var string $moduleName
     */
    protected $moduleName = 'People';

    /**
     * @var string $moduleNameLower
     */
    protected $moduleNameLower = 'people';

    /**
     * Boot the application events.
     *
     * @return void
     */
    public function boot()
    {
        $this->registerTranslations();
        $this->registerConfig();
        $this->registerViews();
        $this->loadMigrationsFrom(module_path($this->moduleName, 'Database/Migrations'));
        $this->commands([
            \Modules\People\Console\RecalculateDebtCommand::class,
            \Modules\People\Console\UpgradeCustomerGroupsCommand::class,
        ]);

        $this->registerDebtSyncHooks();
    }

    protected function registerDebtSyncHooks(): void
    {
        \Modules\Sale\Entities\Sale::saved(static function (\Modules\Sale\Entities\Sale $sale): void {
            $debtService = app(\Modules\People\Services\DebtService::class);
            if ($sale->customer_id) {
                $debtService->syncCustomerDebt((int) $sale->customer_id);
            }
            $origCustomerId = $sale->getOriginal('customer_id');
            if ($origCustomerId && (int) $origCustomerId !== (int) $sale->customer_id) {
                $debtService->syncCustomerDebt((int) $origCustomerId);
            }
        });

        \Modules\Sale\Entities\Sale::deleted(static function (\Modules\Sale\Entities\Sale $sale): void {
            if ($sale->customer_id) {
                app(\Modules\People\Services\DebtService::class)->syncCustomerDebt((int) $sale->customer_id);
            }
        });

        \Modules\Purchase\Entities\Purchase::saved(static function (\Modules\Purchase\Entities\Purchase $purchase): void {
            $debtService = app(\Modules\People\Services\DebtService::class);
            if ($purchase->supplier_id) {
                $debtService->syncSupplierDebt((int) $purchase->supplier_id);
            }
            $origSupplierId = $purchase->getOriginal('supplier_id');
            if ($origSupplierId && (int) $origSupplierId !== (int) $purchase->supplier_id) {
                $debtService->syncSupplierDebt((int) $origSupplierId);
            }
        });

        \Modules\Purchase\Entities\Purchase::deleted(static function (\Modules\Purchase\Entities\Purchase $purchase): void {
            if ($purchase->supplier_id) {
                app(\Modules\People\Services\DebtService::class)->syncSupplierDebt((int) $purchase->supplier_id);
            }
        });

        \Modules\People\Entities\DebtAdjustment::saved(static function (\Modules\People\Entities\DebtAdjustment $adj): void {
            $debtService = app(\Modules\People\Services\DebtService::class);
            if ($adj->adjustable_type === \Modules\People\Entities\Customer::class) {
                $debtService->syncCustomerDebt((int) $adj->adjustable_id);
            } elseif ($adj->adjustable_type === \Modules\People\Entities\Supplier::class) {
                $debtService->syncSupplierDebt((int) $adj->adjustable_id);
            }
        });

        \Modules\People\Entities\DebtAdjustment::deleted(static function (\Modules\People\Entities\DebtAdjustment $adj): void {
            $debtService = app(\Modules\People\Services\DebtService::class);
            if ($adj->adjustable_type === \Modules\People\Entities\Customer::class) {
                $debtService->syncCustomerDebt((int) $adj->adjustable_id);
            } elseif ($adj->adjustable_type === \Modules\People\Entities\Supplier::class) {
                $debtService->syncSupplierDebt((int) $adj->adjustable_id);
            }
        });
    }

    /**
     * Register the service provider.
     *
     * @return void
     */
    public function register()
    {
        $this->app->register(RouteServiceProvider::class);
    }

    /**
     * Register config.
     *
     * @return void
     */
    protected function registerConfig()
    {
        $this->publishes([
            module_path($this->moduleName, 'Config/config.php') => config_path($this->moduleNameLower . '.php'),
        ], 'config');
        $this->mergeConfigFrom(
            module_path($this->moduleName, 'Config/config.php'), $this->moduleNameLower
        );
    }

    /**
     * Register views.
     *
     * @return void
     */
    public function registerViews()
    {
        $viewPath = resource_path('views/modules/' . $this->moduleNameLower);

        $sourcePath = module_path($this->moduleName, 'Resources/views');

        $this->publishes([
            $sourcePath => $viewPath
        ], ['views', $this->moduleNameLower . '-module-views']);

        $this->loadViewsFrom(array_merge($this->getPublishableViewPaths(), [$sourcePath]), $this->moduleNameLower);
    }

    /**
     * Register translations.
     *
     * @return void
     */
    public function registerTranslations()
    {
        $langPath = resource_path('lang/modules/' . $this->moduleNameLower);

        if (is_dir($langPath)) {
            $this->loadTranslationsFrom($langPath, $this->moduleNameLower);
        } else {
            $this->loadTranslationsFrom(module_path($this->moduleName, 'Resources/lang'), $this->moduleNameLower);
        }
    }

    /**
     * Get the services provided by the provider.
     *
     * @return array
     */
    public function provides()
    {
        return [];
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
