<?php

declare(strict_types=1);

namespace StructuraPhp\Structura\Builder;

use StructuraPhp\Structura\Contracts\AnalysisListenerInterface;
use StructuraPhp\Structura\Events\ExceptEvent;
use StructuraPhp\Structura\Events\NoticeEvent;
use StructuraPhp\Structura\Events\PassEvent;
use StructuraPhp\Structura\Events\ViolationEvent;
use StructuraPhp\Structura\Events\WarningEvent;
use StructuraPhp\Structura\ValueObjects\AssertValueObject;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * @phpstan-import-type ViolationsByTest from \StructuraPhp\Structura\ValueObjects\AnalyseValueObject
 */
class AssertBuilder implements AnalysisListenerInterface, EventSubscriberInterface
{
    private const FAILURE = 0;

    private const PASS = 1;

    private const WARNING = 2;

    private const NOTICE = 3;

    /** weight of each state: a state is only replaced by a more severe one, whatever the order of the events */
    private const SEVERITY = [
        self::PASS => 0,
        self::NOTICE => 1,
        self::WARNING => 2,
        self::FAILURE => 3,
    ];

    /** the states from the least to the most severe, indexed by their weight */
    private const BY_SEVERITY = [self::PASS, self::NOTICE, self::WARNING, self::FAILURE];

    /** @var array<string,int> */
    private array $pass = [];

    /** @var ViolationsByTest */
    private array $violations = [];

    /** @var array<string, array<int, string>> */
    private array $warnings = [];

    /** @var array<string, string> */
    private array $notices = [];

    /** @var array<string, array<int, string>> */
    private array $exceptions = [];

    public static function getSubscribedEvents(): array
    {
        return [
            PassEvent::class => 'onPass',
            ViolationEvent::class => 'onViolation',
            WarningEvent::class => 'onWarning',
            NoticeEvent::class => 'onNotice',
            ExceptEvent::class => 'onExcept',
        ];
    }

    public function onPass(PassEvent $event): void
    {
        $this->escalate($event->key, self::PASS);
    }

    public function onViolation(ViolationEvent $event): void
    {
        $this->escalate($event->key, self::FAILURE);

        // appended one by one: array_merge() would copy all the violations already collected, on each file
        $this->violations[$event->key] ??= [];
        foreach ($event->violations as $violation) {
            $this->violations[$event->key][] = $violation;
        }
    }

    public function onWarning(WarningEvent $event): void
    {
        if ($event->isAssertionWarning) {
            $this->escalate($event->key, self::WARNING);
        }

        $this->warnings[$event->key][] = $event->message;
    }

    public function onNotice(NoticeEvent $event): void
    {
        $this->escalate($event->key, self::NOTICE);
        $this->notices[$event->key] = $event->message;
    }

    public function onExcept(ExceptEvent $event): void
    {
        if (\is_string($event->key)) {
            $this->exceptions[$event->key][] = $event->message;
        }
    }

    public function getAssertValueObject(): AssertValueObject
    {
        return new AssertValueObject(
            $this->pass,
            $this->violations,
            $this->exceptions,
            $this->warnings,
            $this->notices,
        );
    }

    private function escalate(string $key, int $state): void
    {
        $current = $this->pass[$key] ?? $state;

        $this->pass[$key] = self::BY_SEVERITY[max(self::SEVERITY[$state], self::SEVERITY[$current])];
    }
}
