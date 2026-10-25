# EcoMap testing

This page records what is tested and the results of the latest full run. Re-run the commands below after changes; do not rely on this page as proof that the current code passes.

## Latest results (25 Oct 2026)

| Check | Command | Result |
|---|---|---|
| Backend feature tests, SQLite (in memory) | `php artisan test --compact` | **234 passed**, 747 assertions |
| Backend feature tests, MySQL 8.4 (`ecomap_test`) | `DB_CONNECTION=mysql DB_DATABASE=ecomap_test php artisan test --compact` | **234 passed**, 747 assertions |
| Static analysis | `vendor/bin/phpstan analyse` (Larastan, level 7) | **0 errors** |
| Code style | `vendor/bin/pint --test` | **passed** |
| Frontend lint | `npm run lint` | **0 problems** |
| Frontend production build | `npm run build` | **succeeded** |
| End-to-end and responsive | `npx playwright test` | **33 passed** (3 workflow and isolation tests + 30 responsive tests covering 192 screen renders) |

## Backend coverage

Feature tests (Pest) live in `backend/tests/Feature`.

| Area | File | What it proves |
|---|---|---|
| Schema integrity | `SchemaIntegrityTest` | The database rejects:<br>• a barangay from another municipality (on reports and on residents)<br>• a second office for a municipality<br>• duplicate barangay names<br>• duplicate role assignments and point rules<br>• a second ledger entry for the same event<br>Ledger entries cannot be modified. |
| Authentication | `Auth/AuthenticationTest` | Registration (role fields ignored, barangay and municipality consistency, inactive and nonexistent municipalities refused, duplicate email refused, password stored hashed, new account signs in again), login (missing fields, wrong password, unknown email answered the same way), suspended accounts at login and mid-session, the session cookie staying signed in until logout invalidates it, 401 when signed out on protected endpoints, role context in `/auth/me`. |
| Authorization matrix | `Policies/EnvironmentalConcernPolicyTest` | View, internal-view, contact, manage, and respond abilities for:<br>• the reporter and other residents<br>• the MENRO administrator of the same and of another municipality<br>• assigned, unassigned, and previously assigned staff<br>• district and system administrators<br>The query scope matches the policy. |
| Directory | `Api/DirectoryTest` | Only active municipalities and barangays, an empty list when none is onboarded, id and name without boundary payloads or internal columns, category ordering. |
| Report submission | `Reports/ReportSubmissionTest` | Private evidence storage and history, no points for submission, client-supplied status and reporter ignored, validation messages, barangay consistency, coverage radius and boundary checks, non-image, too many, and oversized files rejected. |
| Report access and evidence | `Reports/ReportAccessTest` | Own reports only, filters, single-count summary, no internal fields for reporters, 404 for other residents and other municipalities, contact details only for administrators. Evidence streaming is limited to permitted viewers, and internal response photos are hidden from the reporter. |
| Workflow | `Menro/ConcernWorkflowTest` | Full lifecycle with history and notifications. Covers:<br>• invalid transitions; rejection requires a reason<br>• duplicates must be from the same municipality<br>• assignment only to active personnel of the same office<br>• reassignment history<br>• staff cannot verify or reopen; unassigned staff get 404<br>• resolution needs evidence and confirmations<br>• reopening keeps earlier resolutions<br>• priority<br>• list scoping, attention filter, injection-safe status filter, staff list |
| GIS | `Gis/MapTest` | Map config with the unverified-boundary flag, 404 for municipalities not yet onboarded. Public markers are verified-only, rounded, and free of reporter identity, description, and email. The viewer's own reports are exact. Filters work; no data leaks between municipalities. The MENRO map is scoped. |
| Dashboard and analytics | `Menro/DashboardAnalyticsTest` | Each report counted once under its current status, needs-attention reasons, staff workload scope, demo-data flag, barangay and monthly analytics, median verification time, district access without export, CSV without reporter details and with formula neutralisation, district comparison scope. |
| EcoPoints and badges | `Gamification/PointLedgerTest` | +25 once on verification, idempotency, nothing for rejected or duplicate reports or on resolution or reopening, municipality override and inactive rules, suspended reporters, badges awarded once, signed adjustments, summary and leaderboard endpoints (public names only), barangay ranking. |
| Challenge management | `Challenges/ChallengeManagementTest` | Scope permissions (MENRO admins: own municipality only, no platform scope), barangay ownership, schedule and limit validation, ranked-barangay restrictions, visibility lists, read-only platform challenges for MENRO admins, draft edits with revisions, rule versioning, rule lock when live, end-date extension only, completed challenges read-only, duplication. |
| Challenge lifecycle | `Challenges/ChallengeLifecycleTest` | Publish to scheduled or active, refusal after the end date, pause, resume, complete, archive, invalid transitions, explicit early start, cross-municipality 403, scheduler activation and completion, idempotent scheduler (no duplicate rewards or revisions), snapshot kept after archiving. |
| Challenge progress | `Challenges/ChallengeProgressTest` | Only verified reports count, municipality and platform scope, barangay and category filters, enrollment timing, evidence metric, distinct categories, daily cap, no double counting, paused challenges ignored, goal rewards (points and badge) issued once, reward limits, ranked individual and barangay rewards at completion. |
| Community challenges | `Challenges/CommunityChallengeTest` | Only eligible published challenges listed, mission filter, 404 for other municipalities and drafts, single enrollment, client progress ignored, no enrollment after completion, leaving only before progress. |
| Administration | `Admin/MunicipalityOnboardingTest`, `Admin/UserManagementTest`, `Admin/CatalogAdministrationTest` | Covers:<br>• onboarding with office and barangays, then registering and reporting in the new municipality **without code changes**<br>• duplicate and district validation; deactivation keeps reports<br>• boundary import and validation; scoped barangay management<br>• role-escalation prevention, self-suspension and self-demotion refused, scoped user lists<br>• community accounts created by an administrator need an active municipality<br>• categories, badges, point rules, adjustments, residents lookup, audit log scope, platform overview, office settings |
| Notifications | `NotificationTest` | List, unread count, mark one or all read, 404 for another user's notification. |
| Seeders | `SeederTest` | Gloria with 27 barangays and no fabricated boundary, six not-onboarded municipalities, demo data flagged, every README development account signs in, re-runnable without duplicates, re-running restores a changed or suspended development account, accounts that are not demo data are never modified, never seeded in production. |
| HTTP basics | `ExampleTest` | API root redirect, health check, generic 404 body, JSON 401 for guests without a JSON accept header. |

## End-to-end and responsive checks (Playwright)

`frontend/e2e` runs against an isolated stack: API on port 8010 with database `ecomap_e2e`, and Vite on port 5174. The global setup rebuilds and seeds that database and signs in once per role.

- **`workflow.spec.js`:**
  - A resident submits a report on a 390 px screen: category tile, typed coordinates, photo, accuracy confirmation.
  - The MENRO administrator starts verification, verifies, and assigns Joel Mendoza.
  - The staff member records a response, which moves the report to In Progress, then resolves it with photo evidence and both confirmations.
  - The resident then sees "Resolved", the resolution text, and "+25 from this report · Credited once on verification."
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

## Issues found by testing and fixed

| Found by | Issue | Fix |
|---|---|---|
| Playwright | An unauthenticated `/api` request without `Accept: application/json` returned **500** (Laravel tried to redirect to a non-existent `login` route). | API guests always receive a JSON 401 (`redirectGuestsTo`), with a regression test. |
| Review during e2e | API 404 bodies could reveal model class names ("No query results for model …"). | API 404s return `{"message": "Not found."}`. |
| Playwright (320 px) | Participation page overflowed by 31 px: an implicit grid track grew to its content's width. | Layout grids use an explicit `grid-cols-1` (`minmax(0, 1fr)`) and column wrappers use `min-w-0`. |
| MySQL run | MySQL's JSON type does not preserve object key order. | The revision test compares without order; the stored data was correct. |
| Screenshots | Single-report maps centered on the town rather than the pin; the map label overlapped the zoom control; "Illustrative boundaries" appeared where no boundary exists. | `focus` prop for report maps, label moved, and one `coverageLabel()` helper. |
| Screenshots | District and platform users defaulted to a municipality not yet onboarded. | The staff municipality picks the default office, then the first active municipality. |
| Screenshots (768 px) | The community top navigation wrapped on tablets. | Tablets use the bottom navigation; the top navigation starts at 1024 px. The community responsive tests were re-run afterwards (6 passed). |
| Sign-in investigation | With MySQL or the API stopped, sign-in said "Something went wrong" and registration said only that municipalities could not be loaded, which looked like broken accounts. A failed CSRF request surfaced the browser's raw "Failed to fetch". | Unreachable and unavailable APIs get their own messages, with the likely cause shown in development builds; the CSRF request reports failures as API errors and is retried. |
| Sign-in investigation | Re-running `db:seed` skipped everything once demo reports existed, so a demo account with a changed password or suspension could only be repaired with `migrate:fresh`. | The demo seeder restores the development accounts on every run and refuses to modify accounts that are not demo data. |
| Sign-in investigation | The administrator's **Create account** form had no municipality for community accounts, and the API accepted none or an inactive one. | Municipality and barangay pickers from the public directory; the API requires an active municipality for community accounts. |

## Not covered by automation

- Real device geolocation and the browser permission prompt (tests use typed coordinates; the map tap path is exercised manually).
- Photo EXIF stripping is implemented by GD re-encoding, but the fixtures carry no EXIF data, so it is not asserted.
- Map tile rendering depends on the public OpenStreetMap tile servers; tests assert page structure, not tile imagery.
- Email and SMS delivery (not implemented; notifications are in-app only).
- Load testing. Page-load and per-endpoint measurements were taken manually; method and results are in [PERFORMANCE.md](PERFORMANCE.md).
