<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\RoleSlug;
use App\Enums\UserStatus;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Filters\V1\UserFilter;
use App\Http\Requests\Api\V1\Admin\ManagedUserActionRequest;
use App\Http\Requests\Api\V1\Admin\ReplaceUserRequest;
use App\Http\Requests\Api\V1\Admin\StoreRoleAssignmentRequest;
use App\Http\Requests\Api\V1\Admin\StoreUserRequest;
use App\Http\Resources\V1\AdminUserResource;
use App\Models\Barangay;
use App\Models\District;
use App\Models\MenroOffice;
use App\Models\RoleAssignment;
use App\Models\User;
use App\Permissions\V1\Abilities;
use App\Services\ActivityLogger;
use App\Services\Invitations;
use App\Services\PasswordResetCodes;
use App\Services\RecentAuthentication;
use App\Services\RoleAssignmentService;
use App\Services\SecurityNotices;
use App\Services\TwoFactor;
use App\Services\UserSessions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * @group Administration
 *
 * Account and role management. System administrators manage everyone;
 * MENRO administrators manage the staff of their own office and the
 * barangay official accounts of their municipality.
 */
class UserController extends ApiController
{
    public function __construct(private readonly RoleAssignmentService $roles) {}

    /**
     * @queryParam search string Matches the name or email address.
     * @queryParam role string Role slug. Example: menro_staff
     * @queryParam status string active or suspended. Example: active
     * @queryParam municipality_id integer Residents and office staff of this municipality.
     * @queryParam sort string name, email, createdAt, or lastLoginAt; prefix with - for descending. Example: name
     * @queryParam per_page integer Rows per page, 1 to 100.
     * @queryParam page integer The page number. Example: 1
     */
    public function index(Request $request, UserFilter $filters): AnonymousResourceCollection
    {
        $this->authorize(Abilities::ManageOffice);
        $request->validate($filters->rules());

        /** @var User $actor */
        $actor = $request->user();

        $query = User::query()
            ->with(['municipality:id,name', 'barangay:id,name', 'roleAssignments.role', 'roleAssignments.office'])
            // MENRO administrators: their office's staff and their municipality's barangay officials.
            ->when(! $actor->isSystemAdmin(), fn (Builder $scoped) => $scoped->whereHas(
                'roleAssignments',
                fn (Builder $assignment) => $assignment->where(fn (Builder $mine) => $mine
                    ->whereIn('menro_office_id', $actor->officeIdsFor(RoleSlug::MenroAdmin))
                    ->orWhereIn('barangay_id', Barangay::query()->whereIn('municipality_id', $actor->officeMunicipalityIdsFor(RoleSlug::MenroAdmin))->select('id'))),
            ))
            ->filter($filters);

        return AdminUserResource::collection($query->paginate($request->integer('per_page', 20))->withQueryString());
    }

    /**
     * Create an account and email the person an invitation to choose their
     * own password. Administrators never see or set passwords.
     */
    public function store(StoreUserRequest $request, ActivityLogger $activity, Invitations $invitations): JsonResponse
    {
        $validated = $request->validated();

        /** @var User $actor */
        $actor = $request->user();
        $role = RoleSlug::from($validated['role']);
        $office = $request->filled('menro_office_id') ? MenroOffice::query()->find($request->integer('menro_office_id')) : null;
        $district = $request->filled('district_id') ? District::query()->find($request->integer('district_id')) : null;
        // A barangay account represents the barangay it lives in.
        $barangay = $role === RoleSlug::BarangayOfficial && $request->filled('barangay_id') ? Barangay::query()->find($request->integer('barangay_id')) : null;

        abort_unless($this->roles->canGrant($actor, $role, $office, $barangay), 403, 'You are not allowed to create accounts with this role.');

        $user = DB::transaction(function () use ($validated, $actor, $role, $office, $district, $barangay, $activity) {
            // No password and an unconfirmed address until the invitation is accepted.
            $user = User::query()->create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'phone' => $validated['phone'] ?? null,
                'password' => null,
                'municipality_id' => $validated['municipality_id'] ?? $office->municipality_id ?? null,
                'barangay_id' => $validated['barangay_id'] ?? null,
            ]);

            $this->roles->grant($actor, $user, $role, $office, $district, $barangay);
            $activity->log('user.created', $user, ['role' => $role->value], $actor, $office->municipality_id ?? $user->municipality_id);

            return $user;
        });

        // After the response, so a mail outage cannot undo the account; it can be resent.
        defer(fn () => rescue(fn () => $invitations->send($user, $actor)));

        return (new AdminUserResource($user->load(['municipality:id,name', 'barangay:id,name'])))->response()->setStatusCode(201);
    }

    public function show(User $user): AdminUserResource
    {
        $this->authorize('manage', $user);

        return new AdminUserResource($user->load(['municipality:id,name', 'barangay:id,name']));
    }

    /**
     * Change account details and status. A new email address must be
     * confirmed by its owner, and the previous address is told.
     */
    public function replace(
        ReplaceUserRequest $request,
        User $user,
        ActivityLogger $activity,
        UserSessions $sessions,
        SecurityNotices $notices,
        Invitations $invitations,
        PasswordResetCodes $codes,
    ): AdminUserResource {
        $validated = $request->validated();

        /** @var User $actor */
        $actor = $request->user();

        if ($user->id === $actor->id && $validated['status'] !== UserStatus::Active->value) {
            throw ValidationException::withMessages(['status' => 'You cannot suspend your own account.']);
        }

        $invitationPending = $invitations->pending($user);
        $previousEmail = $user->email;

        $user->fill(array_intersect_key($validated, array_flip(['name', 'email', 'phone', 'municipality_id', 'barangay_id'])));
        $user->forceFill(['status' => $validated['status']]);

        $emailChanged = $user->isDirty('email');

        if ($emailChanged) {
            // The new address proves itself; any change the person started is replaced.
            $user->forceFill(['email_verified_at' => null, 'pending_email' => null]);
        }

        $changed = array_values(array_diff(array_keys($user->getDirty()), ['email_verified_at', 'pending_email']));
        $suspended = $user->isDirty('status') && ! $user->isActive();
        $user->save();

        // A suspension ends every session and "remember me" sign-in.
        if ($suspended) {
            $sessions->endAll($user);
        }

        if ($emailChanged) {
            $codes->forgetAddress($previousEmail);

            if ($invitationPending) {
                defer(fn () => rescue(fn () => $invitations->send($user, $actor)));
            } else {
                defer(fn () => rescue(fn () => $user->sendEmailVerificationNotification()));
                $notices->sendToAddress($previousEmail, $user, 'email_changed_by_admin', $user->email);
            }
        }

        $activity->log('user.updated', $user, [
            'fields' => $changed,
            ...($emailChanged ? ['previous_email' => $previousEmail] : []),
        ], $actor, $user->municipality_id);

        return new AdminUserResource($user->load(['municipality:id,name', 'barangay:id,name']));
    }

    /**
     * Email the invitation again (for example after it expired). Only for
     * accounts whose person has not chosen a password yet.
     */
    public function sendInvitation(ManagedUserActionRequest $request, User $user, Invitations $invitations, ActivityLogger $activity): JsonResponse
    {
        if (! $invitations->pending($user)) {
            throw ValidationException::withMessages(['user' => 'This person already set up their account. Send a password reset email instead.']);
        }

        $invitations->send($user, $request->user());
        $activity->log('user.invitation_sent', $user, [], $request->user(), $user->municipality_id);

        return $this->success('Invitation sent to '.$user->email.'.', null, 202);
    }

    /**
     * Email the person a code to choose a new password. The administrator
     * never learns the password, and the person's other devices are signed
     * out when they use the code.
     */
    public function sendPasswordReset(ManagedUserActionRequest $request, User $user, PasswordResetCodes $codes, Invitations $invitations, ActivityLogger $activity): JsonResponse
    {
        if ($invitations->pending($user)) {
            throw ValidationException::withMessages(['user' => 'This person has not accepted the invitation yet. Resend the invitation instead.']);
        }

        if (! $user->isActive()) {
            throw ValidationException::withMessages(['user' => 'Reactivate the account before sending a password reset email.']);
        }

        $codes->send($user);
        $activity->log('user.password_reset_requested', $user, [], $request->user(), $user->municipality_id);

        return $this->success('We emailed '.$user->email.' a code to choose a new password.', null, 202);
    }

    /**
     * Turn off two-factor for someone who lost their phone and recovery
     * codes. They are signed out everywhere and set it up again at their
     * next sign-in (staff must). Use account settings for your own account.
     */
    public function resetTwoFactor(ManagedUserActionRequest $request, User $user, TwoFactor $twoFactor, UserSessions $sessions, ActivityLogger $activity, SecurityNotices $notices): JsonResponse
    {
        if ($user->is($request->user())) {
            throw ValidationException::withMessages(['user' => 'Manage your own two-factor authentication from your account settings.']);
        }

        if ($user->two_factor_secret === null) {
            throw ValidationException::withMessages(['user' => 'Two-factor authentication is not on for this account.']);
        }

        $twoFactor->disable($user);
        $sessions->endAll($user);
        $activity->log('user.two_factor_reset', $user, [], $request->user(), $user->municipality_id);
        $notices->send($user, 'two_factor_reset');

        return $this->ok('Two-factor authentication was reset. '.$user->name.' sets it up again at the next sign-in.');
    }

    public function grantRole(StoreRoleAssignmentRequest $request, User $user): AdminUserResource
    {
        $validated = $request->validated();

        /** @var User $actor */
        $actor = $request->user();

        $this->roles->grant(
            $actor,
            $user,
            RoleSlug::from($validated['role']),
            $request->filled('menro_office_id') ? MenroOffice::query()->find($request->integer('menro_office_id')) : null,
            $request->filled('district_id') ? District::query()->find($request->integer('district_id')) : null,
            $request->filled('barangay_id') ? Barangay::query()->find($request->integer('barangay_id')) : null,
        );

        return new AdminUserResource($user->fresh(['municipality:id,name', 'barangay:id,name']) ?? $user);
    }

    public function revokeRole(Request $request, User $user, RoleAssignment $roleAssignment, RecentAuthentication $confirmation): Response
    {
        $this->authorize(Abilities::ManageOffice);
        $confirmation->ensure($request);

        /** @var User $actor */
        $actor = $request->user();
        $this->roles->revoke($actor, $roleAssignment);

        return response()->noContent();
    }
}
