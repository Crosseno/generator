<?php

declare(strict_types=1);

namespace Crosseno\Generator\Tests\Unit;

use Crosseno\Generator\Exception\InvalidGenerationRequest;
use Crosseno\Generator\Random\Sha256CounterRandomizer;
use Crosseno\Generator\Seed\GenerationSeed;
use PHPUnit\Framework\TestCase;

final class SeedAndRandomizerTest extends TestCase
{
    public function testSeedHasCanonicalUnsignedRepresentation(): void
    {
        self::assertSame('000000000000002a', GenerationSeed::fromInteger(42)->unsignedHex);
    }

    public function testInvalidSeedIsRejected(): void
    {
        $this->expectException(InvalidGenerationRequest::class);
        new GenerationSeed('42');
    }

    public function testRandomStreamIsDeterministicAndStreamSpecific(): void
    {
        $seed = GenerationSeed::fromInteger(42);
        $first = new Sha256CounterRandomizer($seed, 0);
        $second = new Sha256CounterRandomizer($seed, 0);
        $other = new Sha256CounterRandomizer($seed, 1);

        self::assertSame($first->shuffled(range(1, 20)), $second->shuffled(range(1, 20)));
        self::assertNotSame((new Sha256CounterRandomizer($seed, 0))->nextInt(1_000_000), $other->nextInt(1_000_000));
    }
}
