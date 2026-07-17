<?php

declare(strict_types=1);

namespace Crosseno\Generator\Score;

use Crosseno\Core\Crossword\Crossword;
use Crosseno\Generator\Strategy\StrategyProfile;
use Crosseno\Lexicon\Record\AnswerRecord;

interface CrosswordScorerInterface
{
    /** @param list<AnswerRecord> $records */
    public function score(Crossword $crossword, array $records, StrategyProfile $profile, int $placementScore): GenerationScores;
}
