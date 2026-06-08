<?php

declare(strict_types=1);

namespace Levelbrook\Forall;

/**
 * A small, seedable pseudo-random source.
 *
 * Every property run is driven by one of these seeded from a single integer so
 * that any failure is perfectly reproducible: re-running with the reported seed
 * replays the exact same sequence of generated values.
 */
final class Random
{
    private \Random\Engine\Mt19937 $engine;

    private \Random\Randomizer $randomizer;

    public function __construct(public readonly int $seed)
    {
        $this->engine = new \Random\Engine\Mt19937($seed);
        $this->randomizer = new \Random\Randomizer($this->engine);
    }

    /** Inclusive integer in [$min, $max]. */
    public function intBetween(int $min, int $max): int
    {
        if ($min > $max) {
            [$min, $max] = [$max, $min];
        }

        return $this->randomizer->getInt($min, $max);
    }

    /** Float in [$min, $max). */
    public function floatBetween(float $min, float $max): float
    {
        $unit = $this->randomizer->getInt(0, PHP_INT_MAX) / PHP_INT_MAX;

        return $min + ($max - $min) * $unit;
    }

    public function bool(): bool
    {
        return $this->randomizer->getInt(0, 1) === 1;
    }

    /** Pick a uniformly random key index for an array of the given size. */
    public function index(int $size): int
    {
        return $this->randomizer->getInt(0, max(0, $size - 1));
    }
}
