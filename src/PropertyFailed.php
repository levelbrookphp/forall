<?php

declare(strict_types=1);

namespace Levelbrook\Forall;

/**
 * Thrown when a property does not hold for some generated input.
 *
 * The message reports the *shrunk* counterexample — the simplest input the
 * engine could find that still breaks the property — alongside the seed needed
 * to reproduce the run exactly.
 */
final class PropertyFailed extends \RuntimeException
{
    /**
     * @param array<int, mixed> $counterexample the shrunk, minimal failing input
     * @param array<int, mixed> $original       the original (pre-shrink) failing input
     */
    public function __construct(
        public readonly array $counterexample,
        public readonly array $original,
        public readonly int $seed,
        public readonly int $run,
        public readonly int $shrinks,
        public readonly ?\Throwable $cause = null,
    ) {
        parent::__construct($this->format(), 0, $cause);
    }

    private function format(): string
    {
        $shrunk = $this->render($this->counterexample);
        $orig = $this->render($this->original);

        $lines = [
            'Property failed.',
            "  Shrunk to:   {$shrunk}",
        ];

        if ($orig !== $shrunk) {
            $lines[] = "  Originally:  {$orig}";
        }

        $lines[] = "  After:       {$this->shrinks} shrink step(s)";
        $lines[] = "  Reproduce:   ->withSeed({$this->seed})  (failing run #{$this->run})";

        if ($this->cause !== null && $this->cause->getMessage() !== '') {
            $lines[] = "  Because:     {$this->cause->getMessage()}";
        }

        return implode("\n", $lines);
    }

    /** @param array<int, mixed> $args */
    private function render(array $args): string
    {
        return implode(', ', array_map($this->export(...), $args));
    }

    private function export(mixed $value): string
    {
        return match (true) {
            is_string($value) => var_export($value, true),
            is_bool($value) => $value ? 'true' : 'false',
            $value === null => 'null',
            is_array($value) => '[' . implode(', ', array_map($this->export(...), $value)) . ']',
            is_scalar($value) => (string) $value,
            is_object($value) => $value::class . '{...}',
            default => gettype($value),
        };
    }
}
