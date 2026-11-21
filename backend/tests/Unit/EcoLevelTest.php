<?php

use App\Support\EcoLevel;

it('places lifetime EcoPoints on the level ladder', function (int $points, int $level, string $name, ?string $next, int $progress) {
    expect(EcoLevel::for($points))
        ->level->toBe($level)
        ->name->toBe($name)
        ->next_name->toBe($next)
        ->progress->toBe($progress);
})->with([
    'a new resident' => [0, 1, 'Seedling', 'Sprout', 0],
    'halfway to Sprout' => [50, 1, 'Seedling', 'Sprout', 50],
    'exactly Sprout' => [100, 2, 'Sprout', 'Sapling', 0],
    'just below Sapling' => [299, 2, 'Sprout', 'Sapling', 99],
    'Forest Guardian' => [1500, 5, 'Forest Guardian', 'Eco Legend', 0],
    'the top level' => [9000, 6, 'Eco Legend', null, 100],
]);

it('treats negative totals as a new resident', function () {
    expect(EcoLevel::for(-40))->level->toBe(1)->points->toBe(0);
});
