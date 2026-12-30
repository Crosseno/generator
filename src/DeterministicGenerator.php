<?php

declare(strict_types=1);

namespace Crosseno\Generator;

use Crosseno\Core\Validation\CompositeValidator;
use Crosseno\Generator\Budget\CancellationTokenInterface;
use Crosseno\Generator\Contract\GridFillerInterface;
use Crosseno\Generator\Contract\LayoutGeneratorInterface;
use Crosseno\Generator\Random\RandomizerFactoryInterface;
use Crosseno\Generator\Request\FixedGridRequest;
use Crosseno\Generator\Request\GenerationMode;
use Crosseno\Generator\Request\GenerationRequest;
use Crosseno\Generator\Result\GenerationFailure;
use Crosseno\Generator\Result\GenerationMetadata;
use Crosseno\Generator\Result\GenerationResult;
use Crosseno\Generator\Result\GenerationStatus;
use Crosseno\Generator\Score\CrosswordScorerInterface;
use Crosseno\Generator\Score\GenerationScores;
use Crosseno\Generator\Search\FixedGridSearchEngine;
use Crosseno\Generator\Search\FreeFormSearchEngine;
use Crosseno\Generator\Search\SearchTracker;
use Crosseno\Generator\Time\ClockInterface;
use Crosseno\Lexicon\Contract\SolverIndexInterface;
use Crosseno\Lexicon\Manifest\LanguagePackManifest;

final readonly class DeterministicGenerator implements LayoutGeneratorInterface, GridFillerInterface
{
    public const VERSION = '0.1.2';

    private CompositeValidator $validator;

    private FreeFormSearchEngine $freeFormEngine;

    private FixedGridSearchEngine $fixedGridEngine;

    public function __construct(
        SolverIndexInterface $index,
        private LanguagePackManifest $manifest,
        private RandomizerFactoryInterface $randomizers,
        private CrosswordScorerInterface $scorer,
        private ClockInterface $clock,
        ?CompositeValidator $validator = null,
    ) {
        $this->validator = $validator ?? CompositeValidator::standard();
        $this->freeFormEngine = new FreeFormSearchEngine($index, $randomizers, $scorer, $this->validator);
        $this->fixedGridEngine = new FixedGridSearchEngine($index, $randomizers);
    }

    public function generate(GenerationRequest $request, CancellationTokenInterface $cancellation): GenerationResult
    {
        $tracker = new SearchTracker($request->budget, $cancellation, $this->clock);
        if (!$tracker->safe()) {
            return $this->failure(GenerationStatus::Interrupted, 'search_interrupted', 'Generation was interrupted before candidate selection.', GenerationMode::FreeForm, $request, $tracker);
        }
        $pool = $this->freeFormEngine->candidatePool($request);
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

        $result = $this->freeFormEngine->search($pool, $request, $tracker);
        if ($tracker->interrupted) {
            return $this->failure(GenerationStatus::Interrupted, 'search_interrupted', 'Generation was interrupted by duration or cancellation.', GenerationMode::FreeForm, $request, $tracker);
        }
        if ($result !== null) {
            [$best, $bestScores] = $result;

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
        $slots = $this->fixedGridEngine->deriveSlots($request);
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

        $solved = $this->fixedGridEngine->solve($slots, $request, $tracker);
        if ($tracker->interrupted) {
            return $this->failure(GenerationStatus::Interrupted, 'search_interrupted', 'Fixed-grid search was interrupted.', GenerationMode::FixedGrid, $request, $tracker);
        }
        if ($solved === null) {
            return $this->failure(
                $tracker->deterministicBudgetExhausted ? GenerationStatus::BudgetExhausted : GenerationStatus::Unsatisfiable,
                $tracker->deterministicBudgetExhausted ? 'deterministic_budget_exhausted' : 'fixed_grid_unsatisfiable',
                $tracker->deterministicBudgetExhausted ? 'Deterministic fixed-grid search budget was exhausted.' : 'Fixed grid has no solution in the candidate index.',
                GenerationMode::FixedGrid,
                $request,
                $tracker,
            );
        }

        [$crossword, $records] = $solved;
        if ($this->validator->validate($crossword, $request->validationProfile) !== []) {
            return $this->failure(GenerationStatus::InvalidGrid, 'validation_profile_rejected_grid', 'Completed fixed grid violates the requested core validation profile.', GenerationMode::FixedGrid, $request, $tracker);
        }
        $scores = $this->scorer->score($crossword, $records, $request->strategyProfile, 1_000_000);

        return GenerationResult::success($crossword, $this->metadata(GenerationMode::FixedGrid, $request, $tracker, $scores));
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
}
