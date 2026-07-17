<?php

declare(strict_types=1);

namespace Crosseno\Generator\Result;

use Crosseno\Core\Crossword\Crossword;
use Crosseno\Generator\Exception\InvalidGenerationRequest;

final readonly class GenerationResult
{
    private function __construct(
        public GenerationStatus $status,
        public ?Crossword $crossword,
        public ?GenerationFailure $failure,
        public GenerationMetadata $metadata,
    ) {
        if (($status === GenerationStatus::Success) !== ($crossword instanceof Crossword)
            || ($status === GenerationStatus::Success) === ($failure instanceof GenerationFailure)) {
            throw new InvalidGenerationRequest('Generation result state is inconsistent.');
        }
    }

    public static function success(Crossword $crossword, GenerationMetadata $metadata): self
    {
        return new self(GenerationStatus::Success, $crossword, null, $metadata);
    }

    public static function failure(GenerationFailure $failure, GenerationMetadata $metadata): self
    {
        return new self($failure->status, null, $failure, $metadata);
    }

    public function succeeded(): bool
    {
        return $this->status === GenerationStatus::Success;
    }
}
