<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Frontend
    |--------------------------------------------------------------------------
    |
    | The React single-page application that consumes this API. Used for
    | redirects from the API root and for links inside notifications.
    |
    */

    'frontend_url' => env('FRONTEND_URL', 'http://localhost:5173'),

    /*
    |--------------------------------------------------------------------------
    | Default municipality
    |--------------------------------------------------------------------------
    |
    | Slug of the municipality used as the initial demonstration office. It is
    | only a default for seeders and empty selections; every municipality is
    | configured through the database.
    |
    */

    'default_municipality_slug' => env('ECOMAP_DEFAULT_MUNICIPALITY', 'gloria'),

    /*
    |--------------------------------------------------------------------------
    | Demonstration data
    |--------------------------------------------------------------------------
    |
    | When true (and never in production), `php artisan db:seed` also loads
    | clearly labelled demonstration accounts, reports, and challenges.
    |
    */

    'seed_demo' => (bool) env('ECOMAP_SEED_DEMO', true),

    /*
    |--------------------------------------------------------------------------
    | Report evidence
    |--------------------------------------------------------------------------
    */

    'evidence' => [
        'disk' => env('ECOMAP_EVIDENCE_DISK', 'local'),
        'max_files' => 5,
        'max_kilobytes' => 5120,
        'mimes' => ['jpg', 'jpeg', 'png', 'webp'],
        // Longest edge, in pixels, applied while re-encoding to strip metadata.
        'max_dimension' => 2400,
        // Largest image accepted for decoding. A small, highly compressed
        // file can expand to gigabytes in memory, so pixel count is checked
        // before the image is opened. Browsers downscale photos first, so
        // real photos stay far below this.
        'max_megapixels' => 24,
    ],

    // Uploaded logos and the favicon (private disk, served through the API).
    'branding_disk' => env('ECOMAP_BRANDING_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Resolution evidence
    |--------------------------------------------------------------------------
    |
    | When true, a report can only be marked Resolved with at least one photo
    | documenting the completed work.
    |
    */

    'resolution_requires_evidence' => (bool) env('ECOMAP_RESOLUTION_REQUIRES_EVIDENCE', true),

    /*
    |--------------------------------------------------------------------------
    | Follow-ups after resolution
    |--------------------------------------------------------------------------
    |
    | For this many days after a report is resolved, its reporter can tell
    | MENRO that the concern persists (once per resolution). MENRO then
    | reopens the report or keeps it resolved with a reply.
    |
    */

    'follow_up_days' => 14,

    /*
    |--------------------------------------------------------------------------
    | Report location rules
    |--------------------------------------------------------------------------
    |
    | When a municipality has no configured boundary, a report location must be
    | within this distance of the configured map center.
    |
    */

    'max_report_distance_km' => (float) env('ECOMAP_MAX_REPORT_DISTANCE_KM', 30),

    /*
    |--------------------------------------------------------------------------
    | Possible duplicates
    |--------------------------------------------------------------------------
    |
    | While verifying, MENRO administrators see other open or resolved
    | reports from the same municipality within radius_m of the report and
    | submitted within window_days before or after it.
    |
    */

    'duplicates' => [
        'radius_m' => 250,
        'window_days' => 90,
        'limit' => 8,
    ],

    /*
    |--------------------------------------------------------------------------
    | Public map privacy
    |--------------------------------------------------------------------------
    |
    | Coordinates on the public map are rounded to this many decimal places
    | (3 decimals is roughly 110 metres) so exact reporter locations are not
    | exposed to other community members.
    |
    */

    'public_map_precision' => 3,

    /*
    |--------------------------------------------------------------------------
    | Needs-attention criteria
    |--------------------------------------------------------------------------
    |
    | A report "needs attention" on the MENRO dashboard when any of these is
    | true:
    |  - it is Submitted / Under Verification for longer than verification_hours
    |  - it is Assigned / In Progress past its assignment target date
    |  - it is Assigned / In Progress with no response for response_hours
    |  - it has been flagged as high priority by MENRO personnel
    |  - it is Resolved and the reporter says the concern persists (an
    |    unanswered follow-up)
    |
    */

    'attention' => [
        'verification_hours' => 48,
        'response_hours' => 72,
    ],

    /*
    |--------------------------------------------------------------------------
    | Gamification defaults
    |--------------------------------------------------------------------------
    |
    | Used only when no point rule exists in the database.
    |
    */

    'points' => [
        'report_verified' => 25,
        'cleanup_approved' => 10,
    ],

    /*
    |--------------------------------------------------------------------------
    | Eco events
    |--------------------------------------------------------------------------
    |
    | Clean-ups, tree planting, and other activities MENRO organizes.
    | Residents register and show a ticket QR code; MENRO staff scan it at
    | the event, which is the only way attendance points are credited.
    | Check-in opens check_in_opens_minutes before the start and closes
    | check_in_closes_minutes after the end. Registrants are reminded
    | reminder_hours before the start.
    |
    */

    'events' => [
        'max_points' => 200,
        'check_in_opens_minutes' => 60,
        'check_in_closes_minutes' => 120,
        'reminder_hours' => 24,
    ],

    /*
    |--------------------------------------------------------------------------
    | Rewards
    |--------------------------------------------------------------------------
    |
    | Non-monetary rewards MENRO offers for EcoPoints. A reward's cost is at
    | most max_cost points.
    |
    */

    'rewards' => [
        'max_cost' => 100000,
    ],

    /*
    |--------------------------------------------------------------------------
    | Gallery
    |--------------------------------------------------------------------------
    |
    | Photos and short videos of places residents, barangays, and MENRO
    | cleaned, and photo contest entries. Resident and barangay posts wait
    | for MENRO review before they appear; approval of a clean-up pays the
    | cleanup_approved point rule, for at most daily_rewarded_cleanups posts
    | per person per day. Images are re-encoded like report evidence; videos
    | (MP4 or QuickTime) have their metadata boxes, which hold the recording
    | location, blanked before they are stored.
    |
    */

    'gallery' => [
        'disk' => env('ECOMAP_GALLERY_DISK', env('ECOMAP_EVIDENCE_DISK', 'local')),
        'max_files' => 4,
        'max_image_kilobytes' => 5120,
        'max_video_kilobytes' => (int) env('ECOMAP_GALLERY_MAX_VIDEO_KB', 30720),
        'image_mimes' => ['jpg', 'jpeg', 'png', 'webp'],
        'video_mimes' => ['mp4', 'mov'],
        'daily_rewarded_cleanups' => 3,
        // Most winners a judged photo contest can name.
        'max_contest_winners' => 10,
    ],

    /*
    |--------------------------------------------------------------------------
    | Map providers
    |--------------------------------------------------------------------------
    |
    | Tile layers and the optional 3D style. These URLs are sent to browsers,
    | so they may only carry public, origin-restricted keys. System
    | administrators choose which layers are offered and the default one;
    | the providers themselves are deployment configuration.
    |
    | The defaults are free services with fair-use policies (OpenStreetMap
    | tile policy, Esri terms of use, OpenTopoMap capacity limits). Use a
    | commercial or self-hosted provider for heavy production traffic.
    |
    */

    'map' => [
        // Most markers one map response carries; beyond it, users zoom or filter.
        'marker_limit' => 1000,

        // Environmental risk grid: reports scored per square cell and shown
        // as a choropleth. Each report adds report + unresolved (when not yet
        // resolved) + high_priority (staff view only, unless published).
        'risk' => [
            'cell_size_m' => (int) env('ECOMAP_RISK_CELL_METRES', 250),
            'weights' => ['report' => 1.0, 'unresolved' => 1.0, 'high_priority' => 0.5],
            // Priority is an internal triage flag; keep it out of public scores.
            'include_priority_publicly' => false,
            // Lower bound of each level; scores below "moderate" are "low".
            // Fixed, so colours mean the same in every municipality and filter.
            'levels' => ['moderate' => 2.0, 'high' => 5.0, 'severe' => 8.0],
            // Most scored cells one response carries (highest scores first).
            'cell_limit' => 5000,
            // Empty cells inside a municipality boundary are drawn as "low";
            // skipped above this many (a very large or detailed boundary).
            'baseline_cell_limit' => 20000,
            'baseline_cache_days' => 30,
            // The landing page grid: cached, and limited to recent reports.
            'public_cache_seconds' => 300,
            'public_period_months' => 12,
        ],

        'layers' => [
            'street' => [
                'label' => 'Street',
                'url' => env('ECOMAP_TILES_STREET_URL', 'https://tile.openstreetmap.org/{z}/{x}/{y}.png'),
                'attribution' => env('ECOMAP_TILES_STREET_ATTRIBUTION', '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'),
                'max_native_zoom' => 19,
            ],
            'satellite' => [
                'label' => 'Satellite',
                'url' => env('ECOMAP_TILES_SATELLITE_URL', 'https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}'),
                'attribution' => env('ECOMAP_TILES_SATELLITE_ATTRIBUTION', 'Imagery &copy; Esri &mdash; Source: Esri, Maxar, Earthstar Geographics, and the GIS User Community'),
                'max_native_zoom' => 18,
            ],
            'topo' => [
                'label' => 'Terrain',
                'url' => env('ECOMAP_TILES_TOPO_URL', 'https://{s}.tile.opentopomap.org/{z}/{x}/{y}.png'),
                'attribution' => env('ECOMAP_TILES_TOPO_ATTRIBUTION', 'Map data &copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors, SRTM &middot; Style &copy; <a href="https://opentopomap.org">OpenTopoMap</a> (CC-BY-SA)'),
                'max_native_zoom' => 17,
            ],
        ],

        // MapLibre GL style for the optional 3D view, plus elevation tiles
        // for terrain. Leave the style empty to turn 3D off entirely.
        'three_d' => [
            'style_url' => env('ECOMAP_MAP_3D_STYLE_URL', 'https://tiles.openfreemap.org/styles/liberty'),
            'terrain_url' => env('ECOMAP_MAP_TERRAIN_URL', 'https://s3.amazonaws.com/elevation-tiles-prod/terrarium/{z}/{x}/{y}.png'),
            'terrain_encoding' => env('ECOMAP_MAP_TERRAIN_ENCODING', 'terrarium'),
            'terrain_attribution' => env('ECOMAP_MAP_TERRAIN_ATTRIBUTION', 'Elevation: <a href="https://registry.opendata.aws/terrain-tiles/">Terrain Tiles</a> (AWS Open Data)'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Road routing
    |--------------------------------------------------------------------------
    |
    | Driver: osrm, openrouteservice, or none. Requests are made by the API, so
    | keys stay on the server. The default OSRM servers are the FOSSGIS demo
    | instances used by openstreetmap.org: fine for light use, not for
    | production traffic. Durations never include live traffic.
    |
    */

    'routing' => [
        'driver' => env('ECOMAP_ROUTING_DRIVER', 'osrm'),
        'timeout' => (int) env('ECOMAP_ROUTING_TIMEOUT', 8),
        'max_distance_km' => 300,
        'osrm' => [
            // FOSSGIS runs one server per mode; the path segment stays "driving".
            'profiles' => [
                'driving' => ['url' => env('ECOMAP_OSRM_DRIVING_URL', 'https://routing.openstreetmap.de/routed-car'), 'profile' => 'driving'],
                'walking' => ['url' => env('ECOMAP_OSRM_WALKING_URL', 'https://routing.openstreetmap.de/routed-foot'), 'profile' => 'driving'],
            ],
            'name' => 'OSRM',
            'attribution' => 'Routing by <a href="https://project-osrm.org">OSRM</a> &middot; &copy; OpenStreetMap contributors',
        ],
        'openrouteservice' => [
            'url' => env('ORS_URL', 'https://api.openrouteservice.org'),
            'key' => env('ORS_API_KEY'),
            'name' => 'openrouteservice',
            'attribution' => 'Routing by <a href="https://openrouteservice.org">openrouteservice</a> &middot; &copy; OpenStreetMap contributors',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Reverse geocoding
    |--------------------------------------------------------------------------
    |
    | Driver: nominatim or none. Nominatim's public instance allows at most
    | one request per second and requires results to be cached.
    |
    */

    'geocoding' => [
        'driver' => env('ECOMAP_GEOCODER_DRIVER', 'nominatim'),
        'url' => env('ECOMAP_NOMINATIM_URL', 'https://nominatim.openstreetmap.org'),
        'timeout' => 8,
        'cache_days' => 7,
        'attribution' => 'Address from <a href="https://nominatim.openstreetmap.org">Nominatim</a> &middot; &copy; OpenStreetMap contributors',
    ],

    // Identifies EcoMap to map services, as their usage policies require.
    'http_user_agent' => env('ECOMAP_HTTP_USER_AGENT', 'EcoMap/1.0 (+'.env('FRONTEND_URL', 'http://localhost:5173').')'),

];
