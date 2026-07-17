<?php

declare(strict_types=1);

namespace Crosseno\Generator\Score;

use Crosseno\Generator\Exception\InvalidGenerationRequest;

final readonly class FixedScore
{
    public const MAX = 1_000_000;

    public function __construct(public int $millionths)
    {
        if ($millionths < 0 || $millionths > self::MAX) {
            throw new InvalidGenerationRequest('Scores must be integer millionths from 0 through 1,000,000.');
        }
    }
}
