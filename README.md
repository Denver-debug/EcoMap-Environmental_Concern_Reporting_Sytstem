# EcoMap

**A Gamified GIS-Based Environmental Concern Reporting and Response System for Municipal Environment and Natural Resources Offices (MENRO).**

*Report. Respond. Restore.*

Residents report environmental concerns (illegal dumping, waste burning, water and coastal pollution, and more) with a map pin and photos. Their MENRO office verifies, assigns, responds to, and resolves each report, and every step is visible to the reporter. Verified reports earn EcoPoints, badges, and challenge rewards. EcoMap is one platform for many MENRO offices: MENRO Gloria (Oriental Mindoro) is the initial office, and further municipalities are onboarded through the administration screens without code changes.

> EcoMap is not an emergency dispatch service.

---

## Contents

- [Architecture](#architecture)
- [Requirements](#requirements)
- [Setup](#setup)
- [Running EcoMap](#running-ecomap)
- [Development accounts](#development-accounts)
- [Testing](#testing)
- [Configuration](#configuration)
- [Deployment notes](#deployment-notes)
- [Known limitations](#known-limitations)
- [Further documentation](#further-documentation)

## Architecture

```
EcoMap/
├── backend/    Laravel 13 REST API (PHP 8.4), MySQL, Sanctum cookie authentication
└── frontend/   React 19 single-page application (JavaScript), Vite, Tailwind CSS v4, Leaflet
```

- **Backend:** Laravel 13 serves a JSON API under `/api`. Authorization runs on the server through policies and a single `Jurisdiction` service, which keeps every query inside the user's municipality scope. Report workflow, EcoPoints, badges, and challenges run in database transactions with idempotency keys.
- **Frontend:** a React SPA built with Vite. It uses TanStack Query for server state, React Router for routing, and Leaflet with OpenStreetMap tiles for maps.
- **Authentication:** Laravel Sanctum's stateful cookie mode. In development the Vite server proxies `/api` and `/sanctum` to Laravel, so the browser sees one origin.

More detail is in [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) (roles, tenancy, status workflow, challenge lifecycle, points), [docs/DATABASE.md](docs/DATABASE.md) (ERD and constraints) and [docs/API.md](docs/API.md) (endpoints).

## Requirements

| Tool | Version used | Notes |
|---|---|---|
| PHP | 8.4 (8.3+ supported) | Extensions: `pdo_mysql`, `gd`, `exif`, `fileinfo`, `intl`, `mbstring` |
| Composer | 2.x | |
| MySQL | 8.4 (8.0+) | InnoDB, `utf8mb4` |
| Node.js | 24 (22+) | npm 10+ |

On Windows, [Laragon](https://laragon.org/) provides PHP, MySQL, and Composer.

## Setup

### 1. Database

Create an empty database (and, optionally, a second one for browser tests):

```sql
CREATE DATABASE ecomap CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE ecomap_e2e CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; -- Playwright tests only
```

### 2. Backend

```bash
cd backend
composer install
cp .env.example .env          # then set DB_USERNAME / DB_PASSWORD
php artisan key:generate
php artisan migrate --seed    # reference data + development demo data
```

`db:seed` always loads the reference data. That covers the roles, Oriental Mindoro's 2nd District, MENRO Gloria and its 27 barangays, the concern categories, the starter badges, and the +25 verification point rule. Outside production it also loads clearly labelled **demonstration data**. Set `ECOMAP_SEED_DEMO=false` to skip the demo data. Re-running the seeders is safe: it restores the development accounts without duplicating demo records, and `php artisan migrate:fresh --seed` rebuilds everything.

Evidence photos are stored on the private `local` disk (`storage/app/private`) and served only through an authorized endpoint. Do **not** run `storage:link` for them.

### 3. Frontend

```bash
cd frontend
npm install
cp .env.example .env          # optional; defaults proxy to http://localhost:8000
```

## Running EcoMap

Use three terminals:

```bash
# 1. API (http://localhost:8000)
cd backend && php artisan serve

# 2. Scheduler: activates and completes challenges on time
cd backend && php artisan schedule:work

# 3. Web app (http://localhost:5173)
cd frontend && npm run dev
```

Open **http://localhost:5173**. Challenge lifecycle changes are also applied whenever challenge lists are loaded, so a demo still works without the scheduler. Run the scheduler for exact timing.

For usable speed, enable OPcache in the `php.ini` that runs `php artisan serve`. Laragon ships with it commented out, which makes every API request roughly 5–12× slower. See [docs/PERFORMANCE.md](docs/PERFORMANCE.md#development-setup).

MySQL must be running too (in Laragon, **Start All**). If sign-in reports that EcoMap is temporarily unavailable, or the registration page cannot load municipalities, the API or MySQL is not running. Development builds name the likely cause next to the message, and `backend/storage/logs/laravel.log` has the details.

## Development accounts

These accounts are created by `DemoSeeder` **for local development only**. The password for all of them is `password`. The demo seeder never runs in production. Do not deploy a database seeded with these accounts.

| Role | Email | Area |
|---|---|---|
| Community user (Ana Reyes, Brgy. Maligaya) | `ana.reyes@ecomap.test` | `/app` |
| MENRO administrator (Maria Santos, MENRO Gloria) | `maria.santos@ecomap.test` | `/menro` |
| MENRO staff (Joel Mendoza, MENRO Gloria) | `joel.mendoza@ecomap.test` | `/menro` |
| MENRO staff (Liza Ramos, MENRO Gloria) | `liza.ramos@ecomap.test` | `/menro` |
| District administrator (Oriental Mindoro 2nd District) | `district@ecomap.test` | `/district` |
| System administrator | `admin@ecomap.test` | `/admin` |
| MENRO administrator, fictional Demo Town | `demo.admin@ecomap.test` | `/menro` |
| Community user, fictional Demo Town | `demo.resident@ecomap.test` | `/app` |

The sign-in page lists these accounts only in development builds. If one stops working (password changed, account suspended, or role removed), run `php artisan db:seed` again. It restores the development accounts and never modifies accounts that are not demonstration data.

**About the demonstration data:**
- All demo reports, users, and challenges are flagged `is_demo`, and the interface labels them "Demonstration data · Not live municipal records".
- Report pins are approximate points scattered around the town center.
- Photos are generated placeholders marked "Sample evidence".
- **Demo Town** is fictional; its map center is offshore so it cannot be mistaken for a real place. It exists to demonstrate isolation between municipalities.
- No municipal boundary is seeded, because no verified boundary data is bundled.

## Testing

Results of the latest run are recorded in [docs/TESTING.md](docs/TESTING.md).

### Backend

```bash
cd backend
php artisan test --compact        # Pest feature tests (SQLite in memory)
vendor/bin/phpstan analyse        # Larastan, level 7
vendor/bin/pint --test            # code style
```

To run the suite against MySQL instead, create a database named `ecomap_test` and run:

```bash
DB_CONNECTION=mysql DB_DATABASE=ecomap_test php artisan test --compact
```

### Frontend

```bash
cd frontend
npm run lint
npm run build
npx playwright install chromium   # first time only
npx playwright test               # end-to-end and responsive checks
```

The Playwright run starts its own API on port 8010 and Vite on port 5174. It writes `backend/.env.e2e` (database `ecomap_e2e`), then rebuilds and seeds that database, so your development database is never touched. It covers:
- The full report workflow across the resident, MENRO administrator, and staff roles.
- Access isolation.
- Every key screen for each role at 320, 375, 390, 768, 1024, and 1440 px, asserting no horizontal overflow.

Screenshots go to `frontend/e2e/screenshots/` (git-ignored).

## Configuration

Backend settings live in `backend/.env` (see `.env.example`) and `backend/config/ecomap.php`.

| Setting | Purpose |
|---|---|
| `FRONTEND_URL` | SPA origin, used for CORS and the API root redirect |
| `SANCTUM_STATEFUL_DOMAINS` | Hosts that receive cookie-based authentication |
| `CORS_ALLOWED_ORIGINS` | Extra origins allowed by CORS (defaults to `FRONTEND_URL`) |
| `ECOMAP_DEFAULT_MUNICIPALITY` | Slug of the initial office (`gloria`); used as a default only |
| `ECOMAP_SEED_DEMO` | Load demonstration data when seeding (never in production) |
| `ECOMAP_MAX_REPORT_DISTANCE_KM` | Coverage radius around the map center when no boundary is configured |
| `ECOMAP_RESOLUTION_REQUIRES_EVIDENCE` | Require a photo to mark a report Resolved (default `true`) |
| `config/ecomap.php` → `attention` | Hours before verification or response counts as overdue |
| `config/ecomap.php` → `evidence` | Photo count, size, and type limits |

Frontend settings live in `frontend/.env`:

| Setting | Purpose |
|---|---|
| `VITE_API_PROXY_TARGET` | Laravel URL the dev server proxies to |
| `VITE_API_BASE_URL` | Leave empty for same-origin; set only for a separate API origin |

PHP must accept uploads of at least 5 MB per photo with up to 5 photos per request (`upload_max_filesize ≥ 6M`, `post_max_size ≥ 32M`).

## Deployment notes

- **Same origin (recommended):** run `npm run build` and serve `frontend/dist` as static files from the same domain that proxies `/api` and `/sanctum` to Laravel. Rewrite unknown paths to `index.html` so client-side routes work.
- **Separate origins:** set `VITE_API_BASE_URL`, and set `FRONTEND_URL`, `SANCTUM_STATEFUL_DOMAINS`, `SESSION_DOMAIN` and `CORS_ALLOWED_ORIGINS` on the API. Both sites need HTTPS and a shared parent domain for cookies.
- **Production environment:** set `APP_ENV=production` and `APP_DEBUG=false`. Run `php artisan migrate --force` and `php artisan db:seed --force`, which loads reference data only; demo data is refused in production.
- **Scheduler:** run `php artisan schedule:run` every minute from cron (or use `schedule:work` under a process manager).
- **Map tiles:** the OpenStreetMap public tile servers are suitable for development and light use. Production deployments should use a tile provider that complies with the [OSM tile usage policy](https://operations.osmfoundation.org/policies/tiles/).
- **Backups:** back up the database and `storage/app/private/evidence`.
- **Before go-live:** replace the seeded office details with official contact information, verify barangay names against the latest PSGC release, and import an official municipal boundary.

## Known limitations

- No municipal or barangay boundary data is bundled. Location checks fall back to a radius around the configured map center until a boundary is imported, and maps label unverified boundaries as illustrative.
- Barangay centroids are not seeded; pins are placed by the reporter.
- Notifications are in-app only (database channel). There is no email or SMS delivery.
- Challenge progress counts reports verified while the challenge is active. Reports verified after the end date do not count, so offices should verify before a challenge ends.
- EcoMap does not track vehicles or staff in real time, and the map shows no live GPS positions.
- The interface is English-only.
- Dark mode is not implemented; the interface is a light theme.

## Further documentation

- [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md): roles and permissions, tenancy, workflows, gamification rules, security.
- [docs/DATABASE.md](docs/DATABASE.md): ERD, tables, constraints, normalization notes.
- [docs/API.md](docs/API.md): REST endpoint reference.
- [docs/TESTING.md](docs/TESTING.md): test coverage and the latest results.
