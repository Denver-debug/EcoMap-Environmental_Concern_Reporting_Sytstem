<?php

namespace App\Http\Controllers\Api\V1\Menro;

use App\Enums\ConcernStatus;
use App\Enums\RoleSlug;
use App\Http\Controllers\Api\V1\ApiController;
use App\Models\EnvironmentalConcern;
use App\Models\User;
use App\Permissions\V1\Abilities;
use App\Services\Jurisdiction;
use App\Services\OfficeDirectory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * @group MENRO
 *
 * Personnel who can receive assignments, with their open workload.
 */
class StaffController extends ApiController
{
    public function index(Request $request, Jurisdiction $jurisdiction, OfficeDirectory $offices): JsonResponse
    {
        $this->authorize(Abilities::ManageOffice);
        $request->validate(['municipality_id' => ['nullable', 'integer']]);

        /** @var User $user */
        $user = $request->user();

        $municipalityId = $jurisdiction->resolveMunicipalityId(
            $jurisdiction->managedMunicipalityIds($user),
            $request->filled('municipality_id') ? $request->integer('municipality_id') : null,
        );
        abort_if($municipalityId === null, 403, 'You do not manage this municipality.');

        $staff = $offices->assignable($municipalityId);

        $workload = EnvironmentalConcern::query()
            ->where('municipality_id', $municipalityId)
            ->whereIn('assigned_to_id', $staff->modelKeys())
            ->whereIn('status', [ConcernStatus::Assigned->value, ConcernStatus::InProgress->value])
            ->selectRaw('assigned_to_id, count(*) as aggregate')
            ->groupBy('assigned_to_id')
            ->pluck('aggregate', 'assigned_to_id');

        return response()->json([
            'data' => $staff->map(fn (User $member) => [
                'id' => $member->id,
                'name' => $member->name,
                'role' => in_array($municipalityId, $member->officeMunicipalityIdsFor(RoleSlug::MenroAdmin), true)
                    ? RoleSlug::MenroAdmin->label()
                    : RoleSlug::MenroStaff->label(),
                'open_assignments' => (int) ($workload[$member->id] ?? 0),
            ])->values(),
        ]);
    }
}
