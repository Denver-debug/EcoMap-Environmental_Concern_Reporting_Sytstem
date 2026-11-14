<?php

namespace App\Http\Requests\Api\V1\Admin;

use App\Http\Requests\Api\V1\ApiRequest;
use App\Permissions\V1\Abilities;
use App\Services\SystemSettings;
use App\Support\ColorContrast;
use App\Support\SettingsRegistry;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

/**
 * A partial settings change, sent nested as the registry names it, e.g.
 * {"branding": {"name": "..."}, "theme": {"primary": "#0a7a55"}}.
 * Keys the registry does not list as editable are ignored.
 */
class UpdateSystemSettingsRequest extends ApiRequest
{
    /**
     * Colour pairs that must stay readable (WCAG AA, 4.5:1), as
     * [foreground, background, field to report, description].
     *
     * @var list<array{0: string, 1: string, 2: string, 3: string}>
     */
    private const CONTRAST_PAIRS = [
        ['text', 'background', 'theme.text', 'Text on the page background'],
        ['text', 'surface', 'theme.text', 'Text on cards'],
        ['muted', 'surface', 'theme.muted', 'Secondary text on cards'],
        ['link', 'surface', 'theme.link', 'Links on cards'],
        ['danger', 'surface', 'theme.danger', 'Error messages on cards'],
    ];

    public function authorize(): bool
    {
        return Gate::allows(Abilities::ManagePlatform);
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
        $rules = [];

        foreach (SettingsRegistry::editableKeys() as $key) {
            $rules[$key] = ['sometimes', ...SettingsRegistry::definition($key)['rules']];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'theme.*.regex' => 'Use a six-digit hex colour such as #05825a.',
            'branding.contact_phone.regex' => 'Use digits, spaces, +, -, and parentheses only.',
        ];
    }

    /**
     * The validated changes, flattened to registry keys.
     *
     * @return array<string, mixed>
     */
    public function settings(): array
    {
        return array_intersect_key(Arr::dot($this->validated()), array_flip(SettingsRegistry::editableKeys()));
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $current = app(SystemSettings::class)->all();
                $incoming = $this->settings();
                $value = fn (string $key) => array_key_exists($key, $incoming) ? $incoming[$key] : $current[$key];

                $this->checkContrast($validator, $value);

                if ($value('announcement.enabled') && blank($value('announcement.message'))) {
                    $validator->errors()->add('announcement.message', 'Write the announcement before turning it on.');
                }
            },
        ];
    }

    /**
     * @param  callable(string): mixed  $value
     */
    private function checkContrast(Validator $validator, callable $value): void
    {
        $color = fn (string $name) => strtolower((string) ($value("theme.{$name}") ?? SettingsRegistry::THEME_DEFAULTS[$name]));
        $failed = [];

        foreach (self::CONTRAST_PAIRS as [$foreground, $background, $field, $description]) {
            $ratio = ColorContrast::ratio($color($foreground), $color($background));

            if ($ratio < ColorContrast::TEXT_MINIMUM && ! isset($failed[$field])) {
                $failed[$field] = true;
                $validator->errors()->add($field, sprintf('%s would be hard to read (contrast %.1f:1, needs at least 4.5:1).', $description, $ratio));
            }
        }

        // Buttons use whichever of white or dark text reads better on the primary colour.
        $primary = $color('primary');
        $buttonText = ColorContrast::readableTextOn($primary);
        if (ColorContrast::ratio($primary, $buttonText) < ColorContrast::TEXT_MINIMUM) {
            $validator->errors()->add('theme.primary', sprintf('Button labels would be hard to read on this colour (best contrast %.1f:1, needs 4.5:1). Choose a darker or lighter shade.', ColorContrast::ratio($primary, $buttonText)));
        }

        // Navigation text is white on the secondary colour.
        $secondary = $color('secondary');
        if (ColorContrast::ratio($secondary, '#ffffff') < ColorContrast::TEXT_MINIMUM) {
            $validator->errors()->add('theme.secondary', sprintf('White navigation text would be hard to read on this colour (contrast %.1f:1, needs 4.5:1). Choose a darker shade.', ColorContrast::ratio($secondary, '#ffffff')));
        }
    }
}
