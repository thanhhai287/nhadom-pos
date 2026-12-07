<?php

namespace Modules\Sale\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Database\Eloquent\Factory;

class SaleServiceProvider extends ServiceProvider
{
    /**
     * @var string $moduleName
     */
    protected $moduleName = 'Sale';

    /**
     * @var string $moduleNameLower
     */
    protected $moduleNameLower = 'sale';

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

        \Illuminate\Support\Facades\View::composer(['layouts.header', 'layouts.menu'], static function ($view): void {
            $count = 0;
            if (auth()->check() && \Illuminate\Support\Facades\Gate::allows('access_online_orders')) {
                $count = app(\Modules\Sale\Services\OnlineOrderService::class)->countPendingOrders();
            }
            $view->with('pendingOnlineOrdersCount', $count);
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

        $this->app->bind(
            \Modules\Sale\Contracts\EInvoiceProvider::class,
            \Modules\Sale\Services\EInvoice\ConfigurableHttpEInvoiceAdapter::class
        );

        $this->app->bind(
            \Modules\Sale\Contracts\ShippingProvider::class,
            static function ($app): \Modules\Sale\Contracts\ShippingProvider {
                $default = strtolower(trim((string) config('services.shipping.default', 'ghn')));

                return $default === \Modules\Sale\Entities\Shipment::PROVIDER_GHTK
                    ? $app->make(\Modules\Sale\Services\Shipping\GhtkShippingAdapter::class)
                    : $app->make(\Modules\Sale\Services\Shipping\GhnShippingAdapter::class);
            }
        );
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
