# Campaign Copilot — 3–5 Minute Demo Script

## 0:00 – 0:30 | Introduction
- Show the Login Page (`http://localhost:5173/login`).
- *"Hi, this is Campaign Copilot — a multi-tenant, AI-powered campaign execution app built with Laravel 13, React, MySQL, and Groq native function calling. Brand admins manage campaigns using natural language, and every write is backed by real backend services, strict tenant isolation, human approval, idempotent database queues, and full audit logging. No real emails are ever sent — all delivery is simulated in MySQL."*
- Sign in as **TechNova Admin** (`admin@technova.example` / `CampaignCopilot!2026`).

## 0:30 – 1:15 | Natural-Language Search & Multi-Turn Memory
- In **AI Copilot** (`/copilot`), type:
  > *"Find participants who attended last week's webinar but haven't submitted a review."*
- Show the **Tool Execution Indicator** (`Participants searched`) and the **ParticipantResultsCard** returning **8** TechNova participants.
- In the **same conversation**, type:
  > *"Create a friendly feedback reminder campaign for them."*
- Point out that the agent reused the persisted `selection_ref` from conversation memory — creating a real **draft** campaign with all **8** recipients and showing the **CampaignDraftCard**.
- Follow up:
  > *"Make the subject more professional."*
- Refresh the browser briefly to show the conversation persists from MySQL.

## 1:15 – 2:15 | Human Approval & Blocked Pre-Approval Send
- Ask the agent:
  > *"Send this campaign."*
- Show that sending is **blocked** (`approval_required`) because the campaign is still a `draft`. Explain there is **no `approve_campaign` AI tool** — approval must come from the human admin.
- Click **Approve Campaign** on the card, review the confirmation prompt, and click **Confirm Approval**. Point out the SHA-256 revision check that prevents approving stale previews.

## 2:15 – 3:15 | Background Simulated Delivery & Idempotency
- Ask the agent to send again (or click **Send Campaign**).
- Show it moves to **Queued** (`SendCampaignJob` on Laravel's database queue).
- Point to the running terminal (`php artisan queue:work --tries=3 --timeout=60`).
- Watch the delivery progress card poll and complete at **8/8 (100%)** and transition to **Sent**.
- Request sending again to show duplicate delivery is blocked (`already_sent`), backed by `unique(campaign_id, participant_id)` in `campaign_deliveries`.
- Ask: *"Show statistics for my latest sent campaign."* to show real DB-calculated simulated stats.

## 3:15 – 3:45 | Ambiguity Handling
- Click **New chat** and type:
  > *"Send it to the usual people."*
- Show that the agent asks for clarification instead of guessing recipients or writing to the database.

## 3:45 – 4:30 | Audit Logs, Campaign History & Tenant Isolation
- Open **Campaigns** (`/campaigns`) to show the history table (`draft`, `approved`, `sent`).
- Open **Activity Logs** (`/audit-logs`), expand a few rows to show sanitized arguments/results, `action_source` (`ai_tool`, `administrator_action`, `background_queue`), status, and duration.
- Sign out and sign in as **GrowthSphere Admin** (`admin@growthsphere.example`). Ask *"Show statistics for my latest sent campaign."* → shows **15/15** (GrowthSphere only, zero TechNova data).

## 4:30 – 5:00 | Architecture & Automated Tests Wrap-Up
- Briefly mention the modular monolith architecture (Laravel Services + Policies + Jobs + Groq `LlmClientInterface`) and highlight the **94 passing PHPUnit tests (526 assertions)** using mocked AI responses with zero live API calls in CI.
