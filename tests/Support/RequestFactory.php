<?php

declare(strict_types=1);

namespace Crosseno\Generator\Tests\Support;

use Crosseno\Core\Grid\Grid;
use Crosseno\Core\Grid\GridDimensions;
use Crosseno\Core\ResourceLimits;
use Crosseno\Core\Validation\AdjacencyPolicy;
use Crosseno\Core\Validation\ConnectivityPolicy;
use Crosseno\Core\Validation\DuplicateAnswerPolicy;
use Crosseno\Core\Validation\SymmetryPolicy;
use Crosseno\Core\Validation\UncheckedCellPolicy;
use Crosseno\Core\Validation\ValidationProfile;
use Crosseno\Generator\Budget\SearchBudget;
use Crosseno\Generator\Request\FixedGridRequest;
use Crosseno\Generator\Request\GenerationRequest;
use Crosseno\Generator\Seed\GenerationSeed;
use Crosseno\Generator\Strategy\GenerationStrategy;
use Crosseno\Generator\Strategy\StrategyCatalog;
use Crosseno\Lexicon\Candidate\CandidateConstraints;

final readonly class RequestFactory
{
    public static function free(?SearchBudget $budget = null): GenerationRequest
    {
        $limits = ResourceLimits::standard();

        return new GenerationRequest(
            new GridDimensions(7, 7),
            2,
            5,
            CandidateConstraints::permissive(),
            new GenerationSeed('000000000000002a'),
            $budget ?? new SearchBudget(4, 10_000, 1_000, null),
            StrategyCatalog::profile(GenerationStrategy::Balanced),
            self::validation(AdjacencyPolicy::ForbidUnsharedOrthogonalTouching),
            $limits,
        );
    }

    public static function fixed(Grid $grid, ?SearchBudget $budget = null): FixedGridRequest
    {
        return new FixedGridRequest(
            $grid,
            CandidateConstraints::permissive(),
            new GenerationSeed('000000000000002a'),
            $budget ?? new SearchBudget(1, 10_000, 10_000, null),
            StrategyCatalog::profile(GenerationStrategy::Fast),
            self::validation(AdjacencyPolicy::Allow),
            ResourceLimits::standard(),
        );
    }

    private static function validation(AdjacencyPolicy $adjacency): ValidationProfile
    {
        return new ValidationProfile(
            2,
            ConnectivityPolicy::RequireConnected,
            DuplicateAnswerPolicy::Forbid,
            UncheckedCellPolicy::Allow,
            SymmetryPolicy::None,
            $adjacency,
        );
    }
}
