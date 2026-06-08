<?php

declare(strict_types=1);

namespace Levelbrook\Forall;

/**
 * A generated value together with a lazily-computed tree of "smaller"
 * candidates (a rose tree).
 *
 * Shrinking is the feature that separates property-based testing from plain
 * fuzzing: when a property fails, the engine walks this tree to find the
 * simplest input that still reproduces the failure, so you are handed
 * `[0]` instead of `[83, -1294, 7, ...]`.
 *
 * @template T
 */
final class Shrinkable
{
    /** @var \Closure(): iterable<Shrinkable> */
    private \Closure $shrinks;

    /**
     * @param T $value
     * @param (\Closure(): iterable<Shrinkable>)|null $shrinks
     */
    public function __construct(public readonly mixed $value, ?\Closure $shrinks = null)
    {
        $this->shrinks = $shrinks ?? static fn (): array => [];
    }

    /** A value with no smaller candidates. */
    public static function leaf(mixed $value): self
    {
        return new self($value);
    }

    /** @return iterable<Shrinkable> */
    public function shrinks(): iterable
    {
        return ($this->shrinks)();
    }

    /**
     * Map a function over the value, preserving the shrink structure.
     *
     * @param callable(T): mixed $f
     */
    public function map(callable $f): self
    {
        return new self($f($this->value), function () use ($f): iterable {
            foreach ($this->shrinks() as $child) {
                yield $child->map($f);
            }
        });
    }
}
