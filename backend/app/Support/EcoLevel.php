<?php

namespace App\Support;

/**
 * Levels residents grow through as they earn EcoPoints. Based on points
 * earned over time (positive entries only), so spending or a correction
 * never takes a level away.
 */
final class EcoLevel
{
    /**
     * Lowest lifetime EcoPoints for each level, in order.
     *
     * @var list<array{name: string, min: int}>
     */
    public const LEVELS = [
        ['name' => 'Seedling', 'min' => 0],
        ['name' => 'Sprout', 'min' => 100],
        ['name' => 'Sapling', 'min' => 300],
        ['name' => 'Young Tree', 'min' => 700],
        ['name' => 'Forest Guardian', 'min' => 1500],
        ['name' => 'Eco Legend', 'min' => 3000],
    ];

    /**
     * @return array{level: int, name: string, points: int, min: int, next_name: string|null, next_min: int|null, progress: int}
     */
    public static function for(int $earned): array
    {
        $earned = max(0, $earned);
        $index = 0;

        foreach (self::LEVELS as $position => $level) {
            if ($earned >= $level['min']) {
                $index = $position;
            }
        }

        $current = self::LEVELS[$index];
        $next = self::LEVELS[$index + 1] ?? null;
        $progress = $next === null ? 100 : (int) floor(($earned - $current['min']) * 100 / ($next['min'] - $current['min']));

        return [
            'level' => $index + 1,
            'name' => $current['name'],
            'points' => $earned,
            'min' => $current['min'],
            'next_name' => $next['name'] ?? null,
            'next_min' => $next['min'] ?? null,
            'progress' => $progress,
        ];
    }
}
