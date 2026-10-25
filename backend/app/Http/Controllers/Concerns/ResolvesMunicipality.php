<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Municipality;
use App\Services\Jurisdiction;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

trait ResolvesMunicipality
{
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
