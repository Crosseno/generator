<?php

declare(strict_types=1);

namespace Crosseno\Generator\Strategy;

use Crosseno\Generator\Exception\InvalidGenerationRequest;

final readonly class StrategyProfile
{
    public function __construct(
        public GenerationStrategy $strategy,
        public string $version,
        public int $maximumCandidatesPerLength,
        public int $minimumPlacedEntries,
        public int $structuralWeight,
        public int $lexicalWeight,
        public int $feasibilityWeight,
        public int $targetFinalScore,
        public bool $advancedThemeOptimization,
    ) {
        if (preg_match('/^[1-9][0-9]*\.[0-9]+\.[0-9]+$/D', $version) !== 1
            || $maximumCandidatesPerLength < 1 || $minimumPlacedEntries < 1
            || min($structuralWeight, $lexicalWeight, $feasibilityWeight) < 0
            || ($structuralWeight + $lexicalWeight + $feasibilityWeight) !== 1_000_000
            || $targetFinalScore < 0 || $targetFinalScore > 1_000_000) {
            throw new InvalidGenerationRequest('Strategy profile fields or millionth weights are invalid.');
        }
    }
}
