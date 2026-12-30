<?php

declare(strict_types=1);

namespace Crosseno\Generator\Search;

use Crosseno\Core\Crossword\Crossword;
use Crosseno\Core\Crossword\CrosswordEntry;
use Crosseno\Core\Crossword\DuplicatePlacementPolicy;
use Crosseno\Core\Grid\CellStateType;
use Crosseno\Core\Grid\CellSymbol;
use Crosseno\Core\Grid\Direction;
use Crosseno\Core\Grid\Grid;
use Crosseno\Core\Grid\Placement;
use Crosseno\Core\Grid\Position;
use Crosseno\Generator\Random\RandomizerFactoryInterface;
use Crosseno\Generator\Random\RandomizerInterface;
use Crosseno\Generator\Request\FixedGridRequest;
use Crosseno\Lexicon\Candidate\CandidateConstraints;
use Crosseno\Lexicon\Candidate\CandidateOrdering;
use Crosseno\Lexicon\Candidate\CandidateQuery;
use Crosseno\Lexicon\Contract\SolverIndexInterface;
use Crosseno\Lexicon\Identity\StableAnswerKey;
use Crosseno\Lexicon\Pattern\CandidatePattern;
use Crosseno\Lexicon\Pattern\PatternCell;
use Crosseno\Lexicon\Record\AnswerRecord;

final readonly class FixedGridSearchEngine
{
    public function __construct(
        private SolverIndexInterface $index,
        private RandomizerFactoryInterface $randomizers,
    ) {}

    /** @return null|list<FixedSlot> */
    public function deriveSlots(FixedGridRequest $request): ?array
    {
        $slots = [];
        $covered = [];
        foreach ([Direction::Horizontal, Direction::Vertical] as $direction) {
            for ($row = 0; $row < $request->grid->dimensions->rows; ++$row) {
                for ($column = 0; $column < $request->grid->dimensions->columns; ++$column) {
                    $position = new Position($row, $column);
                    if ($request->grid->cell($position)->type === CellStateType::Blocked) {
                        continue;
                    }
                    $previousRow = $row - $direction->rowDelta();
                    $previousColumn = $column - $direction->columnDelta();
                    if ($previousRow >= 0 && $previousColumn >= 0
                        && $request->grid->cell(new Position($previousRow, $previousColumn))->type !== CellStateType::Blocked) {
                        continue;
                    }
                    $length = 0;
                    $scan = $position;
                    while ($request->grid->dimensions->contains($scan)
                        && $request->grid->cell($scan)->type !== CellStateType::Blocked) {
                        ++$length;
                        $scan = $scan->move($direction);
                    }
                    if ($length < $request->validationProfile->minimumEntryLength) {
                        continue;
                    }
                    if ($length > $request->resourceLimits->maxEntryLength) {
                        return null;
                    }
                    $slot = new FixedSlot(\count($slots), $position, $direction, $length, $request->resourceLimits);
                    $slots[] = $slot;
                    foreach ($slot->placement->positions() as $slotPosition) {
                        $covered[$slotPosition->key()] = true;
                    }
                }
            }
        }
        if ($slots === []) {
            return null;
        }
        for ($row = 0; $row < $request->grid->dimensions->rows; ++$row) {
            for ($column = 0; $column < $request->grid->dimensions->columns; ++$column) {
                $position = new Position($row, $column);
                if ($request->grid->cell($position)->type !== CellStateType::Blocked && !isset($covered[$position->key()])) {
                    return null;
                }
            }
        }

        return $slots;
    }

    /**
     * @param list<FixedSlot> $slots
     * @return null|array{0: Crossword, 1: list<AnswerRecord>}
     */
    public function solve(array $slots, FixedGridRequest $request, SearchTracker $tracker): ?array
    {
        /** @var array<int, AnswerRecord> $assignments */
        $assignments = [];
        /** @var array<string, StableAnswerKey> $used */
        $used = [];
        $baseSymbols = $this->initialGridSymbols($request->grid);
        $randomizer = $this->randomizers->create($request->seed, 0);

        $solved = $this->solveSlots($slots, $assignments, $used, $baseSymbols, $request, $tracker, $randomizer);
        if ($tracker->interrupted || !$solved) {
            return null;
        }

        ksort($assignments);
        $entries = [];
        $records = [];
        foreach ($assignments as $slotIndex => $record) {
            $entries[] = self::entry($record, $slots[$slotIndex]->placement);
            $records[] = $record;
        }

        return [
            new Crossword($request->grid, $entries, DuplicatePlacementPolicy::Forbid, $request->resourceLimits),
            $records,
        ];
    }

    /**
     * A fixed-grid node is consumed immediately before assigning one candidate to the
     * currently selected slot. A backtrack is consumed when that accepted assignment
     * is removed after its descendant search fails.
     *
     * @param list<FixedSlot> $slots
     * @param array<int, AnswerRecord> $assignments
     * @param array<string, StableAnswerKey> $used
     * @param array<string, CellSymbol> $symbols
     */
    private function solveSlots(
        array $slots,
        array &$assignments,
        array $used,
        array $symbols,
        FixedGridRequest $request,
        SearchTracker $tracker,
        RandomizerInterface $randomizer,
    ): bool {
        if (!$tracker->safe()) {
            return false;
        }
        if (\count($assignments) === \count($slots)) {
            return true;
        }

        $constraints = $this->withUsedExclusions($request->constraints, $used);
        $selected = null;
        $selectedCandidates = [];
        foreach ($slots as $slot) {
            if (isset($assignments[$slot->index])) {
                continue;
            }
            $positions = $slot->placement->positions();
            $firstPosition = $positions[0];
            $cells = [isset($symbols[$firstPosition->key()])
                ? PatternCell::fixed($symbols[$firstPosition->key()])
                : PatternCell::unknown()];
            foreach (\array_slice($positions, 1) as $position) {
                $cells[] = isset($symbols[$position->key()])
                    ? PatternCell::fixed($symbols[$position->key()])
                    : PatternCell::unknown();
            }
            $set = $this->index->candidates(new CandidateQuery(
                new CandidatePattern($cells),
                $constraints,
                $request->strategyProfile->maximumCandidatesPerLength,
                CandidateOrdering::StableKeyAscending,
            ));
            if ($set->truncated()) {
                $tracker->deterministicBudgetExhausted = true;
            }
            $candidates = $set->records();
            if ($candidates === []) {
                return false;
            }
            if ($selected === null || \count($candidates) < \count($selectedCandidates)
                || (\count($candidates) === \count($selectedCandidates) && $slot->signature() < $selected->signature())) {
                $selected = $slot;
                $selectedCandidates = $candidates;
            }
        }
        if (!$selected instanceof FixedSlot) {
            return false;
        }

        $selectedPositions = $selected->placement->positions();
        foreach ($randomizer->shuffled($selectedCandidates) as $record) {
            if (!$tracker->visitNode()) {
                return false;
            }
            $assignments[$selected->index] = $record;
            $nextUsed = $used;
            $nextUsed[$record->key->coreKey->value] = $record->key;
            $nextSymbols = $symbols;
            foreach ($selectedPositions as $index => $position) {
                $nextSymbols[$position->key()] = $record->answer->cells()[$index];
            }
            if ($this->solveSlots($slots, $assignments, $nextUsed, $nextSymbols, $request, $tracker, $randomizer)) {
                return true;
            }
            unset($assignments[$selected->index]);
            if (!$tracker->backtrack()) {
                return false;
            }
        }

        return false;
    }

    /** @return array<string, CellSymbol> */
    private function initialGridSymbols(Grid $grid): array
    {
        $symbols = [];
        for ($row = 0; $row < $grid->dimensions->rows; ++$row) {
            for ($column = 0; $column < $grid->dimensions->columns; ++$column) {
                $position = new Position($row, $column);
                $symbol = $grid->cell($position)->symbol;
                if ($symbol !== null) {
                    $symbols[$position->key()] = $symbol;
                }
            }
        }

        return $symbols;
    }

    /** @param array<string, StableAnswerKey> $used */
    private function withUsedExclusions(CandidateConstraints $constraints, array $used): CandidateConstraints
    {
        if ($used === []) {
            return $constraints;
        }
        $excluded = [];
        foreach ($constraints->excludedAnswerKeys() as $key) {
            $excluded[$key->coreKey->value] = $key;
        }
        foreach ($used as $keyValue => $key) {
            $excluded[$keyValue] = $key;
        }

        return new CandidateConstraints(
            $constraints->difficulty,
            $constraints->unknownDifficulty,
            $constraints->answerClasses(),
            $constraints->emptyAnswerClasses,
            $constraints->properNames,
            $constraints->abbreviations,
            $constraints->dialects(),
            $constraints->emptyDialects,
            $constraints->clueCoverage(),
            $constraints->emptyClueCoverage,
            array_values($excluded),
            $constraints->themes(),
            $constraints->emptyThemes,
        );
    }

    private static function entry(AnswerRecord $record, Placement $placement): CrosswordEntry
    {
        $senses = $record->senseKeys();
        $sense = \count($senses) === 1 ? $senses[0] : null;

        return new CrosswordEntry($record->answer, $placement, $sense?->coreKey);
    }
}
