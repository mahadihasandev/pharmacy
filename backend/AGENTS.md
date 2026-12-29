# Backend Engineering Guide (Laravel 13 Blade + Internal Session ERP)

This folder (`backend/`) is the unified **Laravel 13** application serving both the **Blade ERP UI** (`resources/views/`, `public/erp/`) and session-authenticated internal JSON endpoints (`routes/web.php` under `/api/v1` with `auth` + `permission:...` middleware). Keep it lean, modular, fast, and hardened against automated and AI-driven attacks.

---

## 1. Folder Structure & Responsibilities

Avoid unused starter files or external SPA boilerplate (`routes/api.php`, `config/cors.php`, Sanctum tokens). Place code strictly by layer:

```text
app/
├── Enums/                     # Backed enums for domain states & roles (UserRole, PartyType, BalanceType, VoucherType, MovementType, DiscountType)
├── Http/
│   ├── Controllers/Web/       # Blade view delivery & CSRF session authentication (ErpViewController, SessionAuthController)
│   ├── Controllers/Api/V1/    # Thin, single-responsibility session JSON controllers
│   ├── Middleware/            # Cross-cutting HTTP safeguards (SecurityHeaders, RequirePermission)
│   ├── Requests/              # FormRequest validation grouped by domain (Auth/, Catalog/, Party/, Transaction/, Inventory/, Accounting/, Settings/)
│   └── Resources/             # JsonResource response transformers (UserResource, ProductResource, PartyResource)
├── Models/                    # Eloquent models with attributes, casts, relations, and query scopes
├── Support/                   # Canonical permission catalog & designation defaults (Permissions.php)
├── Providers/                 # AppServiceProvider (strict mode, rate limiters)
├── Services/                  # Business logic, DB transactions, locking, and cache invalidation
└── Traits/                    # Shared reusable helpers (ApiResponse JSON envelope)
bootstrap/app.php              # Middleware registration & JSON exception normalization on api/* & session/*
database/
├── migrations/                # Indexed schema definitions
└── seeders/                   # Idempotent seeders (updateOrCreate)
public/erp/                    # Lightweight CSS & modular vanilla JS helpers (erp.css, erp.js)
resources/views/               # Reusable Blade UI components (components/ui/*), shell layout, and 12 ERP pages (erp/*)
routes/web.php                 # Session auth, Blade ERP views, and internal session JSON endpoints
tests/Feature/                 # PHPUnit feature, RBAC & accounting tests
```

---

## 2. Modern PHP & Laravel 13 Syntax

- Always start PHP files with `<?php` and `declare(strict_types=1);`.
- Use **PHP 8 attributes** on Eloquent models (`#[Fillable([...])]`, `#[Hidden([...])]`) instead of legacy `$fillable` / `$hidden` arrays.
- Use **constructor property promotion** with `readonly` dependencies in controllers and services (`public function __construct(private readonly SaleService $saleService) {}`).
- Use **typed backed Enums** (`UserRole`, `VoucherType`, `MovementType`) and `casts(): array` methods on models.
- Use `match` expressions, arrow functions (`fn (...) => ...`), named arguments where they improve clarity, and strict return types on every method.
- Mark leaf classes `final` when inheritance is not intended (controllers, services, requests, resources, middleware).

---

## 3. DRY Methodology

- **Standardized JSON responses**: Always return responses via `App\Traits\ApiResponse` (`success`, `created`, `paginated`, `error`). Never hand-roll ad-hoc response shapes.
- **Unified FormRequests**: Share one `FormRequest` across `POST` (create) and `PUT/PATCH` (update) using `$this->isMethod('POST')` and `Rule::unique(...)->ignore($model?->id)` (see `ProductRequest`, `PartyRequest`, `UserManagementRequest`) instead of duplicating rules.
- **Query Scopes**: Encapsulate reusable filtering/search logic in model scopes (`Product::scopeFilter`) rather than repeating `when(...)` chains in controllers or services.
- **Thin Controllers**: Controllers only validate (`FormRequest`), delegate to a `Service`, and return a `JsonResource` via `ApiResponse`. Never put SQL queries, transactions, or business rules inside controllers or routes.

---

## 4. Security Hardening (Defense Against Automated & AI Attacks)

Treat every incoming request as untrusted. Never weaken or bypass these rules:

1. **Authentication & Least Privilege**:
   - Protect all non-public endpoints under Laravel's encrypted `web` `auth` session middleware + CSRF tokens (`session/login`, `session/register`, `session/logout`), removing Bearer token exposure in `localStorage`.
   - Enforce granular role & module permissions via `App\Http\Middleware\RequirePermission` (`permission:...`) and admin checks (`UserRole::Admin`) to prevent privilege escalation / IDOR.
   - Never reveal whether an email exists on login failure — always return a generic `ValidationException` message.
2. **Input Validation & Injection Prevention**:
   - Validate **every** input via `FormRequest` using strict types, bounds (`min`, `max`, `between`), `Rule::in(...)`, and `exists:...`.
   - Never pass `$request->all()` into `create()` or `update()`; use `$request->validated()` + `#[Fillable]` allowlists.
   - Allowlist `sort_by`, `sort_dir`, and clamp `per_page` (`min(max($perPage, 1), 50)`) to prevent SQL errors and pagination DoS.
   - Never interpolate variables into raw SQL (`whereRaw`, `orderByRaw`); always pass parameterized bindings (`?`).
   - Never execute shell commands (`exec`, `shell_exec`), `eval()`, or `unserialize()` on user-controlled data, and validate any outbound URLs against SSRF if external HTTP calls are added later.
3. **Concurrency & Race Conditions (TOCTOU)**:
   - Wrap read-modify-write mutations (such as `adjustStock`) inside `DB::transaction(...)` using `->lockForUpdate()` and verify invariants (e.g., reject negative stock) before saving.
4. **Rate Limiting, CSRF & HTTP Security**:
   - Apply `throttle:auth` on `/session/login` & `/session/register` and `throttle:api` across `/api/v1/*` routes.
   - Keep CSRF token protection (`X-CSRF-TOKEN`) active across all `web` mutation routes; keep cross-origin CORS disabled (`config/cors.php` removed for single-origin Blade hosting).
   - Keep `App\Http\Middleware\SecurityHeaders` active (`X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy`, `Permissions-Policy`, `Cache-Control: no-store` on `/api/*` and `/session/*`).
   - Keep exception rendering in `bootstrap/app.php` normalized to clean JSON on `/api/*` and `/session/*` so stack traces, SQL errors, or internal paths never leak when `APP_DEBUG=false`.
5. **Secrets & Hygiene**:
   - Never commit `.env`, `database.sqlite`, tokens, or API keys. Keep `.env.example` sanitized.

---

## 5. Performance & Optimization

- **Strict Eloquent**: Keep `Model::shouldBeStrict(! $this->app->isProduction())` enabled in `AppServiceProvider` to catch N+1 lazy loading and silently discarded attributes during development/testing.
- **Targeted Eager Loading**: Always eager load only required columns (`->with('category:id,name,slug')`).
- **Indexed Queries & Single-Pass Aggregates**: Index foreign keys, filter columns, and sort columns in migrations; compute dashboard KPIs in a single `selectRaw(...)` query instead of multiple round trips or loading collections into PHP memory.
- **Cache With Explicit Invalidation**: Cache read-heavy endpoints (`CatalogService::lookups()`, `DashboardService::overview()`) via `Cache::remember(...)` storing **plain arrays/primitives only** (`->toArray()` / `->all()`, never Eloquent Models or Collections so Laravel 13 `serializable_classes => false` protection stays intact), and invalidate on writes.
- **SQLite Optimization**: Keep `DB_JOURNAL_MODE=WAL`, `DB_BUSY_TIMEOUT=5000`, and `DB_SYNCHRONOUS=NORMAL` configured for fast concurrent reads/writes.

---

## 6. Verification Checklist

Before finishing any backend change:
1. Run `php artisan test --ansi` and ensure all feature/unit tests pass (add new tests in `tests/Feature/` for every new endpoint, authorization rule, and edge case).
2. Run `./vendor/bin/pint --test` (or `./vendor/bin/pint`) if formatting changed.
3. Confirm no unused starter files, debug statements (`dd`, `dump`), or unindexed full-table scans were introduced.
