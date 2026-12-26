# Translate Web App — Full-Stack Design Document

**Date:** 2026-12-26
**Workspace:** `d:\Translate`
**Stack:** React (Vite) on Vercel + Laravel 11 API on Render

---

## 1. Intent & Why

The user is learning full-stack web development and wants a clean, modern, single-page translation web app built with **React** (hosted on **Vercel**) and **Laravel** (hosted on **Render**). Beyond core text, voice, and document translation, the user wants user accounts and usage analytics so they can see how many people use the app—strictly visible to **admin** users only.

Because this is a learning project, the codebase should be cleanly structured, easy to read, effortless to run locally on Windows, and straightforward to connect to any translation API key via `.env`.

---

## 2. Goals, Non-Goals & Anti-Goals

### Goals
- **Core Text Translator:** Source and target text boxes, language selectors for **English (`en`), Khmer (`km`), Spanish (`es`), French (`fr`), Chinese (`zh`), and Japanese (`ja`)**, swap button (swaps languages and text), copy button with confirmation feedback, and a **Tone selector** (`Formal`, `Casual`, `Business`).
- **Voice-to-Text Input:** Microphone button in the source box using the browser's `SpeechRecognition` (`webkitSpeechRecognition`) API mapped to the selected source language, with clear listening state and graceful fallback when unsupported by the browser.
- **Document Translation Tab:** Upload `.txt` or `.docx` files (up to 5 MB), translate server-side using the selected languages and tone, and download the translated file (preserving `.docx` formatting via XML text translation).
- **Pluggable Translation API (Backend):** Structured in Laravel with a clean driver interface so plugging in a personal API key only requires setting `TRANSLATION_PROVIDER` and `TRANSLATION_API_KEY` in `backend/.env`. Supports **Gemini**, **OpenAI**, **Google Cloud Translate**, and a built-in **Demo** driver (default when no key is configured so every feature works immediately out of the box).
- **User Accounts & Usage Tracking:** Users can register and sign in. Guests may also translate without logging in (identified via an anonymous browser-generated `visitor_id` UUID). Every translation is logged to the database.
- **Admin-Only Analytics Dashboard:** Only accounts with `role = 'admin'` see the **Admin** tab in the UI and are permitted to query `/api/admin/*`. Shows total unique users (registered + anonymous guests), registered account count, total translations (text vs. document), daily activity (last 7 days), popular language pairs, tone breakdown, registered user list, and recent usage logs.
- **Vercel + Render Deployment Ready:** Monorepo containing `frontend/vercel.json`, `backend/Dockerfile`, `render.yaml`, CORS configuration, and a clear `README.md` covering local setup, API key configuration, and deployment steps.

### Non-Goals
- Email verification, password reset emails, or OAuth social login (avoids requiring an external SMTP/OAuth provider).
- Permanent cloud object storage of uploaded/translated documents (documents are translated on demand, streamed back as downloads, and temporary files deleted immediately).
- Real-time audio-to-audio interpretation or multi-user live collaboration.

### Anti-Goals
- **Exposing API keys in frontend JavaScript** — all translation API calls go through Laravel.
- **Cross-site cookie breakage** — must work reliably on default `*.vercel.app` + `*.onrender.com` URLs without requiring a custom domain.
- **Corrupting `.docx` layout** — must not strip a `.docx` down to plain unformatted text when exporting `.docx`.

---

## 3. Environment & Constraints

- **Local Machine (Windows):** Node `v26.15.0`, PHP `8.2.12` (XAMPP), and Git are installed. `C:\xampp\php\composer.bat` currently references a missing `composer.phar` (`c:\Users\ROG\OneDrive\Desktop\Coding\composer.phar`), so local setup must ensure a working `composer.phar` is available (e.g., downloaded locally) and verify PHP `ext-zip` and `ext-pdo_sqlite` are enabled.
- **Cross-Domain Hosting:** Vercel (`*.vercel.app`) and Render (`*.onrender.com`) do not share a parent domain. Authentication must use **Laravel Sanctum Bearer Tokens** (`Authorization: Bearer <token>`) and Laravel CORS must whitelist `FRONTEND_URL` and expose download headers (`Content-Disposition`, `X-Translation-Provider`, `X-Demo-Mode`).
- **Database Strategy:** Local development uses **SQLite** (zero DB server setup). Production on Render uses **PostgreSQL** via `DATABASE_URL` (works with Render Managed PostgreSQL or free external Postgres like Neon/Supabase).
- **SpeechRecognition Support:** Browser `SpeechRecognition` requires HTTPS or `localhost` and is mainly supported in Chromium browsers and Safari; unsupported browsers must show a clear disabled state.

---

## 4. Approaches Considered

1. **Selected — Monorepo + Laravel Sanctum Bearer Tokens + SQLite (local) / PostgreSQL (production):**
   - `frontend/` (React + Vite -> Vercel) and `backend/` (Laravel 11 Docker API -> Render), wired with `vercel.json`, `Dockerfile`, and `render.yaml`.
   - Avoids cross-domain cookie issues between `vercel.app` and `onrender.com`, requires zero local database setup, and persists user/analytics data cleanly in PostgreSQL on Render.
   - *Trade-off:* Render's free PostgreSQL expires after 30 days (easily replaced with a free Neon/Supabase `DATABASE_URL`), and Render free web services sleep after 15 minutes of inactivity.
2. **Rejected — Sanctum Cookie-Based SPA Auth:**
   - Fails on default `*.vercel.app` + `*.onrender.com` domains due to third-party cookie restrictions unless the user buys and configures a custom domain.
3. **Rejected — SQLite in Production:**
   - Render's free web service uses an ephemeral filesystem, wiping user accounts and analytics on every restart or redeploy unless a paid Persistent Disk is attached.

---

## 5. System Design

### Repository Structure
```text
d:\Translate\
├── frontend/                  # React + Vite SPA (Vercel root directory)
│   ├── src/
│   │   ├── api/               # Axios/fetch client, auth token & visitor_id handling
│   │   ├── components/        # Navbar, TextTranslator, DocumentTranslator, AuthModal, AdminDashboard
│   │   ├── hooks/             # useSpeechRecognition, useAuth
│   │   └── constants/         # Languages (6), Tones (3)
│   ├── vercel.json
│   └── .env.example
├── backend/                   # Laravel 11 API (Render root directory)
│   ├── app/
│   │   ├── Http/Controllers/  # AuthController, TranslateController, AdminStatsController
│   │   ├── Http/Middleware/   # EnsureUserIsAdmin
│   │   └── Services/
│   │       ├── Translation/   # TranslationProviderInterface, TranslationManager, Gemini/OpenAI/Google/Demo drivers
│   │       └── DocumentTranslationService.php
│   ├── database/
│   │   ├── migrations/        # users (with role), translation_logs, personal_access_tokens
│   │   └── seeders/           # AdminUserSeeder
│   ├── Dockerfile             # PHP 8.2-Apache + pdo_pgsql + pdo_sqlite + zip
│   └── .env.example
├── render.yaml                # Render Blueprint (Web Service + PostgreSQL)
└── README.md                  # Local setup, API key guide, Vercel & Render deployment guide
```

### Database Schema
- **`users`**: Standard Laravel `users` table + `role` string column (`'user'` default, `'admin'` for admins).
- **`personal_access_tokens`**: Standard Laravel Sanctum table.
- **`translation_logs`**:
  - `id` (bigIncrements)
  - `user_id` (nullable foreignId -> `users.id`, `nullOnDelete`)
  - `visitor_id` (string 64, indexed — anonymous client UUID or `"user:{id}"` fallback)
  - `type` (`'text'` | `'document'`)
  - `source_lang` (string 10)
  - `target_lang` (string 10)
  - `tone` (`'formal'` | `'casual'` | `'business'`)
  - `char_count` (unsignedInteger)
  - `provider` (string 32)
  - `file_extension` (nullable string 10)
  - `timestamps`

### API Contract
| Method | Endpoint | Auth | Purpose |
|---|---|---|---|
| `GET` | `/api/health` | Public | Render health check; returns `{ status, provider, demo_mode }` |
| `POST` | `/api/auth/register` | Public | Registers a `'user'` account; returns `{ token, user }` |
| `POST` | `/api/auth/login` | Public | Authenticates user; returns `{ token, user }` |
| `POST` | `/api/auth/logout` | Sanctum | Revokes current access token |
| `GET` | `/api/auth/me` | Sanctum | Returns current authenticated user (including `role`) |
| `POST` | `/api/translate/text` | Optional Sanctum | Translates `{ text, source_lang, target_lang, tone }`, logs usage, returns `{ translated_text, provider, demo_mode }` |
| `POST` | `/api/translate/document` | Optional Sanctum | Accepts `multipart/form-data` (`file`, `source_lang`, `target_lang`, `tone`), translates `.txt`/`.docx`, logs usage, streams translated file download |
| `GET` | `/api/admin/stats` | Sanctum + Admin (`403` for non-admin) | Returns analytics summary, 7-day trend, language pair stats, tone breakdown, user list, and recent logs |

### Pluggable Translation Engine (Our Call)
- Configured in `backend/config/translation.php` reading from `.env`:
  - `TRANSLATION_PROVIDER=demo` (`demo` | `gemini` | `openai` | `google`)
  - `TRANSLATION_API_KEY=`
  - `TRANSLATION_MODEL=` (optional override, e.g. `gemini-2.5-flash` or `gpt-4o-mini`)
- If a real provider is chosen without an API key, the backend cleanly falls back to `demo` (or returns a helpful configuration error if `TRANSLATION_STRICT=true`, default `false` for learning convenience).
- `TranslationProviderInterface` exposes `translate(...)` and `translateBatch(array $texts, ...)` so `.docx` paragraphs are translated in efficient batches rather than one HTTP request per paragraph.

### Document Translation Pipeline (Our Call)
- **`.txt`:** Validate UTF-8 / size (<= 5 MB), split into paragraph chunks (~3,000 chars per batch), translate via `translateBatch`, return `translated_<filename>.txt`.
- **`.docx`:** Copy uploaded file to a temp file, open with `ZipArchive`, load `word/document.xml` via `DOMDocument`, collect non-empty `<w:p>` paragraphs (concatenating their `<w:t>` nodes), translate in batches, place each translated paragraph into its first `<w:t>` node (with `xml:space="preserve"`) and clear sibling `<w:t>` text nodes in that paragraph so paragraph styles, headings, tables, and margins are preserved. Stream `translated_<filename>.docx` and delete temp files after sending.

### Admin Counting Logic (Our Call)
- **Unique People (`unique_people`):** Count of distinct registered `user_id`s that have translated (plus total registered users shown separately) and distinct guest `visitor_id`s (where `user_id` is null), reported clearly as:
  - `registered_users`: total accounts in `users`
  - `active_registered_users`: distinct `user_id` in `translation_logs`
  - `unique_guest_visitors`: distinct `visitor_id` in `translation_logs` where `user_id IS NULL`
  - `total_unique_people`: `registered_users + unique_guest_visitors` (total people who signed up or used the app as guests)
- **Seeded Admin Account:** `DatabaseSeeder` creates an admin user from `.env` (`ADMIN_EMAIL=admin@example.com`, `ADMIN_PASSWORD=password123`) using `firstOrCreate` so it's safe to run repeatedly on deploy.

### Frontend UX (Our Call)
- Clean modern light theme with Google Fonts (`Inter` + `Noto Sans Khmer` for crisp Khmer rendering).
- Top navigation bar: Brand, **Text** tab, **Documents** tab, **Admin** tab (only rendered when `user?.role === 'admin'`), and Sign In / Account menu.
- **Text Tab:** Language bar (Source dropdown, Swap button, Target dropdown), Tone pills (`Formal`, `Casual`, `Business`), side-by-side Source & Target cards, Microphone voice-to-text button with live listening indicator, character counter, Translate button, Copy button with feedback, and subtle "Demo Mode" banner when no real API key is configured yet.
- **Documents Tab:** Drag-and-drop / file picker for `.txt` & `.docx`, shared language & tone selectors, upload progress state, and automatic translated file download.
- **Admin Dashboard:** KPI cards, 7-day usage bar chart, language pair & tone breakdown bars, registered users table, and recent activity table.

---

## 6. Left to the Builder

- Exact CSS color tokens, spacing, and responsive breakpoints.
- Component file granularity and UI micro-interactions.
- Automated test coverage (Laravel feature tests for auth, admin 403/200 enforcement, text & `.txt`/`.docx` translation, and stats aggregation; React build/lint verification).
- Batch chunk sizing details for large documents.
