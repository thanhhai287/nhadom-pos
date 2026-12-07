---
description: Project architecture, commands, conventions, and invariants for Nha Dom POS (Laravel 10 + Vue 3 / Livewire 2 modular monolith for Vietnamese retail).
---

# AGENTS.md — Nha Dom POS

## Overview

**Nha Dom POS** is a comprehensive Vietnamese retail & omnichannel POS platform built on **Laravel 10 (PHP 8.2)**, `nwidart/laravel-modules`, Blade + CoreUI 3 / Bootstrap 4, Livewire 2, Yajra DataTables, and **Vue 3** (`<script setup>`) with **PWA / IndexedDB offline POS** (`resources/js/pos/`) and a public online storefront (`/shop`).

- **Timezone & Locale**: `Asia/Ho_Chi_Minh`, locale `vi` (`fallback_locale = en`, `faker_locale = vi_VN`). Always use `now()` without passing hardcoded timezone strings.
- **Brand & Design Tokens**: `resources/sass/_tokens.scss` (`--nd-primary: #0e873f`, self-hosted `@fontsource/be-vietnam-pro`, `44px` minimum touch targets, WCAG 2.1 AA contrast verified).

## Local Development & Commands

PHP, Composer, Nginx, and MySQL run in rootless **Podman Compose** (`compose.yaml`), while Node/Vite/Vitest run natively on the host:

- **`app`** (`nhadom-pos-app`): PHP 8.2-FPM + Composer 2 (`userns_mode: keep-id`, UID `1000:1000`)
- **`web`** (`nhadom-pos-web`): Nginx 1.27 serving `http://127.0.0.1:8000`
- **`db`** (`nhadom-pos-db`): MySQL 8.0 on `127.0.0.1:3306` (`nhadom` dev DB + `nhadom_test` isolated test DB, `DB_STRICT=true` / `ONLY_FULL_GROUP_BY` enabled)

```bash
# Container lifecycle (requires user socket: systemctl --user enable --now podman.socket)
podman compose up -d
podman compose down

# Backend & tests (test suite ALWAYS runs against isolated DB `nhadom_test`)
podman compose exec app php artisan migrate --seed
podman compose exec app php artisan test
podman compose exec app php artisan migrate:fresh --seed --env=testing
podman compose exec app php artisan ui:audit-vietnamese --strict
podman compose exec app php artisan stock:backfill-opening
podman compose exec app php artisan cashbook:migrate-expenses
podman compose exec app php artisan debt:recalculate
podman compose exec app php artisan loyalty:upgrade-groups

# Frontend tests & production assets (public/build/ is tracked in git)
npm run test:js                                          # Vitest suite (POS, tokens, offline queue, storefront)
npm run dev                                              # Vite HMR dev server
npm run build                                            # Builds into public/build/ + PWA service worker
```

- **Default login**: `super.admin@test.com` / `12345678` (seeded sample roles: `Super Admin`, `Quản lý`, `Thu ngân`, `Thủ kho`; walk-in customer `id = 1` `"Khách lẻ"` seeded idempotently).
- **Database safety**: **NEVER** run `migrate:fresh`, `db:wipe`, or `RefreshDatabase` against the `nhadom` dev/prod DB. Back up `nhadom` with `mysqldump` before running schema migrations in production.

## Architecture & Core Services

### Modular Monolith (`Modules/<Name>/`)
Enabled modules (`modules_statuses.json`):
`Adjustment` (includes Stocktakes & Write-offs), `Cashbook`, `Currency`, `Expense` (merged into Cashbook), `People` (Customers, Suppliers, Groups, Loyalty, AR/AP Debts, 2-tier 34-province 2025 VN locations), `Product` (Units, Variants, Price Lists, Barcodes, Stock Card), `Purchase`, `PurchasesReturn`, `Quotation`, `Reports` (End-of-Day, Sales 5D, P&L, Inventory XNT, Tax Summary, HKD `LedgerTemplate`), `Sale` (POS, Promotions, Vouchers, Cash Shifts, VietQR & Bank Webhooks, `EInvoiceProvider`, `/shop` Online Orders, `ShippingProvider`), `SalesReturn`, `Setting`, `Upload`, `User` (`PermissionCatalog`, sample roles, Activity Log).

### Mandatory Architectural Invariants
1. **Money (`BIGINT × 100`)**:
   - Every monetary column in MySQL MUST be `BIGINT` storing integer VND `× 100`.
   - Check each Eloquent entity's accessors/mutators before reading/writing (`Product` has both `set` `* 100` and `get` `/ 100` mutators on `product_cost`, `product_price`, `product_discount_amount`; transaction entities like `Sale`, `SaleDetails`, `Purchase`, `CashVoucher`, `Shipment` use `/ 100` accessors or explicit cents/VND conversions).
   - Never trust client-submitted prices, totals, or discounts — always recalculate server-side (`SaleService`, `PricingService`, `PromotionEngine`, `OnlineOrderService`).
2. **Inventory Single Source of Truth (`Modules\Product\Services\StockService`)**:
   - **ALL** stock changes MUST go through `StockService::move()` or `StockService::setTo()` inside `DB::transaction()` (which acquires `lockForUpdate()`, enforces `allow_negative_stock`, syncs `ProductVariant` + parent `Product` quantities, records `stock_movements`, and clears POS catalog cache).
3. **Cash Flow Single Source of Truth (`Modules\Cashbook\Services\CashbookService`)**:
   - **ALL** real money flows (`Cash`, `Bank Transfer`, `Card`, `E-Wallet`, COD settlements, debt collections/payments, operating expenses, internal transfers) go through `CashbookService` (`PT-` / `PC-` `cash_vouchers` with `SoftDeletes` and `affects_pnl`). Non-cash settlements (`Debt Credit`, `Points`) do **not** create cashbook vouchers.
4. **Security, Validation & RBAC**:
   - Every write endpoint requires a `FormRequest` and `abort_if(Gate::denies('<permission>'), 403)`.
   - Register any new permission in all 3 places: `PermissionsTableSeeder.php`, `Modules/User/Support/PermissionCatalog.php` (Vietnamese label & group), and `SampleRolesSeeder.php`.
   - Protect cost & profit visibility with `view_cost_and_profit` and `access_profit_loss_report` (`Thu ngân` and `Thủ kho` must never see `product_cost` or profit figures).
   - Mask external API secrets/tokens in stored JSON payloads via `Modules\Sale\Support\SensitiveDataMasker`, and block editing/deleting `Sale` records that have an `'issued'` `EInvoice`.
5. **External Provider Adapters**:
   - Bank webhooks (`BankWebhookProvider`), E-Invoices (`EInvoiceProvider`), HKD Ledgers (`LedgerTemplate`), and Shipping (`ShippingProvider` for GHN/GHTK) use contract interfaces + environment-driven config (`config/services.php`) without hardcoded legal thresholds or committed secrets.
6. **Frontend, PWA & Localization**:
   - All UI text must be natural accented Vietnamese (`php artisan ui:audit-vietnamese --strict` must pass with `0` leftover English strings). DataTables use local `/js/datatables-vi.json`.
   - PWA Service Worker (`vite.config.js`) caches static assets only and **must never cache HTML documents containing CSRF tokens** (`navigateFallback: null`, `NetworkOnly` for navigation).
   - Always run `npm run test:js` and `npm run build` and commit `public/build/` after modifying Vue/JS/SCSS.

@docs/nang-cap/00-quy-tac-agent.md
