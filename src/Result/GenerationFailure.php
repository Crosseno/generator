<?php

declare(strict_types=1);

namespace Crosseno\Generator\Result;

final readonly class GenerationFailure
{
    /** @param array<string, bool|int|string|null> $context */
    public function __construct(
        public GenerationStatus $status,
        public string $code,
        public string $message,
        public array $context = [],
    ) {}
}
