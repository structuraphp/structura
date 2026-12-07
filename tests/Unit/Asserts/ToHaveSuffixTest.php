<?php

declare(strict_types=1);

namespace StructuraPhp\Structura\Tests\Unit\Asserts;

use Generator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use StructuraPhp\Structura\Asserts\ToHaveSuffix;
use StructuraPhp\Structura\Concerns\Expr\NameAssert;
use StructuraPhp\Structura\Expr;
use StructuraPhp\Structura\Tests\Helper\ArchitectureAsserts;

#[CoversClass(ToHaveSuffix::class)]
#[CoversMethod(NameAssert::class, 'toHaveSuffix')]
final class ToHaveSuffixTest extends TestCase
{
    use ArchitectureAsserts;

    #[DataProvider('getClassLikeWithSuffixProvider')]
    public function testToHaveSuffix(string $raw): void
    {
        $rules = $this
            ->allClasses()
            ->fromRaw($raw)
            ->should(
                static fn (Expr $assert): Expr => $assert
                    ->toHaveSuffix('Controller'),
            );

        self::assertRulesPass(
            $rules,
            'to have suffix <promote>Controller</promote>',
        );
    }

    public static function getClassLikeWithSuffixProvider(): Generator
    {
        yield 'class' => ['<?php class FooController {}'];

        yield 'enum' => ['<?php enum FooController {}'];

        yield 'interface' => ['<?php interface FooController {}'];

        yield 'trait' => ['<?php trait FooController {}'];
    }

    #[DataProvider('getClassLikeWithoutSuffixProvider')]
    public function testShouldFailToHaveSuffix(string $raw, string $exceptName = 'Foo'): void
    {
        $rules = $this
            ->allClasses()
            ->fromRaw($raw)
            ->should(
                static fn (Expr $assert): Expr => $assert
                    ->toHaveSuffix('Controller'),
            );

        self::assertRulesViolation(
            $rules,
            \sprintf(
                'Resource name <promote>%s</promote> must end with <promote>Controller</promote>',
                $exceptName,
            ),
        );
    }

    public static function getClassLikeWithoutSuffixProvider(): Generator
    {
        yield 'anonymous class' => ['<?php return new class {};', 'Anonymous'];

        yield 'class' => ['<?php class Foo {}'];

        yield 'enum' => ['<?php enum Foo {}'];

        yield 'interface' => ['<?php interface Foo {}'];

        yield 'trait' => ['<?php trait Foo {}'];

        yield 'namespaced class' => ['<?php namespace App\Models; class User {}', 'User'];
    }
}
