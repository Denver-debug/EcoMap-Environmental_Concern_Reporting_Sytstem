<?php

namespace App\Http\Controllers\Api\V1\Menro;

use App\Enums\RoleSlug;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Controllers\Concerns\ResolvesMunicipality;
use App\Models\EcoPointTransaction;
use App\Models\User;
use App\Permissions\V1\Abilities;
use App\Services\Jurisdiction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * @group MENRO
 *
 * Residents of an administered municipality, for participation management
 * (for example, audited point adjustments).
 */
class ResidentController extends ApiController
{
    use ResolvesMunicipality;

    public function index(Request $request, Jurisdiction $jurisdiction): JsonResponse
    {
        $this->authorize(Abilities::ManageOffice);
        $request->validate([
            'municipality_id' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $municipality = $this->resolveMunicipality($request, $jurisdiction->managedMunicipalityIds($user));

        $residents = User::query()
            ->where('municipality_id', $municipality->id)
            ->whereHas('roleAssignments.role', fn (Builder $role) => $role->where('slug', RoleSlug::Community))
            ->with('barangay:id,name')
            ->when($request->filled('search'), function (Builder $query) use ($request) {
                $term = '%'.addcslashes($request->string('search')->toString(), '%_\\').'%';
                $query->where(fn (Builder $match) => $match->where('name', 'like', $term)->orWhere('email', 'like', $term));
            })
            ->orderBy('name')
            ->limit(20)
            ->get(['id', 'name', 'email', 'barangay_id', 'status']);

        $balances = EcoPointTransaction::query()
            ->whereIn('user_id', $residents->modelKeys())
            ->selectRaw('user_id, SUM(points) as balance')
            ->groupBy('user_id')
            ->pluck('balance', 'user_id');

        return response()->json(['data' => $residents->map(fn (User $resident) => [
            'id' => $resident->id,
            'name' => $resident->name,
            'email' => $resident->email,
            'barangay' => $resident->barangay?->name,
            'status' => $resident->status->value,
            'balance' => (int) ($balances[$resident->id] ?? 0),
        ])->values()]);
    }
}
