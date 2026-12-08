<?php

declare(strict_types=1);

namespace StructuraPhp\Structura\Services;

use Generator;
use InvalidArgumentException;
use Psr\EventDispatcher\EventDispatcherInterface;
use StructuraPhp\Structura\AbstractExpr;
use StructuraPhp\Structura\Contracts\ExprInterface;
use StructuraPhp\Structura\Contracts\ExprScriptInterface;
use StructuraPhp\Structura\Contracts\PathResolverAwareInterface;
use StructuraPhp\Structura\Enums\ExprType;
use StructuraPhp\Structura\Events\ExceptEvent;
use StructuraPhp\Structura\Events\NoticeEvent;
use StructuraPhp\Structura\Events\PassEvent;
use StructuraPhp\Structura\Events\ViolationEvent;
use StructuraPhp\Structura\Events\WarningEvent;
use StructuraPhp\Structura\Exception\Console\EventException;
use StructuraPhp\Structura\ValueObjects\ClassDescription;
use StructuraPhp\Structura\ValueObjects\RuleValueObject;
use StructuraPhp\Structura\ValueObjects\ScriptDescription;
use StructuraPhp\Structura\ValueObjects\SourceTestValueObject;
use StructuraPhp\Structura\ValueObjects\ViolationValueObject;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Finder\SplFileInfo;

final class ExecuteService
{
    private ParseService $parseService;

    public function __construct(
        private readonly EventDispatcherInterface $dispatcher,
        private readonly RuleValueObject $ruleValueObject,
        private readonly ?SourceTestValueObject $sourceTest = null,
        private readonly ?BaselineService $baseline = null,
    ) {
        $this->parseService = new ParseService(
            $this->ruleValueObject->getDescriptorType(),
        );
    }

    public function assert(): void
    {
        if ($this->ruleValueObject->missingDirectory !== null) {
            $this->dispatcher->dispatch(new NoticeEvent(
                key: $this->ruleValueObject->missingDirectory,
                message: sprintf(
                    'Directory not found: "%s". Assertions were skipped.',
                    $this->ruleValueObject->missingDirectory,
                ),
            ));

            return;
        }

        $paths = $this->ruleValueObject->finder instanceof Finder
            ? $this->listPaths($this->ruleValueObject->finder)
            : null;

        $description = $paths === null
            ? $this->parseRawFiles()
            : $this->parseFiles($paths);

        if ($paths === []) {
            $message = sprintf(
                'No PHP files found for test "<promote>%s</promote>". Assertions were skipped.',
                $this->sourceTest->testClassname ?? '',
            );

            $this->dispatcher->dispatch(new NoticeEvent(
                key: $message,
                message: $message,
            ));
        }

        $this->execute($description, $this->ruleValueObject->should);
    }

    /**
     * The directory is walked once, keeping only the paths: Finder::count() would walk it again,
     * and Finder::sortByName() keeps the SplFileInfo of every file in memory (about 9 KB each).
     * The paths are sorted as sortByName() does, so the files are analysed in the same order.
     *
     * @return array<int, string>
     */
    private function listPaths(Finder $finder): array
    {
        $paths = [];
        foreach ($finder as $file) {
            $paths[] = $file->getRealPath();
        }

        sort($paths, SORT_STRING);

        return $paths;
    }

    /**
     * @param array<int, string> $paths
     *
     * @return Generator<ClassDescription|ScriptDescription>
     */
    private function parseFiles(array $paths): Generator
    {
        foreach ($paths as $path) {
            yield from $this->parseFile((new SplFileInfo($path, '', ''))->getContents(), $path);
        }
    }

    /**
     * @return Generator<ClassDescription|ScriptDescription>
     */
    private function parseRawFiles(): Generator
    {
        foreach ($this->ruleValueObject->raws as $path => $raw) {
            yield from $this->parseFile($raw, $path);
        }
    }

    /**
     * A generator that throws is over: the parse error is caught here, per file, so that the files
     * sorted after the invalid one are still produced. It is reported as a notice.
     *
     * @return Generator<ClassDescription|ScriptDescription>
     */
    private function parseFile(string $raw, string $path): Generator
    {
        try {
            yield from $this->parseService->parseRaw($raw, $path);
        } catch (EventException $eventException) {
            $this->dispatcher->dispatch($eventException->event);
        }
    }

    /**
     * @param Generator<ClassDescription|ScriptDescription> $descriptions
     */
    private function execute(Generator $descriptions, AbstractExpr $assertions): void
    {
        /** @var AbstractExpr|ExprInterface $assert */
        foreach ($assertions as $assert) {
            $this->dispatcher->dispatch(new PassEvent((string) $assert));
        }

        $this->injectPathResolvers($assertions);

        /** @var ScriptDescription $description */
        foreach ($descriptions as $description) {
            if ($this->executeThat($description)) {
                continue;
            }

            $this->executeShould($assertions, $description);
        }
    }

    private function executeThat(ClassDescription|ScriptDescription $description): bool
    {
        if (!$this->ruleValueObject->that instanceof AbstractExpr) {
            return false;
        }

        /** @var AbstractExpr|ExprInterface $assert */
        foreach ($this->ruleValueObject->that as $assert) {
            $predicate = $this->predicate($assert, $description);

            if (!$predicate) {
                return true;
            }
        }

        return false;
    }

    private function executeShould(
        AbstractExpr $assertions,
        ClassDescription|ScriptDescription $description,
    ): void {
        /** @var AbstractExpr|ExprInterface $assert */
        foreach ($assertions as $assert) {
            $predicate = $this->predicate($assert, $description);

            $isExcept = $this
                ->ruleValueObject
                ->except
                ?->isExcept($description, $assert::class);

            if ($isExcept === true) {
                if (!$predicate) {
                    $this->dispatcher->dispatch(new ExceptEvent(
                        key: $description->getResourceName(),
                        message: (string) $assert,
                    ));

                    continue;
                }

                $this->dispatcher->dispatch(new WarningEvent(
                    key: (string) $assert,
                    message: sprintf(
                        '<promote>%s</promote> exception for <promote>%s</promote> is no longer applicable',
                        $assert::class,
                        $description->getResourceName(),
                    ),
                    isAssertionWarning: true,
                ));
            }

            if (!$predicate) {
                $computed = $this->computeViolations($assert, $description);
                $violations = $this->withoutTolerated($computed);

                // a failing rule without violations stays a failure, a fully tolerated one keeps its pass
                if ($computed === [] || $violations !== []) {
                    $this->dispatcher->dispatch(new ViolationEvent(
                        key: (string) $assert,
                        violations: $violations,
                    ));
                }
            }
        }
    }

    private function assertGroup(
        AbstractExpr $assertions,
        ClassDescription|ScriptDescription $description,
    ): bool {
        $isPass = true;

        /** @var AbstractExpr|ExprInterface $assert */
        foreach ($assertions as $key => $assert) {
            $predicate = $this->predicate($assert, $description);

            $isExcept = $this
                ->ruleValueObject
                ->except
                ?->isExcept($description, $assert::class);

            if ($isExcept === true) {
                if (!$predicate) {
                    $this->dispatcher->dispatch(new ExceptEvent(
                        key: $description->getResourceName(),
                        message: (string) $assert,
                    ));

                    continue;
                }

                $this->dispatcher->dispatch(new WarningEvent(
                    key: (string) $assert,
                    message: sprintf(
                        '<promote>%s</promote> exception for <promote>%s</promote> is no longer applicable',
                        $assert::class,
                        $description->getResourceName(),
                    ),
                    isAssertionWarning: true,
                ));
            }

            if ($key === 0) {
                $isPass = $predicate;
            }

            if ($assertions->getExprType() === ExprType::And) {
                $isPass = $isPass && $predicate;

                continue;
            }

            $isPass = $isPass || $predicate;
            if ($isPass) {
                return true;
            }
        }

        return $isPass;
    }

    private function predicate(
        AbstractExpr|ExprInterface $assert,
        ClassDescription|ScriptDescription $description,
    ): bool {
        if ($assert instanceof ExprScriptInterface) {
            return $assert->assert($description);
        }

        if ($assert instanceof ExprInterface && $description instanceof ClassDescription) {
            return $assert->assert($description);
        }

        if ($assert instanceof AbstractExpr) {
            return $this->assertGroup($assert, $description);
        }

        throw new InvalidArgumentException();
    }

    /**
     * @return array<int, ViolationValueObject>
     */
    private function computeViolations(
        AbstractExpr|ExprInterface $assert,
        ClassDescription|ScriptDescription $description,
    ): array {
        if ($assert instanceof ExprScriptInterface) {
            return $assert->getViolation($description);
        }

        if ($assert instanceof ExprInterface && $description instanceof ClassDescription) {
            return $assert->getViolation($description);
        }

        if ($assert instanceof AbstractExpr) {
            return $assert->getViolations($description);
        }

        throw new InvalidArgumentException();
    }

    /**
     * @param array<int, ViolationValueObject> $violations
     *
     * @return array<int, ViolationValueObject>
     */
    private function withoutTolerated(array $violations): array
    {
        return array_filter(
            $violations,
            fn (ViolationValueObject $violation): bool => !$this->baseline instanceof BaselineService
                || !$this->sourceTest instanceof SourceTestValueObject
                || !$this->baseline->isTolerated($this->sourceTest, $violation),
        );
    }

    /**
     * Injects path resolvers into all PathResolverAwareInterface assertions,
     * recursively descending into nested AbstractExpr groups (or/and).
     */
    private function injectPathResolvers(AbstractExpr $assertions): void
    {
        /** @var AbstractExpr|ExprInterface $assert */
        foreach ($assertions as $assert) {
            if ($assert instanceof PathResolverAwareInterface) {
                $assert->setPathResolvers($this->ruleValueObject->pathResolvers);
            }

            if ($assert instanceof AbstractExpr) {
                $this->injectPathResolvers($assert);
            }
        }
    }
}
