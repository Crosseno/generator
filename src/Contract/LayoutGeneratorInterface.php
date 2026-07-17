<?php

declare(strict_types=1);

namespace Crosseno\Generator\Contract;

use Crosseno\Generator\Budget\CancellationTokenInterface;
use Crosseno\Generator\Request\GenerationRequest;
use Crosseno\Generator\Result\GenerationResult;

interface LayoutGeneratorInterface
{
    public function generate(GenerationRequest $request, CancellationTokenInterface $cancellation): GenerationResult;
}
