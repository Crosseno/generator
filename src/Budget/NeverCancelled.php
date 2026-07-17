<?php

declare(strict_types=1);

namespace Crosseno\Generator\Budget;

final readonly class NeverCancelled implements CancellationTokenInterface
{
    public function isCancellationRequested(): bool
    {
        return false;
    }
}
