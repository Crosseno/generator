<?php

declare(strict_types=1);

namespace Crosseno\Generator\Time;

final readonly class SystemClock implements ClockInterface
{
    public function monotonicNanoseconds(): int
    {
        return hrtime(true);
    }
}
