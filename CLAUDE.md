# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Overview

A fork of **Triangle POS** (Laravel 10, PHP 8.1+) customized for a Vietnamese shop ("nhadom"). The UI strings in customized parts are Vietnamese, and timestamps in the POS sale flow use `Asia/Ho_Chi_Minh`. The stack mixes server-rendered Blade + CoreUI/Bootstrap 4 + jQuery, Livewire 2 components, Yajra DataTables, and one Vue 3 component for the POS screen.

## Commands

```bash
composer install && npm install
cp .env.example .env && php artisan key:generate   # MySQL; DB_DATABASE=nhadom
php artisan migrate --seed       # runs core + module migrations; seeds permissions, super admin, currency, settings, products
php artisan storage:link
php artisan serve                # http://127.0.0.1:8000
npm run dev                      # Vite dev server
npm run build                    # Vite production build -> public/build (committed to git)
php artisan test                 # or vendor/bin/phpunit
php artisan test --filter=ExampleTest
php artisan module:list          # nwidart/laravel-modules commands (module:make, module:migrate, module:seed ...)
```

Default login after seeding: `super.admin@test.com` / `12345678`. Registration is disabled (`Auth::routes(['register' => false])`).

Tests are only the Laravel stubs in `tests/`, and phpunit.xml does not configure a test DB (the sqlite lines are commented out), so tests run against the `.env` database.

PDFs (sale/quotation prints) use Laravel Snappy with the bundled `h4cc/wkhtmltopdf-amd64` binary. It works on Linux without extra setup.

## Architecture

### Modular monolith (nwidart/laravel-modules)
Most business logic lives in `Modules/<Name>/` (namespace `Modules\<Name>\`), not in `app/`. Modules: Product, Upload, User, Adjustment, Expense, People (customers/suppliers), Currency, Setting (settings + units), Sale (includes POS), Purchase, SalesReturn, PurchasesReturn, Quotation, Reports. A module is enabled in `modules_statuses.json`.

Each module follows the same layout: `Entities/` (Eloquent models), `Http/Controllers`, `Http/Requests`, `DataTables/`, `Database/Migrations` + `Seeders`, `Routes/web.php` (loaded by the module's `Providers/RouteServiceProvider` within the `web` group, using string `Controller@method` syntax), and `Resources/views` referenced as `<alias>::view` (e.g. `sale::pos.index`). The per-module `webpack.mix.js`/`package.json` files are unused scaffolding. All frontend assets build from the root `vite.config.js`.

`app/` holds only the shell: auth, `HomeController` (dashboard and chart endpoints), layouts in `resources/views/layouts`, and all **Livewire components** (`app/Http/Livewire/*` with views in `resources/views/livewire/*`). These include the product search/cart used by sale, purchase, and quotation forms, plus the report pages.

### Conventions that span modules
- **Money is stored as integers ×100.** Controllers multiply by 100 on write. Entities divide by 100 in `get*Attribute` accessors (Product uses both set/get mutators for `product_cost`/`product_price`). Keep both sides consistent when adding monetary columns.
- **Reference numbers** are generated in each entity's `boot()` `creating` hook via `make_reference_id('SL', $id)` etc.
- **Global helpers** live in `app/Helpers/helpers.php` (composer `files` autoload): `settings()` (cached `Setting` row; clear the `settings` cache after changing it), `format_currency()` (customized to 0 decimals with the symbol suffixed, for VND), `make_reference_id()`, `array_merge_numeric_values()`.
- **Authorization** uses spatie/laravel-permission. Controllers guard actions with `abort_if(Gate::denies('<permission>'), 403)`, and the sidebar uses `@can`. Permission names are defined in `Modules/User/Database/Seeders/PermissionsTableSeeder.php`, so add new permissions there.
- **Cart state** for the Livewire forms uses `anayarojo/shoppingcart` (`Cart::instance('sale'|'purchase'|...)`).
- Index pages use Yajra DataTables classes in each module's `DataTables/` folder, rendered with `$dataTable->render(...)`. Flash messages use `toast()` from realrashid/sweet-alert. Product images use spatie/laravel-medialibrary (`images` collection), with uploads staged via the Upload module/dropzone.

### POS screen (customized, Vue 3)
`/app/pos` → `Modules/Sale/Http/Controllers/PosController@index` → `sale::pos.index` → Livewire `pos.product-list`. That component computes discounted prices and renders `<div id="app"><pos ...></div>`, passing products and categories as props. `resources/js/app.js` mounts the Vue app on `#app`, and `resources/components/Pos.vue` holds the whole POS UI: cart persisted in `localStorage`, responsive layouts via `matchMedia`, checkout modal, and an html2canvas receipt copy.

Checkout posts JSON to **`/store-sale` → `SaleController@storeSale`**, not `PosController@store` (that is the original Livewire checkout path, now commented out in the view). `storeSale` always uses customer id 1 and marks the sale Paid. Unlike `PosController@store`, it does **not** decrement `product_quantity`.

### Frontend build
Vite inputs: `resources/sass/app.scss`, `resources/js/app.js`, `resources/js/chart-config.js`, included via `@vite` in `resources/views/includes/main-css.blade.php` / `main-js.blade.php`. CoreUI comes from npm (imported in `app.js`). jQuery, DataTables, and pdfmake load from CDNs in `main-js.blade.php`, so jQuery is a global, not an import (Pos.vue uses `$` directly). Other vendor scripts, such as select2 and dropzone, are served from `public/js`. **`public/build/` is committed**, so after changing Vue/JS/SCSS, run `npm run build` and commit the regenerated assets. The repo also contains stray `.zip` backups (`app/Http.zip`, `Modules/Sale.zip`, `public/build.zip`, etc.), which are not used by the app.
