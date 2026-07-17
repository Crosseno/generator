<?php

declare(strict_types=1);

namespace Crosseno\Generator\Score;

use Crosseno\Core\Crossword\Crossword;
use Crosseno\Generator\Strategy\StrategyProfile;
use Crosseno\Lexicon\Record\AnswerRecord;

final readonly class DeterministicCrosswordScorer implements CrosswordScorerInterface
{
    public function score(Crossword $crossword, array $records, StrategyProfile $profile, int $placementScore): GenerationScores
    {
        $gridCells = $crossword->grid->dimensions->cellCount();
        $occupied = $crossword->grid->occupiedCellCount();
        $coverage = [];
        foreach ($crossword->entries() as $entry) {
            foreach ($entry->placement->positions() as $position) {
                $coverage[$position->key()] = ($coverage[$position->key()] ?? 0) + 1;
            }
        }
        $checked = \count(array_filter($coverage, static fn(int $count): bool => $count > 1));
        $fill = intdiv($occupied * FixedScore::MAX, max(1, $gridCells));
        $checkedRatio = intdiv($checked * FixedScore::MAX, max(1, $occupied));

        $rows = [];
        $columns = [];
        foreach ($crossword->entries() as $entry) {
            foreach ($entry->placement->positions() as $position) {
                $rows[] = $position->row;
                $columns[] = $position->column;
            }
        }
        $boundingArea = $rows === [] || $columns === []
            ? $gridCells
            : ((max($rows) - min($rows) + 1) * (max($columns) - min($columns) + 1));
        $compactness = intdiv($occupied * FixedScore::MAX, max(1, $boundingArea));
        $structural = intdiv(($fill * 400_000) + ($checkedRatio * 350_000) + ($compactness * 250_000), FixedScore::MAX);

        $lexicalTotal = 0;
        foreach ($records as $record) {
            $lexicalTotal += max(0, min(FixedScore::MAX, 500_000 + intdiv($record->profile->rank, 2)));
        }
        $lexical = $records === [] ? 0 : intdiv($lexicalTotal, \count($records));
        $feasibility = min(FixedScore::MAX, \count($records) * 125_000);
        $final = intdiv(
            ($structural * $profile->structuralWeight)
            + ($lexical * $profile->lexicalWeight)
            + ($feasibility * $profile->feasibilityWeight),
            FixedScore::MAX,
        );

        return new GenerationScores(
            new FixedScore(max(0, min(FixedScore::MAX, $placementScore))),
            new FixedScore($feasibility),
            new FixedScore($structural),
            new FixedScore($lexical),
            new FixedScore($final),
        );
    }
}
