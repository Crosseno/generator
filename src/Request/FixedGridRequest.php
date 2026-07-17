<?php

declare(strict_types=1);

namespace Crosseno\Generator\Request;

use Crosseno\Core\Grid\Grid;
use Crosseno\Core\ResourceLimits;
use Crosseno\Core\Validation\ValidationProfile;
use Crosseno\Generator\Budget\SearchBudget;
use Crosseno\Generator\Seed\GenerationSeed;
use Crosseno\Generator\Strategy\StrategyProfile;
use Crosseno\Lexicon\Candidate\CandidateConstraints;
use Crosseno\Lexicon\Language\LanguageCode;

final readonly class FixedGridRequest
{
    public function __construct(
        public Grid $grid,
        public CandidateConstraints $constraints,
        public GenerationSeed $seed,
        public SearchBudget $budget,
        public StrategyProfile $strategyProfile,
        public ValidationProfile $validationProfile,
        public ResourceLimits $resourceLimits,
        public ?LanguageCode $clueLanguage = null,
    ) {
        $resourceLimits->assertDimensions($grid->dimensions);
    }
}
