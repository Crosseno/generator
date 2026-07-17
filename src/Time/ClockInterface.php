<?php

declare(strict_types=1);

namespace Crosseno\Generator\Time;

interface ClockInterface
{
    public function monotonicNanoseconds(): int;
}
