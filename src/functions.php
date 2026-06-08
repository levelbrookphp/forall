<?php

declare(strict_types=1);

namespace Levelbrook\Forall;

if (!function_exists('Levelbrook\\Forall\\forAll')) {
    /**
     * Begin a property over the given generators.
     *
     * Works inside any Pest `it()`/`test()` or PHPUnit test method:
     *
     *     forAll(Gen::listOf(Gen::int()))
     *         ->check(fn (array $xs) => expect(array_reverse(array_reverse($xs)))->toBe($xs));
     *
     * @param Gen ...$gens
     */
    function forAll(Gen ...$gens): Property
    {
        return new Property(...$gens);
    }
}
