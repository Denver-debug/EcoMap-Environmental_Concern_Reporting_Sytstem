<?php

namespace Tests\Support;

use Illuminate\Testing\TestResponse;

/**
 * Sends requests the way the SPA does: with its Referer, so Sanctum starts
 * a session, and with the session cookie from the previous response, so
 * sign-in state travels between requests like in a real browser. The
 * in-memory guard is forgotten before each request, as a fresh server
 * request would.
 */
final class SpaBrowser
{
    private ?string $cookie = null;

    public function get(string $uri): TestResponse
    {
        return $this->send('GET', $uri);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function post(string $uri, array $data = []): TestResponse
    {
        return $this->send('POST', $uri, $data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function put(string $uri, array $data = []): TestResponse
    {
        return $this->send('PUT', $uri, $data);
    }

    public function delete(string $uri): TestResponse
    {
        return $this->send('DELETE', $uri);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function send(string $method, string $uri, array $data = []): TestResponse
    {
        app('auth')->forgetGuards();

        // JSON test requests send cookies only "with credentials", like fetch().
        $test = test()->withHeaders(spaHeaders())->withCredentials();

        if ($this->cookie !== null) {
            $test = $test->withCookie((string) config('session.cookie'), $this->cookie);
        }

        $response = $test->json($method, $uri, $data);
        $this->cookie = $response->getCookie((string) config('session.cookie'))?->getValue() ?? $this->cookie;

        return $response;
    }

    public function sessionId(): ?string
    {
        return $this->cookie;
    }
}
