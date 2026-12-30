<?php

declare(strict_types=1);

namespace Crosseno\Generator\Grid;

use Crosseno\Core\Grid\CellState;
use Crosseno\Core\Grid\Grid;
use Crosseno\Core\Grid\GridDimensions;
use Crosseno\Core\Grid\Position;
use Crosseno\Core\ResourceLimits;
use Crosseno\Generator\Exception\InvalidGenerationRequest;

/**
 * Deterministic 180-degree rotationally symmetric fixed-grid templates
 * suitable for FixedGridRequest generation.
 */
final class SymmetricGridTemplate
{
    private function __construct() {}

    /**
     * Build a 180-degree rotationally symmetric grid from a list of blocked coordinates.
     * Every coordinate (row, column) also blocks its rotational partner (rows-1-row, cols-1-column).
     *
     * @param list<array{0: int, 1: int}> $blockedCoordinates
     */
    public static function fromBlockedPairs(
        GridDimensions $dimensions,
        array $blockedCoordinates,
        ?ResourceLimits $limits = null,
    ): Grid {
        $limits ??= ResourceLimits::standard();
        $blocked = [];
        foreach ($blockedCoordinates as [$row, $column]) {
            if ($row < 0 || $row >= $dimensions->rows || $column < 0 || $column >= $dimensions->columns) {
                throw new InvalidGenerationRequest('Blocked template coordinate is outside grid dimensions.');
            }
            $blocked[$row . ':' . $column] = true;
            $mirrorRow = $dimensions->rows - 1 - $row;
            $mirrorColumn = $dimensions->columns - 1 - $column;
            $blocked[$mirrorRow . ':' . $mirrorColumn] = true;
        }

        $cells = [];
        for ($row = 0; $row < $dimensions->rows; ++$row) {
            for ($column = 0; $column < $dimensions->columns; ++$column) {
                $cells[] = isset($blocked[$row . ':' . $column]) ? CellState::blocked() : CellState::empty();
            }
        }

        return new Grid($dimensions, $cells, $limits);
    }

    /**
     * Classic British-style lattice grid where odd rows and odd columns intersect at blocked squares.
     * Requires odd dimensions >= 5x5 so every slot has length >= 3 and every open cell belongs to a slot.
     */
    public static function britishLattice(GridDimensions $dimensions, ?ResourceLimits $limits = null): Grid
    {
        if ($dimensions->rows < 5 || $dimensions->columns < 5 || $dimensions->rows % 2 === 0 || $dimensions->columns % 2 === 0) {
            throw new InvalidGenerationRequest('British lattice templates require odd dimensions of at least 5x5.');
        }

        $blocked = [];
        for ($row = 1; $row < $dimensions->rows; $row += 2) {
            for ($column = 1; $column < $dimensions->columns; $column += 2) {
                $blocked[] = [$row, $column];
            }
        }

        return self::fromBlockedPairs($dimensions, $blocked, $limits);
    }

    /**
     * Verify that a grid is 180-degree rotationally symmetric on blocked vs. open cells.
     */
    public static function isRotationallySymmetric(Grid $grid): bool
    {
        for ($row = 0; $row < $grid->dimensions->rows; ++$row) {
            for ($column = 0; $column < $grid->dimensions->columns; ++$column) {
                $cell = $grid->cell(new Position($row, $column));
                $mirror = $grid->cell(new Position($grid->dimensions->rows - 1 - $row, $grid->dimensions->columns - 1 - $column));
                if (($cell->type->value === 'blocked') !== ($mirror->type->value === 'blocked')) {
                    return false;
                }
            }
        }

        return true;
    }
}
