<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\V1\Admin\ResetSystemSettingsRequest;
use App\Http\Requests\Api\V1\Admin\UpdateSystemSettingsRequest;
use App\Models\User;
use App\Permissions\V1\Abilities;
use App\Services\SystemSettings;
use App\Support\SettingsRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Arr;

/**
 * @group Administration
 *
 * Platform settings for system administrators: branding, theme, maps,
 * report rules, feature switches, and notices. Every change is audited.
 */
class SettingsController extends ApiController
{
    public function show(SystemSettings $settings): JsonResponse
    {
        $this->authorize(Abilities::ManagePlatform);

        return response()->json(['data' => $this->present($settings)]);
    }

    public function update(UpdateSystemSettingsRequest $request, SystemSettings $settings): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $changed = $settings->update($request->settings(), $actor);

        return response()->json(['data' => $this->present($settings), 'meta' => ['changed' => $changed]]);
    }

    public function reset(ResetSystemSettingsRequest $request, SystemSettings $settings): JsonResponse
    {
        $validated = $request->validated();

        /** @var User $actor */
        $actor = $request->user();
        $changed = $settings->reset($validated['group'], $actor);

        return response()->json(['data' => $this->present($settings), 'meta' => ['changed' => $changed]]);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(SystemSettings $settings): array
    {
        $values = [];
        $defaults = [];

        foreach (SettingsRegistry::editableKeys() as $key) {
            Arr::set($values, $key, $settings->get($key));
            Arr::set($defaults, $key, SettingsRegistry::definition($key)['default']);
        }

        $public = $settings->public();

        return [
            'values' => $values,
            'defaults' => $defaults,
            'theme_defaults' => SettingsRegistry::THEME_DEFAULTS,
            'assets' => $public['branding']['assets'],
            'changes' => $settings->changeLog(),
            'services' => [
                'layers' => array_column($public['map']['layers'], 'id'),
                'three_d_configured' => $public['map']['three_d'] !== null,
                'routing_driver' => config('ecomap.routing.driver'),
                'routing_available' => $settings->routingAvailable(),
                'geocoding_available' => $settings->geocodingAvailable(),
            ],
        ];
    }
}
