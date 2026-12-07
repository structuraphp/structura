<?php

declare(strict_types=1);

use Rector\CodeQuality\Rector\Concat\DirnameDirConcatStringToDirectStringPathRector;
use Rector\Config\RectorConfig;
use Rector\DeadCode\Rector\ClassMethod\RemoveEmptyClassMethodRector;
use Rector\ValueObject\PhpVersion;

return RectorConfig::configure()
    ->withPaths([
        __DIR__ . '/benchmarks',
        __DIR__ . '/bin',
        __DIR__ . '/src',
        __DIR__ . '/tests',
    ])
    // frozen benchmark corpus: never refactored, it would invalidate the baselines
    ->withSkip([
        __DIR__ . '/benchmarks/Fixture',
        DirnameDirConcatStringToDirectStringPathRector::class,
        // the fixtures are analysed by the tests: empty methods are part of them
        RemoveEmptyClassMethodRector::class => [__DIR__ . '/tests/Fixture'],
    ])
    ->withPhpVersion(PhpVersion::PHP_82)
    ->withPreparedSets(
        deadCode: true,
        codeQuality: true,
        codingStyle: true,
        typeDeclarations: true,
    )
    ->withComposerBased(phpunit: true)
    ->withPHPStanConfigs([__DIR__ . '/phpstan.neon.dist']);
