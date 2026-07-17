<?php

declare(strict_types=1);

namespace Crosseno\Generator\Request;

use Crosseno\Core\Grid\GridDimensions;
use Crosseno\Core\ResourceLimits;
use Crosseno\Core\Validation\ValidationProfile;
use Crosseno\Generator\Budget\SearchBudget;
use Crosseno\Generator\Exception\InvalidGenerationRequest;
use Crosseno\Generator\Seed\GenerationSeed;
use Crosseno\Generator\Strategy\StrategyProfile;
use Crosseno\Lexicon\Candidate\CandidateConstraints;
use Crosseno\Lexicon\Language\LanguageCode;

final readonly class GenerationRequest
{
    public function __construct(
        public GridDimensions $dimensions,
        public int $minimumEntryLength,
        public int $maximumEntryLength,
        public CandidateConstraints $constraints,
        public GenerationSeed $seed,
        public SearchBudget $budget,
        public StrategyProfile $strategyProfile,
        public ValidationProfile $validationProfile,
        public ResourceLimits $resourceLimits,
        public ?LanguageCode $clueLanguage = null,
    ) {
        $resourceLimits->assertDimensions($dimensions);
        if ($minimumEntryLength < 1 || $maximumEntryLength < $minimumEntryLength
            || $maximumEntryLength > max($dimensions->rows, $dimensions->columns)) {
            throw new InvalidGenerationRequest('Free-form entry-length bounds are invalid for the requested grid.');
        }
        $resourceLimits->assertEntryLength($maximumEntryLength);
    }
}
