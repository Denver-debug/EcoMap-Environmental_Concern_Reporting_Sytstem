<?php

namespace App\Http\Controllers\Api\V1\Menro;

use App\Enums\ConcernStatus;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Controllers\Concerns\ResolvesMunicipality;
use App\Http\Filters\V1\ConcernFilter;
use App\Models\EnvironmentalConcern;
use App\Models\User;
use App\Permissions\V1\Abilities;
use App\Services\AnalyticsService;
use App\Services\Jurisdiction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * @group MENRO
 *
 * Aggregate GIS analytics. Available to MENRO personnel for their
 * municipality and to district administrators for their district.
 */
class AnalyticsController extends ApiController
{
    use ResolvesMunicipality;

    public function index(Request $request, Jurisdiction $jurisdiction, AnalyticsService $analytics): JsonResponse
    {
        $this->authorize(Abilities::ViewAnalytics);
        $request->validate([
            'municipality_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'category_id' => ['nullable', 'integer'],
            'barangay_id' => ['nullable', 'integer'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $municipality = $this->resolveMunicipality($request, $jurisdiction->analyticsMunicipalityIds($user));
        [$from, $to] = $this->reportingPeriod($request, $municipality->timezone);

        $filtered = fn () => EnvironmentalConcern::query()
            ->where('municipality_id', $municipality->id)
            ->when($request->filled('category_id'), fn ($query) => $query->where('concern_category_id', $request->integer('category_id')))
            ->when($request->filled('barangay_id'), fn ($query) => $query->where('barangay_id', $request->integer('barangay_id')));

        $scope = $filtered()->whereBetween('submitted_at', [$from, $to]);
        $trendScope = $filtered();

        // The same length of time just before the period, for comparison.
        $previousTo = $from->subSecond();
        $previousFrom = $previousTo->subSeconds((int) $from->diffInSeconds($to, true));
        $previousScope = $filtered()->whereBetween('submitted_at', [$previousFrom, $previousTo]);

        $totals = $analytics->statusCounts($scope);

        // A recurring location is one with repeated verified concerns.
        // Duplicates share a spot by definition, so counting them (or
        // unverified and rejected reports) would inflate it.
        $verifiedScope = (clone $scope)->whereIn('status', array_map(fn (ConcernStatus $status) => $status->value, ConcernStatus::publicStatuses()));

        return response()->json(['data' => [
            'municipality' => ['id' => $municipality->id, 'name' => $municipality->name, 'timezone' => $municipality->timezone],
            'period' => ['from' => $from->toIso8601String(), 'to' => $to->toIso8601String()],
            'totals' => $totals,
            'by_status' => $analytics->byStatus($scope, $totals),
            'by_category' => $analytics->byCategory($scope),
            'by_barangay' => $analytics->byBarangay($scope, $municipality->id),
            'monthly' => $analytics->monthlyTrend($trendScope, $from, $to, $municipality->timezone),
            'response_times' => $analytics->responseTimes($scope),
            'previous' => [
                'period' => ['from' => $previousFrom->toIso8601String(), 'to' => $previousTo->toIso8601String()],
                'totals' => $analytics->statusCounts($previousScope),
                'response_times' => $analytics->responseTimes($previousScope),
            ],
            'hotspots' => $analytics->hotspots($verifiedScope),
            'participation' => $analytics->participation($municipality->id, $from, $to),
            'contains_demo_data' => $analytics->containsDemoData($scope),
            'can_export' => $jurisdiction->managesMunicipality($user, $municipality->id),
        ]]);
    }

    /**
     * CSV of report rows for the municipality and period. No reporter
     * identity or contact details are included.
     */
    public function export(Request $request, Jurisdiction $jurisdiction, ConcernFilter $filters): StreamedResponse
    {
        $this->authorize(Abilities::ManageOffice);
        $request->validate($filters->rules());

        /** @var User $user */
        $user = $request->user();
        $municipality = $this->resolveMunicipality($request, $jurisdiction->managedMunicipalityIds($user));
        [$from, $to] = $this->reportingPeriod($request, $municipality->timezone);

        $query = EnvironmentalConcern::query()
            ->where('municipality_id', $municipality->id)
            ->whereBetween('submitted_at', [$from, $to])
            ->with(['category:id,name', 'barangay:id,name', 'assignee:id,name']);

        // The period above already limits the rows, so from/to are not applied twice.
        $request->merge(['from' => null, 'to' => null]);
        $query->filter($filters->withoutSorting());

        $filename = sprintf('ecomap-%s-%s-to-%s.csv', Str::slug($municipality->name), $from->setTimezone($municipality->timezone)->toDateString(), $to->setTimezone($municipality->timezone)->toDateString());
        $timezone = $municipality->timezone;

        return response()->streamDownload(function () use ($query, $timezone) {
            $handle = fopen('php://output', 'w');

            if ($handle === false) {
                return;
            }

            fputcsv($handle, ['Reference', 'Category', 'Barangay', 'Status', 'Priority', 'Assigned staff', 'Submitted', 'Verified', 'Resolved', 'Latitude', 'Longitude', 'Demonstration data']);

            $query->orderBy('submitted_at')->chunk(500, function ($concerns) use ($handle, $timezone) {
                foreach ($concerns as $concern) {
                    /** @var EnvironmentalConcern $concern */
                    fputcsv($handle, array_map(fn (?string $value) => self::safeCell($value), [
                        $concern->reference,
                        $concern->category->name,
                        $concern->barangay->name ?? '',
                        $concern->status->label(),
                        $concern->priority->label(),
                        $concern->assignee->name ?? '',
                        $concern->submitted_at->setTimezone($timezone)->format('Y-m-d H:i'),
                        $concern->verified_at?->setTimezone($timezone)->format('Y-m-d H:i') ?? '',
                        $concern->resolved_at?->setTimezone($timezone)->format('Y-m-d H:i') ?? '',
                        (string) $concern->latitude,
                        (string) $concern->longitude,
                        $concern->is_demo ? 'yes' : 'no',
                    ]));
                }
            });

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Neutralise spreadsheet formula injection.
     */
    private static function safeCell(?string $value): string
    {
        $value ??= '';

        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }
}
