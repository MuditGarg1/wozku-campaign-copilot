# Campaign Copilot

A multi-tenant, AI-powered campaign management application that enables brand administrators to search participants, draft campaigns, review recipients, approve sends, and simulate deliveries through natural language.

## Technology Stack

- **Frontend:** React 19, Vite 8, Tailwind CSS v4, shadcn/ui (JavaScript), Lucide React, Axios, React Router
- **Backend:** PHP 8.5, Laravel 13 (`laravel/framework v13.48.0`), Laravel Sanctum (`v4.5.0`), Laravel Database Queue
- **Database:** MySQL 8.0 (local or online MySQL instance)
- **AI Provider:** Groq API (native LLM function calling)
- **Testing:** PHPUnit 12 (with mocked AI responses)

## Prerequisites

- PHP >= 8.2 (with `pdo_mysql`, `mbstring`, `openssl`, `tokenizer`, `xml`, `ctype`, `json` extensions)
- Composer
- Node.js >= 20 and npm
- MySQL 8.0 (local or hosted online MySQL database)

## Initial Setup

### 1. MySQL Configuration

Create or provision a MySQL database named `campaign_copilot` (UTF-8):

```sql
CREATE DATABASE campaign_copilot CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

### 2. Backend Setup (`backend/`)

```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate
```

Update `backend/.env` with your local or online MySQL connection details (`DB_HOST`, `DB_PORT`, `DB_DATABASE=campaign_copilot`, `DB_USERNAME`, `DB_PASSWORD`). Once connected, run framework migrations:

```bash
php artisan migrate
```

### 3. Frontend Setup (`frontend/`)

```bash
cd frontend
npm install
cp .env.example .env
```

## Running the Application

Start the Laravel backend (port `8000`):

```bash
cd backend
php artisan serve
```

Start the Vite React development server (port `5173`, proxies `/api` and `/sanctum` to `http://127.0.0.1:8000`):

```bash
cd frontend
npm run dev
```

## Health-Check Endpoint

- `GET /api/health` → returns `{ "status": "ok", "application": "Campaign Copilot" }` with HTTP `200`.

## Running Tests & Builds

Backend tests:

```bash
cd backend
php artisan test
```

Frontend lint and production build:

```bash
cd frontend
npm run lint
npm run build
```

## Current Implementation Status

- **Phase 0 (Planning):** Complete (`PROJECT_SPEC.md`, `AGENTS.md`, `AI_LOG.md`).
- **Phase 1 (Initialization):** Complete — Laravel 13 backend with Sanctum, MySQL/database queue config, and `GET /api/health`; React + Vite frontend verified via Vite proxy.
- **Phase 2 (Database Schema & Models):** Complete — 10 domain migrations, PHP backed enums, Eloquent models/relationships, composite cross-brand foreign keys, and MySQL-backed schema tests.
- **Phase 3 (Database Seeders & Demo Data):** Complete — Idempotent multi-tenant seeders for `TechNova` and `GrowthSphere`.
- **Phase 4 (Administrator Authentication):** Complete — Laravel Sanctum stateful SPA cookie/session authentication (`POST /api/login`, `GET /api/me`, `POST /api/logout`, `GET /sanctum/csrf-cookie`), login rate limiting, React `AuthContext`, protected routes, and `LoginPage`.
- **Phase 5 (Multi-tenancy & Authorization):** Complete — Request-scoped `TenantContext`, `EnsureBrandContext` middleware, `BelongsToBrand` (`forBrand`) query scopes, authorization policies, `TenantIntegrityValidator`, and read-only tenant-isolated endpoints.
- **Phase 6 (Participant Search & Filtering):** Complete — `ParticipantSearchService`, `EventResolutionService`, `DateRangeHelper`, `GET /api/participants` filter/ambiguity support, and supplementary `ParticipantsPage`.
- **Phase 7 (Campaign Management & Statistics Services):** Complete — Agent-ready `CampaignService` and `CampaignStatsService`, draft creation/editing with explicit IDs or search filters, latest-sent resolution, and tenant-protected campaign endpoints.

## Campaign Management & Agent-First Architecture

Campaign Copilot is an **agent-first** conversational execution system: future Groq AI tools will invoke `CampaignService`, `CampaignStatsService`, and `ParticipantSearchService` directly rather than using manual CRUD forms.

- **Lifecycle:** Strictly `draft` → `approved` → `sent`. Draft creation/editing always enforces `draft` status and never triggers real emails or queue jobs.
- **Recipient Selection:** Supports explicit validated `recipient_ids` or `recipient_filters` (resolved via `ParticipantSearchService` across all pages, stored as a snapshot in `campaign_recipients`).
- **Simulated Delivery Statistics:** `CampaignStatsService` computes `total_recipients`, `successful_simulated_deliveries`, `undelivered_recipients`, and `delivery_completion_percentage` strictly from `campaign_recipients` and `campaign_deliveries` (`is_simulated: true`). No open/click/real email metrics are fabricated.
- **Campaign Endpoints (`auth:sanctum` + `brand.context`):**
  - `GET /api/campaigns` (paginated, optional `?status=draft|approved|sent`)
  - `GET /api/campaigns/{id}` (details + recipients)
  - `POST /api/campaigns` (create `draft`)
  - `PATCH /api/campaigns/{id}` (update `draft` only)
  - `GET /api/campaigns/{id}/stats`
  - `GET /api/campaigns/latest-sent/stats`

## Participant Search & Filtering

`GET /api/participants` supports tenant-scoped filtering via `ParticipantSearchService`:

- **Query parameters:** `search` (name or email), `event_id`, `event_title`, `event_date_from`, `event_date_to`, `attendance_status` (`attended`, `not_attended`, `any`), `review_status` (`reviewed`, `not_reviewed`, `any`), `page`, `per_page` (max `50`).
- **Event Ambiguity:** If `event_title` or a date range matches multiple events in the active brand, the API returns HTTP `422` with `code: "AMBIGUOUS_EVENT"` and authorized `candidates` instead of guessing.
- **Example request:**
  ```http
  GET /api/participants?event_title=Scalable&attendance_status=attended&review_status=not_reviewed&per_page=10
  ```

## Multi-tenancy & Authorization

- **Shared-Database Tenant Isolation:** All tenant-owned records are scoped by `brand_id` derived exclusively from the authenticated administrator (`auth()->user()->brand_id`). Client-supplied `brand_id` parameters/headers are ignored.
- **Tenant Context (`App\Support\TenantContext`):** Registered as a request-scoped service (no static mutable state) and populated by `EnsureBrandContext` (`brand.context`) middleware after `auth:sanctum`.
- **Query Scopes (`App\Models\Concerns\BelongsToBrand`):** Explicit `forBrand($brandId)` scopes on `Participant`, `Event`, `Campaign`, `AuditLog`, `Attendance`, `Review`, `CampaignRecipient`, and `CampaignDelivery` (via `campaign`).
- **Authorization Policies:** `ParticipantPolicy`, `EventPolicy`, `CampaignPolicy`, and `AuditLogPolicy` enforce brand ownership (with `AuditLog` writes/deletes disabled for ordinary admin actions). Cross-brand ID lookups return `HTTP 404` to prevent IDOR enumeration.
- **Read-Only Tenant Endpoints (`auth:sanctum` + `brand.context`):**
  - `GET /api/participants`, `GET /api/participants/{id}`
  - `GET /api/events`, `GET /api/events/{id}`
  - `GET /api/campaigns`, `GET /api/campaigns/{id}`

## Authentication Setup

Campaign Copilot uses **Laravel Sanctum stateful SPA authentication** (HTTP-only session cookies + CSRF `XSRF-TOKEN` cookie, no `localStorage` tokens).

### Endpoints
- `GET /sanctum/csrf-cookie` — Initializes the CSRF cookie before login
- `POST /api/login` — Authenticates administrator (`email`, `password`), regenerates session, rate-limited (5 attempts / 60s)
- `GET /api/me` — Returns authenticated administrator & brand (`auth:sanctum`)
- `POST /api/logout` — Logs out, invalidates session, regenerates CSRF token (`auth:sanctum`)

### Session & Sanctum Environment Configuration (`backend/.env`)
```env
APP_URL=http://localhost:8000
FRONTEND_URL=http://localhost:5173
SANCTUM_STATEFUL_DOMAINS=localhost,localhost:5173,127.0.0.1,127.0.0.1:5173
SESSION_DRIVER=database
SESSION_DOMAIN=localhost
SESSION_SECURE_COOKIE=false
```
In production HTTPS environments, set `SESSION_SECURE_COOKIE=true`, update `APP_URL`, `FRONTEND_URL`, `SANCTUM_STATEFUL_DOMAINS`, and `SESSION_DOMAIN` to your production domain.

## Database Seeding & Demo Accounts

Set the local demo administrator password in `backend/.env` (excluded from production environments automatically):

```env
DEMO_ADMIN_PASSWORD=CampaignCopilot!2026
```

Run the seeders:

```bash
cd backend
php artisan db:seed
```

### Seeded Brands & Demo Administrators

- **TechNova** — Technology education and developer community
  - Admin: `Aarav Sharma` (`admin@technova.example`)
  - Demo scenarios: `8` attended last week's webinar without reviewing, `10` reviewed, `12` deliveries on latest sent campaign.
- **GrowthSphere** — Marketing and professional development community
  - Admin: `Priya Mehta` (`admin@growthsphere.example`)
  - Demo scenarios: `8` attended last week's webinar without reviewing, `12` reviewed, `15` deliveries on latest sent campaign.

## Database Schema Overview

All tenant-owned tables enforce brand isolation with foreign keys and composite `(brand_id, id)` constraints:

- `brands` — Tenant organizations
- `users` — Brand administrators (`brand_id` scoped, unique `email`)
- `participants` — Brand contacts (`unique(brand_id, email)`)
- `events` — Brand webinars/events (`index(brand_id, date)`)
- `attendances` — Participant-event attendance (`unique(participant_id, event_id)`, composite brand FKs)
- `reviews` — Participant-event reviews (`unique(participant_id, event_id)`, composite brand FKs)
- `campaigns` — Campaigns with `status` enum (`draft`, `approved`, `sent`), `created_by`, `approved_by`
- `campaign_recipients` — Relational recipient list (`unique(campaign_id, participant_id)`, composite brand FKs)
- `campaign_deliveries` — Idempotent simulated delivery records (`unique(campaign_id, participant_id)`, FK to `campaign_recipients`)
- `audit_logs` — Tool execution records (`status` enum: `success`, `failed`, `rejected`)

Run migrations:

```bash
cd backend
php artisan migrate
```
