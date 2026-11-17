<?php

namespace App\Http\Requests\Api\V1;

use App\Services\RecentAuthentication;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Base class for every version 1 Form Request. Access is denied by default
 * (least privilege): each request states who may send it, so a request
 * that forgets to fails closed with 403 instead of running for anyone.
 *
 * Sensitive requests also return true from requiresRecentConfirmation().
 * That is checked after authorization and before validation, so someone
 * without access gets 403 and a signed-in user gets 423 ("confirm it is
 * you") without first fixing form errors.
 */
abstract class ApiRequest extends FormRequest
{
    public function authorize(): Response|bool
    {
        return false;
    }

    protected function requiresRecentConfirmation(): bool
    {
        return false;
    }

    protected function passesAuthorization()
    {
        $passes = parent::passesAuthorization();

        if ($passes && $this->requiresRecentConfirmation()) {
            app(RecentAuthentication::class)->ensure($this);
        }

        return $passes;
    }
}
