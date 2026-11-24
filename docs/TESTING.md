# EcoMap testing

This page records what is tested and the results of the latest full run. Re-run the commands below after changes; do not rely on this page as proof that the current code passes.

## Latest results: account security (14 Nov 2026)

Run after the account security work: password policy everywhere, step-up confirmation, confirmed email changes, invitations, signed-in devices, Turnstile, and two-factor authentication.

| Check | Command | Result |
|---|---|---|
| Backend feature tests, SQLite (in memory) | `php artisan test --compact` | **617 passed**, 2519 assertions (84 new) |
| Static analysis, new and changed files | `vendor/bin/phpstan analyse <auth controllers, requests, services, notifications>` (Larastan, level 7) | **0 errors** |
| Code style, new and changed files | `vendor/bin/pint --test <files>` | **passed** |
| Frontend lint | `npm run lint` | **0 problems** |
| Frontend unit tests | `npm test` | **68 passed** (11 new: `lib/passwordPolicy.test.js`, `lib/devices.test.js`, `lib/authMessages.test.js`) |
| Frontend production build | `npm run build` | **succeeded** |
| Manual browser check | Playwright script against a scratch SQLite copy (`vite preview` + PHP's built-in server), Turnstile test keys, `AUTH_PASSWORD_TIMEOUT=8` | **13 of 13 steps passed**: weak password refused with the meter's reasons; registration through Turnstile; email change kept the old address until the link was opened, after the "Confirm your identity" prompt; a second device listed and signed out; staff sign-in sent to required two-factor setup, wrong code refused, recovery codes shown; administrator invited staff with no password field; the invitation set a password once and led to setup; staff API answered `two_factor_required`; signing in again asked for the code; account page sections; Turnstile required after 5 failures. Found and fixed: the setup page navigated away before the recovery codes could be saved, and recovery codes wrapped mid-code on narrow screens |

Not run for this change: the MySQL suite and the Playwright specs in `e2e/` (MySQL was not running). Run them before release; `e2e/auth.spec.js` was updated for invitations and for "Keep me signed in" being off by default.

## Earlier results: eco events (7 Nov 2026)

Run after adding eco events (registration tickets, QR check-in, attendance points and badges, reminders).

| Check | Command | Result |
|---|---|---|
| Backend feature tests, SQLite (in memory) | `php artisan test --compact` | **533 passed**, 2086 assertions (38 new event tests; the least-privilege sweep now covers the seven event management routes) |
| Static analysis, new and changed files | `vendor/bin/phpstan analyse <event files, ledger, badges, seeder>` (Larastan, level 7) | **0 errors** |
| Code style | `vendor/bin/pint --test` | **passed** |
| Frontend lint | `npm run lint` | **0 problems** |
| Frontend unit tests | `npm test` | **57 passed** (7 new in `lib/events.test.js`) |
| Frontend production build | `npm run build` | **succeeded** |
| Manual browser check | Playwright script against a scratch SQLite copy (`vite preview` + `php artisan serve`) | Resident: dashboard card, list, register, ticket QR, attended state. Staff: typed check-in (new, repeat, non-ticket QR), attendance list, and **camera scanning** with Chromium's fake camera fed a QR video, which checked the resident in once. Administrator: list, form, publish. Found and fixed: a doubled count ("4 4 residents") and repeated "already checked in" entries while a ticket stayed in front of the camera |

Not run for this change: the MySQL suite and the Playwright specs in `e2e/` (MySQL was not running). Run them before release.

## Earlier results (7 Nov 2026, before eco events)

Run after adding independent review, verified-only recurring locations, the photo pixel limit, security headers, possible duplicates and the reporter record, report drafts, follow-ups after resolution, and the printable analytics report.

| Check | Command | Result |
|---|---|---|
| Backend feature tests, SQLite (in memory) | `php artisan test --compact` | **495 passed**, 1917 assertions |
| Backend feature tests, MySQL 8.4 (`ecomap_test`), changed areas | `DB_CONNECTION=mysql DB_DATABASE=ecomap_test php artisan test --compact tests/Feature/Menro tests/Feature/Reports tests/Feature/Api/SecurityHeadersTest.php tests/Feature/SeederTest.php` | **125 passed**, 618 assertions |
| Static analysis | `vendor/bin/phpstan analyse` (Larastan, level 7) | **8 errors**, all in files from the Google sign-in and risk grid commit (`GoogleController`, `PasswordResetCode`, `AnalyticsService` grid SQL, `RiskGrid`, `GeoGrid`); none in this change. Not yet run in CI for that reason |
| Code style | `vendor/bin/pint --test` | **passed** (now also run in CI) |
| Frontend lint | `npm run lint` | **0 problems** |
| Frontend unit tests | `npm test` (Node test runner) | **50 passed** (now also run in CI) |
| Frontend production build | `npm run build` | **succeeded** |
| End-to-end: workflow | `npx playwright test e2e/workflow.spec.js` | **5 passed**, including the follow-up round trip and the print layout |
| End-to-end: responsive | `npx playwright test e2e/responsive.spec.js` | **36 passed**: 29 in the first run; the other 7 hit the 120 s test timeout while the backend suite ran on the same machine, then passed on a re-run (12 of 12, about 25 s each). No overflow or heading assertion failed |

The other Playwright specs (auth, location, navigation, map, 3D map, settings, appearance) were not re-run for this change; their last full run is below.

## Earlier results (26 Oct 2026)

Run after adding GPS report location, MENRO navigation, the map upgrade and 3D view, system settings, and dark mode.

| Check | Command | Result |
|---|---|---|
| Backend feature tests, SQLite (in memory) | `php artisan test --compact` | **331 passed**, 1142 assertions |
| Backend feature tests, MySQL 8.4 (`ecomap_test`) | `DB_CONNECTION=mysql DB_DATABASE=ecomap_test php artisan test --compact` | **331 passed**, 1142 assertions |
| Static analysis | `vendor/bin/phpstan analyse` (Larastan, level 7) | **0 errors** |
| Code style | `vendor/bin/pint --test` | **passed** |
| Frontend lint | `npm run lint` | **0 problems** |
| Frontend unit tests | `npm test` (Node test runner) | **29 passed** |
| Frontend production build | `npm run build` | **succeeded** |
| End-to-end, responsive, and dark mode | `npx playwright test` | **73 passed** in 13.3 min: workflow 4, auth 8, responsive 36, location 3, navigation 4, map 4, 3D map 3, settings 4, appearance 7 (including the dark-mode pass) |

## Backend coverage

Feature tests (Pest) live in `backend/tests/Feature`.

| Area | File | What it proves |
|---|---|---|
| Schema integrity | `SchemaIntegrityTest` | The database rejects:<br>• a barangay from another municipality (on reports and on residents)<br>• a second office for a municipality<br>• duplicate barangay names<br>• duplicate role assignments and point rules<br>• a second ledger entry for the same event<br>Ledger entries cannot be modified. |
| Account security | `Auth/AccountSecurityTest`, `Auth/RecentAuthenticationTest`, `Auth/EmailChangeTest`, `Auth/TwoFactorTest`, `Auth/SessionDevicesTest`, `Auth/TurnstileTest`, `Admin/InvitationTest` | Malformed input answers 422, not 500. The password policy applies outside production and the breach check is called when on. Remember-me lasts 30 days. A password change rotates the remember token and ends other sessions but keeps this one; suspension ends every session. Failed sign-ins are audited for existing accounts only. Sensitive routes answer 423 until confirmed, still 403 for people without access, and never confirm without a session; Google confirmation only accepts the linked Google account; linking needs a recent confirmation and refuses a Google account used elsewhere. **Regression:** an account cannot be parked on someone else's address (the confirmed-takeover scenario from the audit). Email change links: newest only, cancellable, tamper-proof, sign out other devices, retire reset codes, tell the old address. Invitations: no admin-chosen passwords, single use, expiry, address correction, resend, reset email, MENRO scope. Two-factor: setup, encrypted secret, codes once only, recovery codes once only, 5-try and 5-minute limits, Google path, code confirmation, staff enforcement, admin and console reset. Devices: listing without session ids, signing out one or all, no reach into other accounts. Turnstile: site key only, required on register and forgot password, fails closed, after 5 failures on sign-in, 15-minute lock after 20. |
| Authentication | `Auth/AuthenticationTest` | Registration (role fields ignored, barangay and municipality consistency, inactive and nonexistent municipalities refused, duplicate email refused, password stored hashed, new account signs in again), login (missing fields, wrong password, unknown email answered the same way), suspended accounts at login and mid-session, the session cookie staying signed in until logout invalidates it, 401 when signed out on protected endpoints, role context in `/auth/me`. |
| Authorization matrix | `Policies/EnvironmentalConcernPolicyTest` | View, internal-view, contact, manage, and respond abilities for:<br>• the reporter and other residents<br>• the MENRO administrator of the same and of another municipality<br>• assigned, unassigned, and previously assigned staff<br>• district and system administrators<br>The query scope matches the policy. |
| Directory | `Api/DirectoryTest` | Only active municipalities and barangays, an empty list when none is onboarded, id and name without boundary payloads or internal columns, category ordering. |
| Report submission | `Reports/ReportSubmissionTest` | Private evidence storage and history, no points for submission, client-supplied status and reporter ignored, validation messages, barangay consistency, coverage radius and boundary checks, non-image, too many, and oversized files rejected; images over the pixel limit refused before decoding, leaving no report or files behind. |
| Report access and evidence | `Reports/ReportAccessTest` | Own reports only, filters, single-count summary, no internal fields for reporters, 404 for other residents and other municipalities, contact details only for administrators. Evidence streaming is limited to permitted viewers, and internal response photos are hidden from the reporter. Administrators see the reporter's record in the same municipality; staff and the reporter do not. |
| Workflow | `Menro/ConcernWorkflowTest` | Full lifecycle with history and notifications. Covers:<br>• invalid transitions; rejection requires a reason<br>• duplicates must be from the same municipality<br>• assignment only to active personnel of the same office<br>• reassignment history<br>• staff cannot verify or reopen; unassigned staff get 404<br>• resolution needs evidence and confirmations<br>• reopening keeps earlier resolutions<br>• priority<br>• list scoping, attention filter, injection-safe status filter, staff list<br>• independent review: nobody (including system administrators) starts verification, verifies, rejects, marks duplicate, resolves, or reopens a report they submitted; a colleague can, and the reporter is credited as usual |
| Possible duplicates | `Menro/ConcernNearbyTest` | Reports within the radius, same category first then by distance; the report itself, rejected and duplicate reports, other municipalities, and reports outside the radius or time window left out; 404 for another municipality's administrator; 403 for assigned staff and the reporter. |
| Follow-ups | `Reports/ReportFollowUpTest` | The reporter can say a resolved concern persists once per resolution and only within 14 days; not on unresolved reports; 404 for anyone else; note validation; administrators and the assignee notified; the report needs attention (list filter and dashboard reason) until answered; "keep resolved" with a reply notifies the reporter; reopening closes the follow-up as `reopened`; a new follow-up after the next resolution; staff cannot answer (403); answering with none open is refused. |
| Security headers | `Api/SecurityHeadersTest` | Baseline headers on both URL prefixes and on error responses; HSTS only over HTTPS. |
| GIS | `Gis/MapTest` | Map config with the unverified-boundary flag, 404 for municipalities not yet onboarded. Public markers are verified-only, rounded, and free of reporter identity, description, and email. The viewer's own reports are exact. Filters work; no data leaks between municipalities. The MENRO map is scoped. |
| Dashboard and analytics | `Menro/DashboardAnalyticsTest` | Each report counted once under its current status, needs-attention reasons, staff workload scope, demo-data flag, barangay and monthly analytics, hotspots from verified reports only (duplicates, rejected and unverified reports in the same cell do not count), median verification time, comparison with the equally long period just before, district access without export, CSV without reporter details and with formula neutralisation, district comparison scope. |
| EcoPoints and badges | `Gamification/PointLedgerTest` | +25 once on verification, idempotency, nothing for rejected or duplicate reports or on resolution or reopening, municipality override and inactive rules, suspended reporters, badges awarded once, signed adjustments, summary and leaderboard endpoints (public names only), barangay ranking. |
| Challenge management | `Challenges/ChallengeManagementTest` | Scope permissions (MENRO admins: own municipality only, no platform scope), barangay ownership, schedule and limit validation, ranked-barangay restrictions, visibility lists, read-only platform challenges for MENRO admins, draft edits with revisions, rule versioning, rule lock when live, end-date extension only, completed challenges read-only, duplication. |
| Challenge lifecycle | `Challenges/ChallengeLifecycleTest` | Publish to scheduled or active, refusal after the end date, pause, resume, complete, archive, invalid transitions, explicit early start, cross-municipality 403, scheduler activation and completion, idempotent scheduler (no duplicate rewards or revisions), snapshot kept after archiving. |
| Challenge progress | `Challenges/ChallengeProgressTest` | Only verified reports count, municipality and platform scope, barangay and category filters, enrollment timing, evidence metric, distinct categories, daily cap, no double counting, paused challenges ignored, goal rewards (points and badge) issued once, reward limits, ranked individual and barangay rewards at completion. |
| Community eco events | `Events/CommunityEventTest` | Only published events of the resident's municipality listed, soonest first, including ongoing ones; past and "my events" lists; 404 for drafts and other municipalities; a cancelled event shows its reason; neighbours from the same barangay counted; hidden when the feature is off; one ticket per resident (registering again returns it) and a ticket shown only to its owner; full events refused; walk-in registration during the event but not after; verified email required; leaving only before check-in; client-supplied attendance and ticket codes ignored. |
| Eco event management | `Events/EventManagementTest` | MENRO administrators create drafts for their own municipality only; MENRO staff and residents cannot create (403); schedule, barangay ownership, pin pair, and points validation; staff see and open their own municipality's events with check-in rights but cannot edit; points locked once published; capacity not below registrations; a time change notifies registrants and re-arms the reminder; finished events read-only; publishing notifies verified residents of the municipality only; cancelling a published event needs a reason and notifies registrants; no cancelling after check-ins. |
| Eco event check-in | `Events/EventCheckInTest` | A ticket check-in records attendance, credits the event's points once (ledger entry linked to the event), awards the first event badge, and notifies the resident; repeating reports "already checked in" without paying; scanned and typed formats (prefix, lower case, dash) accepted; unknown tickets and another event's tickets refused; check-in only within the window, with clear messages; no self check-in; 403 for other municipalities' staff and for residents; roster check-in; zero-point events still count toward badges; registrants listed attended first, filterable and searchable; reminders sent once per event within the reminder window. |
| Community challenges | `Challenges/CommunityChallengeTest` | Only eligible published challenges listed, mission filter, 404 for other municipalities and drafts, single enrollment, client progress ignored, no enrollment after completion, leaving only before progress. |
| Administration | `Admin/MunicipalityOnboardingTest`, `Admin/UserManagementTest`, `Admin/CatalogAdministrationTest` | Covers:<br>• onboarding with office and barangays, then registering and reporting in the new municipality **without code changes**<br>• duplicate and district validation; deactivation keeps reports<br>• boundary import and validation; scoped barangay management<br>• role-escalation prevention, self-suspension and self-demotion refused, scoped user lists<br>• community accounts created by an administrator need an active municipality<br>• categories, badges, point rules, adjustments, residents lookup, audit log scope, platform overview, office settings |
| Notifications | `NotificationTest` | List, unread count, mark one or all read, 404 for another user's notification. |
| Seeders | `SeederTest` | Gloria with 27 barangays and no fabricated boundary, six not-onboarded municipalities, demo data flagged, every README development account signs in, re-runnable without duplicates, re-running restores a changed or suspended development account, accounts that are not demo data are never modified, never seeded in production. |
| HTTP basics | `ExampleTest` | API root redirect, health check, generic 404 body, JSON 401 for guests without a JSON accept header. |
| Report location | `Reports/ReportLocationTest` | GPS accuracy and address stored for unmoved device fixes; accuracy dropped for `adjusted` and `manual` pins; out-of-range, incomplete, and non-numeric coordinates and unknown sources rejected; a submitted location can never be changed (model guard), and coordinates sent with a MENRO update are ignored; report photo and description rules follow System settings while MENRO evidence limits keep the server configuration; navigation offered only to administrators and the current assignee. |
| Address lookup | `Gis/GeocodeTest` | Short labels from Nominatim with an identifying User-Agent, caching (one upstream call per place), places without an address, provider failure and switched-off service answered with 503, validation, and sign-in required. Uses `Http::fake`. |
| Map viewport | `Gis/MapTest` (additions) | `bbox` limits MENRO markers; on the public map, edges either side of a report's exact latitude within one rounding cell return the same answer, so the exact position cannot be bisected out; malformed or inverted areas rejected; `truncated` reported; report lists ignore `bbox`; category colours included. |
| Road directions | `Menro/ConcernRouteTest` | Normalized OSRM routes with alternatives and steps built from maneuver data; the destination sent to the provider is always the stored report location, whatever the client sends; walking server used for walking; the assigned staff member and system administrators allowed; another municipality's administrator and unassigned staff get 404; a previous assignee and the reporter get 403; provider failure (503), no route (422), routing switched off (503, no upstream call), start-point validation including a 300 km limit; openrouteservice with the key kept server-side. Uses `Http::fake`. |
| System settings | `Settings/SystemSettingsTest` | Public payload defaults, no private settings or provider keys in it, stored values applied, invalid stored values fall back to defaults, ETag revalidation; the service saves only real changes, audits them, removes rows that return to defaults, and normalizes types. Administration: read with defaults and history, partial updates, non-editable keys ignored, value and range validation, WCAG contrast refusals (also against already saved colours), group reset, and 403 for MENRO administrators and community members (401 for guests). |
| Branding uploads | `Settings/BrandingAssetTest` | Upload, public serving with `nosniff` and a restrictive CSP, URL in public settings, audit entry; large images scaled to 1024 px; replacing deletes the old file; removal falls back to the default; SVG, non-images, files over 2 MB, tiny images, non-square and JPEG favicons refused; unknown slots 404; only system administrators. |
| Feature switches | `Settings/FeatureFlagTest` | Challenges and gamification hidden from community members (404) while staff keep access and points still accrue; notification toggles stop new-report and status notifications; default notifications still sent. |
| Appearance | `Auth/AppearanceTest` | Null by default; saving light, dark, or system and returning to the default; a personal choice survives a change of the platform default; invalid modes and guests refused; not settable through the general profile update. |
| Walkthroughs | `Auth/TourTest` | None completed by default; each finished area is remembered once; unknown areas and guests refused; not settable through the general profile update. |
| Category colours | `Admin/CatalogAdministrationTest` (additions) | A colour that keeps white map symbols readable is accepted; malformed or too-light colours are refused. |

## Frontend unit tests

`npm test` runs `src/**/*.test.js` with Node's built-in test runner (no extra dependency):

- `lib/geo.test.js`: great-circle and point-to-route distances, coordinate parsing, the off-route threshold, rerouting only after consecutive accurate off-route fixes (not on wobble, inaccurate fixes, offline, or within 15 seconds), arrival, distance and duration formatting.
- `lib/cluster.test.js`: grid clustering, centroids and bounds, coinciding pins as stacks, the clustering threshold and zoom limit.
- `lib/markers.test.js`: status groups, status and category colours, a glyph on every marker, and no non-hex values in marker styles.
- `lib/events.test.js`: ticket formatting and QR payloads, reading scanned and typed tickets while ignoring other QR codes, the calendar tile and schedule line in the municipality's time zone, and the map link.
- `lib/theme.test.js`: colour conversion round trips, WCAG contrast, scales anchored on the chosen colour, readable generated text shades in both modes for several sample colours, dark-mode readability of the built-in palette, the light, dark, and always-light token blocks in `index.css` matching the generator, generated CSS shape, and the readability checks the settings page shares with the API.

## End-to-end and responsive checks (Playwright)

`frontend/e2e` runs against an isolated stack: API on port 8010 with database `ecomap_e2e`, and Vite on port 5174. The global setup rebuilds and seeds that database and signs in once per role.

- **`workflow.spec.js`:**
  - A resident submits a report on a 390 px screen: category tile, typed coordinates, photo, accuracy confirmation.
  - The MENRO administrator starts verification, verifies, and assigns Joel Mendoza.
  - The staff member records a response, which moves the report to In Progress, then resolves it with photo evidence and both confirmations.
  - The resident then sees "Resolved", the resolution text, and "+25 from this report · Credited once on verification."
  - The resident says the concern persists ("Still a problem?"); the administrator sees it and keeps the report resolved with a reply, which the resident then sees.
  - The GIS & analytics page, emulated as print media, shows the printable report and hides the app chrome and on-screen controls.
  - Two further tests check isolation. A community user is redirected away from `/menro`, and the API returns 403, or 401 without a session. A MENRO administrator gets 404 for a Demo Town report in both the API and the UI.
- **`auth.spec.js`:**
  - A demo account signs in with the expected payload, stays signed in after a reload, and signs out; `/app` then redirects to sign-in.
  - A wrong password shows the credentials error. A 502 from the proxy and a failed CSRF request are reported as unavailable or unreachable, not as a credentials problem.
  - Registration lists the municipalities returned by the API, submits the chosen municipality id and barangay id, and the new account signs in again with that municipality.
  - The municipality step shows loading, an error with a working **Try again**, and an empty directory that blocks continuing; it fits at 320 and 1440 px.
  - A system administrator creates a community account with a municipality and barangay chosen from the directory.
- **`responsive.spec.js`:**
  - Covers 32 key screens across the five roles (community, MENRO administrator, MENRO staff, district administrator, system administrator) at **320, 375, 390, 768, 1024, and 1440 px**.
  - Each screen must render its heading with no horizontal overflow (`scrollWidth ≤ innerWidth`) and no uncaught page errors.
  - Screenshots are saved to `frontend/e2e/screenshots/` for visual review.
- **`location.spec.js`** (simulated geolocation): GPS places the concern pin with the accuracy shown and the device drawn separately; tapping elsewhere records an adjusted location, and the saved report shows it with the (mocked) address. A denied permission explains how to continue. A report cannot be sent without a location (no request is made).
- **`navigation.spec.js`** (simulated geolocation, mocked routing API):
  - A direct visit never requests location.
  - "Find my location" plans a route, shows its steps, and alternatives can be chosen.
  - Live navigation keeps exactly one position watch. Moving clearly off the route for two fixes triggers exactly one new route.
  - Stop, and leaving the page, both clear the watch (geolocation calls are counted in the page).
  - The report workspace's "Navigate to report" opens directions and locates.
  - A routing failure explains itself and offers Google Maps and OpenStreetMap links.
  - A denied permission still allows choosing the start on the map.
- **`map.spec.js`:** base layer switching that is remembered after a reload, full screen with Escape, clusters on the dense demo data that zoom in when selected, and colouring by category.
- **`map3d.spec.js`:** MapLibre is not downloaded until 3D is opened; the 3D view renders (live 3D style) with its controls and returns to 2D; an unreachable 3D style falls back to 2D with a notice; without WebGL no 3D option is offered.
- **`settings.spec.js`:** a system administrator changes the tagline and primary colour, which persist after a reload and apply for signed-out visitors, then restores the default colours; unreadable colours cannot be saved; a logo uploads, appears in the sidebar, and is removed; a community member is redirected and the settings API refuses them (403), and the public settings contain no private keys.
- **`appearance.spec.js`:** a signed-in choice is saved to the account and followed on another device; guests keep a device choice, and "match device" follows the system setting; the appearance menu works from the keyboard; a dark-mode pass over 18 key screens for guests, residents, MENRO administrators, and system administrators at 390 and 1440 px, with no page errors or horizontal overflow, and screenshots for review.

- **`walkthrough.spec.js`:** a new resident gets the walkthrough on the first visit, moves through it with the buttons and arrow keys, and finishing it is saved to the account (not shown again after a reload); it can be replayed from the account menu and closed with Escape; at 320 px it points at the bottom navigation without horizontal overflow; MENRO staff can replay the workspace walkthrough. Seeded accounts have every walkthrough marked as seen in the global setup, so it never covers what other specs click.

External map services are not called from e2e: geocoding is switched off, routing points at a closed local port, and specs mock those API routes. Map tiles and the 3D style still load from their public hosts.

## Issues found by testing and fixed

| Found by | Issue | Fix |
|---|---|---|
| Playwright | An unauthenticated `/api` request without `Accept: application/json` returned **500** (Laravel tried to redirect to a non-existent `login` route). | API guests always receive a JSON 401 (`redirectGuestsTo`), with a regression test. |
| Review during e2e | API 404 bodies could reveal model class names ("No query results for model …"). | API 404s return `{"message": "Not found."}`. |
| Playwright (320 px) | Participation page overflowed by 31 px: an implicit grid track grew to its content's width. | Layout grids use an explicit `grid-cols-1` (`minmax(0, 1fr)`) and column wrappers use `min-w-0`. |
| MySQL run | MySQL's JSON type does not preserve object key order. | The revision test compares without order; the stored data was correct. The settings audit test had the same order-sensitive assertion and was changed the same way. |
| Design review | Filtering the public map by area on raw coordinates would let someone shrink the area until a rounded pin disappears, revealing its exact position. | Public map areas grow to whole rounding cells; a regression test bisects around a report and gets the same answer. |
| Design review | Map views derived from markers would re-center after each area-based refresh, which refetches markers in a loop. | Views come from the focus or municipality only. |
| Design review | Hiding EcoPoints from residents would also have hidden the leaderboard on the MENRO participation page, which uses the same endpoint. | The feature switch applies to community members only. |
| Design review | Report photo settings would have changed MENRO evidence limits through a shared validation trait. | The limits are parameters; only report submission passes the settings. |
| Dependency audit | `maplibre-gl` releases up to 6.4.0 carry a critical XSS advisory (GHSA-jrc7-96c5-q579). | Installed 6.15.0 (`npm audit`: 0 vulnerabilities). |
| Larastan | Route geometry from providers was passed through untyped and might not be a list. | Coordinates are normalized to numeric pairs (`LineCoordinates`). |
| Dark-mode screenshots | The navigation legend's dark-green destination icon was almost invisible on dark backgrounds. | The icon sits on a white chip, like the marker on the map. |
| Headless browser | Escape did not leave native full screen when the browser passed the key to the page. | Escape exits full screen in both modes. |
| Screenshots | Single-report maps centered on the town rather than the pin; the map label overlapped the zoom control; "Illustrative boundaries" appeared where no boundary exists. | `focus` prop for report maps, label moved, and one `coverageLabel()` helper. |
| Screenshots | District and platform users defaulted to a municipality not yet onboarded. | The staff municipality picks the default office, then the first active municipality. |
| Screenshots (768 px) | The community top navigation wrapped on tablets. | Tablets use the bottom navigation; the top navigation starts at 1024 px. The community responsive tests were re-run afterwards (6 passed). |
| Sign-in investigation | With MySQL or the API stopped, sign-in said "Something went wrong" and registration said only that municipalities could not be loaded, which looked like broken accounts. A failed CSRF request surfaced the browser's raw "Failed to fetch". | Unreachable and unavailable APIs get their own messages, with the likely cause shown in development builds; the CSRF request reports failures as API errors and is retried. |
| Sign-in investigation | Re-running `db:seed` skipped everything once demo reports existed, so a demo account with a changed password or suspension could only be repaired with `migrate:fresh`. | The demo seeder restores the development accounts on every run and refuses to modify accounts that are not demo data. |
| Sign-in investigation | The administrator's **Create account** form had no municipality for community accounts, and the API accepted none or an inactive one. | Municipality and barangay pickers from the public directory; the API requires an active municipality for community accounts. |

## Not covered by automation

- Real devices: GPS accuracy, the native permission prompt, and background-tab behaviour on actual phones. E2E uses Playwright's geolocation emulation and permission settings.
- Live routing and geocoding providers. Backend tests use `Http::fake`, and e2e mocks those API routes. The default OSRM server's URL format and response shape were checked once by hand during development.
- 3D rendering details beyond loading. Tests confirm the MapLibre canvas, controls, and fallbacks, not terrain or building appearance.
- Photo EXIF stripping is implemented by GD re-encoding, but the fixtures carry no EXIF data, so it is not asserted.
- Map tile rendering depends on the public OpenStreetMap tile servers; tests assert page structure, not tile imagery.
- Email and SMS delivery (not implemented; notifications are in-app only).
- Load testing. Page-load and per-endpoint measurements were taken manually; method and results are in [PERFORMANCE.md](PERFORMANCE.md).
