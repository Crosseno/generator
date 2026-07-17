<?php

declare(strict_types=1);

namespace Crosseno\Generator\Seed;

use Crosseno\Generator\Exception\InvalidGenerationRequest;

final readonly class GenerationSeed implements \Stringable
{
    public function __construct(public string $unsignedHex)
    {
        if (preg_match('/^[a-f0-9]{16}$/D', $unsignedHex) !== 1) {
            throw new InvalidGenerationRequest('Generation seed must be exactly 16 lowercase hexadecimal digits.');
        }
    }

    public static function fromInteger(int $value): self
    {
        if ($value < 0) {
            throw new InvalidGenerationRequest('Integer seeds must be non-negative.');
        }

        return new self(\sprintf('%016x', $value));
    }

    public function __toString(): string
    {
        return $this->unsignedHex;
    }
}
