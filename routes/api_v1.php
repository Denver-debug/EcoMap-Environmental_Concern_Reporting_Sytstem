<?php

use App\Http\Controllers\Api\V1\Admin\ActivityLogController;
use App\Http\Controllers\Api\V1\Admin\BadgeController as AdminBadgeController;
use App\Http\Controllers\Api\V1\Admin\BarangayController as AdminBarangayController;
use App\Http\Controllers\Api\V1\Admin\BrandingAssetController;
use App\Http\Controllers\Api\V1\Admin\CategoryController as AdminCategoryController;
use App\Http\Controllers\Api\V1\Admin\GeographyController;
use App\Http\Controllers\Api\V1\Admin\MunicipalityController as AdminMunicipalityController;
use App\Http\Controllers\Api\V1\Admin\OverviewController as AdminOverviewController;
use App\Http\Controllers\Api\V1\Admin\PointRuleController;
use App\Http\Controllers\Api\V1\Admin\SettingsController as AdminSettingsController;
use App\Http\Controllers\Api\V1\Admin\UserController as AdminUserController;
use App\Http\Controllers\Api\V1\Auth\ConfirmationController;
use App\Http\Controllers\Api\V1\Auth\CurrentUserController;
use App\Http\Controllers\Api\V1\Auth\EmailVerificationController;
use App\Http\Controllers\Api\V1\Auth\GoogleSignInController;
use App\Http\Controllers\Api\V1\Auth\InvitationController;
use App\Http\Controllers\Api\V1\Auth\PasswordResetController;
use App\Http\Controllers\Api\V1\Auth\RegisterController;
use App\Http\Controllers\Api\V1\Auth\SessionController;
use App\Http\Controllers\Api\V1\Auth\TwoFactorChallengeController;
use App\Http\Controllers\Api\V1\BarangayController;
use App\Http\Controllers\Api\V1\BrandingController;
use App\Http\Controllers\Api\V1\ChallengeController;
use App\Http\Controllers\Api\V1\ConcernCategoryController;
use App\Http\Controllers\Api\V1\DistrictController;
use App\Http\Controllers\Api\V1\EcoEventController;
use App\Http\Controllers\Api\V1\EmailChangeController;
use App\Http\Controllers\Api\V1\EvidenceController;
use App\Http\Controllers\Api\V1\GalleryController;
use App\Http\Controllers\Api\V1\GamificationController;
use App\Http\Controllers\Api\V1\GeocodeController;
use App\Http\Controllers\Api\V1\LinkedAccountController;
use App\Http\Controllers\Api\V1\Manage\ChallengeActivityController;
use App\Http\Controllers\Api\V1\Manage\ChallengeController as ManageChallengeController;
use App\Http\Controllers\Api\V1\Manage\EcoEventActivityController;
use App\Http\Controllers\Api\V1\Manage\EcoEventController as ManageEcoEventController;
use App\Http\Controllers\Api\V1\Manage\GalleryController as ManageGalleryController;
use App\Http\Controllers\Api\V1\Manage\RewardController as ManageRewardController;
use App\Http\Controllers\Api\V1\Manage\RewardRedemptionController;
use App\Http\Controllers\Api\V1\MapController;
use App\Http\Controllers\Api\V1\Menro\AnalyticsController;
use App\Http\Controllers\Api\V1\Menro\ConcernAssignmentController;
use App\Http\Controllers\Api\V1\Menro\ConcernController as MenroConcernController;
use App\Http\Controllers\Api\V1\Menro\ConcernFollowUpController;
use App\Http\Controllers\Api\V1\Menro\ConcernNearbyController;
use App\Http\Controllers\Api\V1\Menro\ConcernReopenController;
use App\Http\Controllers\Api\V1\Menro\ConcernResolutionController;
use App\Http\Controllers\Api\V1\Menro\ConcernResponseController;
use App\Http\Controllers\Api\V1\Menro\ConcernRouteController;
use App\Http\Controllers\Api\V1\Menro\ConcernTransitionController;
use App\Http\Controllers\Api\V1\Menro\DashboardController;
use App\Http\Controllers\Api\V1\Menro\DashboardInsightsController;
use App\Http\Controllers\Api\V1\Menro\OfficeController;
use App\Http\Controllers\Api\V1\Menro\ResidentController;
use App\Http\Controllers\Api\V1\Menro\StaffController;
use App\Http\Controllers\Api\V1\MunicipalityController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\PetController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\PushSubscriptionController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\ReportFollowUpController;
use App\Http\Controllers\Api\V1\RewardController;
use App\Http\Controllers\Api\V1\RiskGridController;
use App\Http\Controllers\Api\V1\SessionDeviceController;
use App\Http\Controllers\Api\V1\SettingsController;
use App\Http\Controllers\Api\V1\TwoFactorController;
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

    // Environmental risk grid for the landing page: verified reports only,
    // aggregated into cells, so no single report can be located.
    Route::get('/municipalities/{municipality}/risk-grid', [RiskGridController::class, 'public'])
        ->middleware(['feature:public_risk_map', 'cache.headers:public;max_age=300;etag'])
        ->name('api.municipalities.risk-grid');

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
    Route::post('/two-factor-challenge', [TwoFactorChallengeController::class, 'store'])->middleware('throttle:two-factor')->name('two-factor.challenge');
    Route::post('/google', GoogleSignInController::class)->middleware('throttle:oauth')->name('google');

    Route::post('/forgot-password', [PasswordResetController::class, 'sendCode'])->middleware('throttle:password-reset-send')->name('password.email');
    Route::post('/reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:password-reset-verify')->name('password.reset');

    // The emailed link opens the frontend, which posts here. The signature is
    // relative to the path, so the link works through the frontend proxy.
    Route::post('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
        ->whereNumber('id')
        ->middleware(['signed:relative', 'throttle:verification-link'])
        ->name('verification.verify');

    // Accounts created by administrators: the person chooses a password.
    Route::get('/invitation/{id}/{hash}', [InvitationController::class, 'show'])
        ->whereNumber('id')
        ->middleware(['signed:relative', 'throttle:verification-link'])
        ->name('invitation.show');
    Route::post('/invitation/{id}/{hash}', [InvitationController::class, 'accept'])
        ->whereNumber('id')
        ->middleware(['signed:relative', 'throttle:verification-link'])
        ->name('invitation.accept');

    // The link sent to a new address before an account switches to it.
    Route::post('/email/change/{id}/{hash}', [EmailChangeController::class, 'confirm'])
        ->whereNumber('id')
        ->middleware(['signed:relative', 'throttle:verification-link'])
        ->name('email.change.confirm');
});

/*
|--------------------------------------------------------------------------
| Authenticated endpoints
|--------------------------------------------------------------------------
*/

Route::middleware(['auth:sanctum', 'active', 'throttle:api'])->group(function () {
    Route::get('/auth/me', [CurrentUserController::class, 'show'])->name('api.auth.me');
    Route::get('/auth/confirmation', [ConfirmationController::class, 'show'])->name('api.auth.confirmation.show');
    Route::post('/auth/confirmation', [ConfirmationController::class, 'store'])->middleware('throttle:confirm')->name('api.auth.confirmation.store');
    Route::post('/auth/email/verification-notification', [EmailVerificationController::class, 'send'])
        ->middleware('throttle:verification')
        ->name('api.auth.verification.send');

    Route::patch('/profile', [ProfileController::class, 'update'])->name('api.profile.update');
    Route::post('/profile/email', [EmailChangeController::class, 'store'])->middleware('throttle:email-change')->name('api.profile.email.store');
    Route::delete('/profile/email', [EmailChangeController::class, 'destroy'])->name('api.profile.email.destroy');
    Route::delete('/profile/google', [LinkedAccountController::class, 'destroyGoogle'])->name('api.profile.google.destroy');
    Route::get('/profile/two-factor', [TwoFactorController::class, 'show'])->name('api.profile.two-factor.show');
    Route::post('/profile/two-factor', [TwoFactorController::class, 'store'])->name('api.profile.two-factor.store');
    Route::post('/profile/two-factor/confirm', [TwoFactorController::class, 'confirm'])->middleware('throttle:confirm')->name('api.profile.two-factor.confirm');
    Route::delete('/profile/two-factor', [TwoFactorController::class, 'destroy'])->name('api.profile.two-factor.destroy');
    Route::post('/profile/two-factor/recovery-codes', [TwoFactorController::class, 'regenerateRecoveryCodes'])->name('api.profile.two-factor.recovery-codes');
    Route::get('/profile/sessions', [SessionDeviceController::class, 'index'])->name('api.profile.sessions.index');
    Route::delete('/profile/sessions', [SessionDeviceController::class, 'destroyOthers'])->name('api.profile.sessions.destroy-others');
    Route::delete('/profile/sessions/{session}', [SessionDeviceController::class, 'destroy'])->where('session', '[0-9a-f]{32}')->name('api.profile.sessions.destroy');
    Route::put('/profile/password', [ProfileController::class, 'replacePassword'])->name('api.profile.password');
    Route::patch('/profile/appearance', [ProfileController::class, 'updateAppearance'])->name('api.profile.appearance');
    Route::post('/profile/tours', [ProfileController::class, 'completeTour'])->name('api.profile.tours.store');
    Route::put('/profile/community', [ProfileController::class, 'replaceCommunity'])->name('api.profile.community');

    // Community reporting: the signed-in user's own reports.
    Route::get('/reports', [ReportController::class, 'index'])->name('api.reports.index');
    Route::get('/reports/summary', [ReportController::class, 'summary'])->name('api.reports.summary');
    // Unverified residents can browse but not report; checked first so a
    // refused attempt does not use up the hourly report allowance.
    Route::post('/reports', [ReportController::class, 'store'])->middleware(['verified', 'throttle:reports'])->name('api.reports.store');
    Route::get('/reports/{concern}', [ReportController::class, 'show'])->name('api.reports.show');
    // "Still a problem?" after a resolution; MENRO reopens or replies.
    Route::post('/reports/{concern}/follow-up', [ReportFollowUpController::class, 'store'])->middleware(['verified', 'throttle:workflow'])->name('api.reports.follow-up.store');

    Route::get('/evidence/{evidence}', [EvidenceController::class, 'show'])->name('api.evidence.show');

    // EcoPoints, badges, and leaderboards. All values are server-calculated.
    // Administrators can hide these from community members (points still accrue).
    Route::middleware('feature:gamification')->group(function () {
        Route::get('/gamification/summary', [GamificationController::class, 'summary'])->name('api.gamification.summary');
        Route::get('/gamification/transactions', [GamificationController::class, 'transactions'])->name('api.gamification.transactions');
        Route::get('/badges', [GamificationController::class, 'badges'])->name('api.badges.index');
        Route::get('/leaderboard', [GamificationController::class, 'leaderboard'])->name('api.leaderboard');

        // Rewards: spending EcoPoints on items MENRO hands over in person.
        Route::get('/rewards', [RewardController::class, 'index'])->name('api.rewards.index');
        Route::post('/rewards/{reward}/redemptions', [RewardController::class, 'redeem'])->middleware(['verified', 'throttle:workflow'])->name('api.rewards.redeem');
        Route::get('/reward-redemptions', [RewardController::class, 'redemptions'])->name('api.reward-redemptions.index');
        Route::post('/reward-redemptions/{redemption}/cancellation', [RewardController::class, 'cancel'])->middleware('throttle:workflow')->name('api.reward-redemptions.cancel');

        // Barangay pages: eco score, trophies, and recent clean-ups.
        Route::get('/barangays', [BarangayController::class, 'index'])->name('api.barangays.index');
        Route::get('/barangays/{barangay}', [BarangayController::class, 'show'])->name('api.barangays.show');

        // Eco pet: grows with the resident's eco level; food and outfits cost EcoPoints.
        Route::middleware('feature:pets')->group(function () {
            Route::get('/pet', [PetController::class, 'show'])->name('api.pet.show');
            Route::post('/pet', [PetController::class, 'store'])->middleware('throttle:workflow')->name('api.pet.store');
            Route::patch('/pet', [PetController::class, 'update'])->middleware('throttle:workflow')->name('api.pet.update');
            Route::post('/pet/feed', [PetController::class, 'feed'])->middleware('throttle:workflow')->name('api.pet.feed');
            Route::post('/pet/play', [PetController::class, 'play'])->middleware('throttle:workflow')->name('api.pet.play');
            Route::post('/pet/evolve', [PetController::class, 'evolve'])->middleware('throttle:workflow')->name('api.pet.evolve');
            Route::post('/pet/outfits', [PetController::class, 'unlockOutfit'])->middleware('throttle:workflow')->name('api.pet.outfits.store');
        });
    });

    // Gallery: photos and videos of cleaned places, and photo contest entries.
    // Resident and barangay posts appear once MENRO approves them.
    Route::middleware('feature:gallery')->group(function () {
        Route::get('/gallery', [GalleryController::class, 'index'])->name('api.gallery.index');
        Route::post('/gallery', [GalleryController::class, 'store'])->middleware(['verified', 'throttle:gallery'])->name('api.gallery.store');
        Route::get('/gallery/{post}', [GalleryController::class, 'show'])->name('api.gallery.show');
        Route::delete('/gallery/{post}', [GalleryController::class, 'destroy'])->name('api.gallery.destroy');
        Route::post('/gallery/{post}/cheer', [GalleryController::class, 'cheer'])->middleware('throttle:workflow')->name('api.gallery.cheer');
        Route::delete('/gallery/{post}/cheer', [GalleryController::class, 'uncheer'])->middleware('throttle:workflow')->name('api.gallery.uncheer');
    });

    // Gallery files, after the post's visibility check. Outside the gallery
    // switch so contest winners still show on their challenge pages.
    Route::get('/gallery-media/{media}', [GalleryController::class, 'media'])->name('api.gallery.media.show');

    // GIS. Community markers are public-safe; MENRO markers are scoped.
    // Map settings carry boundary geometry, so browsers revalidate with an
    // ETag and receive 304 Not Modified instead of the full body.
    Route::get('/map/municipalities/{municipality}', [MapController::class, 'municipality'])
        ->middleware('cache.headers:private;no_cache;etag')
        ->name('api.map.municipality');
    Route::get('/map/concerns', [MapController::class, 'concerns'])->name('api.map.concerns');
    Route::get('/map/risk-grid', [RiskGridController::class, 'community'])->name('api.map.risk-grid');

    // Readable place name for a report pin (OpenStreetMap Nominatim).
    Route::get('/geocode/reverse', GeocodeController::class)->middleware('throttle:geocode')->name('api.geocode.reverse');
    // Municipality and barangay at a point, to fill in the report form.
    Route::get('/map/locate', [MapController::class, 'locate'])->middleware('throttle:geocode')->name('api.map.locate');

    // Aggregate comparisons for district and system administrators.
    Route::get('/district/overview', [DistrictController::class, 'overview'])->middleware('two-factor')->name('api.district.overview');

    // Challenges and missions open to the signed-in user.
    Route::middleware('feature:challenges')->group(function () {
        Route::get('/challenges', [ChallengeController::class, 'index'])->name('api.challenges.index');
        Route::get('/challenges/{challenge}', [ChallengeController::class, 'show'])->name('api.challenges.show');
        Route::post('/challenges/{challenge}/participation', [ChallengeController::class, 'enroll'])->middleware('verified')->name('api.challenges.enroll');
        Route::delete('/challenges/{challenge}/participation', [ChallengeController::class, 'withdraw'])->middleware('verified')->name('api.challenges.withdraw');
    });

    // Eco events: registering gives a ticket that MENRO scans at the event.
    Route::middleware('feature:events')->group(function () {
        Route::get('/events', [EcoEventController::class, 'index'])->name('api.events.index');
        Route::get('/events/{event}', [EcoEventController::class, 'show'])->name('api.events.show');
        Route::post('/events/{event}/registration', [EcoEventController::class, 'register'])->middleware(['verified', 'throttle:workflow'])->name('api.events.register');
        Route::delete('/events/{event}/registration', [EcoEventController::class, 'withdraw'])->middleware('verified')->name('api.events.withdraw');
    });

    // Administration. Platform-only endpoints check manage-platform; shared
    // endpoints scope MENRO administrators to their own municipality.
    // Staff tools: closed until a staff account sets up two-factor (when required).
    Route::prefix('admin')->middleware('two-factor')->name('api.admin.')->group(function () {
        Route::get('/overview', AdminOverviewController::class)->name('overview');
        Route::get('/geography', [GeographyController::class, 'index'])->name('geography.index');
        Route::post('/provinces', [GeographyController::class, 'storeProvince'])->name('provinces.store');
        Route::post('/districts', [GeographyController::class, 'storeDistrict'])->name('districts.store');

        Route::get('/municipalities', [AdminMunicipalityController::class, 'index'])->name('municipalities.index');
        Route::post('/municipalities', [AdminMunicipalityController::class, 'store'])->name('municipalities.store');
        Route::get('/municipalities/{municipality}', [AdminMunicipalityController::class, 'show'])->name('municipalities.show');
        Route::put('/municipalities/{municipality}', [AdminMunicipalityController::class, 'replace'])->name('municipalities.update');
        Route::post('/municipalities/{municipality}/boundary', [AdminMunicipalityController::class, 'updateBoundary'])->name('municipalities.boundary.update');
        Route::delete('/municipalities/{municipality}/boundary', [AdminMunicipalityController::class, 'destroyBoundary'])->name('municipalities.boundary.destroy');

        Route::get('/municipalities/{municipality}/barangays', [AdminBarangayController::class, 'index'])->name('barangays.index');
        Route::post('/municipalities/{municipality}/barangays', [AdminBarangayController::class, 'store'])->name('barangays.store');
        Route::put('/barangays/{barangay}', [AdminBarangayController::class, 'replace'])->name('barangays.update');

        Route::get('/users', [AdminUserController::class, 'index'])->name('users.index');
        Route::post('/users', [AdminUserController::class, 'store'])->name('users.store');
        Route::get('/users/{user}', [AdminUserController::class, 'show'])->name('users.show');
        Route::put('/users/{user}', [AdminUserController::class, 'replace'])->name('users.update');
        Route::post('/users/{user}/invitation', [AdminUserController::class, 'sendInvitation'])->middleware('throttle:account-email')->name('users.invitation.store');
        Route::post('/users/{user}/password-reset', [AdminUserController::class, 'sendPasswordReset'])->middleware('throttle:account-email')->name('users.password-reset.store');
        Route::post('/users/{user}/two-factor/reset', [AdminUserController::class, 'resetTwoFactor'])->middleware('throttle:workflow')->name('users.two-factor.reset');
        Route::post('/users/{user}/roles', [AdminUserController::class, 'grantRole'])->name('users.roles.store');
        // Scoped: the role assignment must belong to the user in the URL (otherwise 404).
        Route::delete('/users/{user}/roles/{roleAssignment}', [AdminUserController::class, 'revokeRole'])->scopeBindings()->name('users.roles.destroy');

        Route::get('/categories', [AdminCategoryController::class, 'index'])->name('categories.index');
        Route::post('/categories', [AdminCategoryController::class, 'store'])->name('categories.store');
        Route::put('/categories/{category}', [AdminCategoryController::class, 'replace'])->name('categories.update');

        Route::get('/badges', [AdminBadgeController::class, 'index'])->name('badges.index');
        Route::post('/badges', [AdminBadgeController::class, 'store'])->name('badges.store');
        Route::put('/badges/{badge}', [AdminBadgeController::class, 'replace'])->name('badges.update');

        Route::get('/point-rules', [PointRuleController::class, 'index'])->name('point-rules.index');
        Route::put('/point-rules', [PointRuleController::class, 'replace'])->name('point-rules.upsert');
        Route::get('/point-adjustments', [PointRuleController::class, 'adjustments'])->name('point-adjustments.index');
        Route::post('/point-adjustments', [PointRuleController::class, 'adjust'])->name('point-adjustments.store');

        Route::get('/activity-logs', [ActivityLogController::class, 'index'])->name('activity-logs.index');

        Route::get('/settings', [AdminSettingsController::class, 'show'])->name('settings.show');
        Route::put('/settings', [AdminSettingsController::class, 'update'])->name('settings.update');
        Route::post('/settings/reset', [AdminSettingsController::class, 'reset'])->name('settings.reset');
        Route::post('/settings/assets/{slot}', [BrandingAssetController::class, 'store'])->name('settings.assets.store');
        Route::delete('/settings/assets/{slot}', [BrandingAssetController::class, 'destroy'])->name('settings.assets.destroy');
    });

    // Challenge, eco event, and gallery administration (system and MENRO administrators).
    Route::prefix('manage')->middleware('two-factor')->name('api.manage.')->group(function () {
        Route::get('/challenges', [ManageChallengeController::class, 'index'])->name('challenges.index');
        Route::post('/challenges', [ManageChallengeController::class, 'store'])->name('challenges.store');
        Route::get('/challenges/{challenge}', [ManageChallengeController::class, 'show'])->name('challenges.show');
        Route::put('/challenges/{challenge}', [ManageChallengeController::class, 'replace'])->name('challenges.update');
        Route::post('/challenges/{challenge}/transitions', [ChallengeActivityController::class, 'transition'])->name('challenges.transitions.store');
        Route::post('/challenges/{challenge}/duplicate', [ChallengeActivityController::class, 'duplicate'])->name('challenges.duplicate');
        Route::get('/challenges/{challenge}/participants', [ChallengeActivityController::class, 'participants'])->name('challenges.participants');
        Route::get('/challenges/{challenge}/revisions', [ChallengeActivityController::class, 'revisions'])->name('challenges.revisions');
        Route::get('/challenges/{challenge}/rewards', [ChallengeActivityController::class, 'rewards'])->name('challenges.rewards');
        // Photo contests: judge the approved entries and announce the winners once.
        Route::get('/challenges/{challenge}/entries', [ChallengeActivityController::class, 'entries'])->name('challenges.entries');
        Route::post('/challenges/{challenge}/winners', [ChallengeActivityController::class, 'announceWinners'])->middleware('throttle:workflow')->name('challenges.winners.store');

        // Eco events. MENRO staff may open events and check residents in.
        Route::get('/events', [ManageEcoEventController::class, 'index'])->name('events.index');
        Route::post('/events', [ManageEcoEventController::class, 'store'])->name('events.store');
        Route::get('/events/{event}', [ManageEcoEventController::class, 'show'])->name('events.show');
        Route::put('/events/{event}', [ManageEcoEventController::class, 'replace'])->name('events.update');
        Route::post('/events/{event}/transitions', [EcoEventActivityController::class, 'transition'])->name('events.transitions.store');
        Route::get('/events/{event}/registrations', [EcoEventActivityController::class, 'registrations'])->name('events.registrations');
        Route::post('/events/{event}/check-ins', [EcoEventActivityController::class, 'checkIn'])->middleware('throttle:workflow')->name('events.check-ins.store');

        // Rewards. MENRO staff hand rewards over; administrators run the catalog.
        Route::get('/rewards', [ManageRewardController::class, 'index'])->name('rewards.index');
        Route::post('/rewards', [ManageRewardController::class, 'store'])->name('rewards.store');
        Route::get('/rewards/{reward}', [ManageRewardController::class, 'show'])->name('rewards.show');
        Route::put('/rewards/{reward}', [ManageRewardController::class, 'replace'])->name('rewards.update');
        Route::get('/reward-redemptions', [RewardRedemptionController::class, 'index'])->name('reward-redemptions.index');
        Route::post('/reward-redemptions/claims', [RewardRedemptionController::class, 'claim'])->middleware('throttle:workflow')->name('reward-redemptions.claims.store');
        Route::post('/reward-redemptions/{redemption}/cancellation', [RewardRedemptionController::class, 'cancel'])->middleware('throttle:workflow')->name('reward-redemptions.cancel');

        // Gallery review. MENRO staff see the queue; administrators decide.
        Route::get('/gallery', [ManageGalleryController::class, 'index'])->name('gallery.index');
        Route::post('/gallery/{post}/review', [ManageGalleryController::class, 'review'])->middleware('throttle:workflow')->name('gallery.review');
    });

    Route::get('/notifications', [NotificationController::class, 'index'])->name('api.notifications.index');
    Route::get('/notifications/unread-count', [NotificationController::class, 'unreadCount'])->name('api.notifications.unread');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead'])->name('api.notifications.read-all');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'markRead'])->name('api.notifications.read');
    Route::get('/push-subscriptions/key', [PushSubscriptionController::class, 'key'])->name('api.push-subscriptions.key');
    Route::post('/push-subscriptions', [PushSubscriptionController::class, 'store'])->middleware('throttle:workflow')->name('api.push-subscriptions.store');
    Route::delete('/push-subscriptions', [PushSubscriptionController::class, 'destroy'])->name('api.push-subscriptions.destroy');

    // MENRO operations. Record-level access is enforced by policies and
    // the Jurisdiction service inside each controller.
    Route::prefix('menro')->middleware('two-factor')->name('api.menro.')->group(function () {
        Route::get('/concerns', [MenroConcernController::class, 'index'])->name('concerns.index');
        Route::get('/concerns/{concern}', [MenroConcernController::class, 'show'])->name('concerns.show');
        Route::patch('/concerns/{concern}', [MenroConcernController::class, 'update'])->name('concerns.update');

        // Road directions from the officer's position; the destination comes from the report.
        Route::get('/concerns/{concern}/route', ConcernRouteController::class)->middleware('throttle:routing')->name('concerns.route');

        // Possible duplicates: other reports close to this one.
        Route::get('/concerns/{concern}/nearby', ConcernNearbyController::class)->name('concerns.nearby');

        Route::middleware('throttle:workflow')->group(function () {
            Route::post('/concerns/{concern}/transitions', [ConcernTransitionController::class, 'store'])->name('concerns.transitions.store');
            Route::post('/concerns/{concern}/assignments', [ConcernAssignmentController::class, 'store'])->name('concerns.assignments.store');
            Route::post('/concerns/{concern}/responses', [ConcernResponseController::class, 'store'])->name('concerns.responses.store');
            Route::post('/concerns/{concern}/resolution', [ConcernResolutionController::class, 'store'])->name('concerns.resolution.store');
            Route::post('/concerns/{concern}/reopen', [ConcernReopenController::class, 'store'])->name('concerns.reopen.store');
            Route::post('/concerns/{concern}/follow-up/close', [ConcernFollowUpController::class, 'close'])->name('concerns.follow-up.close');
        });

        Route::get('/staff', [StaffController::class, 'index'])->name('staff.index');
        Route::get('/residents', [ResidentController::class, 'index'])->name('residents.index');
        Route::get('/office', [OfficeController::class, 'show'])->name('office.show');
        Route::put('/office', [OfficeController::class, 'replace'])->name('office.update');
        Route::get('/dashboard', DashboardController::class)->name('dashboard');
        Route::get('/dashboard/insights', DashboardInsightsController::class)->name('dashboard.insights');
        Route::get('/map', [MapController::class, 'staffConcerns'])->name('map');
        Route::get('/map/risk-grid', [RiskGridController::class, 'staff'])->name('map.risk-grid');
        Route::get('/analytics', [AnalyticsController::class, 'index'])->name('analytics');
        Route::get('/analytics/export', [AnalyticsController::class, 'export'])->name('analytics.export');
    });
});
