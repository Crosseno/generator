<?php

declare(strict_types=1);

namespace Crosseno\Generator\Contract;

use Crosseno\Generator\Budget\CancellationTokenInterface;
use Crosseno\Generator\Request\FixedGridRequest;
use Crosseno\Generator\Result\GenerationResult;

interface GridFillerInterface
{
    public function fill(FixedGridRequest $request, CancellationTokenInterface $cancellation): GenerationResult;
}
