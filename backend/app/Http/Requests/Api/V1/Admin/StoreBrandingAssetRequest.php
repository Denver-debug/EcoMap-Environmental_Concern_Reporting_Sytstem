<?php

namespace App\Http\Requests\Api\V1\Admin;

use App\Http\Requests\Api\V1\ApiRequest;
use App\Permissions\V1\Abilities;
use App\Support\SettingsRegistry;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Gate;

/**
 * Validates POST /admin/settings/assets/{slot}. Raster images only: SVG can
 * carry scripts, so it is refused.
 */
class StoreBrandingAssetRequest extends ApiRequest
{
    public function authorize(): bool
    {
        Gate::authorize(Abilities::ManagePlatform);
        abort_unless(in_array($this->route('slot'), SettingsRegistry::ASSET_SLOTS, true), 404);

        return true;
    }

    /**
     * Accounts, roles, and platform settings: a recent sign-in or password confirmation is needed.
     */
    protected function requiresRecentConfirmation(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'file' => [
                'required',
                'file',
                'image',
                $this->isFavicon() ? 'mimes:png,webp' : 'mimes:png,jpg,jpeg,webp',
                'max:2048',
                $this->isFavicon() ? 'dimensions:min_width=32,min_height=32,max_width=2048,max_height=2048,ratio=1' : 'dimensions:min_width=32,min_height=32,max_width=4096,max_height=4096',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.mimes' => $this->isFavicon() ? 'The favicon must be a PNG or WebP image.' : 'Logos must be PNG, JPG, or WebP images. SVG is not accepted.',
            'file.max' => 'The image must be 2 MB or smaller.',
            'file.dimensions' => $this->isFavicon() ? 'The favicon must be square and at least 32 × 32 pixels.' : 'The image must be between 32 and 4096 pixels on each side.',
        ];
    }

    private function isFavicon(): bool
    {
        return $this->route('slot') === 'favicon';
    }
}
