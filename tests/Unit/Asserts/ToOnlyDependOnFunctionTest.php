<?php

declare(strict_types=1);

namespace StructuraPhp\Structura\Tests\Unit\Asserts;

use Generator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use StructuraPhp\Structura\Asserts\ToOnlyDependOnFunction;
use StructuraPhp\Structura\Concerns\ExprScript\DependencyAssert;
use StructuraPhp\Structura\Expr;
use StructuraPhp\Structura\ExprScript;
use StructuraPhp\Structura\Tests\Helper\ArchitectureAsserts;

#[CoversClass(ToOnlyDependOnFunction::class)]
#[CoversMethod(DependencyAssert::class, 'toOnlyDependOnFunction')]
class ToOnlyDependOnFunctionTest extends TestCase
{
    use ArchitectureAsserts;

    #[DataProvider('getClassLikeWithFunction')]
    public function testToOnlyDependOnFunctionWithClass(string $raw, string $exceptName): void
    {
        $rules = $this
            ->allClasses()
            ->fromRaw($raw)
            ->should(
                static fn (Expr $assert): Expr => $assert
                    ->toOnlyDependOnFunction(
                        names: ['strtolower', 'mb_strlen'],
                        patterns: ['array_.+', 'date_.+'],
                    ),
            );

        self::assertRulesPass(
            $rules,
            'to only depend on function <promote>strtolower, mb_strlen, array_.+, [1+]</promote>',
        );
    }

    /**
     * @param array<int, int> $lines
     */
    #[DataProvider('getScriptWithFunction')]
    public function testToOnlyDependOnFunctionWithScript(string $raw, string $exceptName, array $lines): void
    {
        $rules = $this
            ->allScripts()
            ->fromRaw($raw)
            ->should(
                static fn (ExprScript $assert): ExprScript => $assert
                    ->toOnlyDependOnFunction(
                        names: ['strtolower', 'mb_strlen'],
                        patterns: ['array_.+', 'date_.+'],
                    ),
            );

        self::assertRulesPass(
            $rules,
            'to only depend on function <promote>strtolower, mb_strlen, array_.+, [1+]</promote>',
        );
    }

    #[DataProvider('getClassLikeWithFunction')]
    public function testShouldFailToOnlyDependOnFunction(string $raw, string $exceptName = 'Foo'): void
    {
        $rules = $this
            ->allClasses()
            ->fromRaw($raw)
            ->should(
                static fn (Expr $assert): Expr => $assert
                    ->toOnlyDependOnFunction(
                        names: ['strtoupper', 'date_create'],
                        patterns: 'mb_.+',
                    ),
            );

        self::assertRulesViolation(
            $rules,
            [
                \sprintf(
                    'Resource <promote>%s</promote> must only depend on functions <promote>%s</promote> but depends on <fire>%s</fire>',
                    $exceptName,
                    'strtoupper, date_create, mb_.+',
                    'array_merge',
                ),
                sprintf(
                    'Resource <promote>%s</promote> must only depend on functions <promote>%s</promote> but depends on <fire>%s</fire>',
                    $exceptName,
                    'strtoupper, date_create, mb_.+',
                    'strtolower',
                ),
            ],
            [6, 5],
        );
    }

    public static function getClassLikeWithFunction(): Generator
    {
        yield 'anonymous class' => [
            '<?php
             return new class {
                public function __invoke() {
                    mb_strlen("FOO");
                    strtolower("FOO");
                    array_merge([], []);
                    date_create("now");
                }
            };',
            'Anonymous',
        ];
    }

    /**
     * @param array<int, int> $lines
     */
    #[DataProvider('getScriptWithFunction')]
    public function testShouldFailToOnlyDependOnFunctionWithScript(
        string $raw,
        string $exceptName,
        array $lines,
    ): void {
        $rules = $this
            ->allScripts()
            ->fromRaw($raw)
            ->should(
                static fn (ExprScript $assert): ExprScript => $assert
                    ->toOnlyDependOnFunction(
                        names: ['strtoupper', 'date_create'],
                        patterns: 'mb_.+',
                    ),
            );

        self::assertRulesViolation(
            $rules,
            [
                \sprintf(
                    'Resource <promote>%s</promote> must only depend on functions <promote>%s</promote> but depends on <fire>%s</fire>',
                    $exceptName,
                    'strtoupper, date_create, mb_.+',
                    'array_merge',
                ),
                \sprintf(
                    'Resource <promote>%s</promote> must only depend on functions <promote>%s</promote> but depends on <fire>%s</fire>',
                    $exceptName,
                    'strtoupper, date_create, mb_.+',
                    'strtolower',
                ),
            ],
            $lines,
        );
    }

    public static function getScriptWithFunction(): Generator
    {
        yield 'script with namespace' => [
            <<<'PHP'
            <?php

            namespace Foo;

            function bar() {
                mb_strlen("BAR");
                strtolower("FOO");
                array_merge([], []);
                date_create("now");
            }
            PHP,
            'Foo',
            [8, 7],
        ];

        yield 'script without namespace' => [
            <<<'PHP'
            <?php

            function bar() {
                mb_strlen("BAR");
                strtolower("FOO");
                array_merge([], []);
                date_create("now");
            }
            PHP,
            'tmp/run_0.php',
            [6, 5],
        ];
    }

    #[DataProvider('getFunctionsOutsideSeveralPatterns')]
    public function testShouldFailWhenOnlyAPartOfTheNameMatchesOnePattern(string $function): void
    {
        $rules = $this
            ->allClasses()
            ->fromRaw(\sprintf('<?php class Foo { public function bar() { %s("x"); } }', $function))
            ->should(
                static fn (Expr $assert): Expr => $assert
                    ->toOnlyDependOnFunction(
                        names: [],
                        patterns: ['array_.+', 'str_.+', 'sprintf'],
                    ),
            );

        self::assertRulesViolation(
            $rules,
            \sprintf(
                'Resource <promote>Foo</promote> must only depend on functions <promote>array_.+, str_.+, sprintf</promote> but depends on <fire>%s</fire>',
                $function,
            ),
        );
    }

    public static function getFunctionsOutsideSeveralPatterns(): Generator
    {
        yield 'contains a pattern' => ['mb_str_split'];

        yield 'ends like the last pattern' => ['vsprintf'];
    }

    public function testToOnlyDependOnFunctionWithSeveralPatterns(): void
    {
        $rules = $this
            ->allClasses()
            ->fromRaw('<?php class Foo { public function bar() { array_merge([]); str_contains("a", "b"); sprintf("x"); } }')
            ->should(
                static fn (Expr $assert): Expr => $assert
                    ->toOnlyDependOnFunction(
                        names: [],
                        patterns: ['array_.+', 'str_.+', 'sprintf'],
                    ),
            );

        self::assertRulesPass(
            $rules,
            'to only depend on function <promote>array_.+, str_.+, sprintf</promote>',
        );
    }
}
