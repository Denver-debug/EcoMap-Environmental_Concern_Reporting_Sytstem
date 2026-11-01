<?php

use Knuckles\Scribe\Extracting\Strategies\Responses\ResponseCalls;

/*
| Scribe documents version 1 only and never touches a database while it
| generates: no response calls, and example models are made, not saved.
*/

it('documents the version 1 routes', function () {
    expect(config('scribe.routes.0.match.prefixes'))->toBe(['api/v1/*'])
        ->and(config('scribe.type'))->toBe('static');
});

it('never sends requests or reads models while generating', function () {
    $responseStrategies = array_map(
        fn (array|string $strategy) => is_array($strategy) ? $strategy[0] : $strategy,
        config('scribe.strategies.responses'),
    );

    expect($responseStrategies)->not->toContain(ResponseCalls::class)
        ->and(config('scribe.examples.models_source'))->toBe(['factoryMake']);
});

it('describes the Sanctum session authentication', function () {
    expect(config('scribe.auth.enabled'))->toBeTrue()
        ->and(config('scribe.auth.name'))->toBe('X-XSRF-TOKEN')
        ->and(config('scribe.try_it_out.use_csrf'))->toBeTrue();
});

it('ships the generated documentation', function () {
    expect(public_path('docs/index.html'))->toBeFile()
        ->and(public_path('docs/openapi.yaml'))->toBeFile()
        ->and(public_path('docs/collection.json'))->toBeFile();
});
