<?php

declare(strict_types=1);

namespace StructuraPhp\Structura\Tests\Unit\Builder;

use Generator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use StructuraPhp\Structura\Builder\AssertBuilder;
use StructuraPhp\Structura\Events\NoticeEvent;
use StructuraPhp\Structura\Events\PassEvent;
use StructuraPhp\Structura\Events\ViolationEvent;
use StructuraPhp\Structura\Events\WarningEvent;
use StructuraPhp\Structura\ValueObjects\ViolationValueObject;

#[CoversClass(AssertBuilder::class)]
final class AssertBuilderTest extends TestCase
{
    private const KEY = 'to be final';

    private const FAILURE = 0;

    private const PASS = 1;

    private const WARNING = 2;

    private const NOTICE = 3;

    /**
     * @param array<int, string> $events
     */
    #[DataProvider('getEventOrderProvider')]
    public function testTheMostSevereStateWinsWhateverTheOrder(array $events, int $expected): void
    {
        $builder = new AssertBuilder();

        foreach ($events as $event) {
            match ($event) {
                'pass' => $builder->onPass(new PassEvent(self::KEY)),
                'violation' => $builder->onViolation(new ViolationEvent(self::KEY, [])),
                'warning' => $builder->onWarning(new WarningEvent(self::KEY, 'warning', true)),
                'plain-warning' => $builder->onWarning(new WarningEvent(self::KEY, 'warning')),
                'notice' => $builder->onNotice(new NoticeEvent(self::KEY, 'notice')),
                default => self::fail(sprintf('Unknown event "%s".', $event)),
            };
        }

        self::assertSame([self::KEY => $expected], $builder->getAssertValueObject()->pass);
    }

    public static function getEventOrderProvider(): Generator
    {
        yield 'pass then violation' => [['pass', 'violation'], self::FAILURE];

        yield 'violation then pass' => [['violation', 'pass'], self::FAILURE];

        yield 'violation then warning' => [['violation', 'warning'], self::FAILURE];

        yield 'warning then violation' => [['warning', 'violation'], self::FAILURE];

        yield 'violation then notice' => [['violation', 'notice'], self::FAILURE];

        yield 'notice then violation' => [['notice', 'violation'], self::FAILURE];

        yield 'violation then plain warning' => [['violation', 'plain-warning'], self::FAILURE];

        yield 'warning then pass' => [['warning', 'pass'], self::WARNING];

        yield 'pass then warning' => [['pass', 'warning'], self::WARNING];

        yield 'warning then notice' => [['warning', 'notice'], self::WARNING];

        yield 'notice then warning' => [['notice', 'warning'], self::WARNING];

        yield 'notice then pass' => [['notice', 'pass'], self::NOTICE];

        yield 'pass then notice' => [['pass', 'notice'], self::NOTICE];

        yield 'pass then plain warning' => [['pass', 'plain-warning'], self::PASS];

        yield 'pass only' => [['pass'], self::PASS];
    }

    public function testViolationsOfTheSameKeyAreAccumulated(): void
    {
        $builder = new AssertBuilder();

        $first = new ViolationValueObject('first', 'Foo', 1, 'a.php', '');
        $second = new ViolationValueObject('second', 'Foo', 2, 'b.php', '');

        $builder->onViolation(new ViolationEvent(self::KEY, [$first]));
        $builder->onViolation(new ViolationEvent(self::KEY, [$second]));

        self::assertSame([self::KEY => [$first, $second]], $builder->getAssertValueObject()->violations);
    }
}
