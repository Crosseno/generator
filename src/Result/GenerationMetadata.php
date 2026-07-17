<?php

declare(strict_types=1);

namespace Crosseno\Generator\Result;

use Crosseno\Core\Grid\GridDimensions;
use Crosseno\Generator\Budget\SearchBudget;
use Crosseno\Generator\Request\GenerationMode;
use Crosseno\Generator\Score\GenerationScores;
use Crosseno\Generator\Seed\GenerationSeed;
use Crosseno\Generator\Strategy\StrategyProfile;
use Crosseno\Lexicon\Language\LanguageCode;

final readonly class GenerationMetadata
{
    public function __construct(
        public string $generatorVersion,
        public GenerationMode $mode,
        public StrategyProfile $strategyProfile,
        public string $packId,
        public string $packDataVersion,
        public LanguageCode $answerLanguage,
        public ?LanguageCode $clueLanguage,
        public GenerationSeed $seed,
        public string $randomAlgorithm,
        public GridDimensions $requestedDimensions,
        public SearchBudget $budget,
        public int $attempts,
        public int $exploredNodes,
        public int $backtracks,
        public int $durationMilliseconds,
        public bool $strictlyReproducible,
        public ?GenerationScores $scores,
    ) {}
}
