# EcoMap database

MySQL 8 (InnoDB, `utf8mb4`). The migrations in `backend/database/migrations` are the source of truth. The schema also runs on SQLite, which the automated tests use, and the integrity tests pass on both engines.

## Entity relationship diagram

```mermaid
erDiagram
    provinces ||--o{ districts : contains
    provinces ||--o{ municipalities : contains
    districts |o--o{ municipalities : groups
    municipalities ||--o| menro_offices : "has one office"
    municipalities ||--o{ barangays : contains

    users }o--o| municipalities : "resides in"
    users }o--o| barangays : "resides in"
    users ||--o{ role_assignments : holds
    roles ||--o{ role_assignments : "assigned as"
    menro_offices |o--o{ role_assignments : "office scope"
    districts |o--o{ role_assignments : "district scope"

    municipalities ||--o{ environmental_concerns : "scopes"
    barangays |o--o{ environmental_concerns : "located in"
    concern_categories ||--o{ environmental_concerns : classifies
    users ||--o{ environmental_concerns : reports
    users |o--o{ environmental_concerns : "currently assigned"
    environmental_concerns |o--o{ environmental_concerns : "duplicate of"

    environmental_concerns ||--o{ concern_status_histories : "status history"
    environmental_concerns ||--o{ concern_assignments : "assignment history"
    environmental_concerns ||--o{ concern_responses : responses
    environmental_concerns ||--o{ resolutions : "resolution cycles"
    environmental_concerns ||--o{ concern_evidence : evidence
    concern_responses |o--o{ concern_evidence : "response photos"
    resolutions |o--o{ concern_evidence : "resolution photos"
    environmental_concerns ||--o{ concern_follow_ups : "reporter follow-ups"
    resolutions ||--o| concern_follow_ups : "followed up"
    users ||--o{ concern_follow_ups : "sends"

    users ||--o{ eco_point_transactions : earns
    environmental_concerns |o--o{ eco_point_transactions : "source"
    challenges |o--o{ eco_point_transactions : "source"
    eco_events |o--o{ eco_point_transactions : "source"
    municipalities |o--o{ point_rules : overrides

    badges ||--o{ user_badges : "earned as"
    users ||--o{ user_badges : earns
    badges |o--o{ challenges : "reward badge"

    municipalities |o--o{ challenges : scopes
    challenges ||--o{ challenge_barangays : "barangay filter"
    barangays ||--o{ challenge_barangays : ""
    challenges ||--o{ challenge_categories : "category filter"
    concern_categories ||--o{ challenge_categories : ""
    challenges ||--o{ challenge_participations : participants
    users ||--o{ challenge_participations : joins
    challenge_participations ||--o{ challenge_progress_events : "progress events"
    environmental_concerns ||--o{ challenge_progress_events : "counted report"
    challenges ||--o{ challenge_revisions : revisions

    municipalities ||--o{ eco_events : hosts
    barangays |o--o{ eco_events : "takes place in"
    eco_events ||--o{ eco_event_registrations : registrants
    users ||--o{ eco_event_registrations : registers

    municipalities ||--o{ rewards : offers
    rewards ||--o{ reward_redemptions : redeemed
    users ||--o{ reward_redemptions : redeems
    reward_redemptions |o--o{ eco_point_transactions : "spend and refund"

    users |o--o{ activity_logs : "actor"
    municipalities |o--o{ activity_logs : "scope"
    users |o--o{ system_settings : "last changed by"
```

## Tables

### Geography and tenancy

| Table | Purpose | Key constraints |
|---|---|---|
| `provinces` | Provinces | `name` unique |
| `districts` | Legislative or administrative districts | unique `(province_id, name)`; unique `(id, province_id)` for the composite FK below |
| `municipalities` | Tenants. Fields: name, unique slug, PSGC code, timezone, map center and zoom, optional GeoJSON boundary with its source and verification flag, `is_active`, `is_demo`, `onboarded_at` | unique `(province_id, name)`; composite FK `(district_id, province_id) → districts(id, province_id)` so a district always belongs to the same province |
| `menro_offices` | One MENRO office per municipality, with contact details | `municipality_id` **unique** |
| `barangays` | Barangays of a municipality, with optional PSGC code, centroid, and boundary | unique `(municipality_id, name)`; unique `(id, municipality_id)` as the composite-FK target |

### Accounts and authorization

| Table | Purpose | Key constraints |
|---|---|---|
| `users` | Accounts: name, email, `pending_email` (a new address waiting for its confirmation link), bcrypt password (null until an invited person or a Google-only account sets one), `google_id`, status (`active`/`suspended`), phone, residence, `appearance` (`light`, `dark`, `system`, or null to follow the platform default), `completed_tours` (JSON list of areas whose walkthrough was finished or skipped; null for none), `is_demo`, `last_login_at`, and two-factor: `two_factor_secret` (encrypted), `two_factor_recovery_codes` (encrypted list of keyed hashes), `two_factor_confirmed_at`, `two_factor_last_step` (so each code works once) | `email` and `google_id` unique; composite FK `(barangay_id, municipality_id) → barangays(id, municipality_id)`. Secrets, recovery codes, the remember token, and `google_id` are hidden from every API response |
| `roles` | Fixed roles: `system_admin`, `district_admin`, `menro_admin`, `menro_staff`, `community` | `slug` unique |
| `role_assignments` | A user's role, optionally scoped to a MENRO office or a district | unique `(user_id, role_id, office_scope, district_scope)`. The scope columns are generated as `COALESCE(id, 0)`, because unique indexes treat NULLs as distinct |
| `personal_access_tokens`, `sessions`, `password_reset_tokens`, `cache`, `jobs` | Laravel framework tables | |

### Environmental concerns

| Table | Purpose | Key constraints |
|---|---|---|
| `concern_categories` | Admin-managed categories, with an optional display `color` (#RRGGBB, kept dark enough for white map symbols) | `name`, `slug` unique |
| `environmental_concerns` | Reports. Fields: unique reference `ECO-{year}-{id}`, municipality, barangay, reporter, category, description, location note, readable `location_address`, coordinates (decimal 10,7), `location_source` (`gps`, `adjusted`, `manual`), `location_accuracy_m` (unmoved GPS fixes only), current `status` and `priority`, current assignee, `duplicate_of_id`, `submitted_at` / `verified_at` / `resolved_at`, `is_demo` | composite FK `(barangay_id, municipality_id) → barangays(id, municipality_id)`; indexes on `(municipality_id, status)`, `(municipality_id, submitted_at)`, `(reporter_id, submitted_at)`, `(assigned_to_id, status)`, `(municipality_id, latitude, longitude)` for map areas. Coordinates, source, and accuracy cannot change after submission (the model refuses it) |
| `concern_status_histories` | One row per transition: from status, to status, actor, reporter-visible note, internal note | append-only (the model refuses updates and deletes) |
| `concern_assignments` | Every assignment, with target date and note; `ended_at` is set on reassignment | indexes on `(concern, ended_at)` and `(assignee, ended_at)` |
| `concern_responses` | Response activities, `public` or `internal` | |
| `resolutions` | Resolution records; `superseded_at` is set when a report is reopened, so each cycle is kept | |
| `concern_evidence` | Photo metadata: purpose (report, response, resolution), private disk path, MIME type, size, dimensions | `path` unique; paths are never exposed by the API |
| `concern_follow_ups` | A reporter's "still a problem" note after a resolution, and MENRO's answer: `closed_at`, `closed_by_id`, `outcome` (`reopened` or `kept_resolved`), reporter-visible `reply` | **`resolution_id` unique**: one follow-up per resolution cycle; index on `(environmental_concern_id, closed_at)`. An open follow-up is one with no `closed_at` |

### Notifications and audit

| Table | Purpose |
|---|---|
| `notifications` | Laravel database notifications (`data` JSON with kind, title, body, link) with read state |
| `push_subscriptions` | Browsers and installed apps that receive push notifications: `user_id` (cascade on delete), push-service `endpoint`, its SHA-256 `endpoint_hash` (**unique**), encryption `public_key` and `auth_token`, `content_encoding`, `user_agent`, `last_sent_at`. Rows the push service reports gone (404/410) are deleted |
| `activity_logs` | Append-only audit trail: actor, municipality, action, subject (polymorphic, because audit entries describe many entity types), safe metadata, IP address. Settings changes are logged as `settings.updated`, `settings.reset`, `settings.asset_uploaded`, and `settings.asset_removed` with old and new values (long text summarized) |
| `system_settings` | Platform settings that differ from their defaults: unique `key` (for example `branding.name`, `theme.primary`), JSON `value`, `updated_by_id`, timestamps. Keys, defaults, and rules are defined in code (`App\Support\SettingsRegistry`); a stored value that no longer passes its rule falls back to the default. Uploaded images are referenced by private-disk path |

### Gamification

| Table | Purpose | Key constraints |
|---|---|---|
| `point_rules` | Points per event; `municipality_id` NULL means the platform default | unique `(municipality_scope, event)` via a generated column |
| `eco_point_transactions` | Immutable ledger: signed points, type, source report, challenge, eco event, gallery post, or reward redemption, reason, creator for adjustments | **`idempotency_key` unique**; indexes on `(user_id, created_at)` and `(municipality_id, created_at)` |
| `badges` | Badge catalog with criteria type and threshold | `name`, `slug` unique |
| `user_badges` | Earned badges, optionally linked to a challenge | unique `(user_id, badge_id)` |
| `pets` | A user's eco pet: name, species, coat, `stage`, `growth`, `fullness` and `happiness` as of `stats_at`, equipped `hat` and `neck`, `owned_outfits` (JSON, paid outfits bought), today's plays, `show_companion` | **`user_id` unique** (one pet per account), cascade on user delete |

### Challenges

| Table | Purpose | Key constraints |
|---|---|---|
| `challenges` | Configuration: type, scope, municipality, schedule, enrollment, metric, target, scoring, rewards, limits. Also lifecycle status and timestamps, `rules_version`, creator and last editor, `is_demo` | indexes on `(status, starts_at)`, `(status, ends_at)`, `(municipality_id, status)` |
| `challenge_barangays`, `challenge_categories` | Optional filters (pivot tables) | composite primary keys |
| `challenge_participations` | A participant's enrollment, progress, completion, reward time, and final rank | unique `(challenge_id, user_id)` |
| `challenge_progress_events` | The report behind each unit of progress | **unique `(challenge_id, environmental_concern_id)`**: a report counts once per challenge |
| `challenge_revisions` | Immutable history: created, updated, status changed, and the completion snapshot (diff plus full rule snapshot as JSON) | append-only |

### Eco events

| Table | Purpose | Key constraints |
|---|---|---|
| `eco_events` | Clean-ups, tree planting, and other activities: municipality, optional barangay, type, place name and optional pin, schedule, capacity, points per attendee, what to bring. Also status (`draft`, `published`, `cancelled`), cancellation reason, `reminded_at`, creator and last editor, `is_demo` | composite FK `(barangay_id, municipality_id)` → `barangays(id, municipality_id)`; indexes on `(municipality_id, status, starts_at)` and `(status, starts_at)` |
| `eco_event_registrations` | A resident's place: ticket code, barangay at registration, check-in time, who checked them in, and how (`ticket` or `roster`) | **unique `(eco_event_id, user_id)`**; **`ticket_code` unique**; indexes on `(eco_event_id, checked_in_at)` and `(user_id, checked_in_at)` |

### Rewards

| Table | Purpose | Key constraints |
|---|---|---|
| `rewards` | Non-monetary rewards a MENRO office offers: kind, cost in EcoPoints, minimum eco level, optional total stock and per-resident limit, claim instructions, active flag, optional end date, creator and last editor | index on `(municipality_id, is_active, cost)` |
| `reward_redemptions` | A resident's redemption: cost at the time, claim code, status (`pending`, `claimed`, `cancelled`), who handed it over or cancelled it and when, cancellation reason | **`claim_code` unique**; indexes on `(reward_id, status)`, `(user_id, status)`, and `(municipality_id, status, created_at)` |

Redeeming writes a `reward_redeemed` ledger entry of minus the cost (key `redemption:{id}:spend`); cancelling writes a `reward_refunded` entry of plus the cost (`redemption:{id}:refund`). Both carry `reward_redemption_id`. Pending and claimed redemptions hold a unit of stock.

## Migrations added for maps, settings, and appearance

| Migration | Change | Existing data |
|---|---|---|
| `2026_10_25_150518_create_system_settings_table` | New `system_settings` table | None needed; every setting has a default |
| `2026_10_25_151213_add_location_details_to_environmental_concerns_table` | `location_address`, `location_accuracy_m`, and the location index | Existing reports keep their coordinates (always required); the new columns stay null rather than receiving invented values |
| `2026_10_25_152428_add_color_to_concern_categories_table` | Nullable `color` | Sets display colours for the six seeded category slugs only where none is set |
| `2026_10_25_171123_add_appearance_to_users_table` | Nullable `appearance` | Null: everyone follows the platform default until they choose |

All four are reversible (`php artisan migrate:rollback`).

## Migrations added for follow-ups

| Migration | Change | Existing data |
|---|---|---|
| `2026_11_06_100000_create_concern_follow_ups_table` | New `concern_follow_ups` table | None needed; reports resolved before it simply have no follow-ups |

## Migrations added for account security

| Migration | Change | Existing data |
|---|---|---|
| `2026_11_14_100000_add_pending_email_to_users_table` | Nullable `users.pending_email` | None needed |
| `2026_11_14_110000_add_two_factor_columns_to_users_table` | Nullable two-factor columns on `users` | None needed; two-factor starts off. With `ECOMAP_STAFF_TWO_FACTOR=true`, staff set it up at their next sign-in |

Reversible (`php artisan migrate:rollback`).

## Migrations added for eco events

| Migration | Change | Existing data |
|---|---|---|
| `2026_11_07_100000_create_eco_events_tables` | New `eco_events` and `eco_event_registrations` tables; nullable `eco_point_transactions.eco_event_id` | None needed; existing ledger entries keep a null event. The two event badges are added by `BadgeSeeder` (`php artisan db:seed --class=BadgeSeeder`), which leaves existing badges untouched |

Reversible (`php artisan migrate:rollback`).

## Migrations added for walkthroughs

| Migration | Change | Existing data |
|---|---|---|
| `2026_11_18_110000_add_completed_tours_to_users_table` | Nullable `users.completed_tours` | None needed; existing accounts see each area's walkthrough once at their next visit |

Reversible (`php artisan migrate:rollback`).

## Migrations added for the gallery, barangay accounts, and photo contests

| Migration | Change | Existing data |
|---|---|---|
| `2026_11_21_100000_add_barangay_to_role_assignments_table` | Nullable `role_assignments.barangay_id`, virtual `barangay_scope`, and a unique key over user, role, and all three scopes (replacing `role_assignments_unique_scope`) | None needed |
| `2026_11_21_110000_create_gallery_tables` | New `gallery_posts`, `gallery_media`, `gallery_post_cheers`; nullable `eco_point_transactions.gallery_post_id` | None needed. The clean-up badges are added by `BadgeSeeder` |
| `2026_11_21_120000_add_contests_to_challenges_tables` | `challenges.entrant_type` (default `individual`) and `entry_limit`; new `challenge_winners`; `challenge_progress_events.environmental_concern_id` becomes nullable, with nullable `gallery_post_id` and `eco_event_id` and their unique keys | None needed; existing challenges keep individual entrants and existing progress keeps its report |

Reversible (`php artisan migrate:rollback`). `barangay_scope` is virtual rather than stored because SQLite cannot add a stored generated column.

- **gallery_posts:** `kind` (clean_up, contest_entry), `author_type` (resident, barangay, menro), `status` (pending, approved, rejected, removed), review fields, `featured_at`, `contest_rank`; composite foreign key `(barangay_id, municipality_id)` like reports.
- **gallery_media:** one photo or video per row, `role` before, after, or photo; private disk paths are never exposed.
- **challenge_winners:** podium places: a winning entry (with its author, and its barangay in barangay contests) or a leading barangay of a barangay challenge. Unique per challenge and post, and per challenge and barangay.

## Migrations added for rewards

| Migration | Change | Existing data |
|---|---|---|
| `2026_11_21_130000_create_rewards_tables` | New `rewards` and `reward_redemptions`; nullable `eco_point_transactions.reward_redemption_id` | None needed; existing ledger entries keep a null redemption |

## Migrations added for eco pets

| Migration | Change | Existing data |
|---|---|---|
| `2026_11_24_100000_create_pets_table` | New `pets` table. Spending is recorded in `eco_point_transactions` with the new types `pet_food` and `pet_outfit` (no schema change) | None needed |

## Delete behaviour

- **Restrict:**
  - Municipalities, offices, and barangays are deactivated, never deleted (`restrictOnDelete`), so historical reports keep their references.
  - Reporters, ledger users, responders, and resolvers use `restrictOnDelete` as well; accounts are suspended rather than deleted.
- **Cascade:** child records of a report (history, assignments, responses, resolutions, evidence, follow-ups), of a challenge (filters, participations, events, revisions, winners), of an eco event (registrations), and of a gallery post (media, cheers) cascade, because they have no meaning without their parent.
- **Set null:** optional actor references (`changed_by_id`, `assigned_by_id`, `created_by_id`) use `nullOnDelete`, as do the ledger's and progress events' references to a deleted gallery post, so credited points and counted progress stay.

## Normalization and justified denormalization

The schema targets third normal form:
- Municipality, barangay, and user details are referenced by key and never copied into reports.
- Lists such as challenge barangays and categories live in pivot tables, not delimited strings.
- Roles live in a lookup table with an assignment table.

The deliberate exceptions:

| Exception | Why | How consistency is protected |
|---|---|---|
| `environmental_concerns.status`, `assigned_to_id`, `verified_at`, `resolved_at` | Fast filtering, dashboards, and analytics without reading history | Written only by `ConcernWorkflowService`, in the same transaction as the history and assignment rows |
| `challenge_participations.progress` | Leaderboards and goal checks without counting events | Incremented only when a unique progress event is inserted, under a row lock |
| GeoJSON stored as text | Keeps tests portable to SQLite and avoids spatial-extension differences | Normalized and validated by `GeoLocator` before saving |
| `challenge_revisions.changes` and `snapshot` (JSON) | Historical records must not change when current settings change | Append-only model |
| `activity_logs.properties` (JSON) | Audit metadata varies by action | Contains safe metadata only, never secrets |

EcoPoints balances are **not** stored; they are always `SUM(points)` over the ledger.

## Demonstration data

`DemoSeeder` flags every record it creates with `is_demo`: users (including three barangay accounts), reports, challenges (including clean-up and attendance missions, an open photo contest, and a finished barangay contest with its winners), gallery posts with generated placeholder photos labelled as samples, eco events (a finished mangrove planting with attendance, two upcoming events with registrations, and a draft), and the fictional *Demo Town* municipality. It also adds a four-item rewards catalog for Gloria (rewards have no `is_demo` flag); Ana redeems what her balance and level allow, and Joel hands the first one over. Reference data carries no flag:
- Oriental Mindoro, its 2nd District, and Gloria's barangays (PSGC names).
- The other district municipalities, marked as not onboarded.
- Categories, badges, and point rules.

No official boundaries or real municipal statistics are seeded.
