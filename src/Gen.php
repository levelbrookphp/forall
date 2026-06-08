<?php

declare(strict_types=1);

namespace Levelbrook\Forall;

/**
 * A generator of arbitrary, shrinkable values of some type.
 *
 * Generators are composable: every combinator (`map`, `filter`, `listOf`,
 * `tuple`, ...) returns a new {@see Gen}, so you build complex structured data
 * out of small primitive pieces and shrinking is derived automatically.
 *
 * @template T
 */
final class Gen
{
    /** @var \Closure(Random): Shrinkable */
    private \Closure $run;

    private function __construct(\Closure $run)
    {
        $this->run = $run;
    }

    /**
     * Build a generator from a raw closure. Most users never need this; prefer
     * the named constructors and combinators below.
     *
     * @param \Closure(Random): Shrinkable $run
     */
    public static function of(\Closure $run): self
    {
        return new self($run);
    }

    /** Draw a value (and its shrink tree) from this generator. */
    public function generate(Random $random): Shrinkable
    {
        return ($this->run)($random);
    }

    // ---------------------------------------------------------------------
    // Primitive generators
    // ---------------------------------------------------------------------

    /** Always produces the same value, with no shrinks. */
    public static function constant(mixed $value): self
    {
        return new self(static fn (Random $r): Shrinkable => Shrinkable::leaf($value));
    }

    /** Integers in [$min, $max], shrinking toward 0 (or the nearest bound). */
    public static function int(int $min = -100, int $max = 100): self
    {
        $target = ($min <= 0 && 0 <= $max) ? 0 : ($min > 0 ? $min : $max);

        return new self(static function (Random $r) use ($min, $max, $target): Shrinkable {
            return self::shrinkableInt($r->intBetween($min, $max), $target);
        });
    }

    /** Integers in [1, $max]. */
    public static function positiveInt(int $max = 100): self
    {
        return self::int(1, $max);
    }

    /** Integers in [0, $max]. */
    public static function natural(int $max = 100): self
    {
        return self::int(0, $max);
    }

    /** Floats in [$min, $max), shrinking toward 0.0 (or the nearest bound). */
    public static function float(float $min = -100.0, float $max = 100.0): self
    {
        $target = ($min <= 0.0 && 0.0 <= $max) ? 0.0 : ($min > 0.0 ? $min : $max);

        return new self(static function (Random $r) use ($min, $max, $target): Shrinkable {
            return self::shrinkableFloat($r->floatBetween($min, $max), $target);
        });
    }

    /** true or false, shrinking toward false. */
    public static function bool(): self
    {
        return new self(static function (Random $r): Shrinkable {
            $v = $r->bool();

            return new Shrinkable($v, $v
                ? static fn (): iterable => [Shrinkable::leaf(false)]
                : null);
        });
    }

    /**
     * Pick one of the given fixed values, shrinking toward the first element
     * (so order your "simplest" candidates first).
     *
     * @param array<int, mixed> $values
     */
    public static function element(array $values): self
    {
        $values = array_values($values);
        if ($values === []) {
            throw new \InvalidArgumentException('Gen::element() needs at least one value.');
        }

        return new self(static function (Random $r) use ($values): Shrinkable {
            return self::shrinkableIndex($r->index(count($values)), $values);
        });
    }

    /** Alias of {@see element()}. */
    public static function elements(array $values): self
    {
        return self::element($values);
    }

    /**
     * Pick uniformly from one of the given generators.
     *
     * @param Gen ...$gens
     */
    public static function oneOf(self ...$gens): self
    {
        if ($gens === []) {
            throw new \InvalidArgumentException('Gen::oneOf() needs at least one generator.');
        }

        return new self(static function (Random $r) use ($gens): Shrinkable {
            return $gens[$r->index(count($gens))]->generate($r);
        });
    }

    /**
     * Either a value from $gen or null, shrinking toward null first.
     */
    public static function nullable(self $gen, int $nullPercent = 25): self
    {
        return new self(static function (Random $r) use ($gen, $nullPercent): Shrinkable {
            if ($r->intBetween(1, 100) <= $nullPercent) {
                return Shrinkable::leaf(null);
            }
            $inner = $gen->generate($r);

            // null is always the simplest candidate.
            return new Shrinkable($inner->value, static function () use ($inner): iterable {
                yield Shrinkable::leaf(null);

                yield from $inner->shrinks();
            });
        });
    }

    // ---------------------------------------------------------------------
    // String generators
    // ---------------------------------------------------------------------

    /** A single printable-ASCII character, shrinking toward 'a'. */
    public static function char(): self
    {
        return self::int(32, 126)->map(static fn (int $c): string => chr($c));
    }

    /**
     * Strings of length [$min, $max] over printable ASCII. Shrinks by both
     * dropping characters and simplifying individual characters.
     */
    public static function string(int $min = 0, int $max = 24): self
    {
        return self::listOf(self::char(), $min, $max)
            ->map(static fn (array $chars): string => implode('', $chars));
    }

    /** A latin-ish "word" of letters, length [$min, $max]. */
    public static function word(int $min = 1, int $max = 12): self
    {
        $letters = str_split('abcdefghijklmnopqrstuvwxyz');

        return self::listOf(self::element($letters), $min, $max)
            ->map(static fn (array $chars): string => implode('', $chars));
    }

    // ---------------------------------------------------------------------
    // Collection generators
    // ---------------------------------------------------------------------

    /**
     * Lists of length [$min, $max] whose elements come from $element. Shrinks
     * by removing elements (toward the minimum length) and by shrinking each
     * surviving element.
     *
     * @param Gen $element
     * @return Gen
     */
    public static function listOf(self $element, int $min = 0, int $max = 16): self
    {
        return new self(static function (Random $r) use ($element, $min, $max): Shrinkable {
            $length = $r->intBetween($min, $max);
            $elements = [];
            for ($i = 0; $i < $length; $i++) {
                $elements[] = $element->generate($r);
            }

            return self::shrinkableList($elements, $min);
        });
    }

    /**
     * A fixed-shape tuple: generate each component, combine into a positional
     * array. Shrinks each component independently.
     *
     * @param Gen ...$gens
     */
    public static function tuple(self ...$gens): self
    {
        return new self(static function (Random $r) use ($gens): Shrinkable {
            $parts = [];
            foreach ($gens as $g) {
                $parts[] = $g->generate($r);
            }

            // A tuple is a fixed-length list: shrink components but never drop them.
            return self::shrinkableList($parts, count($parts));
        });
    }

    /**
     * An associative array with a fixed set of keys, each backed by its own
     * generator. Handy for generating DTO/payload shapes.
     *
     * @param array<string, Gen> $shape
     */
    public static function record(array $shape): self
    {
        $keys = array_keys($shape);
        $gens = array_values($shape);

        return self::tuple(...$gens)->map(static function (array $values) use ($keys): array {
            return array_combine($keys, $values);
        });
    }

    // ---------------------------------------------------------------------
    // Combinators
    // ---------------------------------------------------------------------

    /**
     * Transform every generated value with $f, preserving shrinking.
     *
     * @param callable(T): mixed $f
     */
    public function map(callable $f): self
    {
        $run = $this->run;

        return new self(static fn (Random $r): Shrinkable => ($run)($r)->map($f));
    }

    /**
     * Keep only values satisfying $predicate, retrying generation up to
     * $maxTries times before giving up.
     *
     * @param callable(T): bool $predicate
     */
    public function filter(callable $predicate, int $maxTries = 100): self
    {
        $run = $this->run;

        return new self(static function (Random $r) use ($run, $predicate, $maxTries): Shrinkable {
            for ($i = 0; $i < $maxTries; $i++) {
                $candidate = ($run)($r);
                if ($predicate($candidate->value)) {
                    return self::filterShrinkable($candidate, $predicate);
                }
            }

            throw new \RuntimeException(
                "Gen::filter() failed to find a matching value in {$maxTries} tries."
            );
        });
    }

    /**
     * Monadic bind: use a generated value to choose the next generator.
     * Shrinking is applied to the outer value (the dependent value is
     * regenerated), which is sufficient for the common dependent-size cases.
     *
     * @param callable(T): Gen $f
     */
    public function bind(callable $f): self
    {
        $run = $this->run;

        return new self(static function (Random $r) use ($run, $f): Shrinkable {
            $outer = ($run)($r);
            $inner = $f($outer->value)->generate($r);

            return new Shrinkable($inner->value, static function () use ($outer, $f, $r): iterable {
                foreach ($outer->shrinks() as $smallerOuter) {
                    yield $f($smallerOuter->value)->generate($r);
                }
            });
        });
    }

    // ---------------------------------------------------------------------
    // Shrinking machinery (internal)
    // ---------------------------------------------------------------------

    /** @internal */
    private static function shrinkableInt(int $value, int $target): Shrinkable
    {
        return new Shrinkable($value, static function () use ($value, $target): iterable {
            if ($value === $target) {
                return;
            }

            // Most aggressive first: jump straight to the target.
            yield self::shrinkableInt($target, $target);

            // Then a binary search of intermediate values between target and value.
            $diff = $value - $target;
            while (true) {
                $diff = intdiv($diff, 2);
                if ($diff === 0) {
                    break;
                }
                $candidate = $value - $diff;
                if ($candidate === $value || $candidate === $target) {
                    continue;
                }
                yield self::shrinkableInt($candidate, $target);
            }
        });
    }

    /** @internal */
    private static function shrinkableFloat(float $value, float $target): Shrinkable
    {
        return new Shrinkable($value, static function () use ($value, $target): iterable {
            if ($value === $target) {
                return;
            }

            yield Shrinkable::leaf($target);

            // Try the truncated integer (e.g. 3.7 -> 3.0), then halve the gap.
            $truncated = (float) (int) $value;
            if ($truncated !== $value) {
                yield self::shrinkableFloat($truncated, $target);
            }

            $mid = $target + ($value - $target) / 2.0;
            if (abs($mid - $value) > 1e-9 && abs($mid - $target) > 1e-9) {
                yield self::shrinkableFloat($mid, $target);
            }
        });
    }

    /**
     * @internal
     * @param array<int, mixed> $values
     */
    private static function shrinkableIndex(int $index, array $values): Shrinkable
    {
        return new Shrinkable($values[$index], static function () use ($index, $values): iterable {
            // Shrink toward index 0 (the caller's "simplest" candidate).
            $i = $index;
            while ($i > 0) {
                $i = intdiv($i, 2);
                yield self::shrinkableIndex($i, $values);
                if ($i === 0) {
                    break;
                }
            }
        });
    }

    /**
     * @internal
     * @param array<int, Shrinkable> $elements
     */
    private static function shrinkableList(array $elements, int $min): Shrinkable
    {
        $values = array_map(static fn (Shrinkable $s): mixed => $s->value, $elements);

        return new Shrinkable($values, static function () use ($elements, $min): iterable {
            $n = count($elements);

            // 1. Shrink the length: remove block-of-k elements from the front,
            //    halving k each round (fast path to short lists), then drop
            //    single elements (precise path).
            for ($k = $n; $k > 0; $k = intdiv($k, 2)) {
                if ($n - $k >= $min && $k < $n) {
                    yield self::shrinkableList(array_slice($elements, $k), $min);
                }
                if ($k === 1) {
                    break;
                }
            }
            if ($n - 1 >= $min) {
                for ($i = 0; $i < $n; $i++) {
                    $without = $elements;
                    array_splice($without, $i, 1);
                    yield self::shrinkableList($without, $min);
                }
            }

            // 2. Shrink individual elements in place.
            for ($i = 0; $i < $n; $i++) {
                foreach ($elements[$i]->shrinks() as $smaller) {
                    $copy = $elements;
                    $copy[$i] = $smaller;
                    yield self::shrinkableList($copy, $min);
                }
            }
        });
    }

    /**
     * @internal
     * @param callable(mixed): bool $predicate
     */
    private static function filterShrinkable(Shrinkable $s, callable $predicate): Shrinkable
    {
        return new Shrinkable($s->value, static function () use ($s, $predicate): iterable {
            foreach ($s->shrinks() as $child) {
                if ($predicate($child->value)) {
                    yield self::filterShrinkable($child, $predicate);
                }
            }
        });
    }
}
