<?php

namespace App\Services;

use App\Models\Barangay;
use App\Models\Municipality;
use InvalidArgumentException;

/**
 * Lightweight GeoJSON helpers. Boundaries are stored as GeoJSON text, so
 * point-in-polygon checks run in PHP and behave the same on MySQL and
 * SQLite.
 */
class GeoLocator
{
    private const EARTH_RADIUS_KM = 6371.0;

    /**
     * Whether a point falls inside the municipality's configured coverage:
     * its boundary when one exists, otherwise a radius around its center.
     * Municipalities with neither accept any point.
     */
    public function withinCoverage(Municipality $municipality, float $latitude, float $longitude): bool
    {
        $boundary = $municipality->boundary();

        if ($boundary !== null) {
            return $this->contains($boundary, $latitude, $longitude);
        }

        if ($municipality->hasMapCenter()) {
            return $this->distanceKm((float) $municipality->center_lat, (float) $municipality->center_lng, $latitude, $longitude)
                <= (float) config('ecomap.max_report_distance_km');
        }

        return true;
    }

    /**
     * The barangay whose configured boundary contains the point, if any.
     */
    public function barangayAt(Municipality $municipality, float $latitude, float $longitude): ?Barangay
    {
        return $municipality->barangays()
            ->active()
            ->whereNotNull('boundary_geojson')
            ->get()
            ->first(function (Barangay $barangay) use ($latitude, $longitude) {
                $boundary = $barangay->boundary();

                return $boundary !== null && $this->contains($boundary, $latitude, $longitude);
            });
    }

    /**
     * The active municipality and barangay a point falls in, used to fill in
     * a report from the reporter's location. Municipalities match by
     * boundary, or by the nearest center (within the report distance) when
     * none is configured. Barangays match by boundary, otherwise by the
     * nearest centroid, which is only a best guess.
     *
     * @return array{municipality: Municipality|null, barangay: Barangay|null, barangay_match: 'boundary'|'nearest'|null}
     */
    public function locate(float $latitude, float $longitude): array
    {
        $municipalities = Municipality::query()->active()->get();

        $municipality = $municipalities->first(function (Municipality $candidate) use ($latitude, $longitude) {
            $boundary = $candidate->boundary();

            return $boundary !== null && $this->contains($boundary, $latitude, $longitude);
        }) ?? $municipalities
            ->filter(fn (Municipality $candidate) => ! $candidate->hasBoundary() && $candidate->hasMapCenter())
            ->map(fn (Municipality $candidate) => [
                'municipality' => $candidate,
                'distance' => $this->distanceKm((float) $candidate->center_lat, (float) $candidate->center_lng, $latitude, $longitude),
            ])
            ->filter(fn (array $match) => $match['distance'] <= (float) config('ecomap.max_report_distance_km'))
            ->sortBy('distance')
            ->first()['municipality'] ?? null;

        if ($municipality === null) {
            return ['municipality' => null, 'barangay' => null, 'barangay_match' => null];
        }

        $barangay = $this->barangayAt($municipality, $latitude, $longitude);

        if ($barangay !== null) {
            return ['municipality' => $municipality, 'barangay' => $barangay, 'barangay_match' => 'boundary'];
        }

        $barangay = $municipality->barangays()
            ->active()
            ->whereNotNull('centroid_lat')
            ->whereNotNull('centroid_lng')
            ->get()
            ->sortBy(fn (Barangay $candidate) => $this->distanceKm((float) $candidate->centroid_lat, (float) $candidate->centroid_lng, $latitude, $longitude))
            ->first();

        return ['municipality' => $municipality, 'barangay' => $barangay, 'barangay_match' => $barangay ? 'nearest' : null];
    }

    /**
     * @param  array<string, mixed>  $geojson
     */
    public function contains(array $geojson, float $latitude, float $longitude): bool
    {
        foreach ($this->polygons($geojson) as $polygon) {
            if ($this->polygonContains($polygon, $longitude, $latitude)) {
                return true;
            }
        }

        return false;
    }

    /**
     * [south, west, north, east] around every polygon, or null when the
     * GeoJSON has none.
     *
     * @param  array<string, mixed>  $geojson
     * @return array{0: float, 1: float, 2: float, 3: float}|null
     */
    public function bounds(array $geojson): ?array
    {
        $bounds = null;

        foreach ($this->polygons($geojson) as $polygon) {
            foreach ($polygon as $ring) {
                foreach ($ring as [$lng, $lat]) {
                    $bounds = $bounds === null
                        ? [$lat, $lng, $lat, $lng]
                        : [min($bounds[0], $lat), min($bounds[1], $lng), max($bounds[2], $lat), max($bounds[3], $lng)];
                }
            }
        }

        return $bounds;
    }

    /**
     * The longitude intervals inside the shape along one line of latitude,
     * west to east. Holes split intervals (even-odd rule). One pass over the
     * edges replaces a point-in-polygon test for every grid cell in a row.
     *
     * @param  array<string, mixed>  $geojson
     * @return list<array{0: float, 1: float}>
     */
    public function scanline(array $geojson, float $latitude): array
    {
        $crossings = [];

        foreach ($this->polygons($geojson) as $polygon) {
            foreach ($polygon as $ring) {
                $count = count($ring);

                for ($i = 0, $j = $count - 1; $i < $count; $j = $i++) {
                    [$xi, $yi] = $ring[$i];
                    [$xj, $yj] = $ring[$j];

                    // Same half-open rule as ringContains(), so a vertex is counted once.
                    if (($yi > $latitude) !== ($yj > $latitude)) {
                        $crossings[] = ($xj - $xi) * ($latitude - $yi) / ($yj - $yi) + $xi;
                    }
                }
            }
        }

        sort($crossings);

        $intervals = [];

        for ($k = 0; $k + 1 < count($crossings); $k += 2) {
            $intervals[] = [$crossings[$k], $crossings[$k + 1]];
        }

        return $intervals;
    }

    public function distanceKm(float $fromLat, float $fromLng, float $toLat, float $toLng): float
    {
        $latDelta = deg2rad($toLat - $fromLat);
        $lngDelta = deg2rad($toLng - $fromLng);

        $a = sin($latDelta / 2) ** 2
            + cos(deg2rad($fromLat)) * cos(deg2rad($toLat)) * sin($lngDelta / 2) ** 2;

        return self::EARTH_RADIUS_KM * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    /**
     * Validate an uploaded boundary and return it as a normalized
     * FeatureCollection string.
     *
     * @throws InvalidArgumentException
     */
    public function normalizeBoundary(string $json): string
    {
        $decoded = json_decode($json, true);

        if (! is_array($decoded)) {
            throw new InvalidArgumentException('The boundary is not valid JSON.');
        }

        $polygons = $this->polygons($decoded);

        if ($polygons === []) {
            throw new InvalidArgumentException('The boundary must contain at least one Polygon or MultiPolygon geometry.');
        }

        foreach ($polygons as $polygon) {
            foreach ($polygon as $ring) {
                if (count($ring) < 4) {
                    throw new InvalidArgumentException('Each polygon ring needs at least four positions.');
                }

                foreach ($ring as $position) {
                    [$lng, $lat] = $position;

                    if ($lng < -180 || $lng > 180 || $lat < -90 || $lat > 90) {
                        throw new InvalidArgumentException('Boundary coordinates must be [longitude, latitude] in WGS 84.');
                    }
                }
            }
        }

        $collection = match ($decoded['type'] ?? null) {
            'FeatureCollection' => $decoded,
            'Feature' => ['type' => 'FeatureCollection', 'features' => [$decoded]],
            default => ['type' => 'FeatureCollection', 'features' => [['type' => 'Feature', 'properties' => (object) [], 'geometry' => $decoded]]],
        };

        return (string) json_encode($collection, JSON_UNESCAPED_SLASHES);
    }

    /**
     * Flatten any supported GeoJSON object into polygons of [lng, lat] rings.
     *
     * @param  array<mixed>  $geojson
     * @return list<list<list<array{0: float, 1: float}>>>
     */
    private function polygons(array $geojson): array
    {
        return match ($geojson['type'] ?? null) {
            'FeatureCollection' => array_merge(...array_map(
                fn ($feature) => is_array($feature) ? $this->polygons($feature) : [],
                array_values(is_array($geojson['features'] ?? null) ? $geojson['features'] : []),
            ) ?: [[]]),
            'Feature' => is_array($geojson['geometry'] ?? null) ? $this->polygons($geojson['geometry']) : [],
            'Polygon' => [$this->rings($geojson['coordinates'] ?? null)],
            'MultiPolygon' => array_map(
                fn ($polygon) => $this->rings($polygon),
                array_values(is_array($geojson['coordinates'] ?? null) ? $geojson['coordinates'] : []),
            ),
            default => [],
        };
    }

    /**
     * @return list<list<array{0: float, 1: float}>>
     */
    private function rings(mixed $coordinates): array
    {
        if (! is_array($coordinates)) {
            return [];
        }

        $rings = [];

        foreach ($coordinates as $ring) {
            if (! is_array($ring)) {
                continue;
            }

            $positions = [];

            foreach ($ring as $position) {
                if (is_array($position) && is_numeric($position[0] ?? null) && is_numeric($position[1] ?? null)) {
                    $positions[] = [(float) $position[0], (float) $position[1]];
                }
            }

            $rings[] = $positions;
        }

        return $rings;
    }

    /**
     * Ray casting against the outer ring, excluding holes.
     *
     * @param  list<list<array{0: float, 1: float}>>  $polygon
     */
    private function polygonContains(array $polygon, float $x, float $y): bool
    {
        if ($polygon === [] || ! $this->ringContains($polygon[0], $x, $y)) {
            return false;
        }

        foreach (array_slice($polygon, 1) as $hole) {
            if ($this->ringContains($hole, $x, $y)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<array{0: float, 1: float}>  $ring
     */
    private function ringContains(array $ring, float $x, float $y): bool
    {
        $inside = false;
        $count = count($ring);

        for ($i = 0, $j = $count - 1; $i < $count; $j = $i++) {
            [$xi, $yi] = $ring[$i];
            [$xj, $yj] = $ring[$j];

            if ((($yi > $y) !== ($yj > $y)) && ($x < ($xj - $xi) * ($y - $yi) / (($yj - $yi) ?: PHP_FLOAT_EPSILON) + $xi)) {
                $inside = ! $inside;
            }
        }

        return $inside;
    }
}
