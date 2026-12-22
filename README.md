# Campaign Copilot

A multi-tenant, **agent-first** AI campaign execution application built for the Wozku internship assignment. Brand administrators use natural language inside a conversational workspace to search participants, create and refine campaign drafts, approve sends, trigger queued simulated deliveries, inspect delivery statistics, and review tool execution audit logs.

> **Simulation Notice:** Campaign Copilot never sends real emails or external messages. All campaign delivery is simulated by persisting rows in `campaign_deliveries`.

---

## Technology Stack

- **Frontend:** React 19, Vite 8, Tailwind CSS v4, shadcn/ui (JavaScript), Lucide React, Axios, React Router
- **Backend:** PHP 8.5 (8.2+ compatible), Laravel 13 (`v13.48.0`), Laravel Sanctum (`v4.5.0`), Laravel Database Queue
- **Database:** MySQL 8.0
- **AI Provider:** Groq API (OpenAI-compatible `/chat/completions`, native function calling, default `openai/gpt-oss-120b`)
- **Testing:** PHPUnit 12 with mocked LLM/HTTP responses (MySQL-backed `campaign_copilot_test`)

---

## Architecture

```mermaid
flowchart LR
    UI["React SPA (Vite + Tailwind)"] -->|"Sanctum Session + CSRF"| API["Laravel REST API"]
    API --> Orch["AgentOrchestrator"]
    Orch --> Groq["Groq Chat Completions API"]
    Groq -->|"Native Tool Calls"| Reg["ToolRegistry"]
    Reg --> Svc["Domain Services (Search, Campaign, Stats, Approval, Delivery)"]
    Reg --> Audit["AuditLogService -> audit_logs"]
    Svc --> DB[("MySQL 8.0")]
    Svc -->|"Transactionally Enqueued"| Q["Laravel Database Queue (jobs)"]
    Q --> Worker["SendCampaignJob Worker"]
    Worker -->|"insertOrIgnore (unique constraint)"| DB
```

### AI Native Function-Calling Workflow

1. Administrator submits a natural-language command via `POST /api/agent/chat`.
2. `AgentOrchestrator` loads bounded conversation history (preserving complete `tool_calls`/`tool` pairs) and persisted `selection_ref` / `campaign_id` context.
3. Groq selects from **6 registered native tools**:
   - `search_participants` — filter by name/email, event ID/title, `event_period=last_week`, date range, attendance, and review status; stores full matching IDs server-side under `selection_ref`.
   - `create_campaign_draft` — create a `draft` campaign atomically from `selection_ref`, `recipient_ids`, or `recipient_filters`.
   - `update_campaign_draft` — edit an existing `draft` campaign (blocked for `approved`/`sent`).
   - `get_campaign_details` — inspect campaign content, status, and SHA-256 revision.
   - `get_campaign_stats` — retrieve simulated delivery statistics for a campaign or the latest sent campaign.
   - `send_campaign` — request background simulated delivery (blocks `draft` campaigns with `approval_required`, queues `approved` campaigns, rejects `already_sent`).
4. `ToolRegistry` rejects unknown tools, malformed JSON, and forbidden overrides (`brand_id`, `admin_id`, `created_by`, `approved_by`, `approved_at`, `bypass_approval`), enforces Laravel Policies, executes the backend service, and records every attempt (`success`, `failed`, `rejected`) in `audit_logs`.

---

## Setup & Installation

### 1. MySQL Databases

```sql
CREATE DATABASE campaign_copilot CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE campaign_copilot_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

### 2. Backend (`backend/`)

```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate
```

Configure `backend/.env`:

```env
APP_NAME="Campaign Copilot"
APP_URL=http://localhost:8000
FRONTEND_URL=http://localhost:5173
SANCTUM_STATEFUL_DOMAINS=localhost,localhost:5173,127.0.0.1,127.0.0.1:5173

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=campaign_copilot
DB_USERNAME=root
DB_PASSWORD=your_mysql_password

SESSION_DRIVER=database
SESSION_DOMAIN=localhost
SESSION_SECURE_COOKIE=false
QUEUE_CONNECTION=database
DB_QUEUE_RETRY_AFTER=90

DEMO_ADMIN_PASSWORD=CampaignCopilot!2026

GROQ_API_KEY=your-groq-api-key-here
GROQ_BASE_URL=https://api.groq.com/openai/v1
GROQ_MODEL=openai/gpt-oss-120b
GROQ_TIMEOUT=30
GROQ_TEMPERATURE=0.2
GROQ_MAX_COMPLETION_TOKENS=2048
```

Run migrations and idempotent demo seeders:

```bash
php artisan migrate
php artisan db:seed
```

### 3. Frontend (`frontend/`)

```bash
cd frontend
npm install
npm run dev
```

---

## Running the Application (3 Terminals)

1. **Laravel API (`http://localhost:8000`):**
   ```bash
   cd backend
   php artisan serve
   ```
2. **React Vite Dev Server (`http://localhost:5173`):**
   ```bash
   cd frontend
   npm run dev
   ```
3. **Database Queue Worker:**
   ```bash
   cd backend
   php artisan queue:work --tries=3 --timeout=60
   ```
   *(Retry failed jobs with `php artisan queue:retry all`.)*

> Open **`http://localhost:5173`** (not `127.0.0.1:5173`) so cookies align with `SESSION_DOMAIN=localhost`.

---

## Demo Login Credentials (Local Evaluation)

| Brand | Administrator | Email | Password |
| --- | --- | --- | --- |
| **TechNova** | Aarav Sharma | `admin@technova.example` | `CampaignCopilot!2026` *(via `DEMO_ADMIN_PASSWORD`)* |
| **GrowthSphere** | Priya Mehta | `admin@growthsphere.example` | `CampaignCopilot!2026` *(via `DEMO_ADMIN_PASSWORD`)* |

Both brands have 25 deterministic participants, 3 events (1 previous-week webinar, 1 older event, 1 future event), and 3 sample campaigns (`sent`, `draft`, `approved`).

---

## Example Natural-Language Prompts

- *"Find participants who attended last week's webinar but haven't submitted a review."*
- *"Create a friendly feedback reminder campaign for them."*
- *"Make the subject more professional."*
- *"Send this campaign."* (returns approval card if still `draft`; queues delivery if `approved`)
- *"Show statistics for my latest sent campaign."*
- *"Send it to the usual people."* (asks for clarification instead of guessing)

---

## Security, Approval & Reliability

- **Multi-Tenancy:** Shared-database isolation keyed on `brand_id` derived exclusively from `auth()->user()->brand_id` via request-scoped `TenantContext`, `EnsureBrandContext` middleware, explicit `forBrand()` query scopes, Laravel Policies, and MySQL composite `(brand_id, id)` foreign keys. Cross-brand ID lookups return `HTTP 404`.
- **Human-in-the-Loop Approval:** Lifecycle is strictly `draft` → `approved` → `sent`. There is no `approve_campaign` AI tool. Explicit approval (`POST /api/campaigns/{id}/approve`) validates a SHA-256 content + recipient revision fingerprint under `lockForUpdate()`, rejecting stale previews (`409 stale_revision`). Approved campaigns cannot be edited.
- **Idempotent Background Delivery:** `campaign_dispatches` enforces `unique(campaign_id)` and `SendCampaignJob` inserts rows into `campaign_deliveries` using `insertOrIgnore` backed by `unique(campaign_id, participant_id)`. Campaigns are marked `sent` only when all intended recipients have recorded deliveries.
- **Complete Audit Logging:** `AuditLogService` records every AI tool call, administrator action, and background queue event (`success`, `failed`, `rejected`) with recursive secret redaction and payload size bounds. Audit logs are strictly read-only (`GET /api/audit-logs`, `GET /api/audit-logs/{id}`).

---

## Testing & Verification

Run automated PHPUnit tests (mocked LLM/HTTP, zero live API calls, isolated `campaign_copilot_test` MySQL DB):

```bash
cd backend
php artisan test
```

Latest verified result: **94 tests, 94 passed, 526 assertions**.

Verify live Groq API connectivity (consumes provider quota):

```bash
cd backend
php artisan groq:test
php artisan groq:test --tools
```

Frontend lint and production build:

```bash
cd frontend
npm run lint
npm run build
```

---

## Known Limitations

- Campaign delivery is strictly simulated in MySQL (no SMTP/real emails).
- No open/click engagement metrics are generated.
- Non-streaming AI responses with bounded polling for delivery progress (no WebSockets).
- Demo credentials are intended for local development and evaluation only (`DatabaseSeeder` refuses to run in `production`).

## What I Would Fix Next

- **Groq Rate-Limit Resilience:** Add a configurable fallback model (e.g., `openai/gpt-oss-20b`) and clearer user-facing retry timing when Groq's free-tier rate limit (`429`) is hit during multi-turn tool calls.
- **Streaming Agent Progress:** Replace single-request non-streaming chat responses and 2-second delivery polling with Server-Sent Events (SSE) so tool calls and delivery progress appear in real time.
- **Frontend Lint Cleanup & Tests:** Resolve the 8 remaining `oxlint` warnings (`set-state-in-effect`, `preserve-manual-memoization`, `only-export-components`) and add React component tests for the approval confirmation and stale-revision flows.
- **Hardened Production Deployment:** Enforce HTTPS-only cookies (`SESSION_SECURE_COOKIE=true`), add automated CI (GitHub Actions running `php artisan test` and `npm run build`), and add scheduled cleanup for stale `jobs`/`failed_jobs` and expired conversation processing locks.
