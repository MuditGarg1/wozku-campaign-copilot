# AI_LOG.md — AI Collaboration Log

This log records AI tools used, key prompts, and any genuine AI mistakes and their corrections throughout the development of **Campaign Copilot**.

---

## Session 1 — Initial Planning (Phase 0)

- **Date:** 2026-12-19
- **AI Tool:** Antigravity (Gemini 4 Hydrogen)
- **Prompt Summary:**
  - Define full project specification for **Campaign Copilot** (Wozku internship assignment): multi-tenant AI-powered campaign management app using Laravel, React (Vite + Tailwind + shadcn/ui + Lucide), MySQL, Laravel Sanctum, Laravel Database Queue, and native LLM function calling.
  - Current task restricted to **Planning Only**: inspect workspace, create `PROJECT_SPEC.md`, `AGENTS.md`, and `AI_LOG.md`, identify architectural risks/conflicts, propose folder structure, explain implementation approach, and suggest the initial commit message without initializing code or installing dependencies.
- **Actions Taken:**
  - Inspected empty workspace directory.
  - Created `PROJECT_SPEC.md`, `AGENTS.md`, and `AI_LOG.md`.
  - Identified specification conflict between Section 2 (`Groq API`) and Phase 8 (`Gemini API integration`) for clarification before Phase 8.
- **Mistakes / Corrections:**
  - None recorded in this phase.

---

## Session 2 — Phase 1: Project Initialization

- **Date:** 2026-12-19
- **AI Tool:** Antigravity (Gemini 4 Hydrogen)
- **Prompt Summary:**
  - Execute Phase 1: inspect environment, standardize on Groq API in planning docs, set up monorepo (`backend/` + `frontend/`), initialize Laravel with Sanctum and `GET /api/health`, initialize React + Vite + Tailwind + shadcn/ui + Lucide + Axios + React Router with minimal health-status landing screen, configure `.gitignore` and `.env.example`, write `README.md`, and verify builds/tests.
- **Mistakes / Corrections:**
  - None recorded in this phase.

---

## Session 3 — Phase 2: Database Migrations, Models and Relationships

- **Date:** 2026-12-19
- **AI Tool:** Antigravity (Gemini 4 Hydrogen)
- **Prompt Summary:**
  - Implement Phase 2: MySQL migrations, composite cross-brand foreign keys, PHP backed enums (`CampaignStatus`, `AuditLogStatus`), 10 Eloquent models with explicit relationship return types and mass-assignment protection, and MySQL-backed PHPUnit schema/constraint tests.
- **Mistakes / Corrections:**
  - None recorded in this phase.

---

## Session 4 — Architecture Clarification: Agent-First Application

- **Date:** 2026-12-19
- **AI Tool:** Antigravity (Gemini 4 Hydrogen)
- **Prompt Summary:**
  - Clarified that Campaign Copilot is an agent-first conversational execution application where the AI Copilot chat is the primary post-login workspace, reusing backend services via Groq native function calling.
- **Mistakes / Corrections:**
  - The initial Phase 6 participant search UI overemphasized manual filtering; the user redirected the project toward an agent-first workflow where manual search/list pages remain supplementary data inspection and debugging views. Updated `PROJECT_SPEC.md` and `AGENTS.md` accordingly while preserving all existing Phase 6 backend services and tests.

---

## Session 5 — Phase 8: Groq LLM Integration

- **Date:** 2026-12-19
- **AI Tool:** Antigravity (Gemini 4 Hydrogen)
- **Prompt Summary:**
  - Integrate Groq Chat Completions API (`/chat/completions`) via Laravel's HTTP client behind `LlmClientInterface`, with normalized `LlmResponse`/`LlmToolCall` DTOs, native function calling support, `SystemPromptBuilder`, `groq:test` Artisan command, and HTTP-faked PHPUnit tests.
- **Decisions:**
  - Selected `llama-3.3-70b-versatile` as the configurable default model for native tool calling support, with `temperature=0.2` and bounded retries on transient `429`/`5xx`/connection errors only.

---

## Session 6 — Phase 9: AI Agent Orchestration & Conversational Workspace

- **Date:** 2026-12-19
- **AI Tool:** Antigravity (Gemini 4 Hydrogen)
- **Prompt Summary:**
  - Implement Phase 9: `AgentOrchestrator`, `ToolRegistry`, `ToolExecutionContext`, native tools (`search_participants`, `create_campaign_draft`, `get_campaign_stats`), `POST /api/agent/chat`, transactional write auditing, and replace the primary frontend route with `/copilot` inside `AppShell`.
- **Mistakes / Corrections:**
  - During live Groq verification (`openai/gpt-oss-120b`), Scenario 2 initially asked the user for a campaign name/subject/message instead of generating them and executing tools. Refined `SystemPromptBuilder` to instruct the model to generate `name`, `subject`, and `message` whenever the audience and purpose are clear, then re-verified Scenario 2 end-to-end (`search_participants` → `create_campaign_draft` with 8 recipients).

---

## Session 7 — Phase 10 & 11: Conversation Memory & Human Approval

- **Date:** 2026-12-20
- **AI Tool:** Antigravity (Gemini 4 Helium)
- **Prompt Summary:**
  - Implement Phase 10 (MySQL-backed persistent conversations, bounded tool-call-safe LLM history, persisted `selection_ref` & campaign references, `update_campaign_draft` & `get_campaign_details` tools, `client_message_id` deduplication, per-conversation lock, React sidebar history) and Phase 11 (`CampaignApprovalService` with SHA-256 revision fingerprinting, `approve`/`reject` endpoints, guarded `send_campaign` boundary, authoritative artifact sync on conversation load, and `CampaignDraftCard` confirmation UI).
- **Decisions / Corrections:**
  - Added `SendCampaignTool` as a guarded Phase 11 boundary (`approval_required` for drafts, `sending_unavailable` for approved campaigns) with no `approve_campaign` tool so the LLM cannot approve or send. Updated the Phase 9 unknown-tool test to use `delete_all_campaigns` accordingly.

---

## Session 8 — Phase 12 & 13: Queued Delivery, Idempotency & Complete Auditing

- **Date:** 2026-12-20
- **AI Tool:** Antigravity (Gemini 4 Helium)
- **Prompt Summary:**
  - Implement Phase 12 (`campaign_dispatches`, `CampaignDeliveryService`, `SendCampaignJob`, live `send_campaign` AI tool, `send` & `delivery-status` endpoints, bounded UI polling) and Phase 13 (extended `audit_logs`, centralized `AuditLogService` with secret redaction & payload bounds, read-only `GET /api/audit-logs`, and React `AuditLogsPage`).
- **Decisions:**
  - Used `unique(campaign_id)` on `campaign_dispatches` plus `insertOrIgnore` on `campaign_deliveries` backed by `unique(campaign_id, participant_id)` for database-enforced idempotency across retries and concurrent workers.
