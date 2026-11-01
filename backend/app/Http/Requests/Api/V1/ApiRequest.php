<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Base class for every version 1 Form Request. Access is denied by default
 * (least privilege): each request states who may send it, so a request
 * that forgets to fails closed with 403 instead of running for anyone.
 */
abstract class ApiRequest extends FormRequest
{
    public function authorize(): Response|bool
    {
        return false;
    }
}
