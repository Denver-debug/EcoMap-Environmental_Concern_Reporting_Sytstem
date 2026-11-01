<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\RoleSlug;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Filters\V1\UserFilter;
use App\Http\Requests\Api\V1\Admin\StoreRoleAssignmentRequest;
use App\Http\Requests\Api\V1\Admin\StoreUserRequest;
use App\Http\Resources\V1\AdminUserResource;
use App\Models\District;
use App\Models\MenroOffice;
use App\Models\RoleAssignment;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\RoleAssignmentService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * Account and role management. System administrators manage everyone;
 * MENRO administrators manage the staff of their own office.
 */
class UserController extends Controller
{
    public function __construct(private readonly RoleAssignmentService $roles) {}

    public function index(Request $request, UserFilter $filters): AnonymousResourceCollection
    {
        Gate::authorize('manage-office');
        $request->validate($filters->rules());

        /** @var User $actor */
        $actor = $request->user();

        $query = User::query()
            ->with(['municipality:id,name', 'barangay:id,name', 'roleAssignments.role', 'roleAssignments.office'])
            ->when(! $actor->isSystemAdmin(), fn (Builder $scoped) => $scoped->whereHas(
                'roleAssignments',
                fn (Builder $assignment) => $assignment->whereIn('menro_office_id', $actor->officeIdsFor(RoleSlug::MenroAdmin)),
            ))
            ->filter($filters);

        return AdminUserResource::collection($query->paginate($request->integer('per_page', 20))->withQueryString());
    }

    public function store(StoreUserRequest $request, ActivityLogger $activity): JsonResponse
    {
        $validated = $request->validated();

        /** @var User $actor */
        $actor = $request->user();
        $role = RoleSlug::from($validated['role']);
        $office = $request->filled('menro_office_id') ? MenroOffice::query()->find($request->integer('menro_office_id')) : null;
        $district = $request->filled('district_id') ? District::query()->find($request->integer('district_id')) : null;

        abort_unless($this->roles->canGrant($actor, $role, $office), 403, 'You are not allowed to create accounts with this role.');

        $user = DB::transaction(function () use ($validated, $actor, $role, $office, $district, $activity) {
            $user = User::query()->create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'phone' => $validated['phone'] ?? null,
                'password' => $validated['password'],
                'municipality_id' => $validated['municipality_id'] ?? $office->municipality_id ?? null,
                'barangay_id' => $validated['barangay_id'] ?? null,
            ]);
            $user->forceFill(['email_verified_at' => now()])->save();

            $this->roles->grant($actor, $user, $role, $office, $district);
            $activity->log('user.created', $user, ['role' => $role->value], $actor, $office->municipality_id ?? $user->municipality_id);

            return $user;
        });

        return (new AdminUserResource($user->load(['municipality:id,name', 'barangay:id,name'])))->response()->setStatusCode(201);
    }

    public function show(Request $request, User $user): AdminUserResource
    {
        $this->authorizeManage($request, $user);

        return new AdminUserResource($user->load(['municipality:id,name', 'barangay:id,name']));
    }

    public function update(Request $request, User $user, ActivityLogger $activity): AdminUserResource
    {
        $this->authorizeManage($request, $user);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique(User::class)->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:40'],
            'status' => ['required', Rule::enum(UserStatus::class)],
            'municipality_id' => ['nullable', 'integer', 'exists:municipalities,id'],
            'barangay_id' => ['nullable', 'integer', Rule::exists('barangays', 'id')->where('municipality_id', $request->integer('municipality_id'))],
            'password' => ['nullable', 'string', Password::defaults()],
        ]);

        /** @var User $actor */
        $actor = $request->user();

        if ($user->id === $actor->id && $validated['status'] !== UserStatus::Active->value) {
            throw ValidationException::withMessages(['status' => 'You cannot suspend your own account.']);
        }

        $user->fill(array_intersect_key($validated, array_flip(['name', 'email', 'phone', 'municipality_id', 'barangay_id'])));
        $user->forceFill(['status' => $validated['status']]);

        if (! empty($validated['password'])) {
            $user->forceFill(['password' => $validated['password']]);
        }

        $changed = array_values(array_diff(array_keys($user->getDirty()), ['password']));
        $passwordChanged = $user->isDirty('password');
        $user->save();

        $activity->log('user.updated', $user, ['fields' => $changed, 'password_reset' => $passwordChanged], $actor, $user->municipality_id);

        return new AdminUserResource($user->load(['municipality:id,name', 'barangay:id,name']));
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
        );

        return new AdminUserResource($user->fresh(['municipality:id,name', 'barangay:id,name']) ?? $user);
    }

    public function revokeRole(Request $request, User $user, RoleAssignment $roleAssignment): Response
    {
        Gate::authorize('manage-office');

        /** @var User $actor */
        $actor = $request->user();
        $this->roles->revoke($actor, $roleAssignment);

        return response()->noContent();
    }

    private function authorizeManage(Request $request, User $user): void
    {
        Gate::authorize('manage-office');

        /** @var User $actor */
        $actor = $request->user();

        abort_unless($this->roles->canManageUser($actor, $user), 403, 'You are not allowed to manage this account.');
    }
}
