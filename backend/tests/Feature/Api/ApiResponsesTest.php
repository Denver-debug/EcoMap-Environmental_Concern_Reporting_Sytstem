<?php

use App\Traits\ApiResponses;
use Illuminate\Http\JsonResponse;

function responder(): object
{
    return new class
    {
        use ApiResponses {
            ok as public;
            error as public;
            notAuthorized as public;
        }
    };
}

it('wraps successful responses with data, message, and status', function () {
    $response = responder()->ok('Saved', ['id' => 1]);

    expect($response)->toBeInstanceOf(JsonResponse::class)
        ->and($response->getStatusCode())->toBe(200)
        ->and($response->getData(true))->toBe(['data' => ['id' => 1], 'message' => 'Saved', 'status' => 200]);
});

it('keeps the message-only error shape the SPA reads', function () {
    $response = responder()->error('This feature is turned off.', 404);

    expect($response->getStatusCode())->toBe(404)
        ->and($response->getData(true))->toBe(['message' => 'This feature is turned off.']);
});

it('adds field errors and headers when given', function () {
    $response = responder()->error('Too many attempts.', 429, ['email' => ['Slow down.']], ['Retry-After' => '60']);

    expect($response->getData(true))->toBe(['message' => 'Too many attempts.', 'errors' => ['email' => ['Slow down.']]])
        ->and($response->headers->get('Retry-After'))->toBe('60');
});

it('answers 403 for actions the user may not perform', function () {
    $response = responder()->notAuthorized();

    expect($response->getStatusCode())->toBe(403)
        ->and($response->getData(true))->toBe(['message' => 'This action is unauthorized.']);
});
