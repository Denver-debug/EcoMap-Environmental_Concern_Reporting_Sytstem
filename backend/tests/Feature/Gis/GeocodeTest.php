<?php

use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    ['municipality' => $this->municipality] = createTenant();
    $this->resident = User::factory()->community($this->municipality)->create();
    config(['ecomap.geocoding.driver' => 'nominatim', 'ecomap.geocoding.url' => 'https://nominatim.test']);
});

it('returns a short readable place name from Nominatim', function () {
    Http::fake(['nominatim.test/*' => Http::response([
        'display_name' => 'Rizal Street, Poblacion, Gloria, Oriental Mindoro, Mimaropa, 5209, Philippines',
        'address' => ['road' => 'Rizal Street', 'village' => 'Poblacion', 'town' => 'Gloria', 'state' => 'Oriental Mindoro', 'postcode' => '5209', 'country' => 'Philippines'],
    ])]);

    $this->actingAs($this->resident)
        ->getJson(route('api.geocode.reverse', ['lat' => 12.9731, 'lng' => 121.479]))
        ->assertOk()
        ->assertJsonPath('data.label', 'Rizal Street, Poblacion, Gloria, Oriental Mindoro');

    Http::assertSent(fn (Request $request) => str_contains($request->url(), 'lat=12.9731')
        && $request->hasHeader('User-Agent')
        && str_starts_with($request->header('User-Agent')[0], 'EcoMap/'));
});

it('caches answers so the public service is asked once per place', function () {
    Http::fake(['nominatim.test/*' => Http::response(['display_name' => 'Gloria', 'address' => ['town' => 'Gloria']])]);

    foreach ([1, 2] as $attempt) {
        $this->actingAs($this->resident)
            ->getJson(route('api.geocode.reverse', ['lat' => 12.97310, 'lng' => 121.47900]))
            ->assertJsonPath('data.label', 'Gloria');
    }

    Http::assertSentCount(1);
});

it('answers with no label for places without an address', function () {
    Http::fake(['nominatim.test/*' => Http::response(['error' => 'Unable to geocode'])]);

    $this->actingAs($this->resident)
        ->getJson(route('api.geocode.reverse', ['lat' => 12.5, 'lng' => 121.9]))
        ->assertOk()
        ->assertJsonPath('data.label', null);
});

it('reports the service as unavailable instead of failing the page', function () {
    Http::fake(['nominatim.test/*' => Http::response('Bad gateway', 502)]);

    $this->actingAs($this->resident)
        ->getJson(route('api.geocode.reverse', ['lat' => 12.9731, 'lng' => 121.479]))
        ->assertStatus(503)
        ->assertJsonPath('message', 'Address lookup is unavailable right now.');
});

it('can be switched off', function () {
    config(['ecomap.geocoding.driver' => 'none']);
    Http::fake();

    $this->actingAs($this->resident)
        ->getJson(route('api.geocode.reverse', ['lat' => 12.9731, 'lng' => 121.479]))
        ->assertStatus(503);

    Http::assertNothingSent();
});

it('validates coordinates and requires a signed-in user', function () {
    $this->getJson(route('api.geocode.reverse', ['lat' => 12.9, 'lng' => 121.4]))->assertUnauthorized();

    $this->actingAs($this->resident)
        ->getJson(route('api.geocode.reverse', ['lat' => 95, 'lng' => 121.4]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['lat']);
});
