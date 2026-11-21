<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\GalleryPostKind;
use App\Http\Requests\Api\V1\StoreGalleryPostRequest;
use App\Http\Resources\V1\GalleryPostResource;
use App\Models\GalleryMedia;
use App\Models\GalleryPost;
use App\Models\Municipality;
use App\Models\User;
use App\Services\GalleryMediaStorage;
use App\Services\GalleryService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response as FileResponse;

/**
 * @group Gallery
 *
 * Photos and videos of places residents, barangays, and MENRO cleaned,
 * and photo contest entries. Resident and barangay posts appear once MENRO
 * approves them; approved clean-ups earn EcoPoints. Everyone signed in can
 * browse and cheer them.
 */
class GalleryController extends ApiController
{
    /**
     * Published posts of a municipality (the user's own by default), or the
     * user's own posts in every state (view=mine).
     *
     * @queryParam view string all, featured, winners, or mine. Example: all
     * @queryParam kind string clean_up or contest_entry. Example: clean_up
     * @queryParam municipality_id integer An active municipality. Defaults to the user's own.
     * @queryParam barangay_id integer Posts from one barangay.
     * @queryParam challenge_id integer Entries of one photo contest.
     * @queryParam sort string latest or popular (most cheered). Example: latest
     * @queryParam per_page integer Posts per page, 1 to 48. Example: 12
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'view' => ['nullable', Rule::in(['all', 'featured', 'winners', 'mine'])],
            'kind' => ['nullable', Rule::enum(GalleryPostKind::class)],
            'municipality_id' => ['nullable', 'integer', Rule::exists('municipalities', 'id')->where('is_active', true)],
            'barangay_id' => ['nullable', 'integer'],
            'challenge_id' => ['nullable', 'integer'],
            'sort' => ['nullable', Rule::in(['latest', 'popular'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:48'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $view = $request->string('view', 'all')->toString();
        $query = $this->withViewerContext(GalleryPost::query(), $user);

        if ($view === 'mine') {
            $query->where('user_id', $user->id)->latest('created_at')->latest('id');
        } else {
            $municipalityId = $request->filled('municipality_id')
                ? $request->integer('municipality_id')
                : ($user->municipality_id ?? Municipality::query()->where('slug', config('ecomap.default_municipality_slug'))->value('id'));

            // A contest's entries are shown wherever its entrants live.
            $query->published()->when(! $request->filled('challenge_id'), fn (Builder $local) => $local->where('municipality_id', (int) $municipalityId));

            match ($view) {
                'featured' => $query->whereNotNull('featured_at')->orderByDesc('featured_at'),
                'winners' => $query->whereNotNull('contest_rank')->orderByDesc('challenge_id')->orderBy('contest_rank'),
                default => null,
            };

            if ($request->string('sort')->toString() === 'popular') {
                $query->orderByDesc('cheers_count');
            }

            $query->orderByDesc('published_at')->orderByDesc('id');
        }

        $query
            ->when($request->filled('kind'), fn (Builder $kind) => $kind->where('kind', $request->string('kind')->toString()))
            ->when($request->filled('barangay_id'), fn (Builder $place) => $place->where('barangay_id', $request->integer('barangay_id')))
            ->when($request->filled('challenge_id'), fn (Builder $contest) => $contest->where('challenge_id', $request->integer('challenge_id')));

        return GalleryPostResource::collection($query->paginate($request->integer('per_page', 12))->withQueryString());
    }

    public function show(Request $request, GalleryPost $post): GalleryPostResource
    {
        abort_unless($this->isAble('view', $post), 404);

        /** @var User $user */
        $user = $request->user();

        return new GalleryPostResource($this->withViewerContext(GalleryPost::query(), $user)->findOrFail($post->id));
    }

    /**
     * Share photos or a video. Resident and barangay posts wait for MENRO
     * review; MENRO personnel's posts are published directly.
     */
    public function store(StoreGalleryPostRequest $request, GalleryService $gallery): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $post = $gallery->create(
            $user,
            $request->postAttributes(),
            $request->mediaFiles(),
            $request->file('before_photo'),
            $request->file('video_poster'),
        );

        return (new GalleryPostResource($this->withViewerContext(GalleryPost::query(), $user)->findOrFail($post->id)))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Delete your own post. Winning contest entries stay.
     */
    public function destroy(Request $request, GalleryPost $post, GalleryService $gallery): Response
    {
        abort_unless($this->isAble('view', $post), 404);
        $this->authorize('delete', $post);

        /** @var User $user */
        $user = $request->user();
        $gallery->delete($post, $user);

        return response()->noContent();
    }

    /**
     * Cheer a post (once per person; not your own).
     */
    public function cheer(Request $request, GalleryPost $post, GalleryService $gallery): JsonResponse
    {
        return $this->setCheer($request, $post, $gallery, true);
    }

    public function uncheer(Request $request, GalleryPost $post, GalleryService $gallery): JsonResponse
    {
        return $this->setCheer($request, $post, $gallery, false);
    }

    /**
     * Stream a photo or video. `?size=thumb` returns the preview (a video's
     * still frame). Videos support byte ranges.
     */
    public function media(Request $request, GalleryMedia $media, GalleryMediaStorage $storage): FileResponse
    {
        // 404 rather than 403, so nobody can probe for unpublished files.
        abort_unless($this->isAble('view', $media->post), 404);

        return $storage->response($media, $request->query('size') === 'thumb' ? 'thumb' : null);
    }

    private function setCheer(Request $request, GalleryPost $post, GalleryService $gallery, bool $cheer): JsonResponse
    {
        abort_unless($this->isAble('view', $post), 404);
        $this->authorize('cheer', $post);

        /** @var User $user */
        $user = $request->user();

        return response()->json(['data' => ['cheers_count' => $gallery->cheer($post, $user, $cheer), 'cheered' => $cheer]]);
    }

    /**
     * Relations, cheer counts, and the viewer's own cheer for a post query.
     *
     * @param  Builder<GalleryPost>  $query
     * @return Builder<GalleryPost>
     */
    private function withViewerContext(Builder $query, User $viewer): Builder
    {
        return $query
            ->with([
                ...GalleryPostResource::RELATIONS,
                'user' => fn ($author) => $author
                    ->select(['id', 'name'])
                    ->withSum(['pointTransactions as earned_points' => fn ($earned) => $earned->where('points', '>', 0)], 'points')
                    ->with('badges'),
            ])
            ->withCount('cheeredBy as cheers_count')
            ->withExists(['cheeredBy as cheered' => fn (Builder $mine) => $mine->where('users.id', $viewer->id)]);
    }
}
