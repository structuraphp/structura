<?php

declare(strict_types=1);

namespace StructuraPhp\Structura\Builder;

use StructuraPhp\Structura\AbstractExpr;
use StructuraPhp\Structura\Except;
use StructuraPhp\Structura\ValueObjects\RuleValueObject;
use Symfony\Component\Finder\Finder;

class RuleBuilder
{
    /** @var array<string, string> */
    public array $raws = [];

    public ?Finder $finder = null;

    public ?string $missingDirectory = null;

    public ?AbstractExpr $that = null;

    public AbstractExpr $should;

    public ?Except $except = null;

    /** @var array<string, string> */
    private array $pathResolvers = [];

    public function addRaw(string $raw, string $pathname): self
    {
        if ($pathname === '') {
            $nb = count($this->raws);
            $pathname = 'tmp/run_' . $nb . '.php';
        }

        $this->raws[$pathname] = $raw;

        return $this;
    }

    public function setFinder(Finder $finder): self
    {
        $this->finder = $finder;

        return $this;
    }

    /**
     * The directory of the rule does not exist: the rule is kept, and reported when it is executed.
     */
    public function setMissingDirectory(string $directory): self
    {
        $this->missingDirectory = $directory;

        return $this;
    }

    public function setThat(AbstractExpr $that): self
    {
        $this->that = $that;

        return $this;
    }

    public function setShould(AbstractExpr $should): self
    {
        $this->should = $should;

        return $this;
    }

    public function setExpect(Except $expect): self
    {
        $this->except = $expect;

        return $this;
    }

    /**
     * @param array<string, string> $pathResolvers
     */
    public function setPathResolvers(array $pathResolvers): self
    {
        $this->pathResolvers = $pathResolvers;

        return $this;
    }

    public function getRuleObject(): RuleValueObject
    {
        return new RuleValueObject(
            raws: $this->raws,
            finder: $this->finder,
            that: $this->that,
            except: $this->except,
            should: $this->should,
            pathResolvers: $this->pathResolvers,
            missingDirectory: $this->missingDirectory,
        );
    }
}
