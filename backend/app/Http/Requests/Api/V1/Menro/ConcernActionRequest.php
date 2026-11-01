<?php

namespace App\Http\Requests\Api\V1\Menro;

use App\Models\EnvironmentalConcern;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Shared by the MENRO actions on one report. A report outside the user's
 * jurisdiction answers 404 before anything is validated, so its existence
 * is never revealed; then the action's policy ability is checked.
 */
abstract class ConcernActionRequest extends FormRequest
{
    /**
     * EnvironmentalConcernPolicy ability checked before validation, or null
     * when it depends on the validated input.
     */
    protected ?string $ability = null;

    public function authorize(): Response
    {
        abort_unless(Gate::allows('view', $this->concern()), 404);

        return $this->ability === null ? Response::allow() : Gate::inspect($this->ability, $this->concern());
    }

    public function concern(): EnvironmentalConcern
    {
        $concern = $this->route('concern');
        abort_unless($concern instanceof EnvironmentalConcern, 404);

        return $concern;
    }
}
