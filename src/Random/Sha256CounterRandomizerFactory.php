<?php

declare(strict_types=1);

namespace Crosseno\Generator\Random;

use Crosseno\Generator\Seed\GenerationSeed;

final readonly class Sha256CounterRandomizerFactory implements RandomizerFactoryInterface
{
    public function create(GenerationSeed $seed, int $stream): RandomizerInterface
    {
        return new Sha256CounterRandomizer($seed, $stream);
    }
}
