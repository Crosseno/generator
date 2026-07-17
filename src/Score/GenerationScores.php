<?php

declare(strict_types=1);

namespace Crosseno\Generator\Score;

final readonly class GenerationScores
{
    public function __construct(
        public FixedScore $placement,
        public FixedScore $searchFeasibility,
        public FixedScore $structural,
        public FixedScore $lexical,
        public FixedScore $final,
    ) {}
}
