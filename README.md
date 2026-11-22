# EcoMap

**A Gamified GIS-Based Environmental Concern Reporting and Response System for Municipal Environment and Natural Resources Offices (MENRO).**

*Report. Respond. Restore.*

Residents report environmental concerns (illegal dumping, waste burning, water and coastal pollution, and more) with a map pin, set from their device's GPS or by hand, and photos. Their MENRO office verifies, assigns, responds to, and resolves each report, and every step is visible to the reporter, who can tell MENRO when a resolved concern persists. Verified reports earn EcoPoints, badges, and challenge rewards, and residents can register for MENRO clean-ups and tree planting, earning points when staff scan their ticket QR code at the event. A community gallery shows photos and short videos of places residents, barangays, and MENRO cleaned (with before-and-after comparisons and cheers); approved clean-ups earn EcoPoints and badges. Missions can count clean-ups and event attendance as well as reports, and photo contests let residents or barangays submit entries for MENRO to judge, with the winning photos shown in the gallery. Every barangay can have its own account that posts its clean-ups, enters barangay contests, and follows its eco score and trophies. MENRO staff get road directions to each report, with optional live navigation. Maps offer street, satellite, and terrain layers, clustering, full screen, and an optional 3D view. System administrators set the branding, colours, map defaults, and feature switches from a settings page, and everyone can choose light or dark mode. EcoMap is one platform for many MENRO offices: MENRO Gloria (Oriental Mindoro) is the initial office, and further municipalities are onboarded through the administration screens without code changes.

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
└── frontend/   React 19 single-page application (JavaScript), Vite, Tailwind CSS v4, Leaflet, MapLibre GL (3D, lazy-loaded)
```

- **Backend:** Laravel 13 serves a JSON API under `/api`. Authorization runs on the server through policies and a single `Jurisdiction` service, which keeps every query inside the user's municipality scope. Report workflow, EcoPoints, badges, and challenges run in database transactions with idempotency keys.
- **Frontend:** a React SPA built with Vite. It uses TanStack Query for server state, React Router for routing, Leaflet for 2D maps, and MapLibre GL for the optional 3D view (downloaded only when someone opens it).
- **Map services:** tiles, road routing (OSRM or openrouteservice), and reverse geocoding (Nominatim) are configured in `backend/.env`. Routing and geocoding requests go through the API, so provider keys stay on the server; see [Map services](#map-services).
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

# 2. Scheduler: activates and completes challenges on time, and sends event reminders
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
| Barangay official (Rodel Aquino, Brgy. Maligaya) | `brgy.maligaya@ecomap.test` | `/app` |

`brgy.malamig@ecomap.test` and `brgy.agos@ecomap.test` are further barangay accounts, used by the demo barangay photo contest.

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
npm test                          # unit tests (Node test runner): geo, clustering, theme maths
npm run build
npx playwright install chromium   # first time only
npx playwright test               # end-to-end and responsive checks
```

The Playwright run starts its own API on port 8010 and Vite on port 5174. It writes `backend/.env.e2e` (database `ecomap_e2e`), then rebuilds and seeds that database, so your development database is never touched. It covers:
- The full report workflow across the resident, MENRO administrator, and staff roles.
- Access isolation.
- Every key screen for each role at 320, 375, 390, 768, 1024, and 1440 px, asserting no horizontal overflow, plus a dark-mode pass.
- GPS report location (granted, denied, adjusted pin), MENRO navigation with simulated live GPS (rerouting, and that location tracking stops), map controls and clustering, the 3D view and its fallback, system settings and branding uploads, and appearance preferences.

External map services are never called: the e2e environment turns geocoding off and points routing at a closed port, and specs mock those API routes.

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
| `config/ecomap.php` → `evidence` | Photo count, size, type, and pixel limits (`max_megapixels`, checked before a photo is decoded); count and size are upper bounds for the report rules in System settings |
| `config/ecomap.php` → `duplicates` | How far (`radius_m`, 250) and how many days apart (`window_days`, 90) reports must be to appear as possible duplicates while verifying |
| `config/ecomap.php` → `follow_up_days` | Days after a resolution during which the reporter can say the concern persists (14) |
| `ECOMAP_BRANDING_DISK` | Disk for uploaded logos and the favicon (default `local`, private; served through the API) |

### Account security

| Setting | Default | Purpose |
|---|---|---|
| `AUTH_PASSWORD_MIN` | `12` | Minimum password length. Every new password, in every environment, also needs upper- and lowercase letters, a number, and a symbol, and at most 64 characters |
| `AUTH_PASSWORD_BREACH_CHECK` | `true` | Refuse passwords found in known data breaches ([Have I Been Pwned](https://haveibeenpwned.com/Passwords); only the first 5 characters of a SHA-1 hash leave the server). If the service cannot be reached the check is skipped and the error is logged |
| `ECOMAP_STAFF_TWO_FACTOR` | `true` | Default for whether MENRO staff and administrators must set up an authenticator app before using staff tools; a system administrator can switch it under System settings → Security. While it is off, staff are not asked for a code at sign-in. Residents can turn it on themselves |
| `AUTH_PASSWORD_TIMEOUT` | `900` | Seconds a sign-in or "confirm it is you" counts as recent for sensitive actions: changing the email address, two-factor, linked Google sign-in, signed-in devices, accounts, roles, and platform settings |
| `AUTH_REMEMBER_MINUTES` | `43200` | How long "Keep me signed in" lasts (30 days). The option is off by default |
| `AUTH_INVITATION_EXPIRE` | `4320` | Minutes an invitation link works (3 days). Administrators create accounts without passwords; the person chooses one from the invitation email |
| `FIREBASE_API_KEY` / `FIREBASE_PROJECT_ID` (`FIREBASE_AUTH_DOMAIN`) | (none) | "Continue with Google" through [Firebase Authentication](https://firebase.google.com/docs/auth/web/google-signin): enable the Google provider and add your domain under Authentication → Settings → Authorized domains. The values are public; the API verifies each Firebase ID token's signature, project, and expiry. Hidden until both are set |
| `TURNSTILE_SITE_KEY` / `TURNSTILE_SECRET_KEY` | (none) | [Cloudflare Turnstile](https://developers.cloudflare.com/turnstile/) "are you human" check on registration, forgot password, and sign-in after 5 failures for one address. Off until both are set |
| `config/auth.php` → `login_failures` | 5 / 20 / 15 | After 5 failed sign-ins for one address (from any device) Turnstile is required; after 20 that address is locked for 15 minutes |

Locked out of two-factor with no administrator to help (for example the only system administrator lost their phone and recovery codes)? Run `php artisan ecomap:two-factor:reset someone@example.com` on the server.

### Map services

Every service has a free default suitable for development and light use. Each has its own usage policy; production deployments should self-host or use a commercial plan.

| Setting | Default | Notes |
|---|---|---|
| `ECOMAP_TILES_STREET_URL` / `_ATTRIBUTION` | OpenStreetMap | [Tile usage policy](https://operations.osmfoundation.org/policies/tiles/) |
| `ECOMAP_TILES_SATELLITE_URL` / `_ATTRIBUTION` | Esri World Imagery | Esri terms of use apply. Tile URLs reach browsers, so they may only carry public, origin-restricted keys |
| `ECOMAP_TILES_TOPO_URL` / `_ATTRIBUTION` | OpenTopoMap | CC-BY-SA; limited capacity |
| `ECOMAP_MAP_3D_STYLE_URL` | OpenFreeMap "liberty" | MapLibre style for the 3D view; leave empty to turn 3D off |
| `ECOMAP_MAP_TERRAIN_URL` / `_ENCODING` / `_ATTRIBUTION` | AWS Open Data terrain tiles (terrarium) | Real elevation for 3D; leave empty for flat 3D |
| `ECOMAP_ROUTING_DRIVER` | `osrm` | `osrm`, `openrouteservice`, or `none` |
| `ECOMAP_OSRM_DRIVING_URL` / `ECOMAP_OSRM_WALKING_URL` | FOSSGIS servers (`routing.openstreetmap.de`) | Demonstration servers with a fair-use policy; self-host OSRM for production |
| `ORS_API_KEY` / `ORS_URL` | (none) | openrouteservice key; never sent to browsers |
| `ECOMAP_GEOCODER_DRIVER` / `ECOMAP_NOMINATIM_URL` | `nominatim` / public Nominatim | At most one request per second; EcoMap caches answers for 7 days, as the [Nominatim policy](https://operations.osmfoundation.org/policies/nominatim/) requires |
| `ECOMAP_HTTP_USER_AGENT` | `EcoMap/1.0 (+FRONTEND_URL)` | Identifies EcoMap to these services; include a contact URL or email |

None of the services is needed for the core workflow. If geocoding fails, coordinates are still saved; if routing fails, staff get Google Maps and OpenStreetMap links. Route durations never include live traffic.

### System settings

System administrators change the following at **Platform administration → System settings**, without code changes: name, tagline, logos, favicon, contact details, colours (checked against WCAG AA contrast, with a live light and dark preview), map defaults and layers, the 3D view, navigation, report photo and description rules, staff list size, challenge, eco event, and EcoPoints visibility, notifications, an announcement banner, and the default appearance. Values are stored in the `system_settings` table and every change is written to the audit log. Server secrets, authorization, and rate limits are not editable there.

Frontend settings live in `frontend/.env`:

| Setting | Purpose |
|---|---|
| `VITE_API_PROXY_TARGET` | Laravel URL the dev server proxies to |
| `VITE_API_BASE_URL` | Leave empty for same-origin; set only for a separate API origin |

PHP must accept uploads of at least 5 MB per photo with up to 5 photos per request (`upload_max_filesize ≥ 6M`, `post_max_size ≥ 32M`), and have room to decode them (`memory_limit ≥ 256M`).

## Deployment notes

- **Hostinger (Git deployment):** every push to `main` runs `.github/workflows/deploy.yml`, which builds the frontend, installs Composer dependencies without dev packages, and commits the finished release to the `deploy` branch. When the `FTP_SERVER`, `FTP_USERNAME` and `FTP_PASSWORD` repository secrets are set, it also uploads the release to `public_html` over FTPS as one `release.zip` (set the `FTP_PROTOCOL` repository variable to `ftp` if the server lacks TLS); otherwise Hostinger's Git deployment can pull the `deploy` branch. A cron job runs `deploy.sh` (from `deploy/hostinger/`) to migrate, seed reference data once (and add any new badges on every release), and cache. `.env` is created once in File Manager and is never in the repository.
- **Same origin (recommended):** run `npm run build` and serve `frontend/dist` as static files from the same domain that proxies `/api` and `/sanctum` to Laravel. Rewrite unknown paths to `index.html` so client-side routes work.
- **Separate origins:** set `VITE_API_BASE_URL`, and set `FRONTEND_URL`, `SANCTUM_STATEFUL_DOMAINS`, `SESSION_DOMAIN` and `CORS_ALLOWED_ORIGINS` on the API. Both sites need HTTPS and a shared parent domain for cookies.
- **Production environment:** set `APP_ENV=production`, `APP_DEBUG=false`, `LOG_LEVEL=warning`, and `SESSION_SECURE_COOKIE=true` (the session cookie is then sent over HTTPS only). Run `php artisan migrate --force` and `php artisan db:seed --force`, which loads reference data only; demo data is refused in production.
- **Account security:** keep `ECOMAP_STAFF_TWO_FACTOR=true` and the database session driver (it lets people see and sign out their devices). Allow outbound HTTPS to `api.pwnedpasswords.com` and, with Turnstile, `challenges.cloudflare.com`. Keep `APP_KEY` secret and stable: it encrypts two-factor secrets, so changing it turns two-factor off for everyone (reset with `ecomap:two-factor:reset`). Make sure mail works before go-live: invitations, email changes, and security notices are all sent by email. If the SPA's web server sends a `Content-Security-Policy`, allow `https://challenges.cloudflare.com` in `script-src` and `frame-src`.
- **Security headers:** the API sets `nosniff`, `X-Frame-Options: DENY`, a referrer policy, and HSTS over HTTPS. Have the web server that serves `frontend/dist` send the same for the SPA: `X-Content-Type-Options: nosniff`, `Content-Security-Policy: frame-ancestors 'none'` (or `X-Frame-Options: DENY`), and `Referrer-Policy: strict-origin-when-cross-origin`.
- **Scheduler:** run `php artisan schedule:run` every minute from cron (or use `schedule:work` under a process manager).
- **HTTPS:** browsers only offer device location (report GPS, MENRO navigation) on HTTPS pages, or on `localhost` during development. Without HTTPS those buttons explain the limitation and manual pin placement still works.
- **Map services:** the default tile, routing, and geocoding servers are free services with fair-use policies (see [Map services](#map-services)). Production deployments should use providers whose terms match the expected traffic.
- **Uploads:** gallery posts carry up to four files, one of which may be a video of up to 30 MB (`ECOMAP_GALLERY_MAX_VIDEO_KB`). Set PHP's `upload_max_filesize` to at least `32M`, `post_max_size` to at least `64M`, and `max_file_uploads` to at least `5` (on Hostinger: hPanel → Advanced → PHP Configuration), or lower the video limit to fit the host. Gallery files use disk space; watch the hosting quota.
- **Backups:** back up the database, `storage/app/private/evidence`, `storage/app/private/gallery`, and `storage/app/private/branding`.
- **Before go-live:** replace the seeded office details with official contact information, verify barangay names against the latest PSGC release, and import an official municipal boundary.

## Known limitations

- No municipal or barangay boundary data is bundled. Location checks fall back to a radius around the configured map center until a boundary is imported, and maps label unverified boundaries as illustrative.
- Barangay centroids are not seeded; pins are placed by the reporter (from GPS or by hand), and the barangay is chosen from the list rather than detected from the pin.
- Notifications are in-app, with Web Push to browsers and installed apps that turn it on (set `VAPID_PUBLIC_KEY` and `VAPID_PRIVATE_KEY`; see `php artisan ecomap:vapid-keys`). There is no email or SMS delivery of notifications. On iPhone and iPad, push works only after EcoMap is added to the Home Screen (iOS 16.4 or later).
- EcoMap installs as a Progressive Web App (Add to Home Screen, or Install in Chrome and Edge). There is no app-store build, and the app needs a connection: the service worker caches nothing.
- Challenge progress counts reports verified while the challenge is active. Reports verified after the end date do not count, so offices should verify before a challenge ends.
- Live navigation follows an officer's own position on their own screen only. Positions are never stored or shown to anyone else, and there is no fleet or staff tracking.
- In-app directions use OSRM maneuver data or openrouteservice text. They are not voice-guided turn-by-turn navigation and ignore live traffic; staff can open Google Maps for that.
- 3D buildings and terrain come from open data. Many rural buildings are not mapped in OpenStreetMap, so 3D can look flat there.
- Map imagery does not change in dark mode; the controls, popups, and legends around it do.
- Dark mode uses its own tuned neutral colours. Custom background, card, text, and border colours apply to light mode only.
- The interface is English-only.

## Further documentation

- [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md): roles and permissions, tenancy, workflows, gamification rules, security.
- [docs/DATABASE.md](docs/DATABASE.md): ERD, tables, constraints, normalization notes.
- [docs/API.md](docs/API.md): REST endpoint reference.
- [docs/TESTING.md](docs/TESTING.md): test coverage and the latest results.
- [docs/PERFORMANCE.md](docs/PERFORMANCE.md): load measurements, lazy-loaded chunks, and server setup.
