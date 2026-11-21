<?php

namespace App\Http\Requests\Api\V1\Manage;

use App\Http\Requests\Api\V1\ApiRequest;
use App\Models\GalleryPost;
use App\Services\GalleryService;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Validates POST /manage/gallery/{post}/review (approve, reject, remove,
 * feature, unfeature).
 */
class StoreGalleryReviewRequest extends ApiRequest
{
    public function authorize(): Response
    {
        /** @var GalleryPost $post */
        $post = $this->route('post');

        // Posts outside the reviewer's municipalities do not exist for them.
        abort_unless(Gate::allows('view', $post), 404);

        return Gate::inspect('review', $post);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'action' => ['required', Rule::in(GalleryService::REVIEW_ACTIONS)],
            // The author reads it; required to reject or remove a post.
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }
}
