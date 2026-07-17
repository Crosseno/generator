<?php

declare(strict_types=1);

namespace Crosseno\Generator\Search;

use Crosseno\Generator\Budget\CancellationTokenInterface;
use Crosseno\Generator\Budget\SearchBudget;
use Crosseno\Generator\Time\ClockInterface;

final class SearchTracker
{
    public int $attempts = 0;
    public int $nodes = 0;
    public int $backtracks = 0;
    public bool $interrupted = false;
    public bool $deterministicBudgetExhausted = false;

    private readonly int $startedAt;

    public function __construct(
        private readonly SearchBudget $budget,
        private readonly CancellationTokenInterface $cancellation,
        private readonly ClockInterface $clock,
    ) {
        $this->startedAt = $clock->monotonicNanoseconds();
    }

    public function beginAttempt(): bool
    {
        if (!$this->safe() || $this->attempts >= $this->budget->maximumAttempts) {
            $this->deterministicBudgetExhausted = !$this->interrupted;

            return false;
        }
        ++$this->attempts;

        return true;
    }

    public function visitNode(): bool
    {
        if (!$this->safe() || $this->nodes >= $this->budget->maximumNodes) {
            $this->deterministicBudgetExhausted = !$this->interrupted;

            return false;
        }
        ++$this->nodes;

        return true;
    }

    public function backtrack(): bool
    {
        if (!$this->safe() || $this->backtracks >= $this->budget->maximumBacktracks) {
            $this->deterministicBudgetExhausted = !$this->interrupted;

            return false;
        }
        ++$this->backtracks;

        return true;
    }

    /** @phpstan-impure */
    public function safe(): bool
    {
        if ($this->cancellation->isCancellationRequested()) {
            $this->interrupted = true;

            return false;
        }
        if ($this->budget->maximumDurationMilliseconds !== null
            && $this->durationMilliseconds() >= $this->budget->maximumDurationMilliseconds) {
            $this->interrupted = true;

            return false;
        }

        return true;
    }

    public function durationMilliseconds(): int
    {
        return intdiv(max(0, $this->clock->monotonicNanoseconds() - $this->startedAt), 1_000_000);
    }
}
