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
- **Phase 1 (Initialization):** Complete — Laravel 13 backend with Sanctum, MySQL/database queue config, and `GET /api/health` initialized and tested; React + Vite frontend initialized, built, and verified against the backend via Vite proxy.
