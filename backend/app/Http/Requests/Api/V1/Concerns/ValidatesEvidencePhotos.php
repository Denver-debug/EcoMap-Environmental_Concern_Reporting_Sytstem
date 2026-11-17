<?php

namespace App\Http\Requests\Api\V1\Concerns;

trait ValidatesEvidencePhotos
{
    /**
     * Rules for an optional or required list of evidence photos. Limits
     * default to the server configuration; community report submission
     * passes the administrator's (equal or stricter) settings.
     *
     * @return array<string, array<int, string>>
     */
    protected function photoRules(bool $required = false, ?int $maxFiles = null, ?int $maxKilobytes = null): array
    {
        $maxFiles ??= (int) config('ecomap.evidence.max_files', 5);
        $maxKilobytes ??= (int) config('ecomap.evidence.max_kilobytes', 5120);
        $mimes = implode(',', (array) config('ecomap.evidence.mimes', ['jpg', 'jpeg', 'png', 'webp']));

        return [
            'photos' => [$required ? 'required' : 'nullable', 'array', 'max:'.$maxFiles],
            'photos.*' => ['file', 'image', 'mimes:'.$mimes, 'max:'.$maxKilobytes],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function photoMessages(?int $maxKilobytes = null): array
    {
        $maxKilobytes ??= (int) config('ecomap.evidence.max_kilobytes', 5120);
        $size = $maxKilobytes >= 1024 && $maxKilobytes % 1024 === 0
            ? ($maxKilobytes / 1024).' MB'
            : $maxKilobytes.' KB';

        return [
            'photos.max' => 'Attach up to :max photos.',
            'photos.*.image' => 'Each attachment must be a photo.',
            'photos.*.mimes' => 'Photos must be JPG, PNG, or WebP images.',
            'photos.*.max' => "Each photo must be {$size} or smaller.",
        ];
    }
}
