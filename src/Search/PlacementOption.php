<?php

declare(strict_types=1);

namespace Crosseno\Generator\Search;

use Crosseno\Core\Grid\Placement;
use Crosseno\Lexicon\Record\AnswerRecord;

final readonly class PlacementOption
{
    public function __construct(
        public AnswerRecord $record,
        public Placement $placement,
        public int $score,
        public int $randomPriority,
    ) {}
}
