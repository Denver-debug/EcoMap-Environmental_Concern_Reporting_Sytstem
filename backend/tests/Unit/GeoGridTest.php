<?php

use App\Services\GeoLocator;
use App\Support\GeoGrid;

it('makes cells about the requested size in metres', function () {
    $grid = GeoGrid::metres(250, 12.97);

    // 250 m north-south, and 250 m east-west once longitude is scaled by cos(latitude).
    expect($grid->latStep * 111320)->toEqualWithDelta(250, 0.01)
        ->and($grid->lngStep * 111320 * cos(deg2rad(12.97)))->toEqualWithDelta(250, 0.01);
});

it('centers cell (i, j) on (i × step, j × step)', function () {
    $grid = GeoGrid::degrees(0.005);

    expect($grid->bounds(2600, -1))->toEqualWithDelta([12.9975, -0.0075, 13.0025, -0.0025], 1e-9)
        ->and($grid->key((object) ['cell_lat' => 2600, 'cell_lng' => 24296]))->toBe('2600:24296');
});

it('finds the longitude intervals inside a polygon along a line of latitude', function () {
    $square = ['type' => 'Polygon', 'coordinates' => [[[0, 0], [10, 0], [10, 10], [0, 10], [0, 0]]]];
    $withHole = ['type' => 'Polygon', 'coordinates' => [
        [[0, 0], [10, 0], [10, 10], [0, 10], [0, 0]],
        [[4, 4], [6, 4], [6, 6], [4, 6], [4, 4]],
    ]];

    $geo = new GeoLocator;

    expect($geo->scanline($square, 5))->toBe([[0.0, 10.0]])
        ->and($geo->scanline($square, 11))->toBe([])
        ->and($geo->scanline($withHole, 5))->toBe([[0.0, 4.0], [6.0, 10.0]])
        ->and($geo->scanline($withHole, 2))->toBe([[0.0, 10.0]])
        ->and($geo->bounds($withHole))->toBe([0.0, 0.0, 10.0, 10.0]);
});
