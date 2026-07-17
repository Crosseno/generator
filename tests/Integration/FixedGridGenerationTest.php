<?php

declare(strict_types=1);

namespace Crosseno\Generator\Tests\Integration;

use Crosseno\Core\Grid\CellState;
use Crosseno\Core\Grid\CellSymbol;
use Crosseno\Core\Grid\Grid;
use Crosseno\Core\Grid\GridBuilder;
use Crosseno\Core\Grid\GridDimensions;
use Crosseno\Core\Grid\Position;
use Crosseno\Core\ResourceLimits;
use Crosseno\Generator\Budget\CancellationTokenInterface;
use Crosseno\Generator\Budget\NeverCancelled;
use Crosseno\Generator\Budget\SearchBudget;
use Crosseno\Generator\Result\GenerationStatus;
use Crosseno\Generator\Tests\Support\GeneratorFactory;
use Crosseno\Generator\Tests\Support\RequestFactory;
use PHPUnit\Framework\TestCase;

final class FixedGridGenerationTest extends TestCase
{
    public function testFixedGridIsFilledAndPrefilledSymbolIsPreserved(): void
    {
        $limits = ResourceLimits::standard();
        $grid = (new GridBuilder(new GridDimensions(2, 2), $limits))
            ->set(new Position(0, 0), CellState::filled(new CellSymbol('A')))
            ->build();
        $generator = GeneratorFactory::generator(self::records());

        $result = $generator->fill(RequestFactory::fixed($grid), new NeverCancelled());

        self::assertTrue($result->succeeded(), $result->failure?->message ?? 'fill failed');
        self::assertSame('A', $result->crossword->grid->cell(new Position(0, 0))->symbol?->value);
        self::assertCount(4, $result->crossword->entries());
        self::assertSame(GenerationStatus::Success, $result->status);
    }

    public function testUnsatisfiablePrefillIsDistinctFromInvalidGrid(): void
    {
        $limits = ResourceLimits::standard();
        $grid = (new GridBuilder(new GridDimensions(2, 2), $limits))
            ->set(new Position(0, 0), CellState::filled(new CellSymbol('Z')))
            ->build();

        $result = GeneratorFactory::generator(self::records())->fill(RequestFactory::fixed($grid), new NeverCancelled());

        self::assertSame(GenerationStatus::Unsatisfiable, $result->status);
    }

    public function testInvalidOneCellGridIsReportedBeforeSearch(): void
    {
        $grid = Grid::empty(new GridDimensions(1, 1), ResourceLimits::standard());

        $result = GeneratorFactory::generator(self::records())->fill(RequestFactory::fixed($grid), new NeverCancelled());

        self::assertSame(GenerationStatus::InvalidGrid, $result->status);
        self::assertSame(0, $result->metadata->attempts);
    }

    public function testFixedGridNodeBudgetTerminates(): void
    {
        $grid = Grid::empty(new GridDimensions(2, 2), ResourceLimits::standard());
        $budget = new SearchBudget(1, 1, 1, null);

        $result = GeneratorFactory::generator(self::records())->fill(RequestFactory::fixed($grid, $budget), new NeverCancelled());

        self::assertSame(GenerationStatus::BudgetExhausted, $result->status);
        self::assertLessThanOrEqual(1, $result->metadata->exploredNodes);
    }

    public function testFixedGridCancellationIsInterrupted(): void
    {
        $grid = Grid::empty(new GridDimensions(2, 2), ResourceLimits::standard());
        $result = GeneratorFactory::generator(self::records())->fill(RequestFactory::fixed($grid), new class implements CancellationTokenInterface {
            public function isCancellationRequested(): bool
            {
                return true;
            }
        });

        self::assertSame(GenerationStatus::Interrupted, $result->status);
        self::assertFalse($result->metadata->strictlyReproducible);
    }

    /** @return list<\Crosseno\Lexicon\Record\AnswerRecord> */
    private static function records(): array
    {
        return [
            GeneratorFactory::record('AB', ['A', 'B']),
            GeneratorFactory::record('CD', ['C', 'D']),
            GeneratorFactory::record('AC', ['A', 'C']),
            GeneratorFactory::record('BD', ['B', 'D']),
        ];
    }
}
