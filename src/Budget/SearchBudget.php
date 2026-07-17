<?php

declare(strict_types=1);

namespace Crosseno\Generator\Budget;

use Crosseno\Generator\Exception\InvalidGenerationRequest;

final readonly class SearchBudget
{
    public function __construct(
        public int $maximumAttempts,
        public int $maximumNodes,
        public int $maximumBacktracks,
        public ?int $maximumDurationMilliseconds,
    ) {
        if ($maximumAttempts < 1 || $maximumNodes < 1 || $maximumBacktracks < 0
            || ($maximumDurationMilliseconds !== null && $maximumDurationMilliseconds < 1)) {
            throw new InvalidGenerationRequest('Search budgets must be positive; backtracks may be zero and duration may be null.');
        }
    }
}
