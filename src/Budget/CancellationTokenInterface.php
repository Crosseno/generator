<?php

declare(strict_types=1);

namespace Crosseno\Generator\Budget;

interface CancellationTokenInterface
{
    public function isCancellationRequested(): bool;
}
