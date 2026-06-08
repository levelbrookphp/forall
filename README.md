# forall

**Property-based testing for PHP, with automatic shrinking.**

Most PHP test suites are *example-based*: you pick a handful of inputs you
thought of and assert the output. Property-based testing flips that around — you
state a **property that should hold for every input**, and the library throws
hundreds of generated inputs at it trying to break it. When it finds a failure,
it **shrinks** the input down to the simplest case that still fails, so you get
`[0, 0, 0]` instead of `[83, -1294, 7, 42, -9, ...]`.

Haskell has QuickCheck. Python has Hypothesis. JavaScript has fast-check. PHP's
only real option, `eris`, has been unmaintained for years. `forall` is a small,
modern, dependency-free take built for **Pest and PHPUnit**, on PHP 8.2+.

```bash
composer require --dev levelbrook/forall
```

---

## The 30-second example

```php
use Levelbrook\Forall\Gen;
use function Levelbrook\Forall\forAll;

it('serializes and deserializes round-trip', function () {
    forAll(Gen::listOf(Gen::int()))->check(function (array $numbers) {
        $json = json_encode($numbers);
        expect(json_decode($json, true))->toBe($numbers);
    });
});
```

That runs the property against 100 generated lists. If it ever fails, you get a
report like:

```
Property failed.
  Shrunk to:   [0]
  Originally:  [482, -1, 99117, 7]
  After:       18 shrink step(s)
  Reproduce:   ->withSeed(1843920183)  (failing run #34)
  Because:     Failed asserting that two arrays are identical.
```

The seed makes the failure perfectly reproducible. Drop `->withSeed(1843920183)`
onto the property and you replay the exact same run every time.

---

## Why properties beat examples

Example tests encode *the cases you thought of*. Bugs live in *the cases you
didn't*. A property like "encoding then decoding returns the original value"
covers an infinite space of inputs in one assertion, and the generator goes
looking for the empty string, the lone `0`, the duplicate keys, the multi-byte
character — the boundaries you forget to write by hand.

Good properties to reach for:

- **Round-trips** — `decode(encode(x)) == x` (serializers, parsers, codecs).
- **Invariants** — sorting never changes length; a balance never goes negative.
- **Idempotence** — `f(f(x)) == f(x)` (normalizers, sanitizers, `sort`).
- **Oracles** — the fast implementation agrees with the obvious slow one.
- **Commutativity / associativity** — order of operations doesn't matter.

---

## Generators

Build complex data out of primitives; shrinking is derived automatically.

```php
Gen::int(-100, 100);          // integers, shrink toward 0 / nearest bound
Gen::positiveInt(1000);       // 1..1000
Gen::natural();               // 0..100
Gen::float(0.0, 1.0);
Gen::bool();                  // shrinks toward false
Gen::char();                  // printable ASCII
Gen::string(0, 64);           // shrinks by dropping & simplifying chars
Gen::word();                  // a..z "word"
Gen::element(['GET', 'POST', 'PUT']);   // pick a fixed value
Gen::oneOf(Gen::int(), Gen::word());    // pick a generator
Gen::nullable(Gen::int());    // value or null (shrinks toward null)
Gen::listOf(Gen::int(), 0, 16);
Gen::tuple(Gen::word(), Gen::int());
Gen::record(['name' => Gen::word(), 'age' => Gen::int(0, 120)]);
```

### Combinators

```php
Gen::int(0, 100)->map(fn ($n) => $n * 2);              // transform
Gen::int()->filter(fn ($n) => $n % 2 === 0);           // constrain
Gen::int(1, 10)->bind(fn ($len) => Gen::listOf(Gen::int(), $len, $len)); // dependent
```

`map` and `filter` preserve shrinking. `bind` lets a generated value pick the
next generator (e.g. generate a length, then a list of exactly that length).

---

## Tuning a run

```php
forAll(Gen::int(), Gen::int())
    ->withRuns(1000)        // how many inputs to try (default 100)
    ->withSeed(42)          // pin the seed for determinism
    ->withMaxShrinks(10000) // cap shrink work (default 5000)
    ->check(fn ($a, $b) => expect($a + $b)->toBe($b + $a));
```

`->check()`, `->then()` and `->assert()` are aliases — pick whichever reads best.

Your property closure may either **return a boolean** (`false` = failure) or
**throw** (any Pest `expect`, PHPUnit assertion, or native `assert`). Both styles
are detected.

---

## How shrinking works

Every generator produces not just a value but a lazily-evaluated *rose tree* of
"smaller" candidates. On failure the engine walks that tree greedily: it tries
the most aggressive shrink first, and whenever a smaller input still fails, it
descends and repeats. The result is a local minimum — usually *the* minimal
failing case — found in a few dozen evaluations instead of brute force.

Integers shrink toward zero; lists shrink by removing elements *and* simplifying
the survivors; strings shrink by getting shorter and using simpler characters;
`nullable` collapses to `null`. Because shrinking is structural, it composes:
shrinking a `record` of a `listOf` a `tuple` just works.

---

## Works with PHPUnit too

No Pest required — the API is plain PHP:

```php
final class MathTest extends \PHPUnit\Framework\TestCase
{
    public function test_abs_is_never_negative(): void
    {
        forAll(Gen::int())->check(function (int $n) {
            $this->assertGreaterThanOrEqual(0, abs($n));
        });
    }
}
```

---

## License

MIT © [Levelbrook Consulting](https://consulting.levelbrook.com). Built and
maintained by Levelbrook's PHP practice — we do Laravel, Symfony, CodeIgniter,
and legacy-rescue staff augmentation. [Get in touch](mailto:levelbrookteam@gmail.com).
