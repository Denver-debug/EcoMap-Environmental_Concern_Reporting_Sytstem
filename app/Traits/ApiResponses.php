<?php

namespace App\Traits;

use Illuminate\Http\JsonResponse;

/**
 * JSON response helpers shared by controllers, middleware, and the API
 * exception handler. Error bodies keep the shape the SPA reads:
 * {"message": "..."} plus, for validation failures, {"errors": {field: [...]}}.
 */
trait ApiResponses
{
    /**
     * 200 OK with a message and optional data.
     */
    protected function ok(string $message, mixed $data = null): JsonResponse
    {
        return $this->success($message, $data, 200);
    }

    protected function success(string $message, mixed $data = null, int $statusCode = 200): JsonResponse
    {
        return response()->json([
            'data' => $data,
            'message' => $message,
            'status' => $statusCode,
        ], $statusCode);
    }

    /**
     * An error with a message, or with field errors keyed by input name.
     *
     * @param  array<string, list<string>>  $errors
     * @param  array<string, string>  $headers
     */
    protected function error(string $message, int $statusCode, array $errors = [], array $headers = []): JsonResponse
    {
        $body = ['message' => $message];

        if ($errors !== []) {
            $body['errors'] = $errors;
        }

        return response()->json($body, $statusCode, $headers);
    }

    /**
     * 403 Forbidden: signed in, but not allowed.
     */
    protected function notAuthorized(string $message = 'This action is unauthorized.'): JsonResponse
    {
        return $this->error($message, 403);
    }
}
