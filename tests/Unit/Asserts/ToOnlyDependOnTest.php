<?php

declare(strict_types=1);

namespace StructuraPhp\Structura\Tests\Unit\Asserts;

use ArrayAccess;
use Exception;
use Generator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Stringable;
use StructuraPhp\Structura\Asserts\ToOnlyDependOn;
use StructuraPhp\Structura\Concerns\ExprScript\DependencyAssert;
use StructuraPhp\Structura\Expr;
use StructuraPhp\Structura\ExprScript;
use StructuraPhp\Structura\Tests\Helper\ArchitectureAsserts;

#[CoversClass(ToOnlyDependOn::class)]
#[CoversMethod(DependencyAssert::class, 'toOnlyDependOn')]
final class ToOnlyDependOnTest extends TestCase
{
    use ArchitectureAsserts;

    #[DataProvider('getClassLikeWithDependsProvider')]
    public function testToOnlyDependOnWithClass(string $raw): void
    {
        $rules = $this
            ->allClasses()
            ->fromRaw($raw)
            ->should(
                static fn (Expr $assert): Expr => $assert
                    ->toOnlyDependOn(
                        names: [
                            ArrayAccess::class,
                            Exception::class,
                            Stringable::class,
                        ],
                        patterns: [
                            'Depend\(Bar|Bap)',
                            'Stri.+',
                        ],
                    ),
            );

        self::assertRulesPass(
            $rules,
            sprintf(
                'to only depend on these namespaces <promote>%s, %s, %s, [2+]</promote>',
                ArrayAccess::class,
                Exception::class,
                Stringable::class,
            ),
        );
    }

    /**
     * @param array<int, int> $lines
     */
    #[DataProvider('getScriptWithDependsProvider')]
    public function testToOnlyDependOnWithScript(string $raw, string $exceptName, array $lines): void
    {
        $rules = $this
            ->allScripts()
            ->fromRaw($raw)
            ->should(
                static fn (ExprScript $assert): ExprScript => $assert
                    ->toOnlyDependOn(
                        names: [
                            ArrayAccess::class,
                            Exception::class,
                            Stringable::class,
                        ],
                        patterns: [
                            'Depend\(Bar|Bap)',
                            'Stri.+',
                        ],
                    ),
            );

        self::assertRulesPass(
            $rules,
            sprintf(
                'to only depend on these namespaces <promote>%s, %s, %s, [2+]</promote>',
                ArrayAccess::class,
                Exception::class,
                Stringable::class,
            ),
        );
    }

    #[DataProvider('getClassLikeWithDependsProvider')]
    public function testShouldFailToOnlyDependOn(string $raw): void
    {
        $rules = $this
            ->allClasses()
            ->fromRaw($raw)
            ->should(
                static fn (Expr $assert): Expr => $assert
                    ->toOnlyDependOn(patterns: ['Depend\Bap']),
            );

        self::assertRulesViolation(
            $rules,
            [
                \sprintf(
                    'Resource <promote>Foo</promote> must only depend on these namespaces <promote>%s</promote> but depends on <fire>%s</fire>',
                    'Depend\Bap',
                    'ArrayAccess',
                ),
                \sprintf(
                    'Resource <promote>Foo</promote> must only depend on these namespaces <promote>%s</promote> but depends on <fire>%s</fire>',
                    'Depend\Bap',
                    'Depend\Bar',
                ),
                \sprintf(
                    'Resource <promote>Foo</promote> must only depend on these namespaces <promote>%s</promote> but depends on <fire>%s</fire>',
                    'Depend\Bap',
                    'Exception',
                ),
                \sprintf(
                    'Resource <promote>Foo</promote> must only depend on these namespaces <promote>%s</promote> but depends on <fire>%s</fire>',
                    'Depend\Bap',
                    'Stringable',
                ),
            ],
            [3, 5, 13, 9],
        );
    }

    public static function getClassLikeWithDependsProvider(): Generator
    {
        yield 'class' => [
            <<<'PHP'
            <?php
            
            use ArrayAccess;
            use Depend\Bap;
            use Depend\Bar;
            
            class Foo {
                public function __construct(ArrayAccess $arrayAccess) {
                    \Stringable::class;
                }

                public function __toString(): string {
                    return $this->arrayAccess['foo'] ?? throw new \Exception();
                }
            }
            PHP,
        ];
    }

    /**
     * @param array<int, int> $lines
     */
    #[DataProvider('getScriptWithDependsProvider')]
    public function testShouldFailToOnlyDependOnWithScript(
        string $raw,
        string $exceptName,
        array $lines,
    ): void {
        $rules = $this
            ->allScripts()
            ->fromRaw($raw)
            ->should(
                static fn (ExprScript $assert): ExprScript => $assert
                    ->toOnlyDependOn(patterns: ['Depend\Bap']),
            );

        self::assertRulesViolation(
            $rules,
            [
                \sprintf(
                    'Resource <promote>%s</promote> must only depend on these namespaces <promote>%s</promote> but depends on <fire>%s</fire>',
                    $exceptName,
                    'Depend\Bap',
                    'ArrayAccess',
                ),
                \sprintf(
                    'Resource <promote>%s</promote> must only depend on these namespaces <promote>%s</promote> but depends on <fire>%s</fire>',
                    $exceptName,
                    'Depend\Bap',
                    'Depend\Bar',
                ),
                \sprintf(
                    'Resource <promote>%s</promote> must only depend on these namespaces <promote>%s</promote> but depends on <fire>%s</fire>',
                    $exceptName,
                    'Depend\Bap',
                    'Exception',
                ),
                \sprintf(
                    'Resource <promote>%s</promote> must only depend on these namespaces <promote>%s</promote> but depends on <fire>%s</fire>',
                    $exceptName,
                    'Depend\Bap',
                    'Stringable',
                ),
            ],
            $lines,
        );
    }

    public static function getScriptWithDependsProvider(): Generator
    {
        yield 'script with namespace' => [
            <<<'PHP'
            <?php

            namespace Foo;

            use ArrayAccess;
            use Depend\Bap;
            use Depend\Bar;
            
            function foo(ArrayAccess $arrayAccess) {
                \Stringable::class;
            }

            function bar(): string {
                return $this->arrayAccess['foo'] ?? throw new \Exception();
            }
            PHP,
            'Foo',
            [5, 7, 14, 10],
        ];

        yield 'script without namespace' => [
            <<<'PHP'
            <?php

            use ArrayAccess;
            use Depend\Bap;
            use Depend\Bar;
            
            function foo(ArrayAccess $arrayAccess) {
                \Stringable::class;
            }

            function bar(): string {
                return $this->arrayAccess['foo'] ?? throw new \Exception();
            }
            PHP,
            'tmp/run_0.php',
            [3, 5, 12, 8],
        ];
    }

    public function testShouldFailToOnlyDependOnNameOnly(): void
    {
        $rules = $this
            ->allClasses()
            ->fromRaw('<?php class Foo { public function bar(\ArrayAccess $a, \Countable $c): void {} }')
            ->should(static fn (Expr $assert): Expr => $assert->toOnlyDependOn(names: ArrayAccess::class));

        self::assertRulesViolation(
            $rules,
            'Resource <promote>Foo</promote> must only depend on these namespaces <promote>ArrayAccess</promote> but depends on <fire>Countable</fire>',
        );
    }
}
