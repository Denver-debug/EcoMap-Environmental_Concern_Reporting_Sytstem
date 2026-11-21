<?php

use App\Http\Requests\Api\V1\ApiRequest;
use App\Models\Badge;
use App\Models\Challenge;
use App\Models\ConcernCategory;
use App\Models\EcoEvent;
use App\Models\GalleryPost;
use App\Models\Reward;
use App\Models\RewardRedemption;
use App\Models\RoleAssignment;
use App\Models\User;
use App\Services\ConcernWorkflowService;
use Illuminate\Routing\Route as RouteDefinition;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;

/*
| Deny by default: a signed-in resident must not reach any administration,
| challenge-management, or MENRO endpoint, whatever it sends. Every route
| is checked, so a new endpoint that forgets its authorization fails here.
*/

beforeEach(function () {
    config(['app.debug' => false]);

    ['municipality' => $this->municipality, 'office' => $this->office, 'barangay' => $this->barangay] = createTenant();
    $this->resident = User::factory()->community($this->municipality, $this->barangay)->create();
    $staff = User::factory()->menroStaff($this->office)->create();

    // The resident's own report: still not reachable through MENRO endpoints.
    $concern = app(ConcernWorkflowService::class)->submit($this->resident, [
        'municipality_id' => $this->municipality->id,
        'concern_category_id' => ConcernCategory::factory()->create()->id,
        'description' => 'Burning of mixed waste beside the creek every evening.',
        'latitude' => 12.97,
        'longitude' => 121.47,
    ]);

    $this->parameters = [
        'municipality' => $this->municipality->id,
        'barangay' => $this->barangay->id,
        'user' => $staff->id,
        'roleAssignment' => RoleAssignment::query()->where('user_id', $staff->id)->value('id'),
        'category' => ConcernCategory::query()->value('id'),
        'badge' => Badge::factory()->create()->id,
        'challenge' => Challenge::factory()->create()->id,
        // Published in the resident's own municipality: visible to them, still not manageable.
        'event' => EcoEvent::factory()->forMunicipality($this->municipality)->ongoing()->create()->id,
        'concern' => $concern->id,
        // The resident's own gallery post: theirs to see, never theirs to review.
        'post' => GalleryPost::factory()->by($this->resident)->create()->id,
        'slot' => 'primary_logo',
        // A reward the resident can browse, and their own redemption of it.
        'reward' => $reward = Reward::factory()->forMunicipality($this->municipality)->create()->id,
        'redemption' => RewardRedemption::query()->create([
            'reward_id' => $reward,
            'user_id' => $this->resident->id,
            'municipality_id' => $this->municipality->id,
            'points' => 100,
            'claim_code' => RewardRedemption::newClaimCode(),
        ])->id,
    ];
});

/**
 * @return list<array{0: string, 1: string}> [method, uri] of every protected area route
 */
function protectedAreaRoutes(): array
{
    $routes = [];

    foreach (Route::getRoutes()->getRoutes() as $route) {
        /** @var RouteDefinition $route */
        if (! preg_match('#^api/(admin|manage|menro)/#', $route->uri())) {
            continue;
        }

        foreach (array_diff($route->methods(), ['HEAD']) as $method) {
            $routes[] = [$method, $route->uri()];
        }
    }

    return $routes;
}

it('covers every protected area route', function () {
    expect(count(protectedAreaRoutes()))->toBeGreaterThan(50);
});

it('refuses residents on every administration and MENRO route', function () {
    $reached = [];

    foreach (protectedAreaRoutes() as [$method, $uri]) {
        $url = '/'.preg_replace_callback('/\{(\w+)\}/', fn (array $m) => (string) $this->parameters[$m[1]], $uri);
        $status = $this->actingAs($this->resident)->json($method, $url, ['invalid' => true])->status();

        if (! in_array($status, [403, 404], true)) {
            $reached[] = "{$method} {$url} -> {$status}";
        }
    }

    expect($reached)->toBe([]);
});

it('denies a Form Request that does not state who may send it', function () {
    $request = new class extends ApiRequest
    {
        /**
         * @return array<string, mixed>
         */
        public function rules(): array
        {
            return [];
        }
    };

    expect($request->authorize())->toBeFalse();
});

it('makes every version 1 Form Request deny by default', function () {
    $requests = collect(File::allFiles(app_path('Http/Requests/Api/V1')))
        ->reject(fn ($file) => str_contains($file->getPathname(), 'Concerns'))
        ->map(fn ($file) => 'App\\Http\\Requests\\Api\\V1\\'.str_replace(['/', '.php'], ['\\', ''], $file->getRelativePathname()))
        ->reject(fn (string $class) => $class === ApiRequest::class);

    foreach ($requests as $class) {
        expect(is_subclass_of($class, ApiRequest::class))->toBeTrue("{$class} must extend ApiRequest");
    }
});
