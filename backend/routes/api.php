<?php

use App\Http\Controllers\Api\Admin\ActivityLogController;
use App\Http\Controllers\Api\Admin\BadgeController as AdminBadgeController;
use App\Http\Controllers\Api\Admin\BarangayController as AdminBarangayController;
use App\Http\Controllers\Api\Admin\BrandingAssetController;
use App\Http\Controllers\Api\Admin\CategoryController as AdminCategoryController;
use App\Http\Controllers\Api\Admin\GeographyController;
use App\Http\Controllers\Api\Admin\MunicipalityController as AdminMunicipalityController;
use App\Http\Controllers\Api\Admin\OverviewController as AdminOverviewController;
use App\Http\Controllers\Api\Admin\PointRuleController;
use App\Http\Controllers\Api\Admin\SettingsController as AdminSettingsController;
use App\Http\Controllers\Api\Admin\UserController as AdminUserController;
use App\Http\Controllers\Api\Auth\CurrentUserController;
use App\Http\Controllers\Api\Auth\RegisterController;
use App\Http\Controllers\Api\Auth\SessionController;
use App\Http\Controllers\Api\BrandingController;
use App\Http\Controllers\Api\ChallengeController;
use App\Http\Controllers\Api\ConcernCategoryController;
use App\Http\Controllers\Api\DistrictController;
use App\Http\Controllers\Api\EvidenceController;
use App\Http\Controllers\Api\GamificationController;
use App\Http\Controllers\Api\GeocodeController;
use App\Http\Controllers\Api\Manage\ChallengeActivityController;
use App\Http\Controllers\Api\Manage\ChallengeController as ManageChallengeController;
use App\Http\Controllers\Api\MapController;
use App\Http\Controllers\Api\Menro\AnalyticsController;
use App\Http\Controllers\Api\Menro\ConcernAssignmentController;
use App\Http\Controllers\Api\Menro\ConcernController as MenroConcernController;
use App\Http\Controllers\Api\Menro\ConcernReopenController;
use App\Http\Controllers\Api\Menro\ConcernResolutionController;
use App\Http\Controllers\Api\Menro\ConcernResponseController;
use App\Http\Controllers\Api\Menro\ConcernRouteController;
use App\Http\Controllers\Api\Menro\ConcernTransitionController;
use App\Http\Controllers\Api\Menro\DashboardController;
use App\Http\Controllers\Api\Menro\OfficeController;
use App\Http\Controllers\Api\Menro\ResidentController;
use App\Http\Controllers\Api\Menro\StaffController;
use App\Http\Controllers\Api\MunicipalityController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\SettingsController;
use Illuminate\Support\Facades\Route;

Route::get('/health', fn () => ['status' => 'ok'])->name('api.health');

/*
|--------------------------------------------------------------------------
| Public endpoints
|--------------------------------------------------------------------------
*/

Route::middleware('throttle:api')->group(function () {
    Route::get('/municipalities', [MunicipalityController::class, 'index'])->name('api.municipalities.index');
    Route::get('/municipalities/{municipality}/barangays', [MunicipalityController::class, 'barangays'])->name('api.municipalities.barangays');
    Route::get('/categories', [ConcernCategoryController::class, 'index'])->name('api.categories.index');

    // Branding and feature switches for every page, including sign-in.
    // Browsers revalidate with an ETag so changes appear on the next load.
    Route::get('/settings', SettingsController::class)
        ->middleware('cache.headers:public;no_cache;etag')
        ->name('api.settings.public');
    Route::get('/branding/{slot}', BrandingController::class)->name('api.branding.show');
});

Route::prefix('auth')->name('api.auth.')->group(function () {
    Route::post('/register', RegisterController::class)->middleware('throttle:register')->name('register');
    Route::post('/login', [SessionController::class, 'store'])->middleware('throttle:login')->name('login');
    Route::post('/logout', [SessionController::class, 'destroy'])->middleware('auth:sanctum')->name('logout');
});

/*
|--------------------------------------------------------------------------
| Authenticated endpoints
|--------------------------------------------------------------------------
*/

Route::middleware(['auth:sanctum', 'active', 'throttle:api'])->group(function () {
    Route::get('/auth/me', [CurrentUserController::class, 'show'])->name('api.auth.me');

    Route::patch('/profile', [ProfileController::class, 'update'])->name('api.profile.update');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('api.profile.password');
    Route::patch('/profile/appearance', [ProfileController::class, 'updateAppearance'])->name('api.profile.appearance');

    // Community reporting: the signed-in user's own reports.
    Route::get('/reports', [ReportController::class, 'index'])->name('api.reports.index');
    Route::get('/reports/summary', [ReportController::class, 'summary'])->name('api.reports.summary');
    Route::post('/reports', [ReportController::class, 'store'])->middleware('throttle:reports')->name('api.reports.store');
    Route::get('/reports/{concern}', [ReportController::class, 'show'])->name('api.reports.show');

    Route::get('/evidence/{evidence}', [EvidenceController::class, 'show'])->name('api.evidence.show');

    // EcoPoints, badges, and leaderboards. All values are server-calculated.
    // Administrators can hide these from community members (points still accrue).
    Route::middleware('feature:gamification')->group(function () {
        Route::get('/gamification/summary', [GamificationController::class, 'summary'])->name('api.gamification.summary');
        Route::get('/gamification/transactions', [GamificationController::class, 'transactions'])->name('api.gamification.transactions');
        Route::get('/badges', [GamificationController::class, 'badges'])->name('api.badges.index');
        Route::get('/leaderboard', [GamificationController::class, 'leaderboard'])->name('api.leaderboard');
    });

    // GIS. Community markers are public-safe; MENRO markers are scoped.
    // Map settings carry boundary geometry, so browsers revalidate with an
    // ETag and receive 304 Not Modified instead of the full body.
    Route::get('/map/municipalities/{municipality}', [MapController::class, 'municipality'])
        ->middleware('cache.headers:private;no_cache;etag')
        ->name('api.map.municipality');
    Route::get('/map/concerns', [MapController::class, 'concerns'])->name('api.map.concerns');

    // Readable place name for a report pin (OpenStreetMap Nominatim).
    Route::get('/geocode/reverse', GeocodeController::class)->middleware('throttle:geocode')->name('api.geocode.reverse');

    // Aggregate comparisons for district and system administrators.
    Route::get('/district/overview', [DistrictController::class, 'overview'])->name('api.district.overview');

    // Challenges and missions open to the signed-in user.
    Route::middleware('feature:challenges')->group(function () {
        Route::get('/challenges', [ChallengeController::class, 'index'])->name('api.challenges.index');
        Route::get('/challenges/{challenge}', [ChallengeController::class, 'show'])->name('api.challenges.show');
        Route::post('/challenges/{challenge}/participation', [ChallengeController::class, 'enroll'])->name('api.challenges.enroll');
        Route::delete('/challenges/{challenge}/participation', [ChallengeController::class, 'withdraw'])->name('api.challenges.withdraw');
    });

    // Administration. Platform-only endpoints check manage-platform; shared
    // endpoints scope MENRO administrators to their own municipality.
    Route::prefix('admin')->name('api.admin.')->group(function () {
        Route::get('/overview', AdminOverviewController::class)->name('overview');
        Route::get('/geography', [GeographyController::class, 'index'])->name('geography.index');
        Route::post('/provinces', [GeographyController::class, 'storeProvince'])->name('provinces.store');
        Route::post('/districts', [GeographyController::class, 'storeDistrict'])->name('districts.store');

        Route::get('/municipalities', [AdminMunicipalityController::class, 'index'])->name('municipalities.index');
        Route::post('/municipalities', [AdminMunicipalityController::class, 'store'])->name('municipalities.store');
        Route::get('/municipalities/{municipality}', [AdminMunicipalityController::class, 'show'])->name('municipalities.show');
        Route::put('/municipalities/{municipality}', [AdminMunicipalityController::class, 'update'])->name('municipalities.update');
        Route::post('/municipalities/{municipality}/boundary', [AdminMunicipalityController::class, 'updateBoundary'])->name('municipalities.boundary.update');
        Route::delete('/municipalities/{municipality}/boundary', [AdminMunicipalityController::class, 'destroyBoundary'])->name('municipalities.boundary.destroy');

        Route::get('/municipalities/{municipality}/barangays', [AdminBarangayController::class, 'index'])->name('barangays.index');
        Route::post('/municipalities/{municipality}/barangays', [AdminBarangayController::class, 'store'])->name('barangays.store');
        Route::put('/barangays/{barangay}', [AdminBarangayController::class, 'update'])->name('barangays.update');

        Route::get('/users', [AdminUserController::class, 'index'])->name('users.index');
        Route::post('/users', [AdminUserController::class, 'store'])->name('users.store');
        Route::get('/users/{user}', [AdminUserController::class, 'show'])->name('users.show');
        Route::put('/users/{user}', [AdminUserController::class, 'update'])->name('users.update');
        Route::post('/users/{user}/roles', [AdminUserController::class, 'grantRole'])->name('users.roles.store');
        Route::delete('/users/{user}/roles/{assignment}', [AdminUserController::class, 'revokeRole'])->name('users.roles.destroy');

        Route::get('/categories', [AdminCategoryController::class, 'index'])->name('categories.index');
        Route::post('/categories', [AdminCategoryController::class, 'store'])->name('categories.store');
        Route::put('/categories/{category}', [AdminCategoryController::class, 'update'])->name('categories.update');

        Route::get('/badges', [AdminBadgeController::class, 'index'])->name('badges.index');
        Route::post('/badges', [AdminBadgeController::class, 'store'])->name('badges.store');
        Route::put('/badges/{badge}', [AdminBadgeController::class, 'update'])->name('badges.update');

        Route::get('/point-rules', [PointRuleController::class, 'index'])->name('point-rules.index');
        Route::put('/point-rules', [PointRuleController::class, 'upsert'])->name('point-rules.upsert');
        Route::get('/point-adjustments', [PointRuleController::class, 'adjustments'])->name('point-adjustments.index');
        Route::post('/point-adjustments', [PointRuleController::class, 'adjust'])->name('point-adjustments.store');

        Route::get('/activity-logs', [ActivityLogController::class, 'index'])->name('activity-logs.index');

        Route::get('/settings', [AdminSettingsController::class, 'show'])->name('settings.show');
        Route::put('/settings', [AdminSettingsController::class, 'update'])->name('settings.update');
        Route::post('/settings/reset', [AdminSettingsController::class, 'reset'])->name('settings.reset');
        Route::post('/settings/assets/{slot}', [BrandingAssetController::class, 'store'])->name('settings.assets.store');
        Route::delete('/settings/assets/{slot}', [BrandingAssetController::class, 'destroy'])->name('settings.assets.destroy');
    });

    // Challenge administration (system and MENRO administrators).
    Route::prefix('manage')->name('api.manage.')->group(function () {
        Route::get('/challenges', [ManageChallengeController::class, 'index'])->name('challenges.index');
        Route::post('/challenges', [ManageChallengeController::class, 'store'])->name('challenges.store');
        Route::get('/challenges/{challenge}', [ManageChallengeController::class, 'show'])->name('challenges.show');
        Route::put('/challenges/{challenge}', [ManageChallengeController::class, 'update'])->name('challenges.update');
        Route::post('/challenges/{challenge}/transitions', [ChallengeActivityController::class, 'transition'])->name('challenges.transitions.store');
        Route::post('/challenges/{challenge}/duplicate', [ChallengeActivityController::class, 'duplicate'])->name('challenges.duplicate');
        Route::get('/challenges/{challenge}/participants', [ChallengeActivityController::class, 'participants'])->name('challenges.participants');
        Route::get('/challenges/{challenge}/revisions', [ChallengeActivityController::class, 'revisions'])->name('challenges.revisions');
        Route::get('/challenges/{challenge}/rewards', [ChallengeActivityController::class, 'rewards'])->name('challenges.rewards');
    });

    Route::get('/notifications', [NotificationController::class, 'index'])->name('api.notifications.index');
    Route::get('/notifications/unread-count', [NotificationController::class, 'unreadCount'])->name('api.notifications.unread');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead'])->name('api.notifications.read-all');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'markRead'])->name('api.notifications.read');

    // MENRO operations. Record-level access is enforced by policies and
    // the Jurisdiction service inside each controller.
    Route::prefix('menro')->name('api.menro.')->group(function () {
        Route::get('/concerns', [MenroConcernController::class, 'index'])->name('concerns.index');
        Route::get('/concerns/{concern}', [MenroConcernController::class, 'show'])->name('concerns.show');
        Route::patch('/concerns/{concern}', [MenroConcernController::class, 'update'])->name('concerns.update');

        // Road directions from the officer's position; the destination comes from the report.
        Route::get('/concerns/{concern}/route', ConcernRouteController::class)->middleware('throttle:routing')->name('concerns.route');

        Route::middleware('throttle:workflow')->group(function () {
            Route::post('/concerns/{concern}/transitions', [ConcernTransitionController::class, 'store'])->name('concerns.transitions.store');
            Route::post('/concerns/{concern}/assignments', [ConcernAssignmentController::class, 'store'])->name('concerns.assignments.store');
            Route::post('/concerns/{concern}/responses', [ConcernResponseController::class, 'store'])->name('concerns.responses.store');
            Route::post('/concerns/{concern}/resolution', [ConcernResolutionController::class, 'store'])->name('concerns.resolution.store');
            Route::post('/concerns/{concern}/reopen', [ConcernReopenController::class, 'store'])->name('concerns.reopen.store');
        });

        Route::get('/staff', [StaffController::class, 'index'])->name('staff.index');
        Route::get('/residents', [ResidentController::class, 'index'])->name('residents.index');
        Route::get('/office', [OfficeController::class, 'show'])->name('office.show');
        Route::put('/office', [OfficeController::class, 'update'])->name('office.update');
        Route::get('/dashboard', DashboardController::class)->name('dashboard');
        Route::get('/map', [MapController::class, 'staffConcerns'])->name('map');
        Route::get('/analytics', [AnalyticsController::class, 'index'])->name('analytics');
        Route::get('/analytics/export', [AnalyticsController::class, 'export'])->name('analytics.export');
    });
});
