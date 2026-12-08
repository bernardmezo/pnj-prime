# AGENTS.md — PNJ PRIME Engineering Standard

**Project**: PNJ PRIME  
**Stack**: Laravel 13 (PHP 8.4) + Inertia v2 + React 18 + Tailwind v3 + Vite 8 + PostgreSQL 17 (`btree_gist`)

---

## 1. Project Identity & Stack Truth

- **Monolith** — no microservices, no separate API repo, no alternative ORM/DB. ADR-01/02/03.
- Read exact versions from lockfiles before using APIs:
  - `composer show --direct` → PHP packages
  - `cat package.json` → JS packages
- Companion references (do not duplicate):
  - `CLAUDE.md` — Laravel Boost guidelines
  - `.ai/rules/index.md` — path-scoped rules (read matching rule files before editing)
  - `DESIGN.md` — design tokens, components, patterns

---

## 2. Backend Architecture & Clean Domain Boundaries

### Unidirectional Flow (mandatory)

```
Route → Middleware (auth·role·fitur·permission)
      → Thin Controller (<60 lines) → FormRequest → Policy → Service → Model
```

- **Controllers**: delegate only; no business logic.
- **Validation**: `app/Http/Requests/` FormRequests.
- **Object authorization**: Policies (`app/Policies/`).
- **Business rules/state transitions**: Services (`app/Services/` — `TaxService`, `StockService`, `RoomBookingService`, `PengajuanWorkflow`, `QuoteService`, `AuditLogger`, `NotificationDispatcher`, `ReportService`, `LmsGateway`).
- **Enums**: backed Enums in `app/Enums/` (`Role`, `PengajuanStatus`, `ProductStatus`); TitleCase keys.
- **API JSON**: Eloquent API Resources (`app/Http/Resources/Api/V1/`); centralized exception rendering in `bootstrap/app.php` — no ad-hoc try/catch in controllers.
- **PHP conventions**: strict types, return types, constructor property promotion, curly braces on all control blocks, PHPDoc array shapes.

---

## 3. Data Integrity, Financial Safety & Concurrency (Critical)

### Money & Snapshots
- Store monetary amounts as **integer Rupiah** (`unsignedBigInteger`). No floats/decimals.
- Server-side services (`PricingService`, `PreorderInvoiceMoney`, `TaxService`, `ShippingService`) are **single source of truth** — never trust client totals.
- Persist snapshots on orders/invoices: tax rate, shipping fee/courier, payment track (Jalur A/B/C), unit price. Catalog edits never mutate historical transactions.

### Transactions & Auditability
- Wrap multi-step state transitions in `DB::transaction()`.
- Record `AuditLogger` entries atomically within same transaction.
- `PengajuanWorkflow::transition()` is the **only** path to change status; frontend reads transition map from server props.

### Atomic Concurrency
- **Stock**: single conditional `UPDATE ... WHERE stock >= qty` (or pessimistic locking). Never read-modify-write.
- **Booking**: `btree_gist` exclusion constraint on `room_bookings`; catch `SQLSTATE 23P01` → Indonesian validation message ("Jadwal bentrok dengan pengajuan lain").
- **Sequence safety**: tests must not hardcode insert IDs — fetch from model (`$model->id`).

### Webhooks & Scheduled Jobs
- `MidtransWebhookController`: verify signature, enforce idempotency, validate amount vs DB, guard race conditions.
- Console commands (`routes/console.php`): idempotent, overlap-safe.

---

## 4. Database & Migration Discipline

- **PostgreSQL only** — no SQLite/MySQL branches in migrations. `phpunit.xml` currently pins SQLite; production tests require `DB_CONNECTION=pgsql`.
- **Forward-only migrations** — never edit applied migrations. Create new ones.
- **PK/FK**: `bigint` (`$table->id()` / `foreignId()`). No `uuid` FKs against `bigint` tables (migration failure: "incompatible types").
- **Draft migrations** (`2026_10_13_*`) contain 41 `foreignUuid` + 28 `uuid('id')` — block `migrate:fresh` on PostgreSQL. Archive to `draft_schema/` before adding new migrations.
- **Users role check constraint** (`users_role_check`): currently limits to 4 legacy roles → blocks `customer` registration. Fix order: DROP → add superset → run `mapUp()` → narrow to 6 final roles.
- **Seeders**: idempotent (`updateOrCreate`); demo seeders gated to `local`/`testing`.
- **Index gaps**: `products` has no indexes; add on filtered/sorted columns.
- **Search**: use `ILIKE` or `whereLike(..., caseSensitive: false)` — PostgreSQL `LIKE` is case-sensitive.

---

## 5. Security, RBAC, SSO & Privacy (UU PDP)

### 3-Layer Server-Side RBAC
1. `auth` middleware
2. `role:` / `fitur:` / `permission:` middleware (`EnsureRole`, `EnsureFitur`, `EnsurePermission`)
3. Object-level **Policy** (ownership/unit scope) — never UI-only hiding
- `super_admin` always bypasses granular checks (`User::canDo()` returns true)
- Unknown permission key → deny (fail-closed)

### Private Files (ADR-08)
- Uploads currently use `public` disk → exposed. Target: `local` disk (`storage/app/private`), DB stores relative path, access via `berkas.show`.
- **Critical**: `config/filesystems.php` has `'serve' => true` on `local` disk → auto-serves files via `/storage/{path}` (signature-gated, not auth-gated). Must set `'serve' => false` + validate MIME, send `X-Content-Type-Options: nosniff`, use `Storage::disk('local')->response()`.

### PII Protection
- Never expose `ktp_number`, `npwp_number`, `nik_npwp`, phone in public/API/export payloads.
- Encrypt at application layer: `encrypted` cast on `tenant_profiles`.
- Mask if partial display needed (`****1234`).
- Audit Super Admin actions (user, fitur, hak akses) → `settings_audit`.

### Auth/SSO
- `app/Sso/GoogleSsoProvider.php`, `SsoService`, `PreserveIntendedUrl`, `/lanjut-checkout`
- Validate `state`, prevent open redirects (same-host relative URL checks only)
- Never log/expose OTPs, tokens, OAuth secrets (`dontFlash` in `bootstrap/app.php`, `.env` hygiene)
- SSO only creates `customer` role; staff emails not auto-created/elevated
- `SSO_ENABLED` + `SSO_PNJ_*` vars missing from `.env`/`.env.example` (T-23)

### Email Verification
- Email verification is not required. Do not add `MustVerifyEmail`, verification routes, or `verified` middleware unless the product requirement changes.

---

## 6. Frontend (Inertia v2 + React 18 + Design System)

- **Reuse primitives**: `resources/js/Components/ui/` (Button, Card, Badge, Table, Modal, Tabs, etc.)
- **Tokens**: `DESIGN.md` / `tailwind.config.js` / `resources/css/app.css` — semantic CSS variables only, no hardcoded hex.
- **Patterns**: Ziggy `route()`, Inertia `useForm`/`router`, shared props (`auth`, `flash`, `active_fitur`), `resources/js/lib/` helpers (`money.js`, `statuses.js`, `roles.js`, `sso.js`).
- **Layouts/navigation**: preserve existing unless explicitly asked to change.
- **Indonesian copy**: consistent across UI and `lang/id/` server messages (`__()`).

---

## 7. Verification & Quality Gates

| Check | Command | Notes |
|-------|---------|-------|
| PHP Format | `vendor/bin/pint --dirty --format agent` | After any PHP edit |
| Static Analysis | `vendor/bin/phpstan analyse` | Level 1; no new baseline regressions |
| Backend Tests | `php artisan test --compact <path-or-filter>` | **Runs on SQLite `:memory:`** — does NOT verify `btree_gist`/PG SQL. For true verification: `DB_CONNECTION=pgsql DB_DATABASE=pnj_prime_test php artisan test` |
| Frontend Unit | `npx vitest run` | 39 tests; `resources/js/__tests__/**/*.test.jsx` |
| Frontend Build | `npm run build` (`npx vite build`) | Required before commit |

- Windows PowerShell environment; browser tool cannot access `127.0.0.1` — do not invent test results.
- Report: observed pass/fail, not expectations.

---

## 8. Git, Scope & Agent Discipline

- **No fabrication** — read sibling files before editing; verify routes, props, data exist.
- **Conventional Commits** — scoped per feature/fix.
- **Never**: force-push, rebase shared history, destructive reset, commit `.env`/credentials/temp artifacts.
- **Stop at task completion** with concise report:
  - Files changed
  - Verification commands run + observed results
  - Manual verification targets (pages/flows to check)

---

## Key File Map

```
bootstrap/app.php           → middleware aliases, exception rendering, dontFlash
config/filesystems.php      → 'serve' => false on local disk (critical for T-4)
phpstan.neon                → level 1, paths: [app], excludes: [app/Providers]
phpunit.xml                 → currently SQLite :memory: (switch to pgsql for real tests)
vitest.config.js            → jsdom, alias @, setupFiles, include __tests__
routes/web.php              → 32KB, all web routes with middleware gates
routes/api.php              → API endpoints (WP-2.5, 3.1, 3.5, 3.6)
routes/console.php          → scheduled commands (idempotent)
resources/js/lib/roles.js   → single source of truth: 8 roles, menus, filterMenuByFitur
resources/js/lib/nav.js     → href resolution helper
app/Enums/Role.php          → 6 roles (customer, admin_rtpu, admin_pengelola, pimpinan_rtpu, direktur, super_admin)
app/Enums/PengajuanStatus.php → TitleCase backed enum
app/Services/               → domain services (tax, stock, booking, workflow, quote, audit, notification, report, LMS)
app/Policies/               → object-level authorization
app/Http/Requests/          → FormRequests
app/Http/Resources/Api/V1/  → Eloquent API Resources
```

---

## Active Constraints / Known Gaps

- `phpunit.xml` uses SQLite → 72/73 tests error on PG features (`btree_gist`). Real CI needs PostgreSQL service.
- Flash messages broken: 32 `redirect()->with('success',...)` never reach user — `HandleInertiaRequests::share()` missing `flash` key (T-25).
- `lang/id/` directory missing; `APP_LOCALE=en` → all server messages English (T-13).
- Private file serving not secured: `local` disk has `'serve' => true` (T-4).
- Users role constraint blocks `customer` registration (T-26).
- Draft migrations (`2026_10_13_*`) block `migrate:fresh` on PostgreSQL.
- `products` table lacks indexes.
- `laravel-lang/lang` not installed (D-10).