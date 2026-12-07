<?php

declare(strict_types=1);

namespace StructuraPhp\Structura\Tests\Unit\Asserts;

use ArrayAccess;
use Generator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Stringable;
use StructuraPhp\Structura\Asserts\ToNotDependOnPhpDoc;
use StructuraPhp\Structura\Concerns\ExprScript\DependencyAssert;
use StructuraPhp\Structura\Expr;
use StructuraPhp\Structura\Tests\Helper\ArchitectureAsserts;
use StructuraPhp\Structura\ValueObjects\ScriptDescription;

#[CoversClass(ToNotDependOnPhpDoc::class)]
#[CoversMethod(DependencyAssert::class, 'toNotDependOnPhpDoc')]
final class ToNotDependOnPhpDocTest extends TestCase
{
    use ArchitectureAsserts;

    #[DataProvider('getPassingCases')]
    public function testToNotDependOnPhpDocPasses(string $raw): void
    {
        $rules = $this
            ->allClasses()
            ->fromRaw($raw)
            ->should(
                static fn (Expr $assert): Expr => $assert
                    ->toNotDependOnPhpDoc(
                        names: ArrayAccess::class,
                        patterns: 'Forbidden\.*',
                    ),
            );

        self::assertRulesPass(
            $rules,
            'to not depend on phpDoc <promote>ArrayAccess, Forbidden\.*</promote>',
        );
    }

    public static function getPassingCases(): Generator
    {
        yield 'no phpDoc' => ['<?php class Foo {}'];

        yield 'no phpDoc but has use' => ['<?php use ArrayAccess; class Foo {}'];

        yield 'phpDoc with different name' => [
            '<?php use Acme\Bar; class Foo { /** @param Bar $bar */ public function test(): void {} }',
        ];
    }

    #[DataProvider('getViolatingCases')]
    public function testToNotDependOnPhpDocViolates(string $raw, string $violation): void
    {
        $rules = $this
            ->allClasses()
            ->fromRaw($raw)
            ->should(
                static fn (Expr $assert): Expr => $assert
                    ->toNotDependOnPhpDoc(
                        names: ArrayAccess::class,
                        patterns: 'Forbidden\.*',
                    ),
            );

        self::assertRulesViolation(
            $rules,
            \sprintf(
                'Resource <promote>Foo</promote> must not depend on these phpDoc namespaces <promote>%s, %s</promote> but depends on <fire>%s</fire>',
                ArrayAccess::class,
                'Forbidden\.*',
                $violation,
            ),
        );
    }

    public static function getViolatingCases(): Generator
    {
        yield 'phpDoc with forbidden name' => [
            '<?php use ArrayAccess; class Foo { /** @param ArrayAccess $bar */ public function test(): void {} }',
            'ArrayAccess',
        ];

        yield 'phpDoc with forbidden pattern' => [
            '<?php use Forbidden\Bar; class Foo { /** @param Bar $bar */ public function test(): void {} }',
            'Forbidden\Bar',
        ];

        yield 'phpDoc with fully qualified forbidden name' => [
            '<?php class Foo { /** @param \ArrayAccess $bar */ public function test(): void {} }',
            'ArrayAccess',
        ];
    }

    public function testToNotDependOnPhpDocOnlyViolatesIntersection(): void
    {
        $rules = $this
            ->allClasses()
            ->fromRaw(
                <<<'PHP'
                <?php
                use ArrayAccess;
                class Foo {
                    /** @param ArrayAccess $bar */
                    public function test($bar): void {}
                }
                PHP,
            )
            ->should(
                static fn (Expr $assert): Expr => $assert
                    ->toNotDependOnPhpDoc(
                        names: [ArrayAccess::class, Stringable::class],
                    ),
            );

        self::assertRulesViolation(
            $rules,
            \sprintf(
                'Resource <promote>Foo</promote> must not depend on these phpDoc namespaces <promote>%s, %s</promote> but depends on <fire>%s</fire>',
                ArrayAccess::class,
                Stringable::class,
                ArrayAccess::class,
            ),
            4,
        );
    }

    public function testToNotDependOnPhpDocViolationsAreSorted(): void
    {
        $rules = $this
            ->allClasses()
            ->fromRaw(
                <<<'PHP'
                <?php
                use Forbidden\Zzz;
                use Forbidden\Aaa;
                class Foo {
                    /**
                     * @param Zzz $z
                     * @param Aaa $a
                     */
                    public function test(): void {}
                }
                PHP,
            )
            ->should(
                static fn (Expr $assert): Expr => $assert
                    ->toNotDependOnPhpDoc(
                        patterns: 'Forbidden\.*',
                    ),
            );

        self::assertRulesViolation(
            $rules,
            [
                \sprintf(
                    'Resource <promote>Foo</promote> must not depend on these phpDoc namespaces <promote>%s</promote> but depends on <fire>%s</fire>',
                    'Forbidden\.*',
                    'Forbidden\Aaa',
                ),
                \sprintf(
                    'Resource <promote>Foo</promote> must not depend on these phpDoc namespaces <promote>%s</promote> but depends on <fire>%s</fire>',
                    'Forbidden\.*',
                    'Forbidden\Zzz',
                ),
            ],
            [7, 6],
        );
    }

    public function testToNotDependOnPhpDocMultipleViolations(): void
    {
        // Deux dépendances interdites en phpdoc (tue ArrayOneItem)
        $rules = $this
            ->allClasses()
            ->fromRaw(
                <<<'PHP'
                <?php
                use ArrayAccess;
                use Forbidden\Bar;
                class Foo {
                    /**
                     * @param ArrayAccess $a
                     * @param Bar $b
                     */
                    public function test(): void {}
                }
                PHP,
            )
            ->should(
                static fn (Expr $assert): Expr => $assert
                    ->toNotDependOnPhpDoc(
                        names: [ArrayAccess::class],
                        patterns: 'Forbidden\.*',
                    ),
            );

        self::assertRulesViolation(
            $rules,
            [
                \sprintf(
                    'Resource <promote>Foo</promote> must not depend on these phpDoc namespaces <promote>%s, %s</promote> but depends on <fire>%s</fire>',
                    ArrayAccess::class,
                    'Forbidden\.*',
                    ArrayAccess::class,
                ),
                \sprintf(
                    'Resource <promote>Foo</promote> must not depend on these phpDoc namespaces <promote>%s, %s</promote> but depends on <fire>%s</fire>',
                    ArrayAccess::class,
                    'Forbidden\.*',
                    'Forbidden\Bar',
                ),
            ],
            [6, 7],
        );
    }

    public function testScriptViolationIsOnDependencyLine(): void
    {
        $description = (new ScriptDescription(null, null, [], [], null))
            ->setDocBlockDependencies(['ArrayAccess' => 7]);

        $violations = (new ToNotDependOnPhpDoc([ArrayAccess::class], []))->getViolation($description);

        self::assertSame(7, $violations[0]->line);
    }
}
