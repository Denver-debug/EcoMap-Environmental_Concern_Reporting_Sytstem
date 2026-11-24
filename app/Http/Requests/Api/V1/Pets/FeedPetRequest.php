<?php

namespace App\Http\Requests\Api\V1\Pets;

use App\Http\Requests\Api\V1\ApiRequest;
use App\Support\PetCatalog;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * Validates POST /pet/feed: which food to buy with EcoPoints.
 */
class FeedPetRequest extends ApiRequest
{
    /**
     * The owner feeds their own pet; the controller finds it.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'food' => ['required', 'string', Rule::in(array_keys(PetCatalog::FOODS))],
        ];
    }
}
