<?php

declare(strict_types=1);

namespace Crosseno\Generator\Random;

use Crosseno\Generator\Seed\GenerationSeed;

interface RandomizerFactoryInterface
{
    public function create(GenerationSeed $seed, int $stream): RandomizerInterface;
}
