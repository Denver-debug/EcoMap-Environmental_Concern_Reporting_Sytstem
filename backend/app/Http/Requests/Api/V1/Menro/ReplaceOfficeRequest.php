<?php

namespace App\Http\Requests\Api\V1\Menro;

use App\Http\Controllers\Concerns\ResolvesMunicipality;
use App\Models\Municipality;
use App\Models\User;
use App\Permissions\V1\Abilities;
use App\Services\Jurisdiction;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Validates PUT /menro/office: the contact details of the MENRO office of
 * a municipality the administrator manages.
 */
class ReplaceOfficeRequest extends FormRequest
{
    use ResolvesMunicipality;

    private ?Municipality $municipality = null;

    public function authorize(Jurisdiction $jurisdiction): bool
    {
        Gate::authorize(Abilities::ManageOffice);

        /** @var User $user */
        $user = $this->user();
        $this->municipality = $this->resolveMunicipality($this, $jurisdiction->managedMunicipalityIds($user));

        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:160'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * The municipality whose office is being changed, resolved during authorization.
     */
    public function municipality(): Municipality
    {
        abort_if($this->municipality === null, 403, 'You do not have access to this municipality.');

        return $this->municipality;
    }
}
