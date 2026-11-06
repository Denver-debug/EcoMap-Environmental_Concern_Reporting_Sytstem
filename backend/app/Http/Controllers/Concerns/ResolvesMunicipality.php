<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Municipality;
use App\Models\User;
use App\Services\Jurisdiction;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

trait ResolvesMunicipality
{
    /**
     * The municipality a community map shows: the requested one, else the
     * resident's own, else the platform default. Only active municipalities.
     */
    protected function resolveCommunityMunicipality(Request $request, User $user): Municipality
    {
        $id = $request->filled('municipality_id')
            ? $request->integer('municipality_id')
            : ($user->municipality_id ?? Municipality::query()->where('slug', config('ecomap.default_municipality_slug'))->value('id'));

        $municipality = is_numeric($id) ? Municipality::query()->withoutBoundary()->active()->find((int) $id) : null;
        abort_if($municipality === null, 404, 'This municipality is not available on the map.');

        return $municipality;
    }

    /**
     * The municipality a staff view should show: the requested one when it
     * is inside the allowed scope, otherwise the user's first municipality.
     *
     * @param  list<int>|null  $allowed  null = unrestricted
     */
    protected function resolveMunicipality(Request $request, ?array $allowed): Municipality
    {
        $requested = $request->filled('municipality_id') ? $request->integer('municipality_id') : null;
        $id = app(Jurisdiction::class)->resolveMunicipalityId($allowed, $requested);

        abort_if($id === null, 403, 'You do not have access to this municipality.');

        return Municipality::query()->withoutBoundary()->with('office')->findOrFail($id);
    }

    /**
     * Reporting period interpreted in the municipality's timezone and
     * returned in UTC for querying.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    protected function reportingPeriod(Request $request, string $timezone, int $defaultMonths = 6): array
    {
        $from = $request->filled('from')
            ? CarbonImmutable::parse($request->string('from')->toString(), $timezone)->startOfDay()
            : CarbonImmutable::now($timezone)->subMonths($defaultMonths - 1)->startOfMonth();

        $to = $request->filled('to')
            ? CarbonImmutable::parse($request->string('to')->toString(), $timezone)->endOfDay()
            : CarbonImmutable::now($timezone)->endOfDay();

        return [$from->utc(), $to->utc()];
    }
}
