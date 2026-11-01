<?php

namespace App\Http\Requests\Api\V1\Menro;

use App\Http\Requests\Api\V1\ApiRequest;
use App\Models\EnvironmentalConcern;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Shared by the MENRO actions on one report. A report outside the user's
 * jurisdiction answers 404 before anything is validated, so its existence
 * is never revealed; then the action's policy ability is checked.
 */
abstract class ConcernActionRequest extends ApiRequest
{
    /**
     * EnvironmentalConcernPolicy ability checked before validation, or null
     * when it depends on the validated input; the controller then checks the
     * exact ability, and the user must already hold one of them.
     */
    protected ?string $ability = null;

    public function authorize(): Response
    {
        abort_unless(Gate::allows('view', $this->concern()), 404);

        if ($this->ability === null) {
            return Gate::any(['manage', 'respond'], $this->concern()) ? Response::allow() : Response::deny();
        }

        return Gate::inspect($this->ability, $this->concern());
    }

    public function concern(): EnvironmentalConcern
    {
        $concern = $this->route('concern');
        abort_unless($concern instanceof EnvironmentalConcern, 404);

        return $concern;
    }
}
