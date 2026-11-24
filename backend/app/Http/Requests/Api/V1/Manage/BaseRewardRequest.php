<?php

namespace App\Http\Requests\Api\V1\Manage;

use App\Enums\RewardKind;
use App\Http\Requests\Api\V1\ApiRequest;
use App\Models\Reward;
use App\Models\User;
use App\Support\EcoLevel;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * Validation and municipality authorization shared by creating and
 * replacing rewards.
 */
abstract class BaseRewardRequest extends ApiRequest
{
    public function authorize(): bool
    {
        /** @var User $user */
        $user = $this->user();

        if (! $user->can('viewAny', Reward::class)) {
            return false;
        }

        // Without a municipality the validator reports the error instead.
        return ! $this->filled('municipality_id')
            || $user->can('create', [Reward::class, $this->integer('municipality_id')]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:120'],
            'description' => ['required', 'string', 'max:2000'],
            'kind' => ['required', Rule::enum(RewardKind::class)],
            'municipality_id' => ['required', 'integer', Rule::exists('municipalities', 'id')->where('is_active', true)],
            'cost' => ['required', 'integer', 'min:1', 'max:'.(int) config('ecomap.rewards.max_cost', 100000)],
            'min_level' => ['required', 'integer', 'min:1', 'max:'.count(EcoLevel::LEVELS)],
            'stock' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'per_user_limit' => ['nullable', 'integer', 'min:1', 'max:100'],
            'claim_instructions' => ['required', 'string', 'max:1000'],
            'is_active' => ['required', 'boolean'],
            'available_until' => $this->availableUntilRules(),
        ];
    }

    /**
     * @return list<string>
     */
    protected function availableUntilRules(): array
    {
        return ['nullable', 'date'];
    }

    /**
     * @return array<string, mixed>
     */
    public function rewardAttributes(): array
    {
        return $this->validated();
    }
}
