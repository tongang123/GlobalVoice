# LinguaFlow — React + Laravel Translation Web App

A modern full-stack translation app built with **React (Vite)** for **Vercel** and **Laravel 12 API** for **Render**.

## Features

- **6 Languages:** English (`en`), Khmer (`km`), Spanish (`es`), French (`fr`), Chinese (`zh`), Japanese (`ja`)
- **Tone Control:** Switch between **Formal**, **Casual**, and **Business** styles
- **Voice-to-Text Input:** Browser `SpeechRecognition` API mapped to each selected source language
- **Document Translation:** Upload `.txt` or `.docx` files (up to 5 MB) and download the translated file (Word `.docx` styles/formatting are preserved via XML translation)
- **Pluggable Translation API:** Switch between **Demo Mode**, **Gemini**, **OpenAI**, or **Google Cloud Translate** using environment variables in `backend/.env`
- **User Accounts & Admin-Only Analytics:** Visitors and registered users can translate; only accounts with `role = 'admin'` see the **Admin** tab and can inspect unique users, registered accounts, daily usage charts, top language pairs, and recent logs.

---

## Project Structure

```text
d:\Translate\
├── frontend/          # React + Vite SPA (Deploy to Vercel)
├── backend/           # Laravel 12 REST API + Docker (Deploy to Render)
└── render.yaml        # Render Blueprint (API Web Service + PostgreSQL)
```

---

## Run Locally (Windows)

### 1. Start the Laravel Backend (`http://localhost:8000`)

```powershell
cd backend
php artisan migrate --database=pgsql_direct
php artisan db:seed --class=AdminUserSeeder
php artisan serve
```

> **Default Admin Account (local):**
> - Email: `admin@example.com`
> - Password: `password123`
> (Configured via `ADMIN_EMAIL` and `ADMIN_PASSWORD` in `backend/.env`)

### 2. Start the React Frontend (`http://localhost:5173`)

Open a second terminal:

```powershell
cd frontend
npm install
npm run dev
```

Visit `http://localhost:5173` in Chrome or Edge (for full `SpeechRecognition` voice support).

---

## Plug In Your Own Translation API Key

Open `backend/.env` and set `TRANSLATION_PROVIDER` and `TRANSLATION_API_KEY`:

### Option A: Google Gemini (Recommended — full Khmer + Tone support)
```env
TRANSLATION_PROVIDER=gemini
TRANSLATION_API_KEY=your_gemini_api_key_here
TRANSLATION_MODEL=gemini-2.5-flash
```

### Option B: OpenAI (or OpenAI-compatible API — full Khmer + Tone support)
```env
TRANSLATION_PROVIDER=openai
TRANSLATION_API_KEY=your_openai_api_key_here
TRANSLATION_MODEL=gpt-4o-mini
```

### Option C: Google Cloud Translate v2
```env
TRANSLATION_PROVIDER=google
TRANSLATION_API_KEY=your_google_translate_key_here
```

*(If `TRANSLATION_API_KEY` is blank, the backend automatically runs in **Demo Mode** so you can test every feature immediately.)*

---

## Deploying to Render (Laravel) + Vercel (React)

### Step 1: Push this repository to GitHub

```powershell
git remote add origin https://github.com/<your-username>/<your-repo>.git
git push -u origin master
```

### Step 2: Deploy Laravel Backend to Render (with Neon PostgreSQL)

1. Go to [Render Dashboard](https://dashboard.render.com/) -> **New +** -> **Blueprint**.
2. Connect your GitHub repository — Render will automatically read `render.yaml` and create the `translate-api` Docker Web Service.
3. Set your environment variables on Render:
   - `DATABASE_URL`: your Neon **pooled** connection string (`-pooler` hostname) for app queries
   - `DATABASE_URL_UNPOOLED`: your Neon **direct** connection string (no `-pooler`) for `php artisan migrate --database=pgsql_direct --force`
   - `ADMIN_PASSWORD`: choose a strong admin password
   - `TRANSLATION_PROVIDER` & `TRANSLATION_API_KEY`: your chosen provider and API key (or keep `free`/`demo` to test)
   - `FRONTEND_URL`: leave blank for now, then paste your Vercel URL after Step 3
4. Note your live Render API URL, e.g. `https://translate-api-xxxx.onrender.com`.

> **Tip:** Generate a Laravel `APP_KEY` locally with `php artisan key:generate --show` and paste it as `APP_KEY` in Render (Laravel expects the `base64:...` format).

### Step 3: Deploy React Frontend to Vercel

1. Go to [Vercel Dashboard](https://vercel.com/new) -> import your GitHub repository.
2. Set **Root Directory** to `frontend`.
3. Add Environment Variable:
   - `VITE_API_BASE_URL` = `https://translate-api-xxxx.onrender.com` (your Render URL, no trailing slash)
4. Click **Deploy**.
5. Copy your live Vercel URL (e.g. `https://linguaflow.vercel.app`) back into Render's `FRONTEND_URL` environment variable so CORS allows your frontend.

---

## Running Tests

```powershell
# Backend (Laravel PHPUnit)
cd backend
php artisan test

# Frontend (Vitest + React Testing Library)
cd frontend
npm test -- --run
npm run build
```
