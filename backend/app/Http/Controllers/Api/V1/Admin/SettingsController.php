<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\UpdateSystemSettingsRequest;
use App\Models\User;
use App\Services\SystemSettings;
use App\Support\SettingsRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Platform settings for system administrators: branding, theme, maps,
 * report rules, feature switches, and notices. Every change is audited.
 */
class SettingsController extends Controller
{
    public function show(SystemSettings $settings): JsonResponse
    {
        Gate::authorize('manage-platform');

        return response()->json(['data' => $this->present($settings)]);
    }

    public function update(UpdateSystemSettingsRequest $request, SystemSettings $settings): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $changed = $settings->update($request->settings(), $actor);

        return response()->json(['data' => $this->present($settings), 'meta' => ['changed' => $changed]]);
    }

    public function reset(Request $request, SystemSettings $settings): JsonResponse
    {
        Gate::authorize('manage-platform');
        $validated = $request->validate(['group' => ['required', Rule::in(SettingsRegistry::groups())]]);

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
