# AI_LOG.md — AI Collaboration Log

A concise, factual log of AI tools used, key prompts, architectural decisions, and genuine AI mistakes corrected during the development of **Campaign Copilot**.

- **AI Tool:** Antigravity (Gemini 4 Hydrogen & Gemini 4 Helium)
- **External AI Model Used by Application:** Groq API (`openai/gpt-oss-120b`, native function calling)

---

## Most Important Prompts

1. **Initial Specification & Planning (Phase 0):** Defined the multi-tenant Campaign Copilot architecture, database schema, mandatory tools, human approval lifecycle, queue idempotency, security boundaries, and 15 incremental phases — starting with planning docs (`PROJECT_SPEC.md`, `AGENTS.md`, `AI_LOG.md`) before writing code.
2. **Backend Prerequisite Correction (Phase 1):** Flagged that Phase 1 only created `frontend/` and supplied the local Laravel Herd `php` (`8.5.14`) and `composer` (`2.11.4`) paths so `backend/` could be initialized and verified with Sanctum and `GET /api/health`.
3. **Architecture Clarification — Agent-First Pivot (After Phase 6):** Directed the project away from a manual CRUD/filter dashboard and established the **AI Copilot chat** as the primary post-login workflow, keeping manual participant search and lists as supplementary inspection views.
4. **Native Tool Calling & Orchestration (Phases 8–9):** Requested a custom Laravel `LlmClientInterface` + `GroqClient` (no LangChain) with `AgentOrchestrator`, `ToolRegistry`, server-side `selection_ref`, bounded loops, and transactional write auditing.
5. **Conversation Memory & Human-in-the-Loop Approval (Phases 10–11):** Added MySQL-backed multi-turn conversation memory with atomic tool-call history and SHA-256 revision-checked administrator approval (explicitly forbidding autonomous AI approval).
6. **Idempotent Queues, Auditing & Final Verification (Phases 12–15):** Implemented `SendCampaignJob` with `campaign_dispatches` + `insertOrIgnore` idempotency, centralized `AuditLogService` with secret redaction, `CampaignsPage`, and final verification against assignment criteria.

---

## Development Summary

1. **Phase 0 (Planning):** Created `PROJECT_SPEC.md`, `AGENTS.md`, and `AI_LOG.md`; flagged the initial `Groq` vs. `Gemini` specification conflict and standardized on **Groq API**.
2. **Phase 1 (Initialization):** Set up monorepo (`backend/` + `frontend/`), initialized React + Vite + Tailwind v4 + shadcn/ui + Axios + Lucide, and initialized Laravel 13 with Sanctum, MySQL config, and `GET /api/health` once Laravel Herd PHP/Composer paths were resolved.
3. **Phase 2–3 (Schema & Seeders):** Designed 10 domain migrations with composite `(brand_id, id)` foreign keys, PHP backed enums, 10 Eloquent models, and idempotent seeders for `TechNova` and `GrowthSphere` (25 participants each).
4. **Phase 4–7 (Auth, Multi-Tenancy, Search & Campaigns):** Implemented Sanctum SPA session/CSRF auth, request-scoped `TenantContext`, `EnsureBrandContext`, `forBrand()` query scopes, policies, `ParticipantSearchService`, `CampaignService`, and `CampaignStatsService`.
5. **Phase 8–9 (Groq Client & Agent Orchestrator):** Built `LlmClientInterface`, `GroqClient`, `SystemPromptBuilder`, `AgentOrchestrator`, `ToolRegistry`, native tools (`search_participants`, `create_campaign_draft`, `get_campaign_stats`), transactional write auditing, and the `/copilot` primary React workspace.
6. **Phase 10–11 (Conversation Memory & Human Approval):** Added MySQL-backed `conversations`/`conversation_messages`, bounded tool-call-safe history builder, persisted `selection_ref`/`campaign_ids`, `update_campaign_draft` & `get_campaign_details`, `client_message_id` deduplication, `CampaignApprovalService` with SHA-256 revision fingerprinting, `approve`/`reject` endpoints, and inline approval controls in `CampaignDraftCard`.
7. **Phase 12–13 (Queues, Idempotency & Auditing):** Added `campaign_dispatches`, `CampaignDeliveryService`, `SendCampaignJob` with `insertOrIgnore` backed by `unique(campaign_id, participant_id)`, live `send_campaign` tool, extended `audit_logs`, centralized `AuditLogService` with secret redaction, read-only audit APIs, and `AuditLogsPage`.
8. **Phase 14–15 (Final UI & Verification):** Added `CampaignsPage` (`/campaigns`), completed mobile navigation, removed unused legacy pages (`HomePage.jsx`, `DashboardPage.jsx`), verified demo authentication, live Groq calls, full PHPUnit suite (`94/94` tests, `526` assertions), frontend build, and finalized `README.md` and `DEMO_SCRIPT.md`.

---

## Genuine AI Mistakes & Corrections

1. **Phase 1 — Frontend initialized while Laravel backend was omitted:**
   - **What happened:** On the first Phase 1 pass, `php` and `composer` were not in the default sandboxed shell `PATH`, so the assistant scaffolded only `frontend/` and left `backend/` missing.
   - **Correction:** The user flagged Phase 1 as incomplete and shared the Laravel Herd PHP (`8.5.14`) and Composer (`2.11.4`) paths. Backend initialization, Sanctum setup, `GET /api/health`, and live Vite proxy verification were completed before advancing.

2. **Phase 6 — Participant search UI overemphasized manual filtering:**
   - **What happened:** The Phase 6 frontend made a manual filter page (`ParticipantsPage`) the primary post-login experience instead of an agent-first conversational workspace.
   - **Correction:** The user clarified that Campaign Copilot is an agent-first conversational AI execution app. Updated `PROJECT_SPEC.md` and `AGENTS.md`, made `/copilot` the default post-login workspace in Phase 9, and kept `/participants` as a supplementary inspection view.

3. **Phase 8–9 — Default Groq model unavailable & overly cautious draft prompt:**
   - **What happened:** `llama-3.3-70b-versatile` returned `404 model_unavailable` for the user's Groq API key, and during live Scenario 2 testing `openai/gpt-oss-120b` asked the user to supply the campaign name/subject/message instead of generating them.
   - **Correction:** Listed enabled models via Groq's `/models` endpoint, switched `GROQ_MODEL` to verified `openai/gpt-oss-120b`, and refined `SystemPromptBuilder` to generate draft copy automatically whenever the audience and purpose are clear. Re-verified Scenario 2 live end-to-end.
