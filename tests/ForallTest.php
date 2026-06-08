<?php

declare(strict_types=1);

use Levelbrook\Forall\Gen;
use Levelbrook\Forall\PropertyFailed;
use Levelbrook\Forall\Random;

use function Levelbrook\Forall\forAll;

// ---------------------------------------------------------------------------
// Generators stay within their contracts
// ---------------------------------------------------------------------------

it('generates integers within bounds', function () {
    forAll(Gen::int(-30, 70))->withRuns(300)->check(function (int $n) {
        expect($n)->toBeGreaterThanOrEqual(-30)->toBeLessThanOrEqual(70);
    });
});

it('generates lists within length bounds', function () {
    forAll(Gen::listOf(Gen::int(), 2, 6))->withRuns(300)->check(function (array $xs) {
        expect(count($xs))->toBeGreaterThanOrEqual(2)->toBeLessThanOrEqual(6);
    });
});

// ---------------------------------------------------------------------------
// True properties hold across many inputs
// ---------------------------------------------------------------------------

it('confirms addition is commutative', function () {
    forAll(Gen::int(), Gen::int())->check(function (int $a, int $b) {
        expect($a + $b)->toBe($b + $a);
    });
});

it('confirms reversing a list twice is the identity', function () {
    forAll(Gen::listOf(Gen::int()))->check(function (array $xs) {
        expect(array_reverse(array_reverse($xs)))->toBe($xs);
    });
});

it('confirms sort is idempotent', function () {
    forAll(Gen::listOf(Gen::int()))->check(function (array $xs) {
        $once = $xs;
        sort($once);
        $twice = $once;
        sort($twice);
        expect($twice)->toBe($once);
    });
});

// ---------------------------------------------------------------------------
// Shrinking finds the *minimal* counterexample
// ---------------------------------------------------------------------------

it('shrinks a failing integer to the exact boundary', function () {
    // "every int is < 50" is false; the minimal failing value is exactly 50.
    try {
        forAll(Gen::int(0, 100))->withRuns(200)->check(function (int $n) {
            expect($n)->toBeLessThan(50);
        });
        $this->fail('expected the property to fail');
    } catch (PropertyFailed $e) {
        expect($e->counterexample)->toBe([50]);
    }
});

it('shrinks a failing list to the shortest, simplest case', function () {
    // "no list has 3 or more elements" is false; minimal failing input is a
    // length-3 list, and each element shrinks toward 0 => [0, 0, 0].
    try {
        forAll(Gen::listOf(Gen::int(0, 100), 0, 12))->withRuns(200)->check(function (array $xs) {
            expect(count($xs))->toBeLessThan(3);
        });
        $this->fail('expected the property to fail');
    } catch (PropertyFailed $e) {
        expect($e->counterexample[0])->toBe([0, 0, 0]);
    }
});

// ---------------------------------------------------------------------------
// Reproducibility & metadata
// ---------------------------------------------------------------------------

it('is reproducible from the reported seed', function () {
    $bad = fn (int $n) => expect($n)->not->toBe(42);

    $first = null;
    try {
        forAll(Gen::int(0, 100))->withSeed(123456)->withRuns(500)->check($bad);
    } catch (PropertyFailed $e) {
        $first = $e;
    }

    $second = null;
    try {
        forAll(Gen::int(0, 100))->withSeed(123456)->withRuns(500)->check($bad);
    } catch (PropertyFailed $e) {
        $second = $e;
    }

    expect($first)->not->toBeNull();
    expect($second->counterexample)->toBe($first->counterexample);
    expect($second->seed)->toBe($first->seed);
});

// ---------------------------------------------------------------------------
// Combinators
// ---------------------------------------------------------------------------

it('filters generated values', function () {
    forAll(Gen::int(0, 100)->filter(fn (int $n) => $n % 2 === 0))
        ->withRuns(200)
        ->check(fn (int $n) => expect($n % 2)->toBe(0));
});

it('maps generated values', function () {
    forAll(Gen::int(1, 9)->map(fn (int $n) => $n * 10))
        ->withRuns(100)
        ->check(fn (int $n) => expect($n % 10)->toBe(0));
});

it('generates records with a fixed shape', function () {
    $user = Gen::record([
        'name' => Gen::word(1, 8),
        'age' => Gen::int(0, 120),
    ]);

    forAll($user)->withRuns(100)->check(function (array $u) {
        expect($u)->toHaveKeys(['name', 'age']);
        expect($u['age'])->toBeGreaterThanOrEqual(0)->toBeLessThanOrEqual(120);
    });
});

it('shrinks nullable values toward null', function () {
    try {
        forAll(Gen::nullable(Gen::int(1, 100), 0))->withRuns(50)->check(function (?int $n) {
            // Always fails; null is the simplest counterexample the engine can reach.
            expect(true)->toBeFalse();
        });
    } catch (PropertyFailed $e) {
        expect($e->counterexample)->toBe([null]);
    }
});

// ---------------------------------------------------------------------------
// The Random source is deterministic
// ---------------------------------------------------------------------------

it('produces identical sequences for identical seeds', function () {
    $a = new Random(777);
    $b = new Random(777);
    for ($i = 0; $i < 50; $i++) {
        expect($a->intBetween(0, 1_000_000))->toBe($b->intBetween(0, 1_000_000));
    }
});
