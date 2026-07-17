<?php

declare(strict_types=1);

namespace Crosseno\Generator\Search;

use Crosseno\Core\Grid\Direction;
use Crosseno\Core\Grid\Placement;
use Crosseno\Core\Grid\Position;
use Crosseno\Core\ResourceLimits;

final readonly class FixedSlot
{
    public Placement $placement;

    public function __construct(
        public int $index,
        Position $start,
        Direction $direction,
        int $length,
        ResourceLimits $limits,
    ) {
        $this->placement = new Placement($start, $direction, $length, $limits);
    }

    public function signature(): string
    {
        return $this->placement->signature();
    }
}
