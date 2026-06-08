<?php

declare(strict_types=1);

namespace Levelbrook\Forall;

/**
 * A property: a claim that some boolean-or-asserting closure holds for *all*
 * values produced by a set of generators.
 *
 * Usage:
 *
 *     forAll(Gen::int(), Gen::int())
 *         ->check(fn (int $a, int $b) => expect($a + $b)->toBe($b + $a));
 *
 * The closure may either return a boolean (false = failure) or use any
 * assertion library that throws on failure (Pest's `expect`, PHPUnit asserts,
 * native `assert`, ...). On the first failing input the engine shrinks to a
 * minimal counterexample and throws {@see PropertyFailed}.
 */
final class Property
{
    /** @var array<int, Gen> */
    private array $gens;

    private int $runs = 100;

    private int $maxShrinks = 5000;

    private ?int $seed = null;

    public function __construct(Gen ...$gens)
    {
        if ($gens === []) {
            throw new \InvalidArgumentException('forAll() needs at least one generator.');
        }
        $this->gens = $gens;
    }

    /** How many random inputs to try before declaring the property holds. */
    public function withRuns(int $runs): self
    {
        $clone = clone $this;
        $clone->runs = max(1, $runs);

        return $clone;
    }

    /** Pin the base seed so the whole run is deterministic/reproducible. */
    public function withSeed(int $seed): self
    {
        $clone = clone $this;
        $clone->seed = $seed;

        return $clone;
    }

    /** Cap on the number of shrink candidates evaluated (safety valve). */
    public function withMaxShrinks(int $maxShrinks): self
    {
        $clone = clone $this;
        $clone->maxShrinks = max(0, $maxShrinks);

        return $clone;
    }

    /**
     * Run the property. Alias-friendly: `->check(...)`, `->then(...)` and
     * `->assert(...)` all do the same thing and read naturally at call sites.
     *
     * @param callable(mixed...): (bool|null) $property
     */
    public function check(callable $property): void
    {
        $base = $this->seed ?? $this->randomSeed();
        $combined = Gen::tuple(...$this->gens);

        for ($run = 1; $run <= $this->runs; $run++) {
            $runSeed = $this->deriveSeed($base, $run);
            $shrinkable = $combined->generate(new Random($runSeed));

            $failure = $this->evaluate($property, $shrinkable->value);
            if ($failure === null) {
                continue;
            }

            // Found a failing case — shrink it to something minimal.
            [$minimal, $steps, $cause] = $this->shrink($property, $shrinkable, $failure);

            throw new PropertyFailed(
                counterexample: $minimal,
                original: $shrinkable->value,
                seed: $base,
                run: $run,
                shrinks: $steps,
                cause: $cause,
            );
        }
    }

    /** @param callable(mixed...): (bool|null) $property */
    public function then(callable $property): void
    {
        $this->check($property);
    }

    /** @param callable(mixed...): (bool|null) $property */
    public function assert(callable $property): void
    {
        $this->check($property);
    }

    /**
     * Evaluate the property once. Returns the Throwable that proves failure,
     * or null if the property held for this input.
     *
     * @param callable(mixed...): (bool|null) $property
     * @param array<int, mixed> $args
     */
    private function evaluate(callable $property, array $args): ?\Throwable
    {
        try {
            $result = $property(...$args);
        } catch (\Throwable $e) {
            return $e;
        }

        if ($result === false) {
            return new \RuntimeException('property returned false');
        }

        return null;
    }

    /**
     * Greedy shrinking: repeatedly walk the shrink tree, descending into the
     * first smaller candidate that still fails, until no candidate fails or the
     * shrink budget is exhausted.
     *
     * @param callable(mixed...): (bool|null) $property
     * @return array{0: array<int, mixed>, 1: int, 2: ?\Throwable}
     */
    private function shrink(callable $property, Shrinkable $failing, \Throwable $cause): array
    {
        $current = $failing;
        $steps = 0;

        descend:
        foreach ($current->shrinks() as $candidate) {
            if ($steps >= $this->maxShrinks) {
                break;
            }
            $steps++;
            $failure = $this->evaluate($property, $candidate->value);
            if ($failure !== null) {
                $current = $candidate;
                $cause = $failure;
                goto descend; // restart from the smaller failing candidate
            }
        }

        return [$current->value, $steps, $cause];
    }

    private function deriveSeed(int $base, int $run): int
    {
        // Decorrelate per-run seeds while staying a pure function of (base, run),
        // so reporting the base seed is enough to reproduce any run.
        return (int) (crc32($base . ':' . $run));
    }

    private function randomSeed(): int
    {
        try {
            return random_int(1, PHP_INT_MAX);
        } catch (\Throwable) {
            return (int) (microtime(true) * 1000);
        }
    }
}
