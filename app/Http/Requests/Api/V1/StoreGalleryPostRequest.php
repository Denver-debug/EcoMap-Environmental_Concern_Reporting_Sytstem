<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\GalleryAuthorType;
use App\Enums\GalleryPostKind;
use App\Models\Barangay;
use App\Models\GalleryPost;
use App\Models\User;
use App\Services\GalleryMediaStorage;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Validates POST /gallery. Where a post belongs follows from who it is
 * posted as: a resident's own municipality, the barangay a barangay
 * official represents, or a municipality MENRO personnel work in.
 */
class StoreGalleryPostRequest extends ApiRequest
{
    public function authorize(): bool
    {
        /** @var User $user */
        $user = $this->user();
        $as = GalleryAuthorType::tryFrom($this->string('author_type', GalleryAuthorType::Resident->value)->toString());

        // Without a valid author type the validator reports the error instead.
        return $as === null || $user->can('postAs', [GalleryPost::class, $as, $this->municipalityId(), $this->filled('barangay_id') ? $this->integer('barangay_id') : null]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $imageMimes = implode(',', (array) config('ecomap.gallery.image_mimes'));
        $mediaMimes = implode(',', [...(array) config('ecomap.gallery.image_mimes'), ...(array) config('ecomap.gallery.video_mimes')]);
        $imageKilobytes = (int) config('ecomap.gallery.max_image_kilobytes', 5120);

        return [
            'kind' => ['required', Rule::enum(GalleryPostKind::class)],
            'author_type' => ['nullable', Rule::enum(GalleryAuthorType::class)],
            'municipality_id' => [
                Rule::requiredIf($this->input('author_type') === GalleryAuthorType::Menro->value),
                'nullable',
                'integer',
                Rule::exists('municipalities', 'id')->where('is_active', true),
            ],
            'barangay_id' => [
                Rule::requiredIf($this->input('author_type') === GalleryAuthorType::Barangay->value),
                'nullable',
                'integer',
                Rule::exists('barangays', 'id')->where('municipality_id', $this->municipalityId() ?? 0)->where('is_active', true),
            ],
            'challenge_id' => [
                Rule::requiredIf($this->input('kind') === GalleryPostKind::ContestEntry->value),
                Rule::prohibitedIf($this->input('kind') !== GalleryPostKind::ContestEntry->value),
                'nullable',
                'integer',
                Rule::exists('challenges', 'id'),
            ],
            'title' => ['required', 'string', 'max:120'],
            'caption' => ['nullable', 'string', 'max:1000'],
            'location_name' => ['nullable', 'string', 'max:160'],
            'media' => ['required', 'array', 'min:1', 'max:'.(int) config('ecomap.gallery.max_files', 4)],
            'media.*' => ['required', 'file', 'mimes:'.$mediaMimes, $this->sizeRule()],
            'before_photo' => [
                Rule::prohibitedIf($this->input('kind') !== GalleryPostKind::CleanUp->value),
                'nullable',
                'file',
                'image',
                'mimes:'.$imageMimes,
                'max:'.$imageKilobytes,
            ],
            'video_poster' => ['nullable', 'file', 'image', 'mimes:'.$imageMimes, 'max:'.$imageKilobytes],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'municipality_id.required' => 'Choose the municipality this post is for.',
            'barangay_id.required' => 'Choose the barangay this post is for.',
            'barangay_id.exists' => 'Choose a barangay within the municipality.',
            'challenge_id.required' => 'Choose the photo contest to enter.',
            'challenge_id.prohibited' => 'Only contest entries belong to a contest.',
            'media.required' => 'Add at least one photo or video.',
            'media.min' => 'Add at least one photo or video.',
            'media.max' => 'Add up to :max photos or videos.',
            'media.*.mimes' => 'Photos must be JPG, PNG, or WebP; videos must be MP4 or MOV.',
            'before_photo.prohibited' => 'Before photos are for clean-up posts.',
            'before_photo.image' => 'The before photo must be a photo.',
            'before_photo.mimes' => 'Photos must be JPG, PNG, or WebP images.',
            'before_photo.max' => 'The before photo must be '.$this->size((int) config('ecomap.gallery.max_image_kilobytes', 5120)).' or smaller.',
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                $videos = array_filter((array) $this->file('media', []), fn ($file) => $file instanceof UploadedFile && $this->isVideo($file));

                if (count($videos) > 1) {
                    $validator->errors()->add('media', 'Add one video at most.');
                }

                if ($videos !== [] && $this->input('kind') === GalleryPostKind::ContestEntry->value) {
                    $validator->errors()->add('media', 'Photo contests take photos only.');
                }

                if ($this->hasFile('video_poster') && $videos === []) {
                    $validator->errors()->add('video_poster', 'A video still goes with a video.');
                }
            },
        ];
    }

    /**
     * @return array{kind: string, author_type: string, municipality_id: int, barangay_id: int|null, challenge_id: int|null, title: string, caption: string|null, location_name: string|null}
     */
    public function postAttributes(): array
    {
        /** @var User $user */
        $user = $this->user();
        $as = $this->authorType();

        return [
            'kind' => $this->string('kind')->toString(),
            'author_type' => $as->value,
            'municipality_id' => (int) $this->municipalityId(),
            'barangay_id' => $this->filled('barangay_id')
                ? $this->integer('barangay_id')
                : ($as === GalleryAuthorType::Resident ? $user->barangay_id : null),
            'challenge_id' => $this->filled('challenge_id') ? $this->integer('challenge_id') : null,
            'title' => $this->string('title')->trim()->toString(),
            'caption' => $this->filled('caption') ? $this->string('caption')->trim()->toString() : null,
            'location_name' => $this->filled('location_name') ? $this->string('location_name')->trim()->toString() : null,
        ];
    }

    /**
     * @return list<UploadedFile>
     */
    public function mediaFiles(): array
    {
        return array_values(array_filter((array) $this->file('media', []), fn ($file) => $file instanceof UploadedFile));
    }

    private function authorType(): GalleryAuthorType
    {
        return GalleryAuthorType::tryFrom($this->string('author_type', GalleryAuthorType::Resident->value)->toString()) ?? GalleryAuthorType::Resident;
    }

    /**
     * Residents post in their own municipality and barangay officials in
     * their barangay's; MENRO personnel choose one they work in.
     */
    private function municipalityId(): ?int
    {
        /** @var User|null $user (absent while the API documentation is generated) */
        $user = $this->user();

        return match ($this->authorType()) {
            GalleryAuthorType::Resident => $user?->municipality_id,
            GalleryAuthorType::Barangay => $this->filled('barangay_id')
                ? Barangay::query()->whereKey($this->integer('barangay_id'))->value('municipality_id')
                : null,
            GalleryAuthorType::Menro => $this->filled('municipality_id') ? $this->integer('municipality_id') : null,
        };
    }

    /**
     * Photos and videos have different size limits.
     */
    private function sizeRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (! $value instanceof UploadedFile) {
                return;
            }

            $video = $this->isVideo($value);
            $limit = (int) config($video ? 'ecomap.gallery.max_video_kilobytes' : 'ecomap.gallery.max_image_kilobytes', 5120);

            if ($value->getSize() > $limit * 1024) {
                $fail(sprintf('Each %s must be %s or smaller.', $video ? 'video' : 'photo', $this->size($limit)));
            }
        };
    }

    private function isVideo(UploadedFile $file): bool
    {
        return GalleryMediaStorage::isVideo($file);
    }

    private function size(int $kilobytes): string
    {
        return $kilobytes >= 1024 && $kilobytes % 1024 === 0 ? ($kilobytes / 1024).' MB' : $kilobytes.' KB';
    }
}
