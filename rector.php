<?php

declare(strict_types = 1);

use Rector\CodeQuality\Rector\Empty_\SimplifyEmptyCheckOnEmptyArrayRector;
use Rector\CodeQuality\Rector\If_\ExplicitBoolCompareRector;
use Rector\CodeQuality\Rector\If_\ObjectExplicitBoolCompareRector;
use Rector\Config\RectorConfig;
use Rector\Set\ValueObject\SetList;
use Rector\Strict\Rector\Empty_\DisallowedEmptyRuleFixerRector;

return RectorConfig::configure()
    ->withSkip([
        DisallowedEmptyRuleFixerRector::class,
        SimplifyEmptyCheckOnEmptyArrayRector::class,
        ExplicitBoolCompareRector::class,
        ObjectExplicitBoolCompareRector::class,
    ])
    ->withPaths([__DIR__ . '/app'])
    ->withPreparedSets(deadCode: true, codeQuality: true)
    ->withSets([SetList::PHP_85]);
