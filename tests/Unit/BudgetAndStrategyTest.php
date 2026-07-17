<?php

declare(strict_types=1);

namespace Crosseno\Generator\Tests\Unit;

use Crosseno\Generator\Budget\NeverCancelled;
use Crosseno\Generator\Budget\SearchBudget;
use Crosseno\Generator\Search\SearchTracker;
use Crosseno\Generator\Strategy\CapabilityReport;
use Crosseno\Generator\Strategy\GenerationStrategy;
use Crosseno\Generator\Strategy\StrategyCatalog;
use Crosseno\Generator\Time\ClockInterface;
use PHPUnit\Framework\TestCase;

final class BudgetAndStrategyTest extends TestCase
{
    public function testDeterministicCountersNeverExceedBudget(): void
    {
        $tracker = new SearchTracker(new SearchBudget(1, 2, 1, null), new NeverCancelled(), new class implements ClockInterface {
            public function monotonicNanoseconds(): int
            {
                return 0;
            }
        });

        self::assertTrue($tracker->beginAttempt());
        self::assertFalse($tracker->beginAttempt());
        self::assertTrue($tracker->visitNode());
        self::assertTrue($tracker->visitNode());
        self::assertFalse($tracker->visitNode());
        self::assertTrue($tracker->backtrack());
        self::assertFalse($tracker->backtrack());
        self::assertSame([1, 2, 1], [$tracker->attempts, $tracker->nodes, $tracker->backtracks]);
    }

    public function testEveryPublicStrategyHasAVersionedCapability(): void
    {
        $capabilities = (new CapabilityReport())->strategyImplementations();
        foreach (GenerationStrategy::cases() as $strategy) {
            self::assertArrayHasKey($strategy->value, $capabilities);
            self::assertSame(1_000_000, StrategyCatalog::profile($strategy)->structuralWeight + StrategyCatalog::profile($strategy)->lexicalWeight + StrategyCatalog::profile($strategy)->feasibilityWeight);
        }
    }

    public function testDurationIsASafetyInterruption(): void
    {
        $clock = new class implements ClockInterface {
            private int $time = 0;
            public function monotonicNanoseconds(): int
            {
                $current = $this->time;
                $this->time += 2_000_000;
                return $current;
            }
        };
        $tracker = new SearchTracker(new SearchBudget(1, 1, 0, 1), new NeverCancelled(), $clock);

        self::assertFalse($tracker->safe());
        self::assertTrue($tracker->interrupted);
        self::assertFalse($tracker->deterministicBudgetExhausted);
    }
}
