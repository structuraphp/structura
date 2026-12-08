<?php

declare(strict_types=1);

namespace StructuraPhp\Structura\Tests\Unit\Asserts;

use Generator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use StructuraPhp\Structura\Asserts\ToBeInNamespaces;
use StructuraPhp\Structura\Concerns\Expr\ThridPartyAssert;
use StructuraPhp\Structura\Expr;
use StructuraPhp\Structura\Tests\Helper\ArchitectureAsserts;

#[CoversClass(ToBeInNamespaces::class)]
#[CoversMethod(ThridPartyAssert::class, 'toBeInNamespaces')]
class ToBeInNamespacesTest extends TestCase
{
    use ArchitectureAsserts;

    #[DataProvider('getClassLikeForPass')]
    public function testToBeInNamespaces(string $raw): void
    {
        $rules = $this
            ->allClasses()
            ->fromRaw($raw)
            ->should(
                static fn (Expr $assert): Expr => $assert
                    ->toBeInNamespaces('Acme\.*'),
            );

        self::assertRulesPass(
            $rules,
            'to be in one of the namespaces <promote>Acme\.*</promote>',
        );
    }

    public static function getClassLikeForPass(): Generator
    {
        yield 'class' => ['<?php namespace Acme\Bar; class Foo {}'];

        yield 'enum' => ['<?php namespace Acme\Bar; enum Foo {}'];

        yield 'interface' => ['<?php namespace Acme\Bar; interface Foo {}'];

        yield 'trait' => ['<?php namespace Acme\Bar; trait Foo {}'];
    }

    #[DataProvider('getClasseLikeForFail')]
    public function testShouldFailToBeInNamespaces(
        string $raw,
        string $exceptName = 'Acme\Bar\Foo',
    ): void {
        $rules = $this
            ->allClasses()
            ->fromRaw($raw)
            ->should(
                static fn (Expr $assert): Expr => $assert
                    ->toBeInNamespaces('Acme\Foo'),
            );

        self::assertRulesViolation(
            $rules,
            \sprintf(
                'Resource <promote>%s</promote> must be in one of the namespaces <promote>%s</promote>',
                $exceptName,
                'Acme\Foo',
            ),
        );
    }

    public static function getClasseLikeForFail(): Generator
    {
        // Anonymous classes cannot have namespaces
        yield 'anonymous class' => ['<?php namespace Acme\Foo; return new class {};', 'Anonymous'];

        yield 'class' => ['<?php namespace Acme\Bar; class Foo {}'];

        yield 'enum' => ['<?php namespace Acme\Bar; enum Foo {}'];

        yield 'interface' => ['<?php namespace Acme\Bar; interface Foo {}'];

        yield 'trait' => ['<?php namespace Acme\Bar; trait Foo {}'];
    }

    #[DataProvider('getNamespaceOutsideSeveralPatterns')]
    public function testShouldFailWhenOnlyAPartOfTheNameMatchesOnePattern(string $raw, string $exceptName): void
    {
        $rules = $this
            ->allClasses()
            ->fromRaw($raw)
            ->should(
                static fn (Expr $assert): Expr => $assert
                    ->toBeInNamespaces(['Acme\Foo', 'Acme\Bar']),
            );

        self::assertRulesViolation(
            $rules,
            \sprintf(
                'Resource <promote>%s</promote> must be in one of the namespaces <promote>Acme\Foo, Acme\Bar</promote>',
                $exceptName,
            ),
        );
    }

    public static function getNamespaceOutsideSeveralPatterns(): Generator
    {
        yield 'starts like the first pattern' => ['<?php namespace Acme; class FooBar {}', 'Acme\FooBar'];

        yield 'ends like the last pattern' => ['<?php namespace Legacy\Acme; class Bar {}', 'Legacy\Acme\Bar'];
    }

    #[DataProvider('getNamespaceInsideSeveralPatterns')]
    public function testToBeInNamespacesWithSeveralPatterns(string $raw): void
    {
        $rules = $this
            ->allClasses()
            ->fromRaw($raw)
            ->should(
                static fn (Expr $assert): Expr => $assert
                    ->toBeInNamespaces(['Acme\Foo', 'Acme\Bar']),
            );

        self::assertRulesPass(
            $rules,
            'to be in one of the namespaces <promote>Acme\Foo, Acme\Bar</promote>',
        );
    }

    public static function getNamespaceInsideSeveralPatterns(): Generator
    {
        yield 'first pattern' => ['<?php namespace Acme; class Foo {}'];

        yield 'last pattern' => ['<?php namespace Acme; class Bar {}'];
    }
}
