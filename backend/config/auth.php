<?php

use App\Models\User;

return [

    /*
    |--------------------------------------------------------------------------
    | Authentication Defaults
    |--------------------------------------------------------------------------
    |
    | This option defines the default authentication "guard" and password
    | reset "broker" for your application. You may change these values
    | as required, but they're a perfect start for most applications.
    |
    */

    'defaults' => [
        'guard' => env('AUTH_GUARD', 'web'),
        'passwords' => env('AUTH_PASSWORD_BROKER', 'users'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Authentication Guards
    |--------------------------------------------------------------------------
    |
    | Next, you may define every authentication guard for your application.
    | Of course, a great default configuration has been defined for you
    | which utilizes session storage plus the Eloquent user provider.
    |
    | All authentication guards have a user provider, which defines how the
    | users are actually retrieved out of your database or other storage
    | system used by the application. Typically, Eloquent is utilized.
    |
    | Supported: "session"
    |
    */

    'guards' => [
        'web' => [
            'driver' => 'session',
            'provider' => 'users',
            // "Keep me signed in" lasts this many minutes (Laravel's default is 400 days).
            'remember' => (int) env('AUTH_REMEMBER_MINUTES', 43200),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | User Providers
    |--------------------------------------------------------------------------
    |
    | All authentication guards have a user provider, which defines how the
    | users are actually retrieved out of your database or other storage
    | system used by the application. Typically, Eloquent is utilized.
    |
    | If you have multiple user tables or models you may configure multiple
    | providers to represent the model / table. These providers may then
    | be assigned to any extra authentication guards you have defined.
    |
    | Supported: "database", "eloquent"
    |
    */

    'providers' => [
        'users' => [
            'driver' => 'eloquent',
            'model' => env('AUTH_MODEL', User::class),
        ],

        // 'users' => [
        //     'driver' => 'database',
        //     'table' => 'users',
        // ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Resetting Passwords
    |--------------------------------------------------------------------------
    |
    | These configuration options specify the behavior of Laravel's password
    | reset functionality, including the table utilized for token storage
    | and the user provider that is invoked to actually retrieve users.
    |
    | The expiry time is the number of minutes that each reset token will be
    | considered valid. This security feature keeps tokens short-lived so
    | they have less time to be guessed. You may change this as needed.
    |
    | The throttle setting is the number of seconds a user must wait before
    | generating more password reset tokens. This prevents the user from
    | quickly generating a very large amount of password reset tokens.
    |
    */

    'passwords' => [
        'users' => [
            'provider' => 'users',
            'table' => env('AUTH_PASSWORD_RESET_TOKEN_TABLE', 'password_reset_tokens'),
            'expire' => 60,
            'throttle' => 60,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Password Confirmation Timeout
    |--------------------------------------------------------------------------
    |
    | Here you may define the number of seconds before a password confirmation
    | window expires and users are asked to re-enter their password via the
    | confirmation screen. By default, the timeout lasts for three hours.
    |
    */

    'password_timeout' => (int) env('AUTH_PASSWORD_TIMEOUT', 900),

    // Sensitive actions (changing the email address, roles, platform
    // settings, two-factor, signed-in devices) need a sign-in or a password
    // confirmation within password_timeout seconds. See RecentAuthentication.
    'require_recent_confirmation' => (bool) env('AUTH_REQUIRE_CONFIRMATION', true),

    // Failed sign-ins per email address, from any device, within
    // decay_minutes: after captcha_after the Turnstile check is required
    // (when configured); after lock_after sign-in is refused until the
    // window passes. A successful sign-in clears the count.
    /*
    |--------------------------------------------------------------------------
    | Two-Factor Authentication
    |--------------------------------------------------------------------------
    |
    | Codes from an authenticator app, with single-use recovery codes. Anyone
    | may turn it on; while it is enforced, MENRO staff and administrators
    | must set it up before using staff tools. enforce_for_staff is only the
    | default: system administrators switch it under System settings →
    | Security. challenge_minutes is how long the code screen waits after
    | the password (or Google) step.
    |
    */

    'two_factor' => [
        'enforce_for_staff' => (bool) env('ECOMAP_STAFF_TWO_FACTOR', true),
        'challenge_minutes' => 5,
        'challenge_attempts' => 5,
    ],

    'login_failures' => [
        'captcha_after' => 5,
        'lock_after' => 20,
        'decay_minutes' => 15,
    ],

    /*
    |--------------------------------------------------------------------------
    | Password Policy
    |--------------------------------------------------------------------------
    |
    | Every new password, in every environment: at least min_length
    | characters with upper- and lowercase letters, a number, and a symbol.
    | bcrypt reads only the first 72 bytes, hence the maximum. With
    | breach_check, passwords found in known data breaches are refused (Have
    | I Been Pwned; only the first 5 characters of a SHA-1 hash leave the
    | server). If that service cannot be reached the check is skipped and
    | the error is logged, so sign-up keeps working.
    |
    */

    'password_policy' => [
        'min_length' => (int) env('AUTH_PASSWORD_MIN', 12),
        'max_length' => 64,
        'breach_check' => (bool) env('AUTH_PASSWORD_BREACH_CHECK', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Email Verification
    |--------------------------------------------------------------------------
    |
    | Minutes a verification link stays valid. A day leaves time to open
    | the email on another device.
    |
    */

    'verification' => [
        'expire' => (int) env('AUTH_VERIFICATION_EXPIRE', 1440),
    ],

    /*
    |--------------------------------------------------------------------------
    | Invitations
    |--------------------------------------------------------------------------
    |
    | Accounts created by administrators have no password: the person gets
    | an emailed link to choose one, which also confirms the address. The
    | link works for this many minutes and only until a password is set.
    |
    */

    'invitation' => [
        'expire' => (int) env('AUTH_INVITATION_EXPIRE', 4320),
    ],

];
