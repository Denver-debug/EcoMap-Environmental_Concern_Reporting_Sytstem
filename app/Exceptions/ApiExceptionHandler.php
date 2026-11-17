<?php

namespace App\Exceptions;

use App\Traits\ApiResponses;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * One place that turns API exceptions into JSON. Every error keeps the
 * shape the SPA reads: {"message": "..."}, plus {"errors": {field: [...]}}
 * for validation failures. Exceptions without a handler here fall through
 * to Laravel's renderer, which never reveals internals while APP_DEBUG is
 * off.
 *
 * Laravel converts ModelNotFoundException to NotFoundHttpException and
 * AuthorizationException to AccessDeniedHttpException before this runs.
 */
class ApiExceptionHandler
{
    use ApiResponses;

    /**
     * Which method answers which exception.
     *
     * @var array<class-string<Throwable>, string>
     */
    protected array $apiHandlers = [
        ValidationException::class => 'handleValidation',
        AuthenticationException::class => 'handleAuthentication',
        AccessDeniedHttpException::class => 'handleAccessDenied',
        NotFoundHttpException::class => 'handleNotFound',
    ];

    public function render(Throwable $exception): ?Response
    {
        foreach ($this->apiHandlers as $class => $method) {
            if ($exception instanceof $class) {
                return $this->{$method}($exception);
            }
        }

        return null;
    }

    /**
     * 422: every invalid field with its messages.
     */
    protected function handleValidation(ValidationException $exception): Response
    {
        return $exception->response ?? $this->error($exception->getMessage(), $exception->status, $exception->errors());
    }

    /**
     * 401: no session, or it has ended.
     */
    protected function handleAuthentication(AuthenticationException $exception): JsonResponse
    {
        return $this->error($exception->getMessage(), 401);
    }

    /**
     * 403: signed in, but a policy or gate said no. The policy's own message
     * is kept ("You do not manage this municipality.").
     */
    protected function handleAccessDenied(AccessDeniedHttpException $exception): JsonResponse
    {
        return $this->error($exception->getMessage(), 403, headers: $exception->getHeaders());
    }

    /**
     * 404: an unknown URL, a missing record, or one outside the user's
     * jurisdiction. The body is the same in every case, so it never reveals
     * model names or whether a record exists.
     */
    protected function handleNotFound(NotFoundHttpException $exception): JsonResponse
    {
        return $this->error('Not found.', 404, headers: $exception->getHeaders());
    }
}
