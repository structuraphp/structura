<?php

declare(strict_types=1);

namespace StructuraPhp\Structura\Tests\Unit\Visitors;

use Generator;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Return_;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use StructuraPhp\Structura\Enums\ClassType;
use StructuraPhp\Structura\Enums\VisibilityType;
use StructuraPhp\Structura\Tests\Helper\ParserHelper;
use StructuraPhp\Structura\ValueObjects\ClassDescription;
use StructuraPhp\Structura\ValueObjects\PropertyValueObject;
use StructuraPhp\Structura\Visitors\ClassDescriptionVisitor;

#[CoversClass(ClassDescriptionVisitor::class)]
final class ClassDescriptionVisitorTest extends TestCase
{
    use ParserHelper;

    public function testProperties(): void
    {
        $raw = <<<'PHP'
            <?php
            class Foo {
                public $a, $b;
                protected static int $c = 0;
                public function bar(int $x) {}
                public function __construct(
                    private readonly int $d,
                    int $e,
                    readonly string $f,
                ) {}
            }
            PHP;

        $visitor = new ClassDescriptionVisitor();
        $this->traverse($visitor, $raw);
        $class = $visitor->getClass();

        self::assertInstanceOf(ClassDescription::class, $class);
        self::assertSame(
            [
                ['a', VisibilityType::Public, 3, false, false],
                ['b', VisibilityType::Public, 3, false, false],
                ['c', VisibilityType::Protected, 4, true, false],
                ['d', VisibilityType::Private, 7, false, true],
                ['f', VisibilityType::Public, 9, false, true],
            ],
            array_map(
                static fn (PropertyValueObject $property): array => [
                    $property->name,
                    $property->visibility,
                    $property->line,
                    $property->isStatic(),
                    $property->isReadonly(),
                ],
                $class->properties,
            ),
        );
    }

    public function testPropertyAttributes(): void
    {
        $raw = <<<'PHP'
            <?php
            namespace App;
            use App\Attributes\Inject;
            class Foo {
                #[Inject, \Deprecated]
                public $a;
                public $b;
                public function __construct(#[Inject] private int $c) {}
            }
            PHP;

        $visitor = new ClassDescriptionVisitor();
        $this->traverse($visitor, $raw);
        $class = $visitor->getClass();

        self::assertInstanceOf(ClassDescription::class, $class);
        self::assertSame(
            [
                'a' => ['App\Attributes\Inject', 'Deprecated'],
                'b' => [],
                'c' => ['App\Attributes\Inject'],
            ],
            array_combine(
                array_map(
                    static fn (PropertyValueObject $property): string => $property->name,
                    $class->properties,
                ),
                array_map(
                    static fn (PropertyValueObject $property): array => array_map(
                        static fn (Name $name): string => $name->toString(),
                        $property->getAttributeNames(),
                    ),
                    $class->properties,
                ),
            ),
        );
    }

    /**
     * The same visitor parses every file of a rule: nothing from the previous
     * file may leak into the description of the next one.
     */
    #[DataProvider('getFilesInSequenceProvider')]
    public function testStateIsResetBetweenFiles(string $previous, string $next): void
    {
        $visitor = new ClassDescriptionVisitor();
        $this->traverse($visitor, $previous);
        $this->traverse($visitor, $next);

        $fresh = new ClassDescriptionVisitor();
        $this->traverse($fresh, $next);

        self::assertInstanceOf(ClassDescription::class, $visitor->getClass());
        self::assertEquals($fresh->getClass(), $visitor->getClass());
    }

    /**
     * @return Generator<string, array{string, string}>
     */
    public static function getFilesInSequenceProvider(): Generator
    {
        $previous = [
            'full class' => <<<'PHP'
                <?php
                declare(strict_types=1);
                namespace App;
                require 'bootstrap.php';
                #[Attr]
                final class Foo extends Base implements \Countable {
                    use Bar;
                    public const A = 1;
                    public int $a = 0;
                    public function __construct(private int $b) {}
                    public function f() { return new class {}; }
                }
                PHP,
            'backed enum' => '<?php namespace App; enum Status: string implements \JsonSerializable { case A = \'a\'; }',
            'interface' => '<?php namespace App; interface Foo extends Bar, Baz {}',
            'returned anonymous class' => '<?php return new class {};',
        ];

        $next = [
            'class' => '<?php class Bar {}',
            'assigned anonymous class' => '<?php $foo = new class {};',
        ];

        foreach ($previous as $previousKey => $previousRaw) {
            foreach ($next as $nextKey => $nextRaw) {
                yield sprintf('%s then %s', $previousKey, $nextKey) => [$previousRaw, $nextRaw];
            }
        }
    }

    #[DataProvider('getClassTypeProvider')]
    public function testClassType(string $raw, ClassType $expected): void
    {
        $visitor = new ClassDescriptionVisitor();
        $this->traverse($visitor, $raw);

        self::assertSame($expected, $visitor->getClass()?->classType);
    }

    public static function getClassTypeProvider(): Generator
    {
        yield 'named class' => ['<?php class Foo {}', ClassType::Class_];

        yield 'returned anonymous class' => ['<?php return new class {};', ClassType::AnonymousClass_];

        yield 'assigned anonymous class' => ['<?php $foo = new class {};', ClassType::Class_];
    }

    public function testRootReturnIsOnlyTheFileReturn(): void
    {
        $visitor = new ClassDescriptionVisitor();

        $this->traverse($visitor, '<?php return new class {};');
        self::assertInstanceOf(Return_::class, $visitor->getClass()?->rootReturn);

        $visitor = new ClassDescriptionVisitor();
        $this->traverse($visitor, '<?php class Foo { public function bar() { return 1; } }');
        self::assertNull($visitor->getClass()?->rootReturn);
    }

    public function testNestedAnonymousClassesDoNotReplaceTheMainClass(): void
    {
        $raw = <<<'PHP'
            <?php
            class Foo {
                public function bar() {
                    new class {};
                    new class {};
                }
            }
            PHP;

        $visitor = new ClassDescriptionVisitor();
        $this->traverse($visitor, $raw);
        $class = $visitor->getClass();

        self::assertSame('Foo', $class?->name);
        self::assertSame(ClassType::Class_, $class->classType);
        self::assertCount(2, $class->anonymousClasses);
    }

    public function testSecondNamedClassIsNotAnAnonymousClass(): void
    {
        $visitor = new ClassDescriptionVisitor();
        $this->traverse($visitor, '<?php class Foo {} class Bar {}');

        self::assertSame([], $visitor->getClass()?->anonymousClasses);
    }

    /**
     * A file without any class-like is not described as a class: the caller reports it.
     */
    #[DataProvider('getFilesWithoutClassProvider')]
    public function testFileWithoutClassHasNoDescription(string $raw): void
    {
        $visitor = new ClassDescriptionVisitor();
        $this->traverse($visitor, $raw);

        self::assertNull($visitor->getClass());
    }

    #[DataProvider('getFilesWithoutClassProvider')]
    public function testFileWithoutClassDoesNotKeepThePreviousClass(string $raw): void
    {
        $visitor = new ClassDescriptionVisitor();
        $this->traverse($visitor, '<?php namespace App; final class Foo {}');
        self::assertInstanceOf(ClassDescription::class, $visitor->getClass());

        $this->traverse($visitor, $raw);

        self::assertNull($visitor->getClass());
    }

    /**
     * @return Generator<string, array{string}>
     */
    public static function getFilesWithoutClassProvider(): Generator
    {
        yield 'echo' => ['<?php echo 1;'];

        yield 'function' => ['<?php function h() {}'];

        yield 'array return' => ['<?php return [];'];

        yield 'empty file' => ['<?php'];

        yield 'only declare' => ['<?php declare(strict_types=1);'];

        yield 'namespaced function' => ['<?php namespace App; function h() {}'];

        yield 'namespaced echo' => ['<?php namespace App\Sub; echo 1;'];

        yield 'braced namespace' => ['<?php namespace App { function h() {} }'];
    }

    #[DataProvider('getClassLineProvider')]
    public function testClassLineIsDeclarationLine(string $raw, int $expected): void
    {
        $visitor = new ClassDescriptionVisitor();
        $this->traverse($visitor, $raw);

        self::assertSame($expected, $visitor->getClass()?->lines);
    }

    /**
     * @return Generator<string, array{string, int}>
     */
    public static function getClassLineProvider(): Generator
    {
        $attributes = "<?php\n\n#[A]\n#[B]\n%s Foo {}";

        yield 'class with attributes' => [sprintf($attributes, 'final class'), 5];

        yield 'enum with attributes' => [sprintf($attributes, 'enum'), 5];

        yield 'interface with attributes' => [sprintf($attributes, 'interface'), 5];

        yield 'trait with attributes' => [sprintf($attributes, 'trait'), 5];

        yield 'anonymous class keeps its node line' => ["<?php\n\nreturn new class {};", 3];
    }
}
