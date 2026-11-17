<?php

namespace App\Support;

/**
 * A regular latitude/longitude grid for grouping reports in the database.
 * Cell (i, j) is centered on (i × latStep, j × lngStep), so a report
 * belongs to ROUND(latitude / latStep), ROUND(longitude / lngStep).
 *
 * Steps are written into SQL as fixed-point literals rather than bound as
 * parameters: MySQL then divides exact decimals and rounds half away from
 * zero exactly as SQLite does. They come from server configuration, never
 * from the request.
 */
final readonly class GeoGrid
{
    private const METRES_PER_DEGREE = 111320.0;

    /**
     * @param  int|null  $snapDecimals  round coordinates to this many decimals first,
     *                                  so cells reveal no more than rounded public pins
     */
    public function __construct(
        public float $latStep,
        public float $lngStep,
        public ?int $snapDecimals = null,
    ) {}

    /**
     * Square cells measured in degrees (hotspots use 0.005°, about 500 m).
     */
    public static function degrees(float $step): self
    {
        return new self($step, $step);
    }

    /**
     * Cells about $size metres on each side near $atLatitude: a degree of
     * longitude shrinks with the cosine of the latitude.
     */
    public static function metres(int $size, float $atLatitude, ?int $snapDecimals = null): self
    {
        $latStep = $size / self::METRES_PER_DEGREE;
        $lngStep = $size / (self::METRES_PER_DEGREE * max(0.01, cos(deg2rad($atLatitude))));

        return new self(round($latStep, 10), round($lngStep, 10), $snapDecimals);
    }

    /**
     * Select expressions for the cell indexes, aliased cell_lat and cell_lng.
     */
    public function selectSql(): string
    {
        return sprintf(
            'ROUND(%s / %s) as cell_lat, ROUND(%s / %s) as cell_lng',
            $this->column('latitude'),
            self::literal($this->latStep),
            $this->column('longitude'),
            self::literal($this->lngStep),
        );
    }

    /**
     * "i:j" for a row selected with {@see self::selectSql()}.
     */
    public function key(object $row): string
    {
        return sprintf('%d:%d', $row->cell_lat, $row->cell_lng);
    }

    /**
     * [south, west, north, east] of cell (i, j).
     *
     * @return array{0: float, 1: float, 2: float, 3: float}
     */
    public function bounds(int $i, int $j): array
    {
        return [
            ($i - 0.5) * $this->latStep,
            ($j - 0.5) * $this->lngStep,
            ($i + 0.5) * $this->latStep,
            ($j + 0.5) * $this->lngStep,
        ];
    }

    private function column(string $column): string
    {
        return $this->snapDecimals === null ? $column : sprintf('ROUND(%s, %d)', $column, $this->snapDecimals);
    }

    private static function literal(float $value): string
    {
        return rtrim(rtrim(sprintf('%.10F', $value), '0'), '.');
    }
}
