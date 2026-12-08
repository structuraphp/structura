<?php

declare(strict_types=1);

namespace StructuraPhp\Structura\ValueObjects;

use PhpParser\Node\Expr\Include_;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\Declare_;
use PhpParser\Node\Stmt\Return_;
use Stringable;
use StructuraPhp\Structura\Enums\DependenciesType;

class ScriptDescription
{
    /** @var array<int,string> */
    protected array $classDependencies = [];

    /** @var array<int,string> */
    protected array $functionDependencies = [];

    /** @var array<int,string> */
    protected array $docBlockDependencies = [];

    /** @var array<string,int> */
    protected array $classDependencyLines = [];

    /** @var array<string,int> */
    protected array $functionDependencyLines = [];

    /** @var array<string,int> */
    protected array $docBlockDependencyLines = [];

    protected string $fileBasename = '';

    /**
     * @param array<int,Include_> $includes
     * @param array<int,Class_> $anonymousClasses
     */
    public function __construct(
        public readonly ?string $namespace,
        public readonly ?Declare_ $declare,
        public readonly array $includes,
        public readonly array $anonymousClasses,
        public readonly ?Return_ $rootReturn,
    ) {}

    public function getResourceName(): string
    {
        return $this->namespace ?? $this->getFileBasename();
    }

    /**
     * @return array<int,string>
     */
    public function getClassDependencies(): array
    {
        return $this->classDependencies;
    }

    /**
     * @return array<string,int> dependency => line of its first occurrence
     */
    public function getClassDependencyLines(): array
    {
        return $this->classDependencyLines;
    }

    /**
     * @return array<int,string>
     */
    public function getFunctionDependencies(): array
    {
        return $this->functionDependencies;
    }

    /**
     * @return array<string,int> dependency => line of its first occurrence
     */
    public function getFunctionDependencyLines(): array
    {
        return $this->functionDependencyLines;
    }

    /**
     * @return array<int,string>
     */
    public function getDocBlockDependencies(): array
    {
        return $this->docBlockDependencies;
    }

    /**
     * @return array<string,int> dependency => line of its first occurrence
     */
    public function getDocBlockDependencyLines(): array
    {
        return $this->docBlockDependencyLines;
    }

    /**
     * @param array<string,int> $classDependencies
     */
    public function setClassDependencies(array $classDependencies): self
    {
        $this->classDependencyLines = $classDependencies;
        $this->classDependencies = array_keys($classDependencies);

        return $this;
    }

    /**
     * @param array<string,int> $dependencies
     */
    public function setFunctionDependencies(array $dependencies): self
    {
        $this->functionDependencyLines = $dependencies;
        $this->functionDependencies = array_keys($dependencies);

        return $this;
    }

    /**
     * @param array<string,int> $docBlockDependencies
     */
    public function setDocBlockDependencies(array $docBlockDependencies): self
    {
        $this->docBlockDependencyLines = $docBlockDependencies;
        $this->docBlockDependencies = array_keys($docBlockDependencies);

        return $this;
    }

    public function getFileBasename(): string
    {
        return $this->fileBasename;
    }

    public function setFilePathname(string $fileBasename): self
    {
        $this->fileBasename = $fileBasename;

        return $this;
    }

    public function hasAnonymousClasses(): bool
    {
        return $this->anonymousClasses !== [];
    }

    public function countAnonymousClasses(): int
    {
        return \count($this->anonymousClasses);
    }

    public function getRootReturn(): ?Return_
    {
        return $this->rootReturn;
    }

    public function hasDeclare(
        string $key,
        string $value,
    ): bool {
        if (!$this->declare instanceof Declare_) {
            return false;
        }

        foreach ($this->declare->declares as $declare) {
            if (
                $declare->key->name === $key
                && $declare->value->getAttribute('rawValue') === $value
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<int,string> $patterns
     *
     * @return array<int,string>
     */
    public function getDependenciesByPatterns(
        array $patterns,
        DependenciesType $type = DependenciesType::All,
    ): array {
        $matches = [];
        if ($patterns === []) {
            return [];
        }

        $pattern = implode('|', $patterns);

        /** @var array<int,string>|false $match */
        $match = preg_grep(
            '/^(?:' . $this->customPregQuote($pattern) . ')$/',
            $this->getDependenciesByType($type),
        );

        if ($match !== false) {
            return array_merge($matches, $match);
        }

        return $matches;
    }

    /**
     * @param array<int,string> $patterns
     *
     * @return array<int,string>
     */
    public function getDependenciesFunctionByPatterns(
        array $patterns,
    ): array {
        if ($patterns === []) {
            return [];
        }

        $pattern = implode('|', $patterns);

        /** @var array<int,string>|false $match */
        $match = preg_grep(
            '/^(?:' . $this->customPregQuote($pattern) . ')$/',
            $this->getFunctionDependencies(),
        );

        if ($match !== false) {
            return $match;
        }

        return [];
    }

    /**
     * @param array<int,string> $patterns
     */
    public function hasNamespaceByPatterns(array $patterns): bool
    {
        if ($patterns === []) {
            return false;
        }

        $pattern = implode('|', $patterns);

        return (bool) preg_match(
            '/^(?:' . $this->customPregQuote($pattern) . ')$/',
            $this->namespace ?? '',
        );
    }

    /**
     * @param array<int,string> $allowedCharacters
     */
    protected function customPregQuote(
        string $subject,
        array $allowedCharacters = ['^', '$', '\\'],
    ): string {
        $mapping = [];
        foreach ($allowedCharacters as $char) {
            $mapping[$char] = '\\' . $char;
        }

        return strtr($subject, $mapping);
    }

    /**
     * @return array<int,string|Stringable>
     */
    private function getDependenciesByType(DependenciesType $dependenciesType): array
    {
        return match ($dependenciesType) {
            DependenciesType::All => $this->getClassDependencies(),
            DependenciesType::PhpDoc => $this->getDocBlockDependencies(),
            default => [],
        };
    }
}
