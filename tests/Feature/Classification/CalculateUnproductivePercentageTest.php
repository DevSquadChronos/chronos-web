<?php

declare(strict_types = 1);

use App\Actions\Classification\CalculateUnproductivePercentage;

test('90 unproductive minutes out of 480 tracked is 18.75 percent', function (): void {
    expect(app(CalculateUnproductivePercentage::class)->handle(90 * 60, 480 * 60))->toBe(18.75);
});

test('percentage calculation edge cases', function (int $unproductive, int $total, float $expected): void {
    expect(app(CalculateUnproductivePercentage::class)->handle($unproductive, $total))->toBe($expected);
})->with([
    'only neutral time'            => [0, 28800, 0.0],
    'no tracked time'              => [0, 0, 0.0],
    'negative total'               => [10, -5, 0.0],
    'everything unproductive'      => [100, 100, 100.0],
    'overlap above tracked time'   => [600, 300, 100.0],
    'rounds to two decimals'       => [1, 3, 33.33],
    'rounds half up to two places' => [1, 8, 12.5],
]);
