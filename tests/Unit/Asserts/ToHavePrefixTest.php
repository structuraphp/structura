<?php

declare(strict_types=1);

namespace StructuraPhp\Structura\Tests\Unit\Asserts;

use Generator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use StructuraPhp\Structura\Asserts\ToHavePrefix;
use StructuraPhp\Structura\Concerns\Expr\NameAssert;
use StructuraPhp\Structura\Expr;
use StructuraPhp\Structura\Tests\Helper\ArchitectureAsserts;

#[CoversClass(ToHavePrefix::class)]
#[CoversMethod(NameAssert::class, 'toHavePrefix')]
final class ToHavePrefixTest extends TestCase
{
    use ArchitectureAsserts;

    #[DataProvider('getClassLikeWithPrefixProvider')]
    public function testToHavePrefix(string $raw): void
    {
        $rules = $this
            ->allClasses()
            ->fromRaw($raw)
            ->should(
                static fn (Expr $assert): Expr => $assert
                    ->toHavePrefix('Controller'),
            );

        self::assertRulesPass(
            $rules,
            'to have prefix <promote>Controller</promote>',
        );
    }

    public static function getClassLikeWithPrefixProvider(): Generator
    {
        yield 'class' => ['<?php class ControllerFoo {}'];

        yield 'enum' => ['<?php enum ControllerFoo {}'];

        yield 'interface' => ['<?php interface ControllerFoo {}'];

        yield 'trait' => ['<?php trait ControllerFoo {}'];
    }

    #[DataProvider('getClassLikeWithoutPrefixProvider')]
    public function testShouldFailToHavePrefix(string $raw, string $exceptName = 'Foo'): void
    {
        $rules = $this
            ->allClasses()
            ->fromRaw($raw)
            ->should(
                static fn (Expr $assert): Expr => $assert
                    ->toHavePrefix('Controller'),
            );

        self::assertRulesViolation(
            $rules,
            \sprintf(
                'Resource name <promote>%s</promote> must start with <promote>Controller</promote>',
                $exceptName,
            ),
        );
    }

    public static function getClassLikeWithoutPrefixProvider(): Generator
    {
        yield 'anonymous class' => ['<?php return new class {};', 'Anonymous'];

        yield 'class' => ['<?php class Foo {}'];

        yield 'enum' => ['<?php enum Foo {}'];

        yield 'interface' => ['<?php interface Foo {}'];

        yield 'trait' => ['<?php trait Foo {}'];

        yield 'namespaced class' => ['<?php namespace App\Models; class User {}', 'User'];
    }
}
