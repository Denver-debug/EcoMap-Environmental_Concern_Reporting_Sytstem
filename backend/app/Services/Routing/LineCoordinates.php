<?php

namespace App\Services\Routing;

/**
 * GeoJSON line coordinates from a provider, kept only where they are a
 * numeric [longitude, latitude] pair.
 */
final class LineCoordinates
{
    /**
     * @return list<array{0: float, 1: float}>
     */
    public static function from(mixed $coordinates): array
    {
        $points = [];

        foreach (is_array($coordinates) ? $coordinates : [] as $point) {
            if (is_array($point) && is_numeric($point[0] ?? null) && is_numeric($point[1] ?? null)) {
                $points[] = [(float) $point[0], (float) $point[1]];
            }
        }

        return $points;
    }
}
