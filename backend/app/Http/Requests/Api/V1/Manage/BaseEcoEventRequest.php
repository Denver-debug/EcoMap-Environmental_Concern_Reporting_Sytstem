<?php

namespace App\Http\Requests\Api\V1\Manage;

use App\Enums\EcoEventType;
use App\Http\Requests\Api\V1\ApiRequest;
use App\Models\EcoEvent;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * Validation and municipality authorization shared by creating and
 * replacing eco events.
 */
abstract class BaseEcoEventRequest extends ApiRequest
{
    public function authorize(): bool
    {
        /** @var User $user */
        $user = $this->user();

        if (! $user->can('viewAny', EcoEvent::class)) {
            return false;
        }

        // Without a municipality the validator reports the error instead.
        return ! $this->filled('municipality_id')
            || $user->can('create', [EcoEvent::class, $this->integer('municipality_id')]);
    }

    /**
     * Rules for the end of the event.
     *
     * @return list<string>
     */
    abstract protected function endsAtRules(): array;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:160'],
            'description' => ['required', 'string', 'max:5000'],
            'type' => ['required', Rule::enum(EcoEventType::class)],
            'municipality_id' => ['required', 'integer', Rule::exists('municipalities', 'id')->where('is_active', true)],
            'barangay_id' => [
                'nullable',
                'integer',
                Rule::exists('barangays', 'id')->where('municipality_id', $this->integer('municipality_id'))->where('is_active', true),
            ],
            'location_name' => ['required', 'string', 'max:200'],
            'latitude' => ['nullable', 'required_with:longitude', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'required_with:latitude', 'numeric', 'between:-180,180'],
            'starts_at' => ['required', 'date'],
            'ends_at' => $this->endsAtRules(),
            'capacity' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'points' => ['required', 'integer', 'min:0', 'max:'.(int) config('ecomap.events.max_points', 200)],
            'what_to_bring' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'barangay_id.exists' => 'The barangay must belong to the selected municipality.',
            'ends_at.after' => 'The end must be after the start and in the future.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function eventAttributes(): array
    {
        return $this->validated();
    }
}
