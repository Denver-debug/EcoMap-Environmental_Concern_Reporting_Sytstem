<?php

namespace App\Http\Requests\Api\V1\Pets;

use App\Http\Requests\Api\V1\ApiRequest;
use App\Support\PetCatalog;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * Validates PATCH /pet: any of name, species (one the owner has unlocked),
 * coat, the outfit in each slot (null takes it off), and whether the pet
 * follows the owner around the app.
 */
class UpdatePetRequest extends ApiRequest
{
    /**
     * The owner changes their own pet; the controller finds it.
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
        $outfitsFor = fn (string $slot) => array_keys(array_filter(PetCatalog::OUTFITS, fn (array $outfit) => $outfit['slot'] === $slot));

        return [
            'name' => ['sometimes', ...AdoptPetRequest::nameRules()],
            'species' => ['sometimes', 'required', 'string', Rule::in(array_keys(PetCatalog::SPECIES))],
            'coat' => ['sometimes', 'required', 'string', Rule::in(array_keys(PetCatalog::COATS))],
            'hat' => ['sometimes', 'nullable', 'string', Rule::in($outfitsFor('hat'))],
            'neck' => ['sometimes', 'nullable', 'string', Rule::in($outfitsFor('neck'))],
            'show_companion' => ['sometimes', 'required', 'boolean'],
        ];
    }
}
