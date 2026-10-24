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
    ],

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
    ],

];
