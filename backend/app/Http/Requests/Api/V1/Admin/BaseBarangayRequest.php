<?php

namespace App\Http\Requests\Api\V1\Admin;

use App\Http\Requests\Api\V1\ApiRequest;
use App\Models\Barangay;
use App\Models\Municipality;
use App\Models\User;
use App\Services\Jurisdiction;
use Illuminate\Auth\Access\Response;

/**
 * Barangays are managed by system administrators and by the MENRO
 * administrators of their municipality.
 */
abstract class BaseBarangayRequest extends ApiRequest
{
    public function authorize(): Response
    {
        /** @var User $user */
        $user = $this->user();

        return app(Jurisdiction::class)->managesMunicipality($user, $this->municipalityId())
            ? Response::allow()
            : Response::deny('You do not manage this municipality.');
    }

    /**
     * The municipality from the URL: /municipalities/{municipality}/barangays or /barangays/{barangay}.
     */
    protected function municipalityId(): int
    {
        $barangay = $this->route('barangay');
        $municipality = $this->route('municipality');

        return match (true) {
            $barangay instanceof Barangay => $barangay->municipality_id,
            $municipality instanceof Municipality => $municipality->id,
            default => 0,
        };
    }
}
