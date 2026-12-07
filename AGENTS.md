---
description: Project architecture, commands, conventions, and gotchas for Nha Dom POS (Laravel 10 + Vue 3 / Livewire 2 modular monolith).
---

# AGENTS.md — Nha Dom POS

## Overview

**Nha Dom POS** is a fork of **Triangle POS** (Laravel 10, PHP 8.1+/8.2) customized for a Vietnamese retail shop. Customized UI flows use Vietnamese strings and explicit `Asia/Ho_Chi_Minh` timestamps. The frontend combines server-rendered Blade + CoreUI 3 / Bootstrap 4 + jQuery, Livewire 2 components, Yajra DataTables, and a Vue 3 POS screen (`resources/components/Pos.vue`).

## Local Development & Commands

PHP, Composer, Nginx, and MySQL run in rootless **Podman Compose** (`compose.yaml`), while Node/Vite runs natively on the host:

- **`app`** (`nhadom-pos-app`): PHP 8.2-FPM + Composer 2 (`userns_mode: keep-id`, UID `1000:1000`)
- **`web`** (`nhadom-pos-web`): Nginx 1.27 serving `http://127.0.0.1:8000`
- **`db`** (`nhadom-pos-db`): MySQL 8.0 on `127.0.0.1:3306` (`DB_DATABASE=nhadom`, `DB_USERNAME=nhadom`, `DB_PASSWORD=secret`)

```bash
# Container lifecycle (requires user socket: systemctl --user enable --now podman.socket)
podman compose up -d
podman compose down

# Backend commands (run inside the app container)
podman compose exec app composer install
podman compose exec app php artisan migrate --seed
podman compose exec app php artisan module:seed People   # seeds customers/suppliers (ID 1 required by POS)
podman compose exec app php artisan storage:link
podman compose exec app php artisan module:list          # nwidart/laravel-modules CLI
podman compose exec app php artisan test                 # or --filter=ExampleTest

# Frontend assets (run on host with Node/npm)
npm install
npm run dev                                              # Vite HMR dev server
npm run build                                            # Builds into public/build/ (committed to git)
```

- **Default login**: `super.admin@test.com` / `12345678` (self-registration is disabled via `Auth::routes(['register' => false])`).

## Architecture

### Modular Monolith (`nwidart/laravel-modules`)
Business domains live in `Modules/<Name>/` (namespace `Modules\<Name>\`), enabled via `modules_statuses.json`:
`Adjustment`, `Currency`, `Expense`, `People`, `Product`, `Purchase`, `PurchasesReturn`, `Quotation`, `Reports`, `Sale`, `SalesReturn`, `Setting`, `Upload`, `User`.

Each module follows a consistent layout:
- `Entities/` — Eloquent models
- `Http/Controllers/` & `Http/Requests/` — Controllers and form requests
- `DataTables/` — Yajra DataTables definitions rendered via `$dataTable->render(...)`
- `Database/Migrations/` & `Database/Seeders/` (+ `Database/factories/`)
- `Routes/web.php` — Loaded in the `web` middleware group using string `'Controller@method'` syntax
- `Resources/views/` — Referenced by lowercase module alias (e.g., `sale::pos.index`)

> Ignore per-module `webpack.mix.js` and `package.json` files (unused module scaffolding) and stray `.zip` backups (`app/Http.zip`, `Modules/Sale.zip`, `public/build.zip`, etc.). All frontend bundling goes through the root `vite.config.js`.

### Core Shell (`app/` & `resources/`)
- `app/Http/Controllers/HomeController.php` — Dashboard metrics, profit/revenue aggregations, and AJAX chart endpoints.
- `app/Http/Livewire/` & `resources/views/livewire/` — All Livewire 2 components (product search, cart tables for sale/purchase/quotation forms, POS product loader, and reports).
- `app/Helpers/helpers.php` — Autoloaded global helpers: `settings()`, `format_currency()`, `make_reference_id()`, `array_merge_numeric_values()`.

## Conventions & Critical Gotchas

- **Monetary columns are stored as integers `× 100`**:
  - Controllers multiply amounts by `100` on write; Eloquent entities divide by `100` in `get*Attribute` accessors.
  - Note the asymmetry: `Modules\Product\Entities\Product` defines **both** `set*Attribute` (`* 100`) and `get*Attribute` (`/ 100`) mutators for `product_cost` and `product_price`, whereas `Sale`, `SaleDetails`, `Purchase`, etc. define **only** `get*Attribute` (`/ 100`) and expect controllers to multiply by `100` explicitly. Always check the target entity before reading/writing money fields.
- **Currency & settings cache**:
  - `settings()` caches the first `Setting` row for 24 hours under cache key `'settings'`; clear it (`Cache::forget('settings')`) when modifying settings.
  - `format_currency()` formats numbers with `0` decimals and suffixes the symbol (VND style).
- **POS screen & checkout flow (`/app/pos`)**:
  - `GET /app/pos` → `PosController@index` → `sale::pos.index` → Livewire `pos.product-list` → mounts Vue 3 `<pos>` (`resources/components/Pos.vue`, mounted by `resources/js/app.js`). Cart state is stored in `localStorage`.
  - Checkout posts JSON to **`POST /store-sale` → `SaleController@storeSale`** (not `PosController@store`, which is the commented-out Livewire checkout).
  - **`Customer::findOrFail(1)` requirement**: Both `SaleController@storeSale` and `SaleController@update` hardcode `customer_id = 1` and call `Customer::findOrFail(1)`. `DatabaseSeeder` does **not** seed customers, so ensure at least one customer with `id = 1` exists (e.g., `php artisan module:seed People`). Also note `storeSale` marks sales `Completed`/`Paid` without decrementing `product_quantity`.
- **Frontend build & globals**:
  - Vite entrypoints: `resources/sass/app.scss`, `resources/js/app.js`, `resources/js/chart-config.js`.
  - jQuery, DataTables, and pdfmake are loaded via CDNs in `resources/views/includes/main-js.blade.php` (`$` is a global used directly in `Pos.vue`, not an npm import).
  - **`public/build/` is tracked in git**: run `npm run build` after any Vue/JS/SCSS change so committed production assets stay in sync.
- **MySQL 8 `ONLY_FULL_GROUP_BY`**:
  - `HomeController` uses raw SQL `GROUP BY` queries written for non-strict MariaDB. `config/database.php` defaults `'strict' => env('DB_STRICT', false)` so MySQL 8 runs cleanly. Write new queries to be `ONLY_FULL_GROUP_BY`-compliant regardless.
- **Snappy PDF (`wkhtmltopdf`)**:
  - `config/snappy.php` falls back to `'C:\\wkhtmltopdf\\bin\\wkhtmltopdf.exe'` when `WKHTML_PDF_BINARY` is unset. Keep `WKHTML_PDF_BINARY=/var/www/html/vendor/h4cc/wkhtmltopdf-amd64/bin/wkhtmltopdf-amd64` in `.env` on Linux/containers.
- **Permissions, Carts, Alerts, Media**:
  - Authorization uses `spatie/laravel-permission` (`abort_if(Gate::denies('<permission>'), 403)` in controllers, `@can` in Blade). Register new permissions in `Modules/User/Database/Seeders/PermissionsTableSeeder.php`.
  - Non-POS forms store server-side carts via `anayarojo/shoppingcart` (`Cart::instance('sale'|'purchase'|...)`).
  - Flash notifications use `toast()` (`realrashid/sweet-alert`); product images use `spatie/laravel-medialibrary` (`images` collection) staged through `Modules/Upload` + Dropzone.
- **Testing caution**:
  - `phpunit.xml` leaves SQLite `:memory:` commented out, so `php artisan test` connects to the `.env` MySQL database. Do not use `RefreshDatabase` without configuring a separate test database first.
