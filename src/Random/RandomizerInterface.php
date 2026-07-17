<?php

declare(strict_types=1);

namespace Crosseno\Generator\Random;

interface RandomizerInterface
{
    public function algorithmId(): string;

    public function nextInt(int $maximumExclusive): int;

    /**
     * @template T
     * @param list<T> $values
     * @return list<T>
     */
    public function shuffled(array $values): array;
}
