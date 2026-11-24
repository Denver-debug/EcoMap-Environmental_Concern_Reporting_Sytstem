# EcoMap architecture

This document explains how EcoMap is put together and the rules it enforces. It is written for developers maintaining the system and for reviewers evaluating its design.

## Overview

```
Browser (React SPA)  ──/api, /sanctum──▶  Laravel 13 API  ──▶  MySQL 8
   TanStack Query                         Policies + Jurisdiction
   React Router                           Workflow / ledger / challenge services
   Leaflet (2D), MapLibre GL (3D, lazy)   System settings (registry + cache)
          │                               Private evidence and branding storage
          └── map tiles (direct)               │
                                               └──▶ OSRM / openrouteservice (routes)
                                                    Nominatim (addresses)
```

- **One platform, many offices.** Municipalities, MENRO offices, barangays, categories, badges, point rules, and challenges are all data. Adding a municipality is an administrative task (`/admin/municipalities/new`), not a code change. MENRO Gloria is simply the seeded default (`ECOMAP_DEFAULT_MUNICIPALITY=gloria`).
- **The server is the security boundary.** The SPA hides navigation the user cannot use, but every endpoint authorizes and scopes on its own.
- **Domain logic lives in services.** Controllers validate input, authorize, call a service, and return an API Resource:
  - `ConcernWorkflowService`: report lifecycle
  - `PointLedger`: EcoPoints
  - `RewardService`: rewards catalog and redemptions
  - `BadgeEvaluator`: badges
  - `Challenges\*`: challenge management, lifecycle, progress, and rewards
  - `AnalyticsService`: statistics
  - `Jurisdiction`: tenancy
  - `SystemSettings`: platform settings (with `SettingsRegistry` defaults and rules)
  - `Routing\RoutingService`, `Geocoder`: external map services
  - `BrandingAssetStorage`: logos and favicon
  - `GalleryService`, `GalleryMediaStorage`: gallery posts, review, and media
  - `Challenges\ContestService`: judged photo contests

## Roles and permissions

Roles are rows in `roles` (fixed slugs) assigned through `role_assignments`. An assignment is scoped to a MENRO office (office roles), a district (district administrator), or nothing (platform and community roles). A user may hold several roles, including office roles in several offices.

The permission matrix is defined in code (`AppServiceProvider` gates and `app/Policies`), so administrators can assign roles but cannot invent permissions.

| Capability | System admin | District admin | MENRO admin | MENRO staff | Community |
|---|---|---|---|---|---|
| Submit reports, view own reports | ✓ | ✓ | ✓ | ✓ | ✓ |
| Gallery: post, browse, cheer | ✓ | ✓ | ✓ | ✓ | ✓ |
| Gallery: post as MENRO (published directly) | ✓ | – | own office | own office | – |
| Gallery: review queue | all | – | own office | own office (view only) | – |
| Gallery: approve, reject, feature, remove | ✓ | – | own office | – | – |
| Photo contests: announce winners | ✓ | – | own office | – | – |
| Public map (verified reports, rounded coordinates) | ✓ | ✓ | ✓ | ✓ | ✓ |
| View all reports of a municipality | all | – | own office | – | – |
| View reports assigned to them | ✓ | – | ✓ | ✓ | – |
| Reporter contact details | ✓ | – | own office | – | – |
| Internal notes, assignment history, response photos | ✓ | – | own office | assigned reports | – |
| Verify, reject, mark duplicate, assign, prioritise, reopen | ✓ | – | own office | – | – |
| Record responses, start work, resolve | ✓ | – | own office | currently assigned | – |
| Dashboard | all | – | own office | own workload | – |
| Aggregate analytics | all | own district | own office | own office | – |
| CSV export (no reporter identity) | ✓ | – | own office | – | – |
| Challenges: platform scope | ✓ | – | view only | – | – |
| Challenges: municipality or barangay scope | ✓ | – | own office | – | – |
| Eco events: plan, publish, cancel | ✓ | – | own office | – | – |
| Eco events: registrant list, check residents in | ✓ | – | own office | own office | – |
| Eco events: register and attend (staff cannot check themselves in) | own municipality | own municipality | own municipality | own municipality | own municipality |
| Barangays, office details, point rules, point adjustments | ✓ | – | own office | – | – |
| Municipalities, boundaries, categories, badges | ✓ | – | – | – | – |
| Create accounts and grant roles | any role | – | MENRO Staff in own office, Barangay Official in own municipality | – | – |
| Audit log | all | – | own office | – | – |

**Barangay officials.** The `barangay_official` role is scoped to one barangay (`role_assignments.barangay_id`); an account may represent several barangays, and a barangay may have several accounts. It is a community-side role: no MENRO screens, no reporter identities, no two-factor requirement. It lets the account post gallery clean-ups *as the barangay* and enter barangay photo contests, and the account's municipality must be the barangay's. MENRO administrators create these accounts from *Municipality & barangays*.

**Privilege-escalation guards** (`RoleAssignmentService`):
- Only system administrators grant administrative or district roles.
- MENRO administrators may only create staff in their own office and barangay officials for barangays of their municipality, and only manage accounts that hold no administrative role.
- Nobody can suspend their own account or remove their own system administrator role.
- The last system administrator cannot be removed.

## Tenancy and isolation

`App\Services\Jurisdiction` is the single definition of scope:

- `managedMunicipalityIds()`: municipalities the user administers. `null` means unrestricted (system administrator).
- `officeMunicipalityIds()`: municipalities where the user works as administrator or staff.
- `analyticsMunicipalityIds()`: the above, plus every municipality in the user's districts.
- `scopeConcerns()`: the query a user's report lists run through. It returns:
  - the user's own reports,
  - all reports in municipalities they administer, and
  - for staff, the reports currently or previously assigned to them.

Policies use the same service for single records, so lists and record checks never disagree.

Additional rules:
- **Existence is not revealed.** A report, evidence file, or challenge outside the user's scope returns **404** rather than 403. API 404 responses never include model names.
- **Data integrity in the database.** A composite foreign key `(barangay_id, municipality_id) → barangays(id, municipality_id)` makes it impossible to store a report, or a resident, with a barangay from another municipality. Challenge barangays are validated against the challenge's municipality.
- **Scoped challenges.** Municipality challenges count only reports from that municipality, and barangay challenges only reports located in the selected barangays.

## Report workflow

```
Submitted ──▶ Under Verification ──▶ Verified ──▶ Assigned ──▶ In Progress ──▶ Resolved
    │                │                                                          │
    ├──▶ Rejected ◀──┤                                     (reopen) ◀───────────┘
    └──▶ Duplicate ◀─┘
Rejected / Duplicate ──(reopen)──▶ Under Verification
```

`ConcernStatus::allowedTransitions()` defines the allowed moves, and `ConcernWorkflowService` enforces them. Each operation:

1. locks the report row (`SELECT … FOR UPDATE`);
2. validates the transition and its requirements:
   - rejection needs a reason the reporter can read;
   - a duplicate must link to an open or resolved report from the same municipality;
   - an assignee must be active personnel of that municipality's office;
   - resolution needs at least one photo and two confirmations;
3. writes a `concern_status_histories` row: who acted and when, a reporter-visible note, and an optional internal note;
4. updates the denormalized columns (`status`, `assigned_to_id`, `verified_at`, `resolved_at`) in the same transaction;
5. writes an activity log entry;
6. dispatches `ConcernStatusChanged`. Its listeners run synchronously inside the transaction and handle reporter and office notifications, EcoPoints, and challenge progress.

Reassignment ends the open assignment and starts a new one; the full history is kept. Reopening a resolved report supersedes its resolution rather than deleting it.

**Independent review.** Verifying, rejecting, marking duplicate (and starting verification), resolving, and reopening decide EcoPoints and challenge progress. `ConcernWorkflowService` refuses them when the actor submitted the report, whatever their role, so personnel cannot reward their own reports; another administrator (or a system administrator) handles them. Assigning, setting priority, recording responses, and starting work stay allowed. The detail resource leaves those actions out for the reporter and flags `own_report`, and the workspace explains why.

**Follow-ups ("Still a problem?").** For `ecomap.follow_up_days` (14) after a resolution, the reporter can tell MENRO the concern persists, once per resolution cycle (unique `resolution_id`). The office's administrators and the assigned staff member are notified, and the report needs attention until an administrator either reopens it (which closes the follow-up as `reopened`, with the reopen reason as reply) or keeps it resolved with a reply the reporter sees (`kept_resolved`). Follow-ups never change points: reopening keeps the verification credit, as before.

**Possible duplicates.** While verifying, administrators see other open or resolved reports from the same municipality within `ecomap.duplicates.radius_m` (250 m), submitted within 90 days of the report: same category first, then by distance. They appear in a rail card, on the location map, and first in the duplicate picker. The endpoint is for administrators only, because staff must not learn of unassigned reports. Administrators also see the reporter's record in the municipality (verified, rejected, duplicate, pending). On the report form, residents see verified reports of the same category within about 300 m from the public, coordinate-rounded markers, as a hint that never blocks submission.

**Evidence photos:**
- Stored on the private `local` disk with random file names.
- Every image is **decoded and re-encoded with GD**. This strips EXIF metadata, including GPS tags, and rejects files that are not real images. Phone orientation is applied before re-encoding.
- Files are served only through `GET /api/evidence/{id}` after a policy check.
- Reporters see their own photos, resolution evidence, and photos attached to public responses. Internal response photos are personnel-only.
- If the transaction fails, files already written are deleted.

**Needs attention** (dashboard and filter) is defined in `config/ecomap.php`. A report needs attention when any of these is true:
- it has been Submitted or Under Verification for more than 48 hours;
- it is Assigned or In Progress past its target date;
- it is Assigned or In Progress with no response in 72 hours;
- MENRO personnel flagged it high priority;
- it is Resolved and the reporter says the concern persists (an unanswered follow-up).

## EcoPoints and badges

- **Ledger.** `eco_point_transactions` is an append-only ledger. The model refuses updates and deletes, and a balance is always `SUM(points)`.
- **Idempotency.** Every entry carries a unique `idempotency_key` derived from its source event, for example `concern:42:report_verified`, `challenge:7:user:15`, or `event:3:user:15`. A retried request, reopened report, or repeated scheduler run cannot pay twice; the unique index is the final guard.
- **What earns points:**
  - **Verification earns points.** The default is +25. A municipality rule in `point_rules` overrides the platform default, and an inactive rule pays nothing.
  - **Attending an eco event earns the event's points**, once, when MENRO staff check the resident in (see [Eco events](#eco-events)).
  - **Nothing else does:** submission, rejected reports, duplicate reports, and suspended accounts never earn points. Resolution pays only if an administrator configures a resolution rule; the default is 0.
- **Rule changes.** Changing a rule affects future events only.
- **Adjustments.** Manual corrections are signed adjustment entries with a mandatory reason, recorded in the activity log.
  - **An approved clean-up post earns the clean-up rule** (`cleanup_approved`, default +10), for at most `ecomap.gallery.daily_rewarded_cleanups` (3) posts per person per day. MENRO's own posts and contest entries never earn it; contest winners earn the contest's reward instead.
- **Badges.** `BadgeEvaluator` awards badges from server-side metrics: verified reports, resolved reports, points earned, challenges completed, eco events attended, approved clean-ups, and photo contest wins. A unique index ensures each badge is earned once. "Manual" badges are awarded only as challenge rewards. Gallery posts show the author's three most recent badges.
- **Eco levels.** Seedling → Sprout → Sapling → Young Tree → Forest Guardian → Eco Legend, from EcoPoints *earned* (positive entries other than reward refunds, the `earned` scope), so neither a correction nor spending (rewards or the eco pet) takes a level away (`Support\EcoLevel`).
- **Leaderboards.** Leaderboards show public display names only (first name and last initial). Individual totals leave out spending (`PointTransactionType::spending()`: rewards, refunds, `pet_food`, `pet_outfit`), so redeeming or caring for a pet never costs a rank. Barangays are ranked by **eco score**: one point for each verified report located in the barangay, each approved clean-up posted there, and each eco event check-in by one of its residents.

## Rewards

Residents who build up EcoPoints spend them on rewards from their MENRO office's catalog. Rewards are non-monetary (eco goods, seedlings, certificates, experiences), since the project gives monetary rewards only when the participating LGU formally authorizes them.

- **Catalog.** MENRO administrators of the municipality (and system administrators) set each reward's cost, minimum eco level, optional total stock and per-resident limit, claim instructions, and optional end date. The minimum level is what reserves a reward for residents who have *accumulated* points: levels come from points earned over time, so a resident who spends keeps their level and stays eligible.
- **Redeeming.** `RewardService::redeem()` locks the resident's row (so one balance is never spent twice by parallel requests) and then the reward (so stock is exact), checks availability, stock, the per-resident limit, the level, and the balance, and writes the redemption and a `reward_redeemed` ledger entry of minus the cost. The redemption keeps the cost it was redeemed for.
- **Collecting.** The resident shows a claim code, a QR code (`ecomap:reward:CODE`) with the same 8-character alphabet as event tickets. MENRO staff of the municipality scan or type it, or pick the redemption from the list, after checking the name shown. A code from another municipality reads as unknown; staff cannot hand a reward to themselves; claiming twice reports "already handed over". The resident is notified.
- **Cancelling.** Before collection, the resident can cancel their own redemption, or an administrator can cancel it with a reason the resident receives. Either way a `reward_refunded` entry returns the cost and the unit goes back into stock. Refunds are not points earned, so they never raise a level, a badge, or a rank.

## Eco pet

A pet each user adopts and raises with EcoPoints, to give residents a long-term goal: a dog or cat at first, and more creatures (each with its own unlock level) to change into as the eco level rises.

- **Catalog in code.** `Support\PetCatalog` holds the species, coats, five life stages, foods, and outfits, each gated by the owner's eco level; the API sends it with every response so the app never hard-codes it.
- **One writer.** `PetCare` makes every change. Spending locks the owner's row and the pet's row in one transaction, checks the balance, and writes a negative ledger entry through `PointLedger::spend()`; an outfit's key (`pet:{id}:outfit:{key}`) makes paying for it twice impossible.
- **Stats decay lazily.** Fullness and happiness are stored with `stats_at` and read through `currentFullness()` / `currentHappiness()`, so no scheduler is needed. Food is refused when the pet is full, which also paces growth to a few meals a day. Play is free, five times a day in the owner's local time.
- **Evolving** is a deliberate action once the owner's level and the pet's growth reach the next stage, so it can be celebrated.
- **3D.** The pet is drawn with three.js from simple shapes (`features/pets/petScene.js`, no model files): fur is stacked shells cut into strands by a shader, markings are painted per species onto each part's texture, and a studio environment gives the fur its sheen and the eyes their gloss. The pet sits when idle and trots when walking. three.js loads only when a pet is shown; drawing pauses off screen and in hidden tabs, honours reduced motion, and falls back to an SVG portrait without WebGL.
- **Companion.** `PetCompanion` strolls along the bottom of the community pages (it can be picked up and dropped), stopping for page-specific encouragement and needs (`lib/pets.js`), cheers along with every celebration, and can be tucked away or turned off.
- Switched off with `features.pets` or `features.gamification`; pets are kept.

## Dynamic challenges

Challenges are database records managed from the UI.

- **Types:** Verified Reporting, Community Participation, Barangay Eco Challenge, Time-Bound Mission, Photo Contest, and Custom. Missions are challenges of type `time_bound_mission`.
- **Custom challenges** combine predefined, server-calculated parts; no administrator-supplied code is ever executed:
  - **metrics:** verified reports, verified reports with photo evidence, resolved reports, distinct categories, approved clean-up posts, eco events attended, or (photo contests only) approved contest entries. Category filters apply to report metrics only;
  - **filters:** categories and barangays;
  - **scoring:** goal completion, ranked individuals, or the leading barangay;
  - **limits:** reward limits and daily caps.

### Lifecycle

```
Draft ──▶ Scheduled ──▶ Active ⇄ Paused ──▶ Completed ──▶ Archived
  │  ▲         │                                ▲
  │  └─────────┘ (unpublish)                    │
  └──▶ Active (publish after start) ────────────┘ (end, or end date passes)
Draft ──▶ Archived (discard)
```

`ChallengeLifecycleService` runs the lifecycle:
- **Manual actions:** publish, unpublish, start now, pause, resume, end, archive.
- **Automatic transitions:** `syncDue()` activates challenges whose start time has arrived and completes those whose end has passed. It runs every minute from the scheduler (`ecomap:sync-challenges`) and before challenge lists load.
- Every change locks the row and re-checks the status, so repeated or overlapping runs are harmless.

### Progress and fairness

- **What counts.** Progress comes only from server-side records: reports reaching the metric's trigger status (Verified, or Resolved for "resolved reports"), clean-up posts a MENRO administrator approves, and eco event check-ins by MENRO staff. Each source counts once per challenge (unique indexes on the report, the post, and the event and user). The challenge must be **active**, and the report must be submitted within the challenge window. The scope, category, and barangay filters must match. Enrollment is required when configured, and reports submitted before joining do not count. Daily caps apply.
- **No double counting.** A unique `(challenge_id, environmental_concern_id)` index means a report counts at most once.
- **Client input is ignored.** Progress, completion, and points sent by the client are never used.
- **Rewards.** Goal rewards are paid immediately to the first N completers. Ranked rewards are paid at completion. Both go through the idempotent ledger.
- **Rule lock.** Rules lock once a challenge is live. Only the title, description, instructions, and an end-date extension remain editable; changing the rules requires duplicating the challenge.
- **History.** Every create, edit, and status change writes an immutable `challenge_revisions` row with a diff and a full rule snapshot. Completion writes a final snapshot of the configuration and standings, so past results stay explainable after settings change.
- **Barangay podium.** When a barangay challenge (type `barangay_eco` or barangay-ranked scoring) completes, the top three barangays (tied totals share a place) are recorded in `challenge_winners` as trophies, and their barangay officials are notified once.

### Photo contests

- A contest is a challenge of type `photo_contest`, metric `contest_entries`, and scoring `judged`; validation keeps the three together. `entrant_type` says who enters (residents, or barangays through their barangay accounts) and `entry_limit` how many entries each may submit (rejected and removed entries do not count against it). Contests take photos only.
- Entries are gallery posts of kind `contest_entry`, accepted only while the contest is active and in scope, under a row lock so the limit holds. MENRO approves them like any post; approval pays no clean-up points.
- After the contest ends, an administrator of its municipality names up to `max_rewarded_participants` (at most 10) winning entries in finishing order (`ContestService`). Results are announced once: each winner gets the contest's EcoPoints and badge once through the ledger (`challenge:{id}:user:{id}`), one place per person (or per barangay in barangay contests), nobody judges a contest they entered, every entrant is notified, and a `winners_announced` revision records the result. Winning entries cannot be deleted by their authors and appear under *Contest winners* in the gallery.

## Eco events

Every other reward depends on a resident finding a problem. Eco events (clean-ups, coastal clean-ups, tree and mangrove planting, seminars) give residents a positive, social reason to come back, and give MENRO a sign-up and attendance tool for activities it already runs.

- **Lifecycle.** `Draft → Published`, and either one `→ Cancelled`. Whether a published event is upcoming, ongoing, or ended follows from its schedule, so no scheduler is needed for it. Publishing notifies every verified resident of the municipality; cancelling a published event needs a reason, which registrants receive, and is refused once anyone has been checked in.
- **Registration.** A resident of the event's municipality registers and gets a ticket: an 8-character code from an alphabet without 0/O or 1/I, shown as a QR code (`ecomap:ticket:CODE`) and as text. Registration stays open until the event ends, so walk-ins can sign up on the spot. Capacity is enforced under a row lock.
- **Check-in is the only way to earn.** MENRO staff of the municipality scan the ticket with the phone camera, type its code, or pick the resident from the attendance list. `EcoEventService::checkIn()`:
  - accepts check-ins only from an hour before the start to two hours after the end (`ecomap.events`);
  - refuses another event's ticket, the staff member's own ticket, and suspended accounts;
  - records who checked the resident in and how, then credits the event's points through the ledger with the key `event:{id}:user:{id}`, so repeating a check-in reports "already checked in" and pays nothing;
  - re-evaluates badges (`events_attended`), even for events worth 0 points.
- **Fairness.** Points are locked once an event is published; time and place can change, and registrants are told. Staff see full names when scanning so they can confirm who holds the ticket. Residents see only their own ticket and counts of who is going.
- **Reminders.** `ecomap:send-event-reminders` runs every 15 minutes and reminds registrants once, `reminder_hours` (24) before the start. Changing the start time re-arms the reminder.

## Gallery

Photos and short videos of places residents, barangays, and MENRO cleaned, and photo contest entries.

- **Review.** Resident and barangay posts wait in the MENRO review queue; only approved posts are visible to others (authors always see their own, and personnel see their municipality's). Approval is for MENRO administrators, never of their own post; rejecting or removing needs a reason the author reads. Removing keeps EcoPoints already credited, like every ledger entry. MENRO personnel's posts are published directly and earn nothing.
- **Media privacy.** Photos are re-encoded with GD (`ImageEncoder`, shared with report evidence), which drops EXIF and GPS tags. Videos (MP4 or QuickTime, one per post, `ecomap.gallery.max_video_kilobytes`) are not re-encoded; `VideoMetadataStripper` walks the ISO-BMFF boxes and turns every `udta` and `meta` box and XMP packet into a zero-filled `free` box of the same size, removing the recording location while keeping every offset valid. Files that are not well-formed MP4/MOV are refused. The uploader's browser makes a still frame for the video, uploaded and re-encoded like a photo.
- **Serving.** Files are private and streamed through `GET /api/gallery-media/{id}` after the post's visibility check (404 otherwise). Videos on local disks are served with byte ranges (206), which Safari needs.
- **Engagement.** Cheers (one per person, not on your own post), MENRO features, before-and-after sliders, author levels and badges, and the barangay pages. The feature switch `features.gallery` hides it from residents; contest winners stay visible on their challenge pages.

## Analytics

`AnalyticsService` derives every figure from queries, with fixed counting rules:
- each report is counted once, under its current status;
- "pending verification" means Submitted plus Under Verification;
- Rejected and Duplicate reports are reported separately.

Available figures:
- monthly trends;
- median verification and resolution times (from `submitted_at`, `verified_at`, `resolved_at`);
- barangay breakdowns;
- hotspots (recurring locations), meaning verified-or-later reports grouped on a roughly 500 m grid and labelled as concentration, not cause. Rejected, duplicate, and unverified reports are left out, since duplicates share a spot by definition;
- challenge participation.

District comparisons are aggregate-only. CSV exports omit reporter identity and neutralise spreadsheet formulas.

## GIS

- **Configuration.** Map configuration comes from the database: center, default zoom, and optional GeoJSON boundaries for municipalities and barangays. Where no municipality applies, the platform default view from System settings is used. No coordinates are hard-coded in components. Unverified boundaries are labelled illustrative, and every map notes whether pins are approximate and that nobody's live location is shown.
- **Location checks.** A report location must fall inside the municipality's boundary when one is configured, otherwise within `ECOMAP_MAX_REPORT_DISTANCE_KM` of its center. Point-in-polygon runs in PHP (`GeoLocator`), so behaviour is identical on MySQL and SQLite.
- **Public map privacy.** The public map shows only verified-or-later reports, rounds coordinates to 3 decimals (about 110 m), and omits reporter identity, descriptions, and photos.
- **Report location.** Location is requested only when the reporter taps "Use my current location". The device position is drawn separately from the concern pin, because people often report something they can see rather than stand on. Moving the pin after a GPS fix records the source as `adjusted`, and the accuracy radius is kept only for unmoved fixes. A debounced reverse-geocoding call (through the API, cached) adds a readable address. Manual pin placement and typed coordinates always remain available, and submission is blocked until a location is set. Once saved, a report's coordinates cannot be changed: the model refuses updates to them.
- **Maps.** One map component (`MunicipalityMap`) serves every page. It provides a base-layer switcher (street, satellite, terrain; providers configured in `.env`, offered per System settings), full screen (Fullscreen API, or a fixed overlay on iPhone), fit and locate controls, and tile-error feedback. Report markers show a status glyph on a status- or category-coloured disc, so colour is never the only cue. Crowded maps cluster on a 64 px screen grid; coinciding public pins stack into a list. The view is set from the focus or municipality, never from markers, so refreshes do not move the map. Full-page maps load markers for the visible area (`bbox`) once zoomed in.
- **Road directions.** `GET /menro/concerns/{id}/route` plans routes from the officer's position to the report through OSRM (default: the FOSSGIS servers) or openrouteservice. The destination is read from the report on the server, after the visibility check (404 across municipalities) and the `navigate` policy (403 for personnel who may only read). Steps are formatted only from provider maneuver data, and durations are labelled as not traffic-aware. If routing is off or fails, staff get Google Maps and OpenStreetMap links, which carry only the destination.
- **Live navigation.** The navigation page reads location only after a click: "Navigate to report", "Find my location", or "Start live navigation". Live mode uses `watchPosition` only while it is on and the tab is visible; Stop, leaving the page, or hiding the tab clears the watch. It plans a new route only when the officer is clearly off course (beyond 50 to 150 m, scaled by GPS accuracy) for two consecutive fixes with accuracy of 150 m or better, at most every 15 seconds and only online. Positions stay in the page: they are sent only as the route origin and are never logged, stored, or shown to others.
- **3D view.** An optional 2D/3D switch on report locations and navigation loads MapLibre GL (about 300 KB compressed) only when opened. It uses the configured vector style (OpenStreetMap buildings, extruded only where OSM has them), optional satellite imagery, and real elevation tiles. A missing WebGL context, failed download, unreachable style, or lost graphics context falls back to the 2D map.

## Security and privacy checklist

- Passwords use bcrypt (the `hashed` cast). Every new password, in every environment, has 12 to 64 characters with upper- and lowercase letters, a number, and a symbol, and is checked against known breaches (Have I Been Pwned, k-anonymity; skipped and logged if the service is unreachable). The sign-up meter reads the same rules from `/settings`.
- Login, registration, password reset, confirmation, two-factor codes, and report submission are rate-limited. Failed sign-ins are also counted per email address across devices: Cloudflare Turnstile is required after 5 (when configured) and the address is locked for 15 minutes after 20. Registration and forgot password need Turnstile whenever it is configured; it fails closed. Failed sign-ins and lockouts of existing accounts are audited.
- Staff accounts must use two-factor authentication (TOTP authenticator apps; the `security.staff_two_factor` system setting, defaulting to `ECOMAP_STAFF_TWO_FACTOR`; while it is off, staff sign in without a code even if enrolled); residents may opt in. It applies after both passwords and Google. Secrets are encrypted with `APP_KEY`, recovery codes are stored as keyed hashes and work once, and each code is accepted once (the time step is recorded). While a code is awaited, the session holds only the account id. Administrators can reset another person's two-factor; `ecomap:two-factor:reset` is the server-side break-glass.
- Sensitive actions need a sign-in or confirmation within 15 minutes (`RecentAuthentication`, 423 otherwise): changing the email address, two-factor, linked Google sign-in, signing out devices, accounts, roles, and platform settings. It is checked after authorization, so people without access still get 403. Accounts without a password confirm through Google, and only with the Google account already linked.
- Changing the email address sends a signed link to the new address; nothing changes until it is opened, and the old address is told afterwards. So an account can never be parked on someone else's address. Password, email, Google, and two-factor changes email the owner.
- Credential changes sign out other devices: stored sessions are deleted and the remember token rotated (the current device keeps a fresh "Keep me signed in" cookie). "Keep me signed in" is off by default and lasts 30 days. Password resets and suspensions sign out every device. People can list and sign out their devices; session ids are shown only as HMACs.
- Administrators never set or see passwords. New accounts get an invitation link (single use, 3 days) to choose one; administrators can resend it or send a reset code.
- Sanctum SPA sessions use CSRF protection (the XSRF cookie becomes a header). CORS is limited to configured origins with credentials.
- Suspended accounts are signed out on their next request.
- Form Requests or inline validation guard every write. Model `#[Fillable]` lists block mass assignment, and status, roles, points, and progress are never mass-assignable.
- Photos are re-encoded server-side and stored privately behind a policy check. Their pixel count is read from the file header and limited to `ecomap.evidence.max_megapixels` (24) before decoding, so a small, highly compressed image cannot exhaust server memory. Branding uploads are raster only (SVG is refused), re-encoded with GD, stored privately, and served with `nosniff` and `Content-Security-Policy: default-src 'none'`.
- System settings are writable only by system administrators (`manage-platform`), validated against a registry (types, ranges, WCAG AA colour contrast), and audited. The public settings response carries only keys marked public, plus tile URLs; notification rules and provider credentials never leave the server. Authorization, rate limits, and secrets are not settings.
- Routing and geocoding run through the API, so provider keys stay server-side; both have per-user rate limits, and Nominatim calls are additionally limited to one per second.
- Push notifications (Web Push, VAPID) mirror each database notification through the `SendPushNotification` listener and are sent after the response (`defer`), since production has no queue worker. Subscriptions are accepted only for https endpoints on known push-service hosts, so the server never posts to an address a user chose; payloads are end-to-end encrypted. The SPA unsubscribes the device before signing out, and an endpoint registered by a second account moves to it.
- Device location is opt-in, never persisted, and never shared. Map viewport filters on the public map snap to the coordinate-rounding grid, so they cannot reveal exact positions.
- Audit logs, status histories, ledger entries, and challenge revisions are append-only at the model level.
- API errors never expose stack traces (`APP_DEBUG=false` in production), SQL, storage paths, or model names.
- API responses carry `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, and `Referrer-Policy: strict-origin-when-cross-origin`, plus HSTS over HTTPS (`SecurityHeaders` middleware). In production the session cookie is HTTPS-only (`SESSION_SECURE_COOKIE=true`).
- Nobody verifies, resolves, or reopens their own report (independent review), so EcoPoints and challenge progress always reflect another person's decision.
- No secrets ship in the frontend bundle; only `VITE_*` variables are public.

## Frontend structure

```
frontend/src/
├── app/             providers (settings, auth, appearance, staff municipality, toasts), router, guards
├── components/
│   ├── ui/          buttons, form fields, cards, badges, modal, tabs, tables, photo picker
│   ├── layout/      community shell (bottom nav on phones), staff shell (sidebar/drawer),
│   │                appearance menu, announcement banner
│   ├── map/         MunicipalityMap, ClusterLayer, ReportMarker, MapControls, LocationPicker,
│   │                LocationFacts, MapLegend, MapViewToggle, Map3D (lazy)
│   └── charts/      BarList, TrendChart (palette validated for colour-vision deficiency)
├── features/        landing (public page at / for signed-out visitors), auth, community,
│                    reports, map, gamification, notifications, menro, analytics,
│                    challenges, pets (3D eco pet and companion), admin
├── hooks/           useAuth, useSettings, useAppearance, useGeolocation, useWatchPosition,
│                    useReverseGeocode, useViewportBbox, ...
└── lib/             API client, formatting, status vocabulary, shared queries, geo maths,
                     clustering, marker styling, theme generation (unit-tested with node --test)
```

**Responsive design.** Layouts are mobile-first.
- Community users get a bottom navigation on phones; staff get a drawer below 1024 px and a persistent sidebar above.
- Wide tables become stacked cards below 768 px, and filter panels fold away on phones.
- Maps resize with their container.
- Playwright verifies that there is no horizontal overflow at 320 to 1440 px, for every role and for signed-out visitors.

**Visual language.** Design tokens live in `src/index.css`: leaf green for primary actions, lagoon and sky blue for water, sunshine gold for EcoPoints and rewards, coral for warmth, and deep lagoon greens for the staff sidebar. Text tokens keep WCAG AA contrast on white.

**Theming and dark mode.**
- *Tokens.* Numbered scales (`brand-50` to `brand-900`, and so on) carry most colour. Solid fills use semantic tokens (`primary`, `on-primary`, `nav`, `danger-solid`, `link`) so they can be themed independently.
- *Dark mode* (`<html data-theme="dark">`) remaps the scales: light tints used as backgrounds become deep tinted surfaces, and dark shades used as text become light ones. Most components therefore need no `dark:` variants. Areas that are colourful in both modes (staff sidebar, hero panels, reward cards) use `.palette-light` to keep their light-mode palette; content nested in them can switch back with `.palette-theme`. Map imagery stays the same in both modes.
- *Custom colours.* An administrator's colours become CSS custom properties generated by `lib/theme.js`: OKLCH scales anchored on the chosen colour, with text shades checked for 4.5:1 contrast in both modes. Only the overridden tokens are injected, so the built-in theme generates no CSS. The same module produces the dark defaults in `index.css`, and a unit test keeps them in step.
- *Appearance precedence.* A signed-in user's saved choice (`users.appearance`) comes first, then this device's choice (localStorage), then the platform default from System settings, then the operating system setting. A user who never chose follows the default, so changing the default never overrides an explicit choice.
- *No flash on load.* A small script in `index.html` applies the cached appearance, theme colours, title, and favicon before React loads.
- *Branding.* The system name, logos, and favicon come from System settings through `useSettings()`; no component hard-codes them. Motion (count-up stats, scroll reveals, page transitions, the landing page's auto-advancing previews) is switched off under `prefers-reduced-motion`.
