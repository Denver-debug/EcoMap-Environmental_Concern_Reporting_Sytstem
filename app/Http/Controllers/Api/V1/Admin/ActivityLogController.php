<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\ApiController;
use App\Models\ActivityLog;
use App\Models\User;
use App\Permissions\V1\Abilities;
use App\Services\Jurisdiction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * @group Administration
 *
 * Read-only audit trail. MENRO administrators see their municipality's
 * entries; system administrators see everything.
 */
class ActivityLogController extends ApiController
{
    public function index(Request $request, Jurisdiction $jurisdiction): JsonResponse
    {
        $this->authorize(Abilities::ManageOffice);
        $request->validate([
            'action' => ['nullable', 'string', 'max:80', 'regex:/^[a-z_.]+$/'],
            'municipality_id' => ['nullable', 'integer'],
            'actor_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $managed = $jurisdiction->managedMunicipalityIds($user);

        $logs = ActivityLog::query()
            ->with(['actor:id,name', 'municipality:id,name'])
            ->when($managed !== null, fn ($query) => $query->whereIn('municipality_id', $managed ?? []))
            ->when($request->filled('action'), fn ($query) => $query->where('action', 'like', $request->string('action')->toString().'%'))
            ->when($request->filled('municipality_id'), fn ($query) => $query->where('municipality_id', $request->integer('municipality_id')))
            ->when($request->filled('actor_id'), fn ($query) => $query->where('actor_id', $request->integer('actor_id')))
            ->when($request->filled('from'), fn ($query) => $query->where('created_at', '>=', $request->date('from')?->startOfDay()))
            ->when($request->filled('to'), fn ($query) => $query->where('created_at', '<=', $request->date('to')?->endOfDay()))
            ->latest('created_at')
            ->latest('id')
            ->paginate($request->integer('per_page', 25))
            ->withQueryString();

        return response()->json([
            'data' => $logs->getCollection()->map(fn (ActivityLog $log) => [
                'id' => $log->id,
                'action' => $log->action,
                'actor' => $log->actor ? ['id' => $log->actor->id, 'name' => $log->actor->name] : null,
                'municipality' => $log->municipality ? ['id' => $log->municipality->id, 'name' => $log->municipality->name] : null,
                'subject_type' => $log->subject_type ? class_basename($log->subject_type) : null,
                'subject_id' => $log->subject_id,
                'properties' => $log->properties,
                'ip_address' => $user->isSystemAdmin() ? $log->ip_address : null,
                'created_at' => $log->created_at->toIso8601String(),
            ])->values(),
            'meta' => [
                'current_page' => $logs->currentPage(),
                'last_page' => $logs->lastPage(),
                'total' => $logs->total(),
            ],
        ]);
    }
}
