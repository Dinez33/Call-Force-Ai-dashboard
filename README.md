# Call Force AI — Staff Super-Admin Panel

Internal operations, billing, unit-economics, and outbound campaign control plane for **Call Force AI** (AI voice agent platform).

Built with **Laravel 13 (PHP 8.4)**, **MySQL / MariaDB**, **React + TypeScript + Tailwind CSS**, and **Stripe Test Mode**.

---

## Quick Setup (Under 10 Commands)

**Prerequisites:** PHP 8.4+, Composer, Node.js 20+, and MySQL 8+ (or MariaDB 10.4+).

```bash
# 1. Configure backend environment & install PHP dependencies
cd backend
cp .env.example .env
composer install

# 2. Generate app key, configure DB_* in .env, then migrate & seed demo data (55 orgs, 220 agents, 21k calls)
php artisan key:generate
php artisan migrate --seed

# 3. Start backend API + queue worker (for outbound campaigns & monthly finance emails)
php artisan serve --port=8000
php artisan queue:work --sleep=1 --tries=3

# 4. In a new terminal, install & start the React + TypeScript frontend
cd ../frontend
cp .env.example .env
npm install && npm run dev
```

Open **http://localhost:5173** in your browser.

---

## Demo Staff Logins

All seeded staff accounts share the password: **`Password123!`**

| Role | Email | Enforced API Capabilities |
| :--- | :--- | :--- |
| **Super Admin** | `superadmin@callforce.demo` | Full access: org CRUD, soft-delete/bulk actions, encrypted Stripe gateway keys, agents, packages, finance P&L, campaigns, audit logs |
| **Finance** | `finance@callforce.demo` | Read-only orgs/agents/campaigns, full Finance P&L ledger & org margins, CSV exports, packages CRUD, Stripe checkout, monthly report emails (blocked `403` from mutating orgs/agents/gateway keys/campaigns) |
| **Support** | `support@callforce.demo` | Org create/edit/activate/deactivate, full AI agent CRUD, full campaign create/pause/resume/stop & reports (blocked `403` from Finance P&L, org soft-delete/bulk, gateway keys, audit logs) |

> **Testing 2FA:** Sign in with any account, navigate to **Gateway & 2FA**, click **Enable 2FA**, add the Base32 secret/URI to an authenticator app (or generate a TOTP code), confirm with the 6-digit code, then sign out and back in to test the 2FA login challenge.

---

## Running Automated Tests

```bash
cd backend
php artisan test
# or directly via PHPUnit:
php vendor/bin/phpunit --testdox
```

Feature test coverage includes:
- `RolePermissionsTest`: API-level RBAC enforcement (`401`/`403`) across `super_admin`, `finance`, and `support`.
- `WebhookIdempotencyTest`: Stripe signature validation (`400` on invalid signature), single-credit guarantee on duplicate `evt_*` webhook delivery and duplicate purchase completion, plus encryption-at-rest & masking of gateway keys.
- `FinanceTotalsTest`: Per-call ledger totals, organization-wise margin %, `profit-only` / `loss-only` filters, CSV export, and queued monthly finance email dispatch.
- `CampaignLifecycleTest`: CSV upload parsing, E.164 validation, deduplication, single-active-campaign-per-agent lock, cross-campaign active-number blocking within the same org, per-org concurrency limits, pause/resume/stop cancellation, and CSV/XLSX report exports.
- `TwoFactorAuthTest`: TOTP 2FA setup, confirmation, and login challenge verification.

---

## Architectural Decisions (What Was Chosen, What Was Skipped, and Why)

1. **Integer-Cents Money & Credit Accounting (`cost_cents`, `revenue_cents`, `profit_cents`, `wallet_balance_credits`)**
   - *Chosen:* Store all monetary values as integer cents and pre-compute `profit_cents` on `call_transactions` with composite indexes (`(occurred_at, organization_id)`, `(profit_cents, occurred_at)`).
   - *Why:* Eliminates IEEE-754 floating-point rounding drift in financial ledgers and enables fast indexed `profit > 0` / `profit < 0` SQL queries across 20,000+ rows (~400–500ms API responses).

2. **Two-Layer Stripe Webhook Idempotency + Encrypted Gateway Keys**
   - *Chosen:* A `webhook_events` table with a database-level `UNIQUE(provider, external_event_id)` constraint **plus** pessimistic row locking (`lockForUpdate()`) on `package_purchases` and `organizations` inside a DB transaction. Gateway keys use Laravel's `encrypted` cast and are exposed only via `PaymentGatewayConfig::maskSecret()`.
   - *Why:* Even under concurrent webhook retries or distinct Stripe events referencing the same session, an organization's wallet can never be credited twice, and raw secret keys never leave the server.
   - *Local Test-Mode Fallback:* When real `sk_test_...` keys are configured in **Gateway & 2FA** (or `.env`), checkout calls Stripe's live test Checkout Sessions API via `stripe/stripe-php`. When placeholder keys are used locally, a local `cs_test_sim_*` session is created alongside a **Test 2x Idempotency** button that signs a genuine `HMAC-SHA256` `Stripe-Signature` payload and posts it through the exact same `Webhook::constructEvent` verification pipeline.

3. **Two-Stage Queued Campaign Dialer (`ProcessCampaignJob` + `DialCampaignContactJob`)**
   - *Chosen:* Instead of dialing an entire contact list in one monolithic loop, `ProcessCampaignJob` claims up to `(org.max_concurrent_calls - active_org_calls)` pending contacts under `lockForUpdate()`, dispatches `DialCampaignContactJob` per contact, and each finished call frees a slot and triggers the next batch.
   - *Why:* Enforces per-organization concurrency across multiple campaigns cleanly, supports instant mid-flight **Pause** (returns unstarted dialed contacts to `pending`) and **Stop** (atomically transitions `pending`/`dialing` contacts to `cancelled`), and feeds realistic call costs/revenues directly into `call_transactions` and `wallet_ledger_entries`.

4. **Native `fgetcsv` for CSVs + `PhpSpreadsheet` for `.xlsx`/`.xls`**
   - *Chosen:* Read `.csv` uploads natively via `fgetcsv()` while using `PhpOffice\PhpSpreadsheet` for Excel `.xlsx`/`.xls` parsing and multi-format `.csv`/`.xlsx` campaign report exports.
   - *Why:* PhpSpreadsheet's default CSV reader coerces leading `+` E.164 phone strings like `+14155550101` into integers (`14155550101`). Using `fgetcsv` preserves E.164 `+` prefixes verbatim with minimal memory footprint.

5. **Strict N+1 Prevention (`Model::preventLazyLoading`) & Explicit RBAC Enum Matrix**
   - *Chosen:* Enabled `Model::preventLazyLoading(!app()->isProduction())` globally in `AppServiceProvider`, paired with SQL `joinSub` aggregations and eager loading, and centralized role permissions in `App\Enums\AdminRole` enforced via `permission:*` route middleware.
   - *Why:* Guarantees every endpoint and CSV export runs without accidental N+1 queries and keeps API authorization auditable and testable.

6. **What Was Skipped & Why**
   - *Real Telephony / LLM Streaming & WebSockets (Reverb/Pusher):* Outbound dialing uses `FakeDialerService` as specified, and live campaign progress uses lightweight 2.5s polling while a campaign is `running`/`queued` instead of standing up a separate WebSocket server—keeping local setup under 10 commands.
   - *QR Image Library:* The 2FA setup modal provides the standard `otpauth://totp/...` URI and Base32 secret rather than bundling a frontend/backend QR image renderer, keeping dependencies lean while remaining compatible with any RFC 6238 authenticator app.

