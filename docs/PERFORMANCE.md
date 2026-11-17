# Performance

How EcoMap's loading performance was measured, what made it slow, what changed, and how to keep the development and production stacks fast.

## Summary

Pages took 6–16 seconds to finish loading on the development stack. Two environment settings caused most of it:

1. **OPcache was disabled** in Laragon's `php.ini`, so PHP recompiled the Laravel framework on every request. That cost 250–570 ms per request instead of about 45 ms.
2. **`php artisan serve` handles one request at a time** on Windows. A page's parallel API calls and photo requests therefore queue behind each other. The community home page makes 13 requests.

With OPcache enabled and the code changes below, every measured page finishes loading in about 1.5–2.8 seconds.

## How it was measured

- **Page loads:** a Playwright script against the development stack (Vite on :5173 → `php artisan serve` on :8000 → MySQL). It signs in with the development accounts and loads each page in a fresh browser context, so the browser cache is cold. It records:
  - **First heading:** time until the page's `h1` is visible.
  - **Settled:** time until no API request is pending and no spinner or skeleton remains.
  - The number of API calls and evidence images, and the slowest request.

  Values are medians of three desktop runs (1366 px) plus one mobile run (390 px), taken after a warm-up pass.
- **Request timelines:** the same script, logging when each API request started, how long it waited for the server, and when it finished.
- **Endpoint cost:** each endpoint dispatched in-process against the development database inside a transaction that is rolled back, counting queries and database time.
- **PHP bootstrap cost:** `curl` against `/api/health`, which touches no database, on the running server and on temporary servers started with different OPcache flags.

The development machine is shared with other work. A few baseline runs were inflated by other requests to the single-threaded server; the tables use medians.

## Results

Desktop, median of 3 runs (ms):

| Page | Before: first heading | Before: settled | OPcache only: settled | After all changes: first heading | After all changes: settled |
|---|---|---|---|---|---|
| Community home | 1,497 | 7,214 | 2,823 | 1,473 | **2,696** |
| Community map | 1,912 | 5,596 | 1,975 | 1,468 | **2,175** |
| My reports | 2,490 | 12,892 | 2,695 | 1,443 | **2,794** |
| MENRO overview | 4,298 | 6,077 | 2,230 | **1,510** | **2,099** |
| MENRO concerns | 2,482 | 6,931 | 2,113 | 1,555 | **2,171** |
| GIS & analytics | 12,732* | 16,406* | 2,200 | 2,534 | **2,424** |
| Admin overview | 4,050 | 3,640 | 1,578 | 1,965 | **1,549** |

\* Inflated by other traffic on the single-threaded server during that run; another baseline run measured 4.7 s settled.

Mobile (390 px, one run) after all changes: every page settled in 1.5–2.8 s (before: 4.1–26.8 s).

Request level:

| Measurement | Before | After |
|---|---|---|
| `/api/health` (framework bootstrap only) | 250–570 ms | 38–53 ms |
| Authenticated API call through Vite, one at a time | 450–550 ms | 100–200 ms |
| Five authenticated calls fired together | 2.5 s | 0.64 s |
| Landing page: when `/auth/me` starts (both with OPcache) | 1.0–1.5 s, waiting for the font CSS | 0.75 s |
| Sign-in page with Google Fonts slowed by 2 s: first heading | 3.3–3.8 s | 1.1–1.2 s |
| Queries: admin overview / district overview / MENRO dashboard | 47 / 37 / 26 | 19 / 9 / 23 |

Bundle sizes did not change: the initial JavaScript is about 140 KB gzipped, and Leaflet (45 KB gzipped) loads only on pages with a map.

## Root causes

| Cause | Effect | Fix |
|---|---|---|
| OPcache disabled | Every request recompiled the framework: 250–570 ms of overhead | Enabled in `php.ini` (development setup below) |
| Single-threaded `php artisan serve` | Requests are processed one after another; one slow request delays all the others | Each request is now much cheaper. A concurrent server is optional (below) |
| Render-blocking Google Fonts stylesheet | The app script cannot run until the font CSS arrives: 0.3–1.3 s here, more on slow mobile data | The stylesheet loads without blocking |
| Route chunk loaded only after `/auth/me` | One extra step before each page could start fetching data | The current page's chunk downloads alongside the session check |
| MENRO overview waited for one request | The whole page, map included, showed a spinner | Header and map render immediately; sections show placeholders |
| Report lists used full-size photos | 56 px thumbnails downloaded photos of up to 2400 px | 480 px JPEG previews |
| Boundary GeoJSON loaded by unrelated queries | `/auth/me`, report lists, dashboards and the public municipality list read the up-to-5 MB `boundary_geojson` column (no boundaries are configured yet, so this was latent) | Those queries select only the columns they use |
| Analytics loaded every report into PHP | Hotspots hydrated every report in the period; the municipality comparison ran about 4 queries per municipality | Grouped SQL with a fixed number of queries |
| No request timeout | A request that never finished left a spinner forever | Requests give up after 30 s (2 min for uploads) with a retry option |

## What changed

### Backend

- `Municipality::withoutBoundary()` selects every column except `boundary_geojson`, plus a computed `has_boundary` flag. `MunicipalityResource` reads it through `hasBoundary()`. Used by the public municipality list, the admin list, staff municipality resolution, the community map and the municipality comparison.
- Eager loads ask only for the columns their resources read:
  - `CurrentUserResource::RELATIONS` for `/auth/me`, sign-in, registration and profile updates.
  - `municipality:id,name` and `barangay:id,name` in report lists, concern lists, concern details and the dashboard.
  - `municipality:id,name,timezone` for challenges.
- Map markers select only marker columns, leaving report descriptions out of queries of up to 1000 rows.
- `/api/map/municipalities/{id}` sends an ETag (`cache.headers:private;no_cache;etag`), so an unchanged configuration returns `304 Not Modified`.
- MENRO dashboard: status counts are computed once, unused evidence is not loaded, and only response timestamps are loaded.
- `AnalyticsService`:
  - `hotspots()` groups reports into the ~500 m grid in SQL. Its results match the previous PHP implementation on the development data, apart from one centroid's fourth decimal place, where the exact database average rounds correctly.
  - `municipalityComparison()` runs one grouped query per metric for all municipalities.
  - Durations are computed without creating Carbon objects for each row.
- Evidence previews (`EvidenceStorage`):
  - A 480 px JPEG is stored next to each new photo as `{uuid}.thumb.jpg`.
  - Photos stored earlier get a preview on first request.
  - `GET /api/evidence/{id}?size=thumb` serves the preview after the same policy check as the full photo, and falls back to the original if no preview can be made.
  - `EvidenceResource` adds `thumbnail_url` and report summaries add `cover_thumbnail_url`. `url` and `cover_photo_url` still point to the full photo.

### Frontend

- `lib/api.js`: 30 s timeout (2 min for uploads) that also covers reading the body. A timeout throws `ApiError` 408, which React Query does not retry. The caller's abort signal is honoured.
- Filter-driven queries pass React Query's `signal`, so a superseded request is cancelled when filters change: concern list, my reports, community map, analytics. Long-cached lookups (municipalities, categories, map configuration) do not, so their results are not thrown away on navigation.
- `app/router.jsx` preloads the current URL's page chunk at startup.
- `MenroOverviewPage` renders progressively, with an inline error and **Try again**.
- `index.html` loads the font stylesheet without blocking (`rel="preload"` swapped to `stylesheet` on load).
- `MunicipalityMap`:
  - Sets its view from the focus or municipality only, so marker refreshes never move the map or reload tiles.
  - Renders only markers near the visible area, and clusters them on a 64 px screen grid when 30 or more are in view (below street level). Marker icons are shared per look, so hundreds of markers reuse a handful of objects.
  - Full-page maps (community map, MENRO dashboard) request markers for the visible area once zoomed in (`bbox`, rounded outward to about 1 km so small pans reuse the cache). Responses report `truncated` when more than 1000 reports match.
  - Vector overlays (boundaries, routes, accuracy circles) are drawn on one canvas (`preferCanvas`).
- Report list items and evidence galleries use previews; the photo viewer still opens the full image.

### Not changed, and why

- **No server-side caching.** After the fixes, endpoints take 3–60 ms of application time with 1–35 ms of database time. Caching would add invalidation work and the risk of serving one municipality's data to another, for no measurable gain.
- **Session and rate-limiter drivers stay on `database`.** Together they add about 8 queries (~5 ms) per request.
- **No queues or merged dashboard endpoints.** These are not justified at the current volume: dashboards make 5–9 small requests.

### Maps, settings, and dark mode (added later)

Measured from `npm run build` output:

| Chunk | Size (gzipped) | Loaded when |
|---|---|---|
| Initial JavaScript (`index-*.js`) | about 142 KB (was about 139 KB) | Every page; includes the settings and appearance providers and the theme generator |
| `MunicipalityMap` (Leaflet, controls, clustering) | about 52 KB | Pages with a 2D map |
| `NavigationPage` | about 7 KB | Opening directions to a report |
| `SettingsPage` | about 8 KB | System settings |
| `Map3D` (MapLibre GL) | about 292 KB, plus a 519 KB worker file and 10 KB CSS | Only when someone opens the 3D view |

- Public settings are one small request per visit, revalidated with an ETag (304 when unchanged). The last copy is kept in localStorage, so branding and dark mode apply before the request returns. The server caches stored settings until an administrator changes them.
- The theme generator does nothing for the built-in theme; with custom colours it injects one small stylesheet.
- Live navigation sends a route request only on a real deviation (two accurate off-route fixes, at most every 15 seconds), never per GPS update.
- Reverse geocoding waits until the pin settles (800 ms) and is cached on the server for 7 days.

## Development setup

### OPcache

These settings are in `C:\laragon\bin\php\php-8.4.24-Win32-vs17-x64\php.ini` (the original is saved next to it as `php.ini.bak-2026-10-25`). Laragon's Apache uses the same file.

```ini
zend_extension=opcache

[opcache]
opcache.enable=1
opcache.memory_consumption=192
opcache.interned_strings_buffer=16
opcache.max_accelerated_files=20000
opcache.validate_timestamps=1
opcache.revalidate_freq=2
```

- `opcache.enable_cli` stays off, so Artisan commands, tests and Composer are unaffected. `php artisan serve` follows `opcache.enable`.
- `revalidate_freq=2` (PHP's default) means an edited PHP file can take up to 2 seconds to take effect. `0` picks up edits on the next request, but costs about 40 ms per request on Windows (84 ms vs 45 ms measured), because every file is checked on every request.
- After changing `php.ini`, restart `php artisan serve`. Changing the modification time of `backend/.env` also makes it restart its server process. Use **Reload** in Laragon for Apache.
- Check with `php -m` (lists `Zend OPcache`): the first request after a restart takes about 1 s, and later ones about 40–50 ms.

### Concurrent requests (optional)

`php artisan serve` cannot run several workers on Windows (`PHP_CLI_SERVER_WORKERS` is unsupported). For concurrent API requests during development, serve `backend/public` through Laragon's Apache. Its mod_php is thread-safe and uses the same `php.ini`. This was not set up or measured in this pass.

1. Create `C:\laragon\etc\apache2\sites-enabled\ecomap-api.conf`. Don't use an `auto.` prefix, which Laragon regenerates.

   ```apache
   Listen 8001
   <VirtualHost *:8001>
       DocumentRoot "C:/laragon/www/EcoMap/backend/public"
       <Directory "C:/laragon/www/EcoMap/backend/public">
           AllowOverride All
           Require all granted
       </Directory>
   </VirtualHost>
   ```

2. Create `frontend/.env.local` (gitignored) with `VITE_API_PROXY_TARGET=http://127.0.0.1:8001`, then restart `npm run dev`.

The Playwright tests set their own proxy target, so they are unaffected.

## Production notes

- Run PHP-FPM, or Apache with mod_php, with OPcache enabled and `opcache.validate_timestamps=0`. Reset OPcache on each deploy.
- Run `php artisan optimize` on deploy (config, route and event caches) and `composer install --no-dev --optimize-autoloader`.
- Serve `frontend/dist` from the web server:
  - Compress with gzip or brotli.
  - Send `Cache-Control: public, max-age=31536000, immutable` for `/assets/*`, whose file names are content-hashed.
  - Send `no-cache` for `index.html`.
- Serve the API over HTTP/2 when possible, so a page's requests share one connection.
- Uploaded boundaries can be up to 5 MB. Simplify very detailed outlines before uploading (for example with mapshaper) while keeping enough detail for barangay-level accuracy.

## Remaining bottlenecks and next steps

- **Serialized development server.** Pages still make 5–13 requests that `php artisan serve` handles one at a time. The concurrent Apache setup above would let them overlap.
- **Development module loading.** In development, Vite serves about 66 separate modules before the app starts, which takes about 0.7 s on a cold browser cache. A production build (`npm run build`) loads two scripts.
- **Report submission** decodes and re-encodes up to five photos synchronously. At the current volume this is acceptable. If submissions on slow hardware become slow, move preview generation to a queued job (this needs a queue worker) and keep the re-encode, which strips EXIF data, synchronous.
- **Not measured:** real mobile devices and networks, production hosting, and data volumes well beyond the 67 demonstration reports. Re-run the page-load measurements against a production build on the target server, with realistic data, before launch.
