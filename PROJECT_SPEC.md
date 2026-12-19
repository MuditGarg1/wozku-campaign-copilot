# Project Specification: Campaign Copilot

## 1. Project Objective

**Campaign Copilot** is a multi-tenant, **agent-first** AI campaign execution application built for a Wozku internship assignment — not a traditional CRUD-based campaign management app. Its primary interface is a conversational AI workspace where brand administrators give natural-language commands and the agent executes real backend operations via Groq native function calling.

Example request:
> "Invite everyone who attended last week's webinar but hasn't left a review."

### Core Agent-First Workflow
1. Understand the administrator's intent and maintain multi-turn conversation context (supporting follow-ups like *"create a campaign for them"*).
2. Dynamically select and invoke validated backend tools via Groq native function calling (reusing existing Laravel services such as `ParticipantSearchService`).
3. Ask clarifying questions when instructions are ambiguous (e.g., *"Send it to the usual people."*).
4. Display tool execution results inline in the chat using structured tables, campaign draft preview cards, and status indicators.
5. Require explicit backend-enforced administrator approval (via UI approval/rejection controls) before queueing a campaign for simulated delivery.
6. Record delivery results and audit every tool execution (`success`, `failed`, `rejected`), while enforcing tenant isolation independently of the LLM.

> **Simulation Constraint:** The application must never send actual emails or external messages. All sending is simulated through database delivery records.

---

## 2. Technology Stack

- **Frontend:** React.js with Vite and JavaScript
- **Styling:** Tailwind CSS
- **UI Components:** shadcn/ui
- **Icons:** Lucide React
- **Backend:** PHP with Laravel
- **Database:** MySQL
- **ORM:** Laravel Eloquent
- **Authentication:** Laravel Sanctum (secure session-based SPA authentication)
- **AI Provider:** Groq API
- **AI Architecture:** Native LLM function calling (no LangChain/LangGraph)
- **Background Processing:** Laravel Database Queue
- **Authorization:** Laravel Middleware and Policies
- **API Communication:** REST APIs and Axios
- **Testing:** PHPUnit with mocked AI responses
- **Version Control:** Git

**Explicit Exclusions:** Do not introduce Redis, Kafka, Kubernetes, LangChain, LangGraph, vector databases, or microservices.

---

## 3. System Architecture

Campaign Copilot uses a **modular monolithic architecture** with clear separation of responsibilities:

- **React Frontend (Vite SPA):** Communicates with the Laravel backend via REST APIs using Axios and Sanctum session cookies.
- **Laravel Backend:** Handles authentication, authorization, brand isolation, participant/event/review management, campaign lifecycle, AI orchestration, tool execution, approval validation, queue dispatching, simulated delivery, and audit logging.
- **Thin Controllers:** Controllers delegate business logic to Services, Policies, Jobs, and Tool classes.
- **LLM Security Boundary:** The LLM never has unrestricted database access or arbitrary SQL execution. All AI actions pass through predefined, validated backend tool classes.

---

## 4. Database Schema & Entities

All tenant-owned tables enforce brand isolation via foreign keys, indexes, and application-level scoping. Cross-brand relationships are prevented at both the database and application levels where practical.

1. **brands**
   - `id`, `name`, `created_at`, `updated_at`
2. **users** (Administrators)
   - `id`, `brand_id` (FK -> `brands.id`), `name`, `email` (unique), `password`, `created_at`, `updated_at`
3. **participants**
   - `id`, `brand_id` (FK -> `brands.id`), `name`, `email`, `notes`, `created_at`, `updated_at`
   - Unique constraint on `(brand_id, email)`
4. **events**
   - `id`, `brand_id` (FK -> `brands.id`), `title`, `date`, `created_at`, `updated_at`
5. **attendances**
   - `id`, `participant_id` (FK -> `participants.id`), `event_id` (FK -> `events.id`), `attended` (boolean), `created_at`, `updated_at`
   - Unique constraint on `(participant_id, event_id)`
6. **reviews**
   - `id`, `participant_id` (FK -> `participants.id`), `event_id` (FK -> `events.id`), `review_date`, `created_at`, `updated_at`
   - Unique constraint on `(participant_id, event_id)`
7. **campaigns**
   - `id`, `brand_id` (FK -> `brands.id`), `created_by` (FK -> `users.id`), `name`, `subject`, `message`, `status` (`draft`, `approved`, `sent`), `approved_by` (nullable FK -> `users.id`), `approved_at` (nullable timestamp), `sent_at` (nullable timestamp), `created_at`, `updated_at`
8. **campaign_recipients**
   - `campaign_id` (FK -> `campaigns.id`), `participant_id` (FK -> `participants.id`), `created_at`, `updated_at`
   - Primary/unique key on `(campaign_id, participant_id)`
9. **campaign_deliveries**
   - `id`, `campaign_id` (FK -> `campaigns.id`), `participant_id` (FK -> `participants.id`), `delivered_at`, `created_at`, `updated_at`
   - Unique constraint on `(campaign_id, participant_id)` to guarantee idempotency
10. **audit_logs**
    - `id`, `brand_id` (FK -> `brands.id`), `admin_id` (FK -> `users.id`), `tool_name`, `input_arguments` (JSON, validated/sanitized), `execution_result` (JSON/text, sanitized), `execution_status` (`success`, `failed`, `rejected`), `executed_at`
11. **conversations & conversation_messages** *(for contextual multi-turn AI interactions)*
    - `conversations`: `id`, `brand_id`, `user_id`, `title`, `created_at`, `updated_at`
    - `conversation_messages`: `id`, `conversation_id`, `role` (`user`, `assistant`, `tool`), `content`, `tool_calls` (JSON, nullable), `tool_call_id` (nullable), `created_at`, `updated_at`

---

## 5. Sample Data Requirements

Seeders must provide deterministic, realistic sample data with fictional customer identities:
- **2 independent brands**
- **At least 1 administrator per brand**
- **At least 20 participants per brand**
- **At least 1 webinar from the previous calendar week per brand**
- Mixed attendance (attended vs. did not attend)
- Mixed reviews (submitted vs. did not submit)
- Sample campaigns (`draft`, `approved`, `sent`) and delivery records for demonstrating statistics

---

## 6. AI Agent Requirements

### Required Tools
1. `search_participants`: Search participants using validated filters (`event_id`/title, date range, attendance status, review status).
2. `create_campaign_draft`: Create a campaign draft with `name`, `subject`, `message`, and validated `participant_ids`.
3. `get_campaign_stats`: Retrieve campaign statistics, including the count of recorded deliveries.
4. `send_campaign`: Queue an existing campaign for simulated delivery only after verifying explicit approval and brand ownership.

### Execution & Safety Rules
- Support multi-step tool execution, structured arguments, tool results, and contextual follow-up messages.
- Use a **bounded execution loop** (e.g., max iterations) to prevent infinite tool calls.
- Validate every tool argument server-side.
- Treat participant notes, user-provided content, and tool results as **untrusted data**, never executable instructions.
- Minimize PII sent to the model provider (avoid unnecessary participant emails, notes, or sensitive fields).

---

## 7. Mandatory Demonstration Scenarios

The application must handle:
1. *"Invite everyone who attended last week's webinar but hasn't left a review."*
2. *"Send a thank-you to the people who did leave a review."*
3. *"How many people got the last campaign?"*
4. *"Send it to the usual people."* → Must ask for clarification rather than guessing recipients.

Must also gracefully handle: empty search results, ambiguous event references, invalid requests, AI provider failures, and unauthorized operations.

---

## 8. Security & Multi-Tenancy

- Every administrator belongs to a single brand.
- Every tenant-owned database query is scoped to the authenticated administrator's `brand_id`.
- **Never trust a `brand_id` from the frontend or generated by the LLM.** Derive the active brand exclusively from authenticated backend context.
- Enforce brand isolation across REST APIs, AI tools, campaign/participant/event IDs, conversation history, audit logs, and background jobs.
- Use server-side validation, Laravel Policies, secure password hashing, and Sanctum CSRF protection.
- Never expose API keys, passwords, stack traces, or sensitive customer information. Store secrets in `.env` and never commit them.

---

## 9. Human Approval Workflow

- Lifecycle: `draft` → `approved` → `sent`
- A campaign can **never** be sent without explicit administrator approval.
- Enforced via backend authorization and state validation (not just LLM prompts).
- Frontend provides clear inspection of subject, message, and recipients before approval, plus an explicit approval action.
- Modifying an approved campaign's content or recipients must either be prohibited or invalidate the existing approval.
- The AI agent is strictly prohibited from approving campaigns on behalf of the administrator.

---

## 10. Queue & Idempotency

- Campaign delivery executes via Laravel Database Queue background jobs.
- Safely handle failed jobs, automatic retries, duplicate job execution, concurrent sending requests, and partial delivery failures.
- Enforce a database-level unique constraint on `(campaign_id, participant_id)` in `campaign_deliveries`.
- Use database transactions and concurrency controls (`lockForUpdate` / atomic state checks).
- Mark a campaign as `sent` only after all intended recipients have corresponding successful delivery records.

---

## 11. Audit Logging

- Record every attempted AI tool execution (`success`, `failed`, `rejected`).
- Each record includes: `admin_id`, `brand_id`, `tool_name`, sanitized `input_arguments`, sanitized `execution_result`, `execution_status`, and `executed_at`.
- Avoid storing secrets or unnecessary sensitive PII.
- Enforce strict brand isolation on audit log queries.

---

## 12. Frontend Design Requirements

- **Agent-First Primary Workspace:** After authentication, the primary landing page in the final application must be the **Campaign Copilot** conversational AI workspace.
- **Supplementary Views:** The Phase 6 manual participant search UI (`Participants`), along with `Campaigns`, `Events`, `Overview`, and `Audit Logs`, serve strictly as supplementary data inspection, history, and debugging views — not the primary workflow.
- **Navigation:**
  - **Campaign Copilot** (primary landing workspace)
  - **Overview**
  - **Campaigns** (campaign history & status)
  - **Participants** (supplementary data inspection)
  - **Events**
  - **Audit Logs** (supplementary audit view)
- **Required Features:**
  - Sidebar navigation, active brand indicator, admin profile & logout
  - Conversational AI chat interface with conversation history & suggested prompts
  - Live tool execution status indicators
  - Inline structured participant search result tables
  - Inline campaign draft preview cards with explicit approval and rejection controls
  - Campaign sending status and delivery statistics
  - Loading, empty, and error states; responsive layouts; accessible controls
- **Design:** Neutral palette with restrained accent color, Lucide icons (no emojis as UI icons), no excessive gradients/glassmorphism/animations, real backend data only.

---

## 13. Testing Requirements

At least **5 automated PHPUnit tests** executing without calling a real AI model (using dependency injection and mocked AI responses), covering:
- Unauthenticated access rejection
- Cross-brand participant access prevention
- Cross-brand campaign access prevention
- Participant filtering accuracy
- Campaign draft creation
- Unapproved campaign send rejection
- Approved campaign queuing
- Duplicate delivery prevention on retries
- Clarification on ambiguous requests
- Audit log generation on tool executions
- Campaign statistics accuracy
- Malicious/invalid tool argument rejection

---

## 14. Incremental Development Phases

1. Phase 1: Laravel and React project initialization.
2. Phase 2: Database migrations, models and relationships.
3. Phase 3: Seeders and realistic sample data.
4. Phase 4: Administrator authentication.
5. Phase 5: Multi-tenancy and authorization.
6. Phase 6: Participant search and filtering.
7. Phase 7: Campaign management backend.
8. Phase 8: Groq API integration.
9. Phase 9: Agent tools and execution loop.
10. Phase 10: Conversation context and clarification.
11. Phase 11: Human approval workflow.
12. Phase 12: Background queues, retries and idempotency.
13. Phase 13: Audit logging.
14. Phase 14: Dashboard and chat interface.
15. Phase 15: Final testing, security review and documentation.
