<?php

declare(strict_types=1);

namespace Crosseno\Generator\Tests\Unit;

use Crosseno\Core\Grid\CellStateType;
use Crosseno\Core\Grid\GridDimensions;
use Crosseno\Core\Grid\Position;
use Crosseno\Generator\Exception\InvalidGenerationRequest;
use Crosseno\Generator\Grid\SymmetricGridTemplate;
use PHPUnit\Framework\TestCase;

final class SymmetricGridTemplateTest extends TestCase
{
    public function testBritishLatticeBuildsRotationallySymmetricGrid(): void
    {
        $grid = SymmetricGridTemplate::britishLattice(new GridDimensions(7, 7));

        self::assertTrue(SymmetricGridTemplate::isRotationallySymmetric($grid));
        self::assertSame(CellStateType::Blocked, $grid->cell(new Position(1, 1))->type);
        self::assertSame(CellStateType::Blocked, $grid->cell(new Position(5, 5))->type);
        self::assertSame(CellStateType::Empty, $grid->cell(new Position(0, 0))->type);
    }

    public function testFromBlockedPairsMirrorsCoordinates(): void
    {
        $grid = SymmetricGridTemplate::fromBlockedPairs(new GridDimensions(5, 5), [[0, 4]]);

        self::assertTrue(SymmetricGridTemplate::isRotationallySymmetric($grid));
        self::assertSame(CellStateType::Blocked, $grid->cell(new Position(0, 4))->type);
        self::assertSame(CellStateType::Blocked, $grid->cell(new Position(4, 0))->type);
    }

    public function testBritishLatticeRejectsEvenDimensions(): void
    {
        $this->expectException(InvalidGenerationRequest::class);

        SymmetricGridTemplate::britishLattice(new GridDimensions(6, 6));
    }
}
