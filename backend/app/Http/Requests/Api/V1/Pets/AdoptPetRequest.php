<?php

namespace App\Http\Requests\Api\V1\Pets;

use App\Http\Requests\Api\V1\ApiRequest;
use App\Support\PetCatalog;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * Validates POST /pet: the new pet's name, species, and coat.
 */
class AdoptPetRequest extends ApiRequest
{
    /**
     * Any signed-in user may adopt one pet for their own account.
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
            'name' => self::nameRules(),
            'species' => ['required', 'string', Rule::in(array_keys(PetCatalog::SPECIES))],
            'coat' => ['required', 'string', Rule::in(array_keys(PetCatalog::COATS))],
        ];
    }

    /**
     * A pet's name, also used when renaming: letters, numbers, spaces,
     * apostrophes, dots, and hyphens, starting with a letter or number.
     *
     * @return list<string>
     */
    public static function nameRules(): array
    {
        return ['required', 'string', 'min:1', 'max:24', "regex:/^[\\pL\\pN][\\pL\\pN '.\\-]*$/u"];
    }
}
