<?php

declare(strict_types=1);

namespace Crosseno\Generator\Search;

use Crosseno\Core\Crossword\Crossword;
use Crosseno\Core\Crossword\CrosswordEntry;
use Crosseno\Core\Crossword\DuplicatePlacementPolicy;
use Crosseno\Core\Grid\CellSymbol;
use Crosseno\Core\Grid\Direction;
use Crosseno\Core\Grid\Grid;
use Crosseno\Core\Grid\Placement;
use Crosseno\Core\Grid\Position;
use Crosseno\Core\Validation\CompositeValidator;
use Crosseno\Generator\Random\RandomizerFactoryInterface;
use Crosseno\Generator\Request\GenerationRequest;
use Crosseno\Generator\Score\CrosswordScorerInterface;
use Crosseno\Generator\Score\GenerationScores;
use Crosseno\Lexicon\Candidate\CandidateOrdering;
use Crosseno\Lexicon\Candidate\CandidateQuery;
use Crosseno\Lexicon\Contract\SolverIndexInterface;
use Crosseno\Lexicon\Pattern\CandidatePattern;
use Crosseno\Lexicon\Pattern\PatternCell;
use Crosseno\Lexicon\Record\AnswerRecord;

final readonly class FreeFormSearchEngine
{
    public function __construct(
        private SolverIndexInterface $index,
        private RandomizerFactoryInterface $randomizers,
        private CrosswordScorerInterface $scorer,
        private CompositeValidator $validator,
    ) {}

    /** @return list<AnswerRecord> */
    public function candidatePool(GenerationRequest $request): array
    {
        $pool = [];
        for ($length = $request->minimumEntryLength; $length <= $request->maximumEntryLength; ++$length) {
            $pattern = self::unknownPattern($length);
            $set = $this->index->candidates(new CandidateQuery(
                $pattern,
                $request->constraints,
                $request->strategyProfile->maximumCandidatesPerLength,
                CandidateOrdering::StableKeyAscending,
            ));
            foreach ($set as $record) {
                $pool[$record->key->coreKey->value] = $record;
            }
        }
        ksort($pool, SORT_STRING);

        return array_values($pool);
    }

    /**
     * @param list<AnswerRecord> $pool
     * @return null|array{0: Crossword, 1: GenerationScores}
     */
    public function search(array $pool, GenerationRequest $request, SearchTracker $tracker): ?array
    {
        $best = null;
        $bestScores = null;
        $bestSignature = null;

        while ($tracker->beginAttempt()) {
            $randomizer = $this->randomizers->create($request->seed, $tracker->attempts - 1);
            $ordered = $randomizer->shuffled($pool);
            $priorities = [];
            foreach ($ordered as $priority => $record) {
                $priorities[$record->key->coreKey->value] = $priority;
            }

            $entries = [];
            $records = [];
            $initial = $this->initialEntry($ordered, $request);
            if ($initial === null) {
                continue;
            }
            [$initialRecord, $initialEntry] = $initial;
            $entries[] = $initialEntry;
            $records[] = $initialRecord;
            $used = [$initialRecord->key->coreKey->value => true];
            $placementScore = 0;

            /** @var array<string, array<string, int>> $owners */
            $owners = [];
            /** @var array<string, CellSymbol> $symbols */
            $symbols = [];
            self::indexEntry($initialEntry, 0, $owners, $symbols);

            while ($tracker->safe()) {
                $options = [];
                foreach ($ordered as $record) {
                    if (isset($used[$record->key->coreKey->value])) {
                        continue;
                    }
                    foreach ($this->placementOptions($record, $entries, $owners, $symbols, $request, $tracker, $priorities[$record->key->coreKey->value]) as $option) {
                        $options[] = $option;
                    }
                    if ($tracker->deterministicBudgetExhausted || $tracker->interrupted) {
                        break;
                    }
                }
                if ($options === []) {
                    break;
                }
                usort($options, self::comparePlacementOptions(...));
                $chosen = $options[0];
                $newEntry = self::entry($chosen->record, $chosen->placement);
                $entryIndex = \count($entries);
                $entries[] = $newEntry;
                $records[] = $chosen->record;
                self::indexEntry($newEntry, $entryIndex, $owners, $symbols);
                $used[$chosen->record->key->coreKey->value] = true;
                $placementScore = max($placementScore, $chosen->score);
            }

            if ($tracker->interrupted) {
                break;
            }
            if (\count($entries) < $request->strategyProfile->minimumPlacedEntries) {
                if ($tracker->deterministicBudgetExhausted) {
                    break;
                }
                continue;
            }
            $crossword = new Crossword(
                Grid::empty($request->dimensions, $request->resourceLimits),
                $entries,
                DuplicatePlacementPolicy::Forbid,
                $request->resourceLimits,
            );
            if ($this->validator->validate($crossword, $request->validationProfile) !== []) {
                continue;
            }
            $scores = $this->scorer->score($crossword, $records, $request->strategyProfile, $placementScore);
            $signature = self::crosswordSignature($crossword);
            if ($best === null || self::isBetter($scores, $signature, $bestScores, $bestSignature)) {
                $best = $crossword;
                $bestScores = $scores;
                $bestSignature = $signature;
            }
            if ($scores->final->millionths >= $request->strategyProfile->targetFinalScore) {
                break;
            }
            if ($tracker->deterministicBudgetExhausted) {
                break;
            }
        }

        if ($best instanceof Crossword && $bestScores instanceof GenerationScores) {
            return [$best, $bestScores];
        }

        return null;
    }

    /**
     * @param list<AnswerRecord> $records
     * @return null|array{0: AnswerRecord, 1: CrosswordEntry}
     */
    private function initialEntry(array $records, GenerationRequest $request): ?array
    {
        foreach ($records as $record) {
            $length = $record->answer->length();
            foreach ([Direction::Horizontal, Direction::Vertical] as $direction) {
                if (($direction === Direction::Horizontal && $length > $request->dimensions->columns)
                    || ($direction === Direction::Vertical && $length > $request->dimensions->rows)) {
                    continue;
                }
                $row = $direction === Direction::Horizontal ? intdiv($request->dimensions->rows - 1, 2) : intdiv($request->dimensions->rows - $length, 2);
                $column = $direction === Direction::Horizontal ? intdiv($request->dimensions->columns - $length, 2) : intdiv($request->dimensions->columns - 1, 2);
                $placement = new Placement(new Position($row, $column), $direction, $length, $request->resourceLimits);

                return [$record, self::entry($record, $placement)];
            }
        }

        return null;
    }

    /**
     * @param array<string, array<string, int>> $owners
     * @param array<string, CellSymbol> $symbols
     */
    private static function indexEntry(CrosswordEntry $entry, int $entryIndex, array &$owners, array &$symbols): void
    {
        $cells = $entry->answer->cells();
        $direction = $entry->placement->direction->value;
        foreach ($entry->placement->positions() as $index => $position) {
            $key = $position->key();
            $owners[$key][$direction] = $entryIndex;
            $symbols[$key] = $cells[$index];
        }
    }

    private static function entry(AnswerRecord $record, Placement $placement): CrosswordEntry
    {
        $senses = $record->senseKeys();
        $sense = \count($senses) === 1 ? $senses[0] : null;

        return new CrosswordEntry($record->answer, $placement, $sense?->coreKey);
    }

    /**
     * A free-form node is consumed immediately before one concrete crossing placement
     * is checked for bounds, collision, adjacency, and score.
     *
     * @param list<CrosswordEntry> $entries
     * @param array<string, array<string, int>> $owners
     * @param array<string, CellSymbol> $symbols
     * @return list<PlacementOption>
     */
    private function placementOptions(
        AnswerRecord $record,
        array $entries,
        array $owners,
        array $symbols,
        GenerationRequest $request,
        SearchTracker $tracker,
        int $priority,
    ): array {
        $options = [];
        $seen = [];
        $candidateCells = $record->answer->cells();
        foreach ($entries as $entry) {
            $direction = $entry->placement->direction->perpendicular();
            $existingCells = $entry->answer->cells();
            foreach ($entry->placement->positions() as $existingIndex => $crossing) {
                $existingSymbol = $existingCells[$existingIndex];
                foreach ($candidateCells as $candidateIndex => $candidateSymbol) {
                    if (!$existingSymbol->equals($candidateSymbol)) {
                        continue;
                    }
                    $row = $crossing->row - ($direction->rowDelta() * $candidateIndex);
                    $column = $crossing->column - ($direction->columnDelta() * $candidateIndex);
                    if (!$tracker->visitNode()) {
                        continue;
                    }
                    if ($row < 0 || $column < 0) {
                        continue;
                    }
                    $placement = new Placement(new Position($row, $column), $direction, $record->answer->length(), $request->resourceLimits);
                    $signature = $placement->signature();
                    if (isset($seen[$signature])) {
                        continue;
                    }
                    $seen[$signature] = true;
                    $crossings = $this->legalCrossings($record, $placement, $owners, $symbols, $request);
                    if ($crossings < 1) {
                        continue;
                    }
                    $centerDistance = abs(($placement->start->row + $placement->end()->row) - ($request->dimensions->rows - 1))
                        + abs(($placement->start->column + $placement->end()->column) - ($request->dimensions->columns - 1));
                    $score = min(1_000_000, ($crossings * 300_000) + max(0, 200_000 - ($centerDistance * 10_000)));
                    $options[] = new PlacementOption($record, $placement, $score, $priority);
                }
            }
        }

        return $options;
    }

    /**
     * @param array<string, array<string, int>> $owners
     * @param array<string, CellSymbol> $symbols
     */
    private function legalCrossings(
        AnswerRecord $record,
        Placement $placement,
        array $owners,
        array $symbols,
        GenerationRequest $request,
    ): int {
        if (!$request->dimensions->contains($placement->end())) {
            return 0;
        }

        $cells = $record->answer->cells();
        $crossings = 0;
        foreach ($placement->positions() as $index => $position) {
            $key = $position->key();
            if (isset($symbols[$key])) {
                if (!$symbols[$key]->equals($cells[$index])
                    || isset($owners[$key][$placement->direction->value])) {
                    return 0;
                }
                ++$crossings;
                continue;
            }
            if ($placement->direction === Direction::Horizontal) {
                if (isset($symbols[($position->row - 1) . ':' . $position->column])
                    || isset($symbols[($position->row + 1) . ':' . $position->column])) {
                    return 0;
                }
            } elseif (isset($symbols[$position->row . ':' . ($position->column - 1)])
                || isset($symbols[$position->row . ':' . ($position->column + 1)])) {
                return 0;
            }
        }
        $beforeRow = $placement->start->row - $placement->direction->rowDelta();
        $beforeColumn = $placement->start->column - $placement->direction->columnDelta();
        $afterRow = $placement->end()->row + $placement->direction->rowDelta();
        $afterColumn = $placement->end()->column + $placement->direction->columnDelta();
        if (isset($symbols[$beforeRow . ':' . $beforeColumn]) || isset($symbols[$afterRow . ':' . $afterColumn])) {
            return 0;
        }

        return $crossings;
    }

    private static function comparePlacementOptions(PlacementOption $left, PlacementOption $right): int
    {
        return ($right->score <=> $left->score)
            ?: ($left->randomPriority <=> $right->randomPriority)
            ?: ($left->record->key->coreKey->value <=> $right->record->key->coreKey->value)
            ?: ($left->placement->signature() <=> $right->placement->signature());
    }

    private static function crosswordSignature(Crossword $crossword): string
    {
        $parts = [];
        foreach ($crossword->entries() as $entry) {
            $parts[] = $entry->answer->key->value . '@' . $entry->placement->signature();
        }
        sort($parts, SORT_STRING);

        return implode('|', $parts);
    }

    private static function isBetter(
        GenerationScores $candidate,
        string $candidateSignature,
        ?GenerationScores $best,
        ?string $bestSignature,
    ): bool {
        if ($best === null) {
            return true;
        }

        return [
            $candidate->final->millionths,
            $candidate->structural->millionths,
            $candidate->lexical->millionths,
        ] > [
            $best->final->millionths,
            $best->structural->millionths,
            $best->lexical->millionths,
        ] || ([
            $candidate->final->millionths,
            $candidate->structural->millionths,
            $candidate->lexical->millionths,
        ] === [
            $best->final->millionths,
            $best->structural->millionths,
            $best->lexical->millionths,
        ] && $candidateSignature < ($bestSignature ?? ''));
    }

    private static function unknownPattern(int $length): CandidatePattern
    {
        $cells = [PatternCell::unknown()];
        for ($index = 1; $index < $length; ++$index) {
            $cells[] = PatternCell::unknown();
        }

        return new CandidatePattern($cells);
    }
}
