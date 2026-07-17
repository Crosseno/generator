<?php

declare(strict_types=1);

namespace Crosseno\Generator\Random;

use Crosseno\Generator\Exception\InvalidGenerationRequest;
use Crosseno\Generator\Seed\GenerationSeed;

final class Sha256CounterRandomizer implements RandomizerInterface
{
    public const ALGORITHM_ID = 'sha256-counter-v1';

    private int $counter = 0;

    public function __construct(private readonly GenerationSeed $seed, private readonly int $stream = 0)
    {
        if ($stream < 0) {
            throw new InvalidGenerationRequest('Randomizer stream must be non-negative.');
        }
    }

    public function algorithmId(): string
    {
        return self::ALGORITHM_ID;
    }

    public function nextInt(int $maximumExclusive): int
    {
        if ($maximumExclusive < 1) {
            throw new InvalidGenerationRequest('Random upper bound must be positive.');
        }
        $digest = hash('sha256', $this->seed->unsignedHex . '|' . $this->stream . '|' . $this->counter++);
        // Twelve hexadecimal digits fit exactly in PHP's integer and float-free modulo arithmetic.
        $value = (int) hexdec(substr($digest, 0, 12));

        return $value % $maximumExclusive;
    }

    /**
     * @template T
     * @param list<T> $values
     * @return list<T>
     */
    public function shuffled(array $values): array
    {
        $result = array_values($values);
        for ($index = \count($result) - 1; $index > 0; --$index) {
            $swap = $this->nextInt($index + 1);
            [$result[$index], $result[$swap]] = [$result[$swap], $result[$index]];
        }

        return array_values($result);
    }
}
