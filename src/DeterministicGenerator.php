<?php

declare(strict_types=1);

namespace Crosseno\Generator;

use Crosseno\Core\Crossword\Crossword;
use Crosseno\Core\Crossword\CrosswordEntry;
use Crosseno\Core\Crossword\DuplicatePlacementPolicy;
use Crosseno\Core\Grid\CellStateType;
use Crosseno\Core\Grid\Direction;
use Crosseno\Core\Grid\Grid;
use Crosseno\Core\Grid\Placement;
use Crosseno\Core\Grid\Position;
use Crosseno\Core\Validation\CompositeValidator;
use Crosseno\Generator\Budget\CancellationTokenInterface;
use Crosseno\Generator\Contract\GridFillerInterface;
use Crosseno\Generator\Contract\LayoutGeneratorInterface;
use Crosseno\Generator\Random\RandomizerFactoryInterface;
use Crosseno\Generator\Random\RandomizerInterface;
use Crosseno\Generator\Request\FixedGridRequest;
use Crosseno\Generator\Request\GenerationMode;
use Crosseno\Generator\Request\GenerationRequest;
use Crosseno\Generator\Result\GenerationFailure;
use Crosseno\Generator\Result\GenerationMetadata;
use Crosseno\Generator\Result\GenerationResult;
use Crosseno\Generator\Result\GenerationStatus;
use Crosseno\Generator\Score\CrosswordScorerInterface;
use Crosseno\Generator\Score\GenerationScores;
use Crosseno\Generator\Search\FixedSlot;
use Crosseno\Generator\Search\PlacementOption;
use Crosseno\Generator\Search\SearchTracker;
use Crosseno\Generator\Time\ClockInterface;
use Crosseno\Lexicon\Candidate\CandidateConstraints;
use Crosseno\Lexicon\Candidate\CandidateOrdering;
use Crosseno\Lexicon\Candidate\CandidateQuery;
use Crosseno\Lexicon\Contract\SolverIndexInterface;
use Crosseno\Lexicon\Identity\StableAnswerKey;
use Crosseno\Lexicon\Manifest\LanguagePackManifest;
use Crosseno\Lexicon\Pattern\CandidatePattern;
use Crosseno\Lexicon\Pattern\PatternCell;
use Crosseno\Lexicon\Record\AnswerRecord;

final readonly class DeterministicGenerator implements LayoutGeneratorInterface, GridFillerInterface
{
    public const VERSION = '0.1.2';

    private CompositeValidator $validator;

    public function __construct(
        private SolverIndexInterface $index,
        private LanguagePackManifest $manifest,
        private RandomizerFactoryInterface $randomizers,
        private CrosswordScorerInterface $scorer,
        private ClockInterface $clock,
        ?CompositeValidator $validator = null,
    ) {
        $this->validator = $validator ?? CompositeValidator::standard();
    }

    public function generate(GenerationRequest $request, CancellationTokenInterface $cancellation): GenerationResult
    {
        $tracker = new SearchTracker($request->budget, $cancellation, $this->clock);
        if (!$tracker->safe()) {
            return $this->failure(GenerationStatus::Interrupted, 'search_interrupted', 'Generation was interrupted before candidate selection.', GenerationMode::FreeForm, $request, $tracker);
        }
        $pool = $this->candidatePool($request);
        if (!$tracker->safe()) {
            return $this->failure(GenerationStatus::Interrupted, 'search_interrupted', 'Generation was interrupted during candidate selection.', GenerationMode::FreeForm, $request, $tracker);
        }
        if (\count($pool) < $request->strategyProfile->minimumPlacedEntries) {
            return $this->failure(
                GenerationStatus::InsufficientCandidates,
                'candidate_pool_too_small',
                'Candidate pool cannot satisfy the strategy minimum entry count.',
                GenerationMode::FreeForm,
                $request,
                $tracker,
            );
        }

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

            while ($tracker->safe()) {
                $options = [];
                foreach ($ordered as $record) {
                    if (isset($used[$record->key->coreKey->value])) {
                        continue;
                    }
                    foreach ($this->placementOptions($record, $entries, $request, $tracker, $priorities[$record->key->coreKey->value]) as $option) {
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
                $entries[] = self::entry($chosen->record, $chosen->placement);
                $records[] = $chosen->record;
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

        if ($tracker->interrupted) {
            return $this->failure(GenerationStatus::Interrupted, 'search_interrupted', 'Generation was interrupted by duration or cancellation.', GenerationMode::FreeForm, $request, $tracker);
        }
        if ($best instanceof Crossword && $bestScores instanceof GenerationScores) {
            return GenerationResult::success($best, $this->metadata(GenerationMode::FreeForm, $request, $tracker, $bestScores));
        }

        return $this->failure(
            $tracker->deterministicBudgetExhausted ? GenerationStatus::BudgetExhausted : GenerationStatus::Unsatisfiable,
            $tracker->deterministicBudgetExhausted ? 'deterministic_budget_exhausted' : 'no_connected_layout',
            $tracker->deterministicBudgetExhausted ? 'Deterministic search budget was exhausted.' : 'No valid connected layout was found.',
            GenerationMode::FreeForm,
            $request,
            $tracker,
        );
    }

    public function fill(FixedGridRequest $request, CancellationTokenInterface $cancellation): GenerationResult
    {
        $tracker = new SearchTracker($request->budget, $cancellation, $this->clock);
        if (!$tracker->safe()) {
            return $this->failure(GenerationStatus::Interrupted, 'search_interrupted', 'Fixed-grid search was interrupted before parsing.', GenerationMode::FixedGrid, $request, $tracker);
        }
        $slots = $this->deriveSlots($request);
        if ($slots === null) {
            return $this->failure(GenerationStatus::InvalidGrid, 'invalid_slot_structure', 'Fixed grid contains open cells that do not belong to a valid slot.', GenerationMode::FixedGrid, $request, $tracker);
        }
        if (!$tracker->safe()) {
            return $this->failure(GenerationStatus::Interrupted, 'search_interrupted', 'Fixed-grid search was interrupted during parsing.', GenerationMode::FixedGrid, $request, $tracker);
        }
        if (!$tracker->beginAttempt()) {
            return $this->failure(
                $tracker->interrupted ? GenerationStatus::Interrupted : GenerationStatus::BudgetExhausted,
                $tracker->interrupted ? 'search_interrupted' : 'attempt_budget_exhausted',
                $tracker->interrupted ? 'Fixed-grid search was interrupted.' : 'No fixed-grid attempt was available.',
                GenerationMode::FixedGrid,
                $request,
                $tracker,
            );
        }

        $assignments = self::emptyAssignments();
        $randomizer = $this->randomizers->create($request->seed, 0);
        $solved = $this->solveSlots($slots, $assignments, self::emptyUsedKeys(), $request, $tracker, $randomizer);
        if ($tracker->interrupted) {
            return $this->failure(GenerationStatus::Interrupted, 'search_interrupted', 'Fixed-grid search was interrupted.', GenerationMode::FixedGrid, $request, $tracker);
        }
        if (!$solved) {
            return $this->failure(
                $tracker->deterministicBudgetExhausted ? GenerationStatus::BudgetExhausted : GenerationStatus::Unsatisfiable,
                $tracker->deterministicBudgetExhausted ? 'deterministic_budget_exhausted' : 'fixed_grid_unsatisfiable',
                $tracker->deterministicBudgetExhausted ? 'Deterministic fixed-grid search budget was exhausted.' : 'Fixed grid has no solution in the candidate index.',
                GenerationMode::FixedGrid,
                $request,
                $tracker,
            );
        }

        ksort($assignments);
        $entries = [];
        $records = [];
        foreach ($assignments as $slotIndex => $record) {
            $entries[] = self::entry($record, $slots[$slotIndex]->placement);
            $records[] = $record;
        }
        $crossword = new Crossword($request->grid, $entries, DuplicatePlacementPolicy::Forbid, $request->resourceLimits);
        if ($this->validator->validate($crossword, $request->validationProfile) !== []) {
            return $this->failure(GenerationStatus::InvalidGrid, 'validation_profile_rejected_grid', 'Completed fixed grid violates the requested core validation profile.', GenerationMode::FixedGrid, $request, $tracker);
        }
        $scores = $this->scorer->score($crossword, $records, $request->strategyProfile, 1_000_000);

        return GenerationResult::success($crossword, $this->metadata(GenerationMode::FixedGrid, $request, $tracker, $scores));
    }

    /** @return list<AnswerRecord> */
    private function candidatePool(GenerationRequest $request): array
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
     * @param list<AnswerRecord> $records
     * @return null|array{0: AnswerRecord, 1: CrosswordEntry}
     */
    private function initialEntry(array $records, GenerationRequest $request): ?array
    {
        foreach ($records as $record) {
            $length = $record->answer->length();
            $directions = [Direction::Horizontal, Direction::Vertical];
            foreach ($directions as $direction) {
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
     * @return list<PlacementOption>
     */
    private function placementOptions(
        AnswerRecord $record,
        array $entries,
        GenerationRequest $request,
        SearchTracker $tracker,
        int $priority,
    ): array {
        $options = [];
        $seen = [];
        foreach ($entries as $entry) {
            $direction = $entry->placement->direction->perpendicular();
            foreach ($entry->placement->positions() as $existingIndex => $crossing) {
                $existingSymbol = $entry->answer->cells()[$existingIndex];
                foreach ($record->answer->cells() as $candidateIndex => $candidateSymbol) {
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
                    $crossings = $this->legalCrossings($record, $placement, $entries, $request);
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

    /** @param list<CrosswordEntry> $entries */
    private function legalCrossings(AnswerRecord $record, Placement $placement, array $entries, GenerationRequest $request): int
    {
        if (!$request->dimensions->contains($placement->end())) {
            return 0;
        }
        $owners = [];
        $symbols = [];
        foreach ($entries as $entryIndex => $entry) {
            foreach ($entry->placement->positions() as $index => $position) {
                $owners[$position->key()][$entry->placement->direction->value] = $entryIndex;
                $symbols[$position->key()] = $entry->answer->cells()[$index];
            }
        }

        $crossings = 0;
        foreach ($placement->positions() as $index => $position) {
            $key = $position->key();
            if (isset($symbols[$key])) {
                if (!$symbols[$key]->equals($record->answer->cells()[$index])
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

    /** @return null|list<FixedSlot> */
    private function deriveSlots(FixedGridRequest $request): ?array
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
     * A fixed-grid node is consumed immediately before assigning one candidate to the
     * currently selected slot. A backtrack is consumed when that accepted assignment
     * is removed after its descendant search fails.
     *
     * @param list<FixedSlot> $slots
     * @param array<int, AnswerRecord> $assignments
     * @param array<string, StableAnswerKey> $used
     */
    private function solveSlots(
        array $slots,
        array &$assignments,
        array $used,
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
        $symbols = $this->fixedSymbols($request->grid, $slots, $assignments);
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
            $constraints = $this->withUsedExclusions($request->constraints, $used);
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
        foreach ($randomizer->shuffled($selectedCandidates) as $record) {
            if (!$tracker->visitNode()) {
                return false;
            }
            $assignments[$selected->index] = $record;
            $nextUsed = $used;
            $nextUsed[$record->key->coreKey->value] = $record->key;
            if ($this->solveSlots($slots, $assignments, $nextUsed, $request, $tracker, $randomizer)) {
                return true;
            }
            unset($assignments[$selected->index]);
            if (!$tracker->backtrack()) {
                return false;
            }
        }

        return false;
    }

    /**
     * @param list<FixedSlot> $slots
     * @param array<int, AnswerRecord> $assignments
     * @return array<string, \Crosseno\Core\Grid\CellSymbol>
     */
    private function fixedSymbols(Grid $grid, array $slots, array $assignments): array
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
        foreach ($assignments as $slotIndex => $record) {
            foreach ($slots[$slotIndex]->placement->positions() as $index => $position) {
                $symbols[$position->key()] = $record->answer->cells()[$index];
            }
        }

        return $symbols;
    }

    /** @param array<string, StableAnswerKey> $used */
    private function withUsedExclusions(CandidateConstraints $constraints, array $used): CandidateConstraints
    {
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

    private function metadata(
        GenerationMode $mode,
        GenerationRequest|FixedGridRequest $request,
        SearchTracker $tracker,
        ?GenerationScores $scores,
    ): GenerationMetadata {
        $random = $this->randomizers->create($request->seed, 0);

        return new GenerationMetadata(
            self::VERSION,
            $mode,
            $request->strategyProfile,
            $this->manifest->metadata->packId,
            $this->manifest->metadata->dataVersion,
            $this->manifest->metadata->answerLanguage,
            $request->clueLanguage,
            $request->seed,
            $random->algorithmId(),
            $request instanceof GenerationRequest ? $request->dimensions : $request->grid->dimensions,
            $request->budget,
            $tracker->attempts,
            $tracker->nodes,
            $tracker->backtracks,
            $tracker->durationMilliseconds(),
            !$tracker->interrupted,
            $scores,
        );
    }

    private function failure(
        GenerationStatus $status,
        string $code,
        string $message,
        GenerationMode $mode,
        GenerationRequest|FixedGridRequest $request,
        SearchTracker $tracker,
    ): GenerationResult {
        return GenerationResult::failure(
            new GenerationFailure($status, $code, $message),
            $this->metadata($mode, $request, $tracker, null),
        );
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

    /** @return array<int, AnswerRecord> */
    private static function emptyAssignments(): array
    {
        return [];
    }

    /** @return array<string, StableAnswerKey> */
    private static function emptyUsedKeys(): array
    {
        return [];
    }
}
