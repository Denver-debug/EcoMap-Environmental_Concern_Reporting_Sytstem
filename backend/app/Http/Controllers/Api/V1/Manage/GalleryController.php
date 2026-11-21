<?php

namespace App\Http\Controllers\Api\V1\Manage;

use App\Enums\GalleryPostKind;
use App\Enums\GalleryPostStatus;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\V1\Manage\StoreGalleryReviewRequest;
use App\Http\Resources\V1\GalleryPostResource;
use App\Models\GalleryPost;
use App\Models\User;
use App\Services\GalleryService;
use App\Services\Jurisdiction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * @group Gallery Moderation
 *
 * MENRO review of gallery posts. Administrators and staff see the posts of
 * the municipalities they work in; administrators approve (paying the
 * clean-up point rule), reject, remove, and feature them.
 */
class GalleryController extends ApiController
{
    /**
     * @queryParam status string pending (default), approved, rejected, or removed. Example: pending
     * @queryParam kind string clean_up or contest_entry.
     * @queryParam municipality_id integer Municipality id.
     * @queryParam challenge_id integer Entries of one photo contest.
     * @queryParam search string Matches the title or place.
     * @queryParam per_page integer Rows per page, 1 to 50.
     */
    public function index(Request $request, Jurisdiction $jurisdiction): AnonymousResourceCollection
    {
        $this->authorize('viewAny', GalleryPost::class);
        $request->validate([
            'status' => ['nullable', Rule::enum(GalleryPostStatus::class)],
            'kind' => ['nullable', Rule::enum(GalleryPostKind::class)],
            'municipality_id' => ['nullable', 'integer'],
            'challenge_id' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $municipalityIds = $jurisdiction->officeMunicipalityIds($user);
        $status = $request->string('status', GalleryPostStatus::Pending->value)->toString();

        $query = GalleryPost::query()
            ->with([...GalleryPostResource::RELATIONS, 'user:id,name'])
            ->withCount('cheeredBy as cheers_count')
            ->where('status', $status)
            ->when($municipalityIds !== null, fn (Builder $scoped) => $scoped->whereIn('municipality_id', $municipalityIds ?? []))
            ->when($request->filled('municipality_id'), fn (Builder $place) => $place->where('municipality_id', $request->integer('municipality_id')))
            ->when($request->filled('kind'), fn (Builder $kind) => $kind->where('kind', $request->string('kind')->toString()))
            ->when($request->filled('challenge_id'), fn (Builder $contest) => $contest->where('challenge_id', $request->integer('challenge_id')))
            ->when($request->filled('search'), function (Builder $search) use ($request) {
                $like = '%'.addcslashes($request->string('search')->toString(), '%_\\').'%';
                $search->where(fn (Builder $match) => $match->where('title', 'like', $like)->orWhere('location_name', 'like', $like));
            });

        // The queue is worked oldest first; decided posts show the newest.
        $status === GalleryPostStatus::Pending->value
            ? $query->oldest('created_at')->oldest('id')
            : $query->latest('updated_at')->latest('id');

        return GalleryPostResource::collection($query->paginate($request->integer('per_page', 15))->withQueryString());
    }

    public function review(StoreGalleryReviewRequest $request, GalleryPost $post, GalleryService $gallery): JsonResponse
    {
        $validated = $request->validated();

        /** @var User $user */
        $user = $request->user();
        $result = $gallery->review($post, $validated['action'], $user, $validated['note'] ?? null);

        $fresh = GalleryPost::query()
            ->with([...GalleryPostResource::RELATIONS, 'user:id,name'])
            ->withCount('cheeredBy as cheers_count')
            ->findOrFail($result['post']->id);

        return response()->json([
            'data' => (new GalleryPostResource($fresh))->resolve($request),
            'meta' => ['points_awarded' => $result['points_awarded']],
        ]);
    }
}
