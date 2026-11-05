<?php

declare(strict_types = 1);

use Rector\CodeQuality\Rector\Empty_\SimplifyEmptyCheckOnEmptyArrayRector;
use Rector\Config\RectorConfig;

return RectorConfig::configure()
    ->withSkip([
        SimplifyEmptyCheckOnEmptyArrayRector::class,
    ])
    ->withPaths([
        __DIR__ . '/app',
    ])
    ->withSets([])
    ->withTypeCoverageLevel(0)
    ->withDeadCodeLevel(0)
    ->withCodeQualityLevel(0);
