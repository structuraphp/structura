<?php

declare(strict_types=1);

namespace StructuraPhp\Structura\Tests\Helper;

use StructuraPhp\Structura\Attributes\TestDox;
use StructuraPhp\Structura\Expr;
use StructuraPhp\Structura\Testing\TestBuilder;

/**
 * Architecture test whose first method declares a failing rule, then a rule on a missing directory,
 * followed by a method with a single rule.
 */
final class MissingDirectoryTestBuilder extends TestBuilder
{
    #[TestDox('Missing directory')]
    public function testMissingDirectory(): void
    {
        $this
            ->allClasses()
            ->fromRaw('<?php class Bar {}')
            ->should(static fn (Expr $assert): Expr => $assert->toBeFinal());

        $this
            ->allClasses()
            ->fromDir('tests/Fixture/DoesNotExist')
            ->should(static fn (Expr $assert): Expr => $assert->toBeFinal());
    }

    #[TestDox('Next method')]
    public function testNextMethod(): void
    {
        $this
            ->allClasses()
            ->fromRaw('<?php final class Foo {}')
            ->should(static fn (Expr $assert): Expr => $assert->toBeFinal());
    }
}
