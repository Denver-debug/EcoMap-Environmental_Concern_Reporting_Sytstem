# EcoMap REST API

All endpoints live under `/api` and exchange JSON. Run `php artisan route:list --path=api` in `backend/` for the authoritative list.

## Conventions

- **Authentication.** Laravel Sanctum stateful (cookie) sessions.
  1. Call `GET /sanctum/csrf-cookie` once.
  2. Send the `XSRF-TOKEN` cookie value back as the `X-XSRF-TOKEN` header on every write.
  3. Send credentials (cookies) with every request.
  4. Requests must come from an origin listed in `SANCTUM_STATEFUL_DOMAINS` (the `Referer` or `Origin` header).
- **Status codes:**

  | Code | Meaning |
  |---|---|
  | `200` / `201` / `204` | Success |
  | `401` | Not signed in (always JSON) |
  | `403` | Signed in but not permitted |
  | `404` | Missing, *or outside the user's jurisdiction*. Existence is never revealed, and the body is always `{"message": "Not found."}` |
  | `419` | CSRF token expired |
  | `422` | Validation failed: `{ "message": "…", "errors": { "field": ["…"] } }` |
  | `429` | Rate limited |

- **Pagination.** Lists use Laravel's paginator (`data`, `links`, `meta.current_page`, `meta.last_page`, `meta.total`) with `page` and `per_page` parameters.
- **Time.** Timestamps are ISO 8601 in UTC. Each municipality has a `timezone` for display.
- **Status values:** `{ value, label, group }`. Report statuses are `submitted`, `under_verification`, `verified`, `assigned`, `in_progress`, `resolved`, `rejected`, `duplicate`.
- **Server-calculated fields.** The client never supplies status, roles, points, or challenge progress; such fields are ignored.
- **Security headers.** Every API response carries `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, and `Referrer-Policy: strict-origin-when-cross-origin`, plus `Strict-Transport-Security` over HTTPS. Evidence and branding files keep their own stricter headers.

### Rate limits

| Limiter | Limit |
|---|---|
| Login | 5 per minute per email and IP, and 20 per minute per IP. Failures per email from any IP: Turnstile required after 5 (when configured), locked for 15 minutes after 20 |
| Two-factor code | 5 per minute per waiting sign-in; 5 wrong codes end it |
| Confirm it is you | 5 per minute per user |
| Registration | 5 per minute per IP |
| Forgot password | 5 per minute per IP, 5 per hour per email |
| Reset password | 10 per minute per IP (each code also allows 5 guesses) |
| Email change request | 3 per minute and 10 per hour per user |
| Invitation and reset emails sent by administrators | 10 per minute per administrator, 5 per hour per recipient |
| Report submission | 10 per hour per user |
| Workflow actions | 60 per minute per user |
| Road routes | 20 per minute per user |
| Address lookups | 30 per minute per user (and one Nominatim call per second for the whole server; cached answers are free) |
| Other API calls | 240 per minute per user |

## Public directory

| Method | Path | Description |
|---|---|---|
| GET | `/health` | Liveness check |
| GET | `/municipalities` | Active municipalities with province, district, office, and map center (no boundary payloads) |
| GET | `/municipalities/{id}/barangays` | Active barangays of an active municipality (404 if it is not onboarded) |
| GET | `/categories` | Active concern categories in display order, with display `color` |
| GET | `/settings` | Public platform settings: `branding` (name, tagline, contact, asset URLs), `theme` colours, `appearance.default_mode`, `map` (default view, available `layers`, `three_d`, `geocoding_available`), `navigation` (`routing_available`, `live_enabled`, `default_profile`), `reports` rules, `features`, `announcement`, `pagination`, and `auth` (`google`, `password.min_length` and `max_length`, `captcha`: the Turnstile site key or null). Contains no private settings, credentials, or audit data. Sent with an ETag |
| GET | `/branding/{slot}` | An uploaded logo or favicon (`primary_logo`, `secondary_logo`, `login_logo`, `sidebar_logo`, `favicon`). URLs from `/settings` carry `?v=<content hash>` and are cached for a year; served with `nosniff` and `Content-Security-Policy: default-src 'none'` |

## Authentication and profile

| Method | Path | Description |
|---|---|---|
| POST | `/auth/register` | Create a community account and sign in. Body: `name`, `email`, `password`, `password_confirmation`, `municipality_id`, optional `barangay_id` (must belong to that municipality) and `phone`, and `captcha_token` when Turnstile is configured |
| POST | `/auth/login` | Body: `email`, `password`, `remember`, and `captcha_token` after repeated failures. Suspended accounts are refused. Accounts with two-factor answer `{"data": {"two_factor": true}}` without signing in |
| POST | `/auth/google` | "Continue with Google". Body: `id_token` (Firebase ID token from Google sign-in in the browser), `remember`, `redirect` (a local path), and for signed-in users `intent` (`confirm` or `link`). Answers `{"redirect": "/path"}` for the browser to open: the next step, the return path with `?confirmed=1` or `?linked=google`, or `?error=code` |
| POST | `/auth/two-factor-challenge` | Finish a two-factor sign-in. Body: `code` (authenticator app) or `recovery_code` (each works once). The code step lasts 5 minutes and allows 5 tries |
| POST | `/auth/logout` | End the session |
| GET | `/auth/me` | Current user, roles with office and district scope, `abilities` (interface hints), `home` area, `staff_municipalities`, `analytics_municipalities`, `default_municipality_id`, and sign-in state: `email_verified`, `pending_email`, `has_password`, `google_linked`, `two_factor_enabled`, `two_factor_required` |
| POST | `/auth/forgot-password` | Email a 6-digit reset code. Body: `email`, and `captcha_token` when Turnstile is configured. Same answer whether or not an account uses the address |
| POST | `/auth/reset-password` | Body: `email`, `code`, `password`, `password_confirmation`. Signs out every device and emails the owner |
| POST | `/auth/email/verify/{id}/{hash}` | Signed link from the verification email |
| POST | `/auth/email/verification-notification` | Send a new verification link |
| GET / POST | `/auth/confirmation` | GET: 200 if the session may do sensitive actions now, 423 if not. POST: confirm with `password` (or `code` from the authenticator app). Confirmation lasts `AUTH_PASSWORD_TIMEOUT` seconds (15 minutes); signing in counts too |
| GET / POST | `/auth/invitation/{id}/{hash}` | Signed invitation link for an account an administrator created. GET: name, email, and whether it was already accepted. POST: `password`, `password_confirmation`; confirms the address and signs in. Works once |
| POST | `/auth/email/change/{id}/{hash}` | Signed link sent to a new address. Switches the account to it, signs out other devices, and tells the old address |
| PATCH | `/profile` | Update name, phone, and residence. `email` may only repeat the current address; use `/profile/email` to change it |
| POST / DELETE | `/profile/email` | POST `email`: send a confirmation link to the new address; the account keeps its address until the link is opened. DELETE: cancel. Needs a recent confirmation (423 otherwise) |
| PUT | `/profile/password` | Body: `current_password`, `password`, `password_confirmation`. Accounts without a password (Google only) set a first one without `current_password` but need a recent confirmation. Other devices are signed out, and the owner is emailed |
| GET | `/profile/two-factor` | `enabled`, `required`, `recovery_codes_remaining` |
| POST | `/profile/two-factor` | Start setup: `secret`, `otpauth_url`, `qr_svg`. Needs a recent confirmation |
| POST | `/profile/two-factor/confirm` | Body: `code` from the app. Turns two-factor on and returns `recovery_codes` (shown once) |
| DELETE | `/profile/two-factor` | Turn it off. Refused for staff while the `security.staff_two_factor` setting is on (default `ECOMAP_STAFF_TWO_FACTOR`). Needs a recent confirmation |
| POST | `/profile/two-factor/recovery-codes` | New recovery codes; the old ones stop working. Needs a recent confirmation |
| DELETE | `/profile/google` | Remove Google sign-in (only when the account has a password). Needs a recent confirmation. Linking signs in with Google in the browser (Firebase popup), then posts the ID token to `POST /auth/google` with `intent=link` |
| GET | `/profile/sessions` | Signed-in devices: opaque `id`, `ip_address`, `user_agent`, `last_active_at`, `current`. `meta.manageable` is false unless sessions use the database driver |
| DELETE | `/profile/sessions[/{id}]` | Sign out one other device, or every other device. Needs a recent confirmation |
| PATCH | `/profile/appearance` | Body: `appearance` (`light`, `dark`, `system`, or `null` to follow the platform default). Returns the current user; `appearance` is also in `/auth/me` |
| POST | `/profile/tours` | Body: `tour` (`community`, `menro`, `admin`, or `district`). Records that the first-visit walkthrough of that area was finished or skipped, so it does not open by itself again on any device. Repeats are harmless. Returns the current user; `completed_tours` is also in `/auth/me` |

## Community reporting

| Method | Path | Description |
|---|---|---|
| GET | `/reports` | The user's own reports. Filters: `status` (comma list), `category_id`, `barangay_id`, `from`, `to`, `search`, `sort` (`newest`, `oldest`, `reference`, `updated`) |
| GET | `/reports/summary` | Counts: `total`, `in_review`, `in_response`, `resolved`, `not_accepted` (each report counted once) |
| POST | `/reports` | Multipart. See the table below |
| GET | `/reports/{id}` | Report detail for its reporter (internal fields omitted). The same resource is used for MENRO detail |
| POST | `/reports/{id}/follow-up` | "Still a problem?": the reporter says a resolved concern persists. Body: `note` (10–1000 characters). Verified email required. Allowed once per resolution, within `ecomap.follow_up_days` (14) of it; 404 for anyone but the reporter, 422 when the report is not resolved, the period has ended, or a follow-up was already sent. The office's administrators and the assigned staff member are notified, and the report needs attention until MENRO answers |
| GET | `/evidence/{id}` | Streams an evidence photo after a policy check (404 when not permitted). `?size=thumb` returns a JPEG preview of at most 480 px under the same check, or the original if no preview can be made |

`POST /reports` fields:

| Field | Rules |
|---|---|
| `municipality_id` | Required; an active municipality |
| `barangay_id` | Optional; must belong to the municipality |
| `concern_category_id` | Required |
| `description` | Required, 15–2000 characters (the minimum is a system setting) |
| `location_description` | Optional |
| `location_address` | Optional readable address (usually from `/geocode/reverse`), up to 255 characters |
| `latitude`, `longitude` | Required together, within ±90 / ±180. Checked against the municipal boundary if one is configured, otherwise against a radius around the map center. Stored as decimal(10,7) and never changed afterwards |
| `location_source` | `gps` (unmoved device fix), `adjusted` (device fix, then moved), or `manual` |
| `location_accuracy_m` | Optional GPS accuracy radius in metres; kept only when `location_source` is `gps` |
| `accuracy_confirmed` | Must be accepted |
| `photos[]` | Up to 5 JPG, PNG, or WebP files, 5 MB each and at most 24 megapixels (`ecomap.evidence.max_megapixels`, checked before the image is decoded), re-encoded on the server. Count, size, and whether a photo is required are system settings within these limits |

Submitting earns no points.

### Report detail fields

- `timeline`: the status history. `actor` and `internal_note` are included for personnel only.
- `responses`: public responses only, unless the viewer is personnel.
- `resolution` and `previous_resolutions`.
- `evidence`: filtered per viewer. Each item has `url` (full photo) and `thumbnail_url` (preview). Report list rows have `cover_photo_url` and `cover_thumbnail_url`.
- `reporter`: personnel only; contact details for administrators only. Administrators also get `history`: the reporter's other reports in the same municipality as `total`, `verified` (verified or later), `rejected`, `duplicate`, and `pending`.
- `follow_up`: the latest "still a problem" note (`note`, `created_at`, `closed_at`, `outcome` of `reopened` or `kept_resolved`, `reply`), for the reporter and personnel. `follow_up_until` is the deadline while the reporter may still send one.
- `current_assignment` and `assignments`: personnel only.
- `points_awarded`.
- `location_address`, `location_accuracy_m`, `location_source`, and `location_source_label`.
- `permissions.actions`: interface hints such as `verify`, `assign`, `record_response`, `resolve`, `reopen`, `answer_follow_up`. Verification decisions, resolution, and reopening are never offered on a report the viewer submitted (see Independent review below).
- `permissions.own_report`: whether the viewer submitted the report. `permissions.can_follow_up`: whether the reporter may send a follow-up now.
- `permissions.can_navigate`: whether the viewer may request road directions (municipality administrators, system administrators, and the currently assigned staff member).

## GIS

| Method | Path | Description |
|---|---|---|
| GET | `/map/municipalities/{id}` | Center, zoom, boundary (GeoJSON), `boundary_verified`, barangays with centroids and boundaries, and `verification_points`. Sent with an ETag; an unchanged configuration returns `304 Not Modified` |
| GET | `/map/concerns` | Community markers: verified-or-later reports with coordinates rounded to 3 decimals and no reporter, description, or photos, plus the viewer's own reports (exact, with `id`). Filters: `municipality_id`, `category_id`, `status`, `barangay_id`, `from`, `to`, `mine`, `bbox` |
| GET | `/menro/map` | MENRO markers: every report the user may open in a municipality, with exact coordinates. Same filters |
| GET | `/geocode/reverse?lat=&lng=` | Signed-in users. A short readable place name for a pin (`label`, `display_name`, `attribution`), from Nominatim, cached by coordinates. `label` is null for places without an address. 503 with a reason when the service is off, failing, or busy |

`bbox` is `south,west,north,east` in degrees and limits markers to a map area. On the public map the box first grows to whole rounding cells, so a narrower box can never reveal a more exact location than the rounded one. Map responses include `meta.count`, `meta.limit` (1000), and `meta.truncated` (more reports matched than one response carries). Each marker's `category` includes its display `color`. Report lists and exports ignore `bbox`.

## MENRO operations

Reads are scoped by the `Jurisdiction` service. Administrators see their municipality; staff see the reports assigned to them.

**Independent review.** Verifying, rejecting, marking duplicate (including starting verification), resolving, and reopening decide EcoPoints and challenge progress, so they are refused with 422 (`status`: "Another MENRO administrator must review a report you submitted.") when the actor submitted the report, whatever their role. Assigning, setting priority, recording responses, and starting work remain allowed.

| Method | Path | Who | Description |
|---|---|---|---|
| GET | `/menro/dashboard?municipality_id=` | MENRO personnel | Six non-overlapping counts, `needs_attention` with reasons, distributions by category and status, recent reports, and `contains_demo_data` |
| GET | `/menro/concerns` | MENRO personnel | Filters: `municipality_id`, `status`, `category_id`, `barangay_id`, `assigned_to` (`unassigned` or a user ID), `priority`, `from`, `to`, `attention`, `search`, `sort` |
| GET | `/menro/concerns/{id}` | Personnel for the report | Full report detail |
| GET | `/menro/concerns/{id}/nearby` | The municipality's administrators | Possible duplicates: other reports from the same municipality within `ecomap.duplicates.radius_m` (250 m) of this one and submitted within `window_days` (90) of it, excluding rejected and duplicate reports. Same-category reports first, then by distance; at most `limit` (8). Rows are report list rows plus `distance_m` and `same_category`; `meta` has `radius_m` and `window_days`. 404 outside the user's jurisdiction, 403 for staff |
| GET | `/menro/concerns/{id}/route` | The municipality's administrators, system administrators, or the currently assigned staff member | Road routes from the officer's position to the report. Query: `from_lat`, `from_lng`, optional `profile` (`driving` or `walking`). The destination is always the report's stored location. Returns `provider`, `profile`, `traffic_aware` (always false), `attribution`, `destination`, and up to three `routes` with `distance_m`, `duration_s`, GeoJSON `geometry`, and `steps` (instruction text built only from the provider's maneuver data). 404 outside the user's jurisdiction, 403 for personnel who may only read the report, 422 for an invalid start or no route, 503 when routing is off or the provider fails. Origins are not logged or stored |
| PATCH | `/menro/concerns/{id}` | Administrator | Body: `priority` (`normal` or `high`) |
| POST | `/menro/concerns/{id}/transitions` | Administrator (`in_progress`: the assigned staff member) | Body: `status` (`under_verification`, `verified`, `rejected`, `duplicate`, `in_progress`), `note` (required for rejection; shown to the reporter), `internal_note`, `duplicate_of_id` |
| POST | `/menro/concerns/{id}/assignments` | Administrator | Body: `assigned_to_id` (active personnel of the same office), `target_date`, `note`. The first assignment moves the report to Assigned |
| POST | `/menro/concerns/{id}/responses` | Administrator or the assigned staff member | Multipart: `notes`, `visibility` (`public` or `internal`), `start_work`, `photos[]` |
| POST | `/menro/concerns/{id}/resolution` | Administrator or the assigned staff member | Multipart: `description`, `photos[]` (required by default), `evidence_confirmed`, `location_confirmed`. Marks the report Resolved |
| POST | `/menro/concerns/{id}/reopen` | Administrator | Body: `reason`. History and earlier resolutions are kept. Closes an open follow-up with outcome `reopened`; the reason is its reply |
| POST | `/menro/concerns/{id}/follow-up/close` | Administrator | Keep a report resolved after reviewing the reporter's follow-up. Body: `reply` (5–1000 characters, shown to the reporter, who is notified). 422 when no follow-up is open |
| GET | `/menro/staff?municipality_id=` | Administrator | Assignable personnel and their open workload |
| GET | `/menro/residents?search=` | Administrator | Residents with EcoPoints balances (for adjustments) |
| GET / PUT | `/menro/office` | Administrator | Office name and contact details |
| GET | `/menro/analytics` | Personnel and district administrators | Filters: `municipality_id`, `from`, `to`, `category_id`, `barangay_id`. See the list below |
| GET | `/menro/analytics/export` | Administrator | CSV of report rows for a period (no reporter identity; formula-safe) |

`GET /menro/analytics` returns:
- totals, plus breakdowns by status, category, and barangay;
- monthly trend;
- median and average verification and resolution hours;
- `previous`: totals and response times for the same length of time just before the period (same filters), for comparison;
- hotspots (recurring locations): verified-or-later reports grouped on a ~500 m grid, so rejected, duplicate, and unverified reports never make a location recurring;
- challenge participation;
- `can_export`.

## District

| Method | Path | Who | Description |
|---|---|---|---|
| GET | `/district/overview` | District and system administrators | Aggregate comparison of the user's municipalities over the last 12 months: reports, pending, ongoing, resolved, resolution rate, median resolution time, participants, active challenges |

## Gamification

| Method | Path | Description |
|---|---|---|
| GET | `/gamification/summary` | Balance, eco `level` (name, progress to the next), verified, resolved, challenge, event-attendance, approved clean-up, and contest-win counts, badges with progress and `earned_at`, and the five latest ledger entries |
| GET | `/gamification/transactions` | Paginated ledger history |
| GET | `/badges` | Active badges |
| GET | `/leaderboard` | Query: `type` (`individual` or `barangay`), `period` (`week`, `month`, `year`, `all`), `municipality_id`, `page`, `per_page` (default 10, max 50). Ranks cover the whole period; `meta` pages them. `data.me` is the viewer's own rank on every page. Individual entries use public display names only. Barangay entries carry the eco `score` and its parts: `verified_reports`, `clean_ups`, `event_check_ins`, `contributors` |
| GET | `/barangays` | Every active barangay of a municipality ranked by eco score. Query: `municipality_id` (default the user's), `period` (`week`, `month` (default), `year`, `all`). Rows add `trophies`, `wins`, `is_mine`, and `represented` |
| GET | `/rewards` | The resident's municipality's available rewards (active, not past `available_until`), by `min_level` then `cost`. Each adds `remaining` (null when unlimited), `my_redemptions_count`, `locked` (below `min_level`), `can_redeem`, and `refusal` (why not, e.g. "You need 40 more EcoPoints."). `meta` carries `balance` and `level` |
| POST | `/rewards/{id}/redemptions` | Verified email required. Spends the cost at once and returns the redemption (201) with its `claim_code`. 422 (`errors.reward`) when unavailable, out of stock, over the per-person limit, below the level, or short of points. 404 for another municipality's reward |
| GET | `/reward-redemptions` | The resident's redemptions, waiting ones first, with `claim_code`, the reward's `claim_instructions`, and `permissions.can_cancel`. Query: `status` (`pending`, `claimed`, `cancelled`), `per_page` |
| POST | `/reward-redemptions/{id}/cancellation` | Cancel your own redemption before collecting it; the points are refunded. 422 once claimed or cancelled; 404 for someone else's |
| GET | `/barangays/{id}` | A barangay's page: `standing` (`month`, `all`), `trophies`, `officials` (public names), `residents` count, six `recent_posts`, open `challenges` it can take part in. 404 for inactive barangays |

## Eco pet

A pet each user can adopt (one per account): a dog or cat at first, with five more species (`leafbun`, `sparkit`, `emberfox`, `tidalot`, `drakelet`) unlocking at eco levels 2–6. Every endpoint returns the same body: `data.pet` (null before adopting), `data.owner` (`balance`, eco `level`), and `data.catalog` (species, coats, stages, foods, outfits, rules). The pet carries `stage` and `next_stage` (with `min_level` and `min_growth`), `can_evolve`, `growth`, `fullness` and `happiness` as of now (0–100; they fall 4 and 3 per hour), `mood` (`hungry`, `sad`, `happy`, `okay`), `hat`, `neck`, `owned_outfits`, `plays_left` (resets at midnight in the owner's municipality), and `show_companion`. Refusals are 422 with the reason under `pet`, `species`, `food`, `outfit`, `hat`, or `neck`; actions before adopting are 404. Writes use the `workflow` rate limit.

| Method | Path | Description |
|---|---|---|
| GET | `/pet` | The pet, owner, and catalog |
| POST | `/pet` | Adopt: `name` (1–24 letters, numbers, spaces, `'`, `.`, `-`), `species` (any key in the catalog the owner's eco level has unlocked), `coat`. 201; 422 when the account already has a pet or the species is locked |
| PATCH | `/pet` | Any of `name`, `species` (free; an unlocked species, keeping stage, growth, and outfits), `coat`, `hat` / `neck` (an owned outfit for that slot, or null), `show_companion` |
| POST | `/pet/feed` | `food`: spends its cost from the balance (`pet_food` ledger entry). Refused below the food's eco level, when the balance is short, or when the pet is full (fullness 95+). Growth is 125% while happiness is 70+ |
| POST | `/pet/play` | Free: +12 happiness, five times a day |
| POST | `/pet/evolve` | Next life stage once the owner's eco level and the pet's growth reach it; fills happiness |
| POST | `/pet/outfits` | `outfit`: unlocks it (paid outfits cost EcoPoints once, keyed `pet:{id}:outfit:{key}`; free ones need only the level) and puts it on |

## Gallery

Photos and videos of cleaned places, and photo contest entries. Resident and barangay posts are `pending` until a MENRO administrator approves them; MENRO posts are published directly. Turned off for residents by `features.gallery` (404).

| Method | Path | Description |
|---|---|---|
| GET | `/gallery` | Published posts of a municipality (default the user's). Query: `view` (`all`, `featured`, `winners`, `mine`: the user's own posts in every state), `kind` (`clean_up`, `contest_entry`), `barangay_id`, `challenge_id` (a contest's entries, wherever their entrants live), `sort` (`latest`, `popular`), `per_page` (max 48) |
| POST | `/gallery` | Multipart, verified email required, 12 per hour. `kind`; `author_type` (`resident` (default), `barangay` with a represented `barangay_id`, `menro` with a `municipality_id` the person works in); `barangay_id`; `challenge_id` (contest entries); `title`; `caption`; `location_name`; `media[]` (1 to 4 files: JPG, PNG, WebP up to 5 MB, and at most one MP4 or MOV video up to `ecomap.gallery.max_video_kilobytes`; contests take photos only); `before_photo` (clean-ups); `video_poster` (a still for the video) |
| GET | `/gallery/{id}` | One post: author (public name, level, recent badges), media URLs, `cheers_count`, `cheered`, contest place, and `permissions`. 404 unless published, the viewer's own, or the viewer works in its municipality |
| DELETE | `/gallery/{id}` | The author deletes their post and its files. Winning contest entries cannot be deleted (403). Credited EcoPoints stay |
| POST | `/gallery/{id}/cheer` | Cheer a published post (not your own). Returns `cheers_count` and `cheered` |
| DELETE | `/gallery/{id}/cheer` | Take the cheer back |
| GET | `/gallery-media/{id}` | Stream a photo or video after the post's visibility check (404 otherwise). `?size=thumb` returns the preview or video still. Videos honour `Range` (206) |

## Challenges (community)

| Method | Path | Description |
|---|---|---|
| GET | `/challenges` | Published challenges open to the user's municipality (platform challenges plus local ones). Query: `filter` (`active`, `upcoming`, `completed`, `mine`, `all`), `type` |
| GET | `/challenges/{id}` | Detail with `my_participation`, `leaderboard`, `barangay_standings`, `winners`, and `my_contributions` (each with `kind`: `report`, `clean_up`, or `event`). Photo contests add `entries_count`, `my_entries`, and `entry` (`open`, `message`, `as`, `barangay`, `remaining`). 404 for drafts or other municipalities |
| POST | `/challenges/{id}/participation` | Enroll (scheduled or active challenges only) |
| DELETE | `/challenges/{id}/participation` | Leave, allowed only before any progress |

## Challenge management

System administrators manage all scopes. MENRO administrators manage municipality and barangay challenges for their own office, and can view platform challenges.

| Method | Path | Description |
|---|---|---|
| GET | `/manage/challenges` | Filters: `status`, `scope`, `type`, `municipality_id`, `search`. Includes participant, completed, and rewarded counts |
| POST | `/manage/challenges` | Create a draft. See the field list below |
| GET | `/manage/challenges/{id}` | Detail with `permissions.actions` |
| PUT | `/manage/challenges/{id}` | Edit. Rule and reward fields are refused once live (422); text and an end-date extension remain editable. Every change writes a revision |
| POST | `/manage/challenges/{id}/transitions` | Body: `action` (`publish`, `unpublish`, `start`, `pause`, `resume`, `complete`, `archive`) |
| POST | `/manage/challenges/{id}/duplicate` | Copy into a new draft |
| GET | `/manage/challenges/{id}/participants` | Paginated participants with progress, rank, and reward time |
| GET | `/manage/challenges/{id}/revisions` | Paginated revision history (newest first, `per_page` default 10), including the completion snapshot |
| GET | `/manage/challenges/{id}/entries` | A photo contest's approved entries for judging, most cheered first |
| POST | `/manage/challenges/{id}/winners` | Body: `winners[]`, approved entry ids in finishing order (1 to `max_rewarded_participants`, at most 10). Only after the contest ended, once, one place per person (per barangay in barangay contests), never by someone who entered. Rewards and notifies the winners and notifies the other entrants |
| GET | `/manage/challenges/{id}/rewards` | Points and badges issued, paged independently with `points_page` and `badges_page` (`per_page` default 10); `meta.points` and `meta.badges` carry each list's pagination, and `data.points_total` sums every reward |

`POST /manage/challenges` fields:
- **Text:** `title`, `description`, `instructions`.
- **Type and scope:** `type`; `scope` (`platform`, `municipality`, `barangay`); `municipality_id`; `barangay_ids[]` (must belong to the municipality); `category_ids[]`.
- **Schedule:** `starts_at`, `ends_at`.
- **Rules:** `requires_enrollment`, `metric`, `target_value`, `scoring_method`.
- **Rewards and limits:** `reward_points`, `reward_badge_id`, `max_rewarded_participants`, `per_user_daily_cap`.
- **Photo contests:** `type` `photo_contest` requires `metric` `contest_entries` and `scoring_method` `judged` (and only contests use them); `entrant_type` (`individual`, `barangay`); `entry_limit` (1 to 10); `max_rewarded_participants` is the number of winners (default 3, at most 10).
- **Metrics:** `verified_reports`, `verified_reports_with_evidence`, `resolved_reports`, `distinct_categories`, `approved_cleanups`, `events_attended`, `contest_entries`. `category_ids` apply to report metrics only.

## Gallery review

MENRO administrators and staff see their municipalities' posts; administrators decide (system administrators: every municipality).

| Method | Path | Description |
|---|---|---|
| GET | `/manage/gallery` | Query: `status` (`pending` (default, oldest first), `approved`, `rejected`, `removed`), `kind`, `municipality_id`, `challenge_id`, `search` |
| POST | `/manage/gallery/{id}/review` | Body: `action` (`approve`, `reject`, `remove`, `feature`, `unfeature`), `note` (required to reject or remove; the author reads it). Approving a clean-up pays the `cleanup_approved` rule (up to three a day per person) and counts toward clean-up missions; nobody reviews their own post. Returns `meta.points_awarded`. 404 for other municipalities, 403 for staff |

## Eco events (community)

Clean-ups, tree planting, and other activities in the resident's municipality. Registering gives a ticket; attendance (and the event's EcoPoints) is recorded only when MENRO staff check the ticket in at the event.

| Method | Path | Description |
|---|---|---|
| GET | `/events` | Query: `filter` (`upcoming` (default, soonest first), `mine`, `past`). Each event has `phase` (`upcoming`, `ongoing`, `ended`), `registration_open`, `check_in_open`, `registrations_count`, `spots_left`, and `my_registration` |
| GET | `/events/{id}` | Detail, plus `attended_count` and `neighbors_going` (registrants from the viewer's barangay). `my_registration.ticket_code` is sent only to its owner. 404 for drafts and other municipalities; a cancelled event shows `cancellation_reason` |
| POST | `/events/{id}/registration` | Register (verified email required). Returns the ticket; registering again returns the same one. Open until the event ends, so walk-ins can register on the spot; refused when full |
| DELETE | `/events/{id}/registration` | Cancel, allowed only before check-in and before the event ends |

## Eco event management

MENRO administrators plan their municipality's events; system administrators plan any. MENRO staff can list and open their municipality's events, see registrants, and check residents in.

| Method | Path | Description |
|---|---|---|
| GET | `/manage/events` | Filters: `status` (`draft`, `published`, `cancelled`), `type`, `when` (`upcoming`, `past`), `municipality_id`, `search` (title or place), `sort`. Includes `registrations_count` and `attended_count` |
| POST | `/manage/events` | Create a draft. Fields: `title`, `description`, `type`, `municipality_id`, `barangay_id` (optional, in that municipality), `location_name`, `latitude` and `longitude` (optional, together), `starts_at`, `ends_at`, `capacity` (optional), `points` (0 up to `ecomap.events.max_points`, which is 200), `what_to_bring` |
| GET | `/manage/events/{id}` | Detail with `permissions` (`can_manage`, `can_edit`, `can_check_in`, `actions`) |
| PUT | `/manage/events/{id}` | Edit. Once published, `points` and `municipality_id` are locked; changing the time or place notifies registrants and re-arms the reminder. Capacity cannot go below the number registered. Cancelled and finished events are read-only (422) |
| POST | `/manage/events/{id}/transitions` | Body: `action` (`publish`, `cancel`), `reason`. Publishing notifies every verified resident of the municipality. Cancelling a published event requires a `reason`, which registrants receive; it is refused once anyone has been checked in |
| GET | `/manage/events/{id}/registrations` | Registrants with full names (so staff can confirm who holds a ticket), checked-in residents first. Query: `search`, `attended` (`yes`, `no`), `per_page` |
| POST | `/manage/events/{id}/check-ins` | Body: `ticket` (scanned `ecomap:ticket:CODE` or the typed code; case, spaces, and dashes are ignored) or `registration_id` (picked from the list). Returns the registration, `already_checked_in`, and `points_awarded`. Open from an hour before the start to two hours after the end. Refused for another event's ticket, for the staff member's own ticket, and for suspended accounts |

## Reward management

MENRO administrators run their municipality's rewards catalog; system administrators run any. MENRO staff can list rewards and redemptions and hand rewards over. Rewards are non-monetary.

| Method | Path | Description |
|---|---|---|
| GET | `/manage/rewards` | Filters: `status` (`active`, `inactive`), `municipality_id`, `search`. Includes `remaining`, `pending_count`, and `claimed_count` |
| POST | `/manage/rewards` | Fields: `title`, `description`, `kind` (`eco_goods`, `plants`, `certificate`, `experience`, `other`), `municipality_id`, `cost` (1 up to `ecomap.rewards.max_cost`), `min_level` (1 to 6), `stock` (null for no limit), `per_user_limit` (null for no limit), `claim_instructions`, `is_active`, `available_until` (optional, in the future) |
| GET / PUT | `/manage/rewards/{id}` | Detail and edit. Cost and level changes apply to new redemptions only. Stock cannot go below the units already redeemed (422); the municipality cannot change |
| GET | `/manage/reward-redemptions` | Redemptions with full names, waiting ones first. Query: `status`, `reward_id`, `search` (resident name), `per_page`. Claim codes are never sent to staff |
| POST | `/manage/reward-redemptions/claims` | Hand a reward over. Body: `code` (scanned `ecomap:reward:CODE` or typed; case, spaces, and dashes are ignored) or `redemption_id`. Returns the redemption and `already_claimed`. Another municipality's code reads as unknown. Refused for cancelled redemptions and for the staff member's own |
| POST | `/manage/reward-redemptions/{id}/cancellation` | Administrators only. Body: `reason` (required, sent to the resident). Refunds the points |

## Notifications

| Method | Path | Description |
|---|---|---|
| GET | `/notifications` | Query: `unread`. Each item has `kind`, `title`, `body`, `link`, and `read_at`; `meta.unread` gives the unread count |
| GET | `/notifications/unread-count` | `{ data: { unread } }` |
| POST | `/notifications/{id}/read` | Mark one notification read (404 for another user's notification) |
| POST | `/notifications/read-all` | Mark all read |
| GET | `/push-subscriptions/key` | `{ data: { enabled, public_key } }`: whether Web Push is on and the VAPID public key to subscribe with |
| POST | `/push-subscriptions` | Register this browser for push. Body: `endpoint`, `keys.p256dh`, `keys.auth`, optional `content_encoding` (`aes128gcm` or `aesgcm`). The endpoint must be https on a known push service (Google, Mozilla, Apple, Microsoft). An endpoint already registered moves to the signed-in account. 404 while push is off |
| DELETE | `/push-subscriptions` | Body: `endpoint`. Unregister this browser (only the signed-in user's own) |

Every in-app notification is also pushed to the user's registered devices as `{ id, kind, title, body, link }`, after the response is sent.

## Administration

`manage-platform` endpoints are for system administrators only. Shared endpoints scope MENRO administrators to their own municipality. Creating and editing accounts, granting or revoking roles, the account actions below, and changing settings or branding need a recent sign-in or confirmation (423 otherwise; see `/auth/confirmation`). Staff routes (`/admin`, `/manage`, `/menro`, `/district`) answer 403 with `"code": "two_factor_required"` until a staff account sets up two-factor, while the `security.staff_two_factor` setting is on (system administrators switch it in settings; `ECOMAP_STAFF_TWO_FACTOR` is the default).

| Method | Path | Who | Description |
|---|---|---|---|
| GET | `/admin/overview` | System admin | Platform totals, accounts by role, municipality comparison, recent activity |
| GET | `/admin/geography` | Administrators | Provinces with districts, and offices |
| POST | `/admin/provinces`, `/admin/districts` | System admin | Add geography |
| GET / POST | `/admin/municipalities` | System admin | List all, or **onboard**: municipality, `office{}`, optional `barangays[]` in one transaction |
| GET / PUT | `/admin/municipalities/{id}` | System admin | Configure: center, zoom, timezone, activate or deactivate (history is kept), office |
| POST / DELETE | `/admin/municipalities/{id}/boundary` | System admin | Import (`geojson` text or `file`, `source`, `verified`) or remove a boundary |
| GET / POST | `/admin/municipalities/{id}/barangays` | System admin, or that municipality's MENRO admin | List, or bulk add (`names[]`; existing names are skipped) |
| PUT | `/admin/barangays/{id}` | Same | Edit name, PSGC code, centroid, active flag, boundary |
| GET / POST | `/admin/users` | System admin (all); MENRO admin (own office staff and own municipality's barangay officials) | List or create accounts with an initial role. MENRO administrators may only create MENRO Staff for their own office and Barangay Officials (`role` `barangay_official` with `municipality_id` and the represented `barangay_id`) for their municipality. New accounts have no password: the person gets an invitation email (`password` is refused) |
| GET / PUT | `/admin/users/{id}` | Same | Edit details and status. Self-suspension is refused. Suspending signs the account out everywhere. A new email address must confirm, and the old one is told. `password` is refused |
| POST | `/admin/users/{id}/invitation` | Same | Resend the invitation while it is pending |
| POST | `/admin/users/{id}/password-reset` | Same | Email the person a reset code |
| POST | `/admin/users/{id}/two-factor/reset` | Same | Turn off two-factor for someone who lost their phone; signs them out everywhere. Not for your own account |
| POST / DELETE | `/admin/users/{id}/roles[/{assignment}]` | Same | Grant or revoke roles under the escalation rules in [ARCHITECTURE.md](ARCHITECTURE.md). Granting `barangay_official` needs `barangay_id`, a barangay of the person's own municipality |
| GET / POST / PUT | `/admin/categories[/{id}]` | System admin | Concern categories |
| GET / POST / PUT | `/admin/badges[/{id}]` | System admin (MENRO admins can list) | Badges |
| GET / PUT | `/admin/point-rules` | System admin (platform); MENRO admin (own municipality) | Rules per event with effective values; upsert by `municipality_id` and `event` |
| GET / POST | `/admin/point-adjustments` | Administrators (own residents) | GET: paginated adjustments, newest first (`per_page` default 8). POST: signed adjustment with a mandatory `reason` |
| GET | `/admin/activity-logs` | System admin (all); MENRO admin (own municipality) | Filters: `action` prefix, `municipality_id`, `actor_id`, `from`, `to` |
| GET | `/admin/settings` | System admin | Every setting (`values`), `defaults`, `theme_defaults`, uploaded `assets`, per-key `changes` (who and when), and which `services` are configured |
| PUT | `/admin/settings` | System admin | Partial update, nested by group, e.g. `{"branding": {"name": "..."}, "theme": {"primary": "#0a7a55"}}`. Values are validated against the registry; colours must keep text, links, buttons, and navigation at WCAG AA contrast (4.5:1). Unknown or non-editable keys are ignored. Returns the new state and `meta.changed` |
| POST | `/admin/settings/reset` | System admin | Body: `group` (`branding`, `theme`, `appearance`, `map`, `navigation`, `reports`, `features`, `notifications`, `announcement`, `pagination`). Uploaded images are kept |
| POST / DELETE | `/admin/settings/assets/{slot}` | System admin | Upload (`file`: PNG, JPG, or WebP up to 2 MB, 32–4096 px; the favicon must be a square PNG or WebP) or remove a logo or the favicon. SVG is refused. Images are re-encoded and resized on the server |

When challenges, gamification, eco pets, or eco events are switched off in the settings, `/challenges*`, `/gamification/*`, `/badges`, `/leaderboard`, `/rewards`, `/reward-redemptions*`, `/pet*` (also off with gamification), and `/events*` answer 404 ("This feature is turned off.") to community members. Staff keep access, and points continue to accrue.
