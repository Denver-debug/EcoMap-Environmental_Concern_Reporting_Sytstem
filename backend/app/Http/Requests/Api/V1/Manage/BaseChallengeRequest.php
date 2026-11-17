<?php

namespace App\Http\Requests\Api\V1\Manage;

use App\Enums\ChallengeMetric;
use App\Enums\ChallengeScope;
use App\Enums\ChallengeType;
use App\Enums\ScoringMethod;
use App\Http\Requests\Api\V1\ApiRequest;
use App\Models\Challenge;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Validation and scope authorization shared by creating and replacing
 * challenges. Every field is validated on the server.
 */
abstract class BaseChallengeRequest extends ApiRequest
{
    public function authorize(): bool
    {
        /** @var User $user */
        $user = $this->user();

        // Only challenge administrators reach validation at all.
        if (! $user->can('viewAny', Challenge::class)) {
            return false;
        }

        $scope = ChallengeScope::tryFrom($this->string('scope')->toString());

        // Without a valid scope the validator reports the error instead.
        return $scope === null
            || $user->can('create', [Challenge::class, $scope, $this->filled('municipality_id') ? $this->integer('municipality_id') : null]);
    }

    /**
     * Rules for the end of the challenge.
     *
     * @return list<string>
     */
    abstract protected function endsAtRules(): array;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $scope = $this->string('scope')->toString();

        return [
            'title' => ['required', 'string', 'max:160'],
            'description' => ['required', 'string', 'max:5000'],
            'instructions' => ['nullable', 'string', 'max:5000'],
            'type' => ['required', Rule::enum(ChallengeType::class)],
            'scope' => ['required', Rule::enum(ChallengeScope::class)],
            'municipality_id' => [
                Rule::requiredIf($scope !== ChallengeScope::Platform->value),
                'nullable',
                'integer',
                Rule::exists('municipalities', 'id')->where('is_active', true),
            ],
            'barangay_ids' => [Rule::requiredIf($scope === ChallengeScope::Barangay->value), 'nullable', 'array', 'max:100'],
            'barangay_ids.*' => [
                'integer',
                'distinct',
                Rule::exists('barangays', 'id')->where('municipality_id', $this->integer('municipality_id'))->where('is_active', true),
            ],
            'category_ids' => ['nullable', 'array', 'max:50'],
            'category_ids.*' => ['integer', 'distinct', Rule::exists('concern_categories', 'id')->where('is_active', true)],
            'starts_at' => ['required', 'date'],
            'ends_at' => $this->endsAtRules(),
            'requires_enrollment' => ['required', 'boolean'],
            'metric' => ['required', Rule::enum(ChallengeMetric::class)],
            'target_value' => ['required', 'integer', 'min:1', 'max:1000'],
            'scoring_method' => ['required', Rule::enum(ScoringMethod::class)],
            'reward_points' => ['required', 'integer', 'min:0', 'max:1000'],
            'reward_badge_id' => ['nullable', 'integer', Rule::exists('badges', 'id')->where('is_active', true)],
            'max_rewarded_participants' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'per_user_daily_cap' => ['nullable', 'integer', 'min:1', 'max:50'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'municipality_id.required' => 'Choose the municipality this challenge belongs to.',
            'barangay_ids.required' => 'Choose at least one barangay for a barangay challenge.',
            'barangay_ids.*.exists' => 'Every barangay must belong to the selected municipality.',
            'ends_at.after' => 'The end must be after the start and in the future.',
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($this->input('scoring_method') === ScoringMethod::RankedBarangay->value
                    && $this->input('scope') === ChallengeScope::Platform->value) {
                    $validator->errors()->add('scoring_method', 'Barangay rankings need a municipality or barangay scope.');
                }
            },
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function challengeAttributes(): array
    {
        return $this->safe()->except(['barangay_ids', 'category_ids']);
    }

    /**
     * @return list<int>
     */
    public function barangayIds(): array
    {
        return array_values(array_map('intval', (array) $this->input('barangay_ids', [])));
    }

    /**
     * @return list<int>
     */
    public function categoryIds(): array
    {
        return array_values(array_map('intval', (array) $this->input('category_ids', [])));
    }
}
