<?php

use App\Models\User;

it('sends baseline security headers on API responses', function (string $prefix) {
    $this->getJson("{$prefix}/health")
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeaderMissing('Strict-Transport-Security');
})->with(['/api', '/api/v1']);

it('sends them on error responses too', function () {
    $this->actingAs(User::factory()->create())
        ->getJson('/api/reports/999999')
        ->assertNotFound()
        ->assertHeader('X-Frame-Options', 'DENY');
});

it('asks browsers to keep using HTTPS only on secure requests', function () {
    $this->getJson('https://localhost/api/health')
        ->assertOk()
        ->assertHeader('Strict-Transport-Security', 'max-age=31536000');
});
