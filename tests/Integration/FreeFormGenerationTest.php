<?php

declare(strict_types=1);

namespace Crosseno\Generator\Tests\Integration;

use Crosseno\Core\Serialization\DomainSnapshotSerializer;
use Crosseno\Core\Validation\CompositeValidator;
use Crosseno\Generator\Budget\CancellationTokenInterface;
use Crosseno\Generator\Budget\NeverCancelled;
use Crosseno\Generator\Budget\SearchBudget;
use Crosseno\Generator\Result\GenerationStatus;
use Crosseno\Generator\Tests\Support\GeneratorFactory;
use Crosseno\Generator\Tests\Support\RequestFactory;
use PHPUnit\Framework\TestCase;

final class FreeFormGenerationTest extends TestCase
{
    public function testGoldenGenerationIsDeterministicAndCoreValid(): void
    {
        $records = self::crossableRecords();
        $generator = GeneratorFactory::generator($records);
        $request = RequestFactory::free();

        $first = $generator->generate($request, new NeverCancelled());
        $second = $generator->generate($request, new NeverCancelled());

        self::assertTrue($first->succeeded(), $first->failure?->message ?? 'generation failed');
        self::assertTrue($second->succeeded());
        $serializer = new DomainSnapshotSerializer();
        self::assertSame(
            $serializer->serialize($first->crossword, $request->resourceLimits),
            $serializer->serialize($second->crossword, $request->resourceLimits),
        );
        self::assertSame([], CompositeValidator::standard()->validate($first->crossword, $request->validationProfile));
        self::assertTrue($first->metadata->strictlyReproducible);
        self::assertNotNull($first->metadata->scores);
    }

    public function testUnicodeAndMultiCodePointPoolGenerates(): void
    {
        $generator = GeneratorFactory::generator([
            GeneratorFactory::record('ŁÓDŹ', ['Ł', 'Ó', 'DŹ']),
            GeneratorFactory::record('RÓG', ['R', 'Ó', 'G']),
            GeneratorFactory::record('DŹAR', ['DŹ', 'A', 'R']),
            GeneratorFactory::record('GRA', ['G', 'R', 'A']),
        ]);

        $result = $generator->generate(RequestFactory::free(), new NeverCancelled());

        self::assertTrue($result->succeeded(), $result->failure?->message ?? 'generation failed');
        self::assertGreaterThanOrEqual(2, \count($result->crossword->entries()));
    }

    public function testPoorCrossabilityTerminatesAsUnsatisfiable(): void
    {
        $generator = GeneratorFactory::generator([
            GeneratorFactory::record('abc', ['A', 'B', 'C']),
            GeneratorFactory::record('xyz', ['X', 'Y', 'Z']),
            GeneratorFactory::record('qqq', ['Q', 'Q', 'Q']),
        ]);

        $result = $generator->generate(RequestFactory::free(new SearchBudget(2, 100, 0, null)), new NeverCancelled());

        self::assertContains($result->status, [GenerationStatus::Unsatisfiable, GenerationStatus::BudgetExhausted]);
        self::assertLessThanOrEqual(100, $result->metadata->exploredNodes);
    }

    public function testCancellationIsAnInterruptedNonReproducibleResult(): void
    {
        $generator = GeneratorFactory::generator(self::crossableRecords());
        $result = $generator->generate(RequestFactory::free(), new class implements CancellationTokenInterface {
            public function isCancellationRequested(): bool
            {
                return true;
            }
        });

        self::assertSame(GenerationStatus::Interrupted, $result->status);
        self::assertFalse($result->metadata->strictlyReproducible);
    }

    public function testFiftyAnswerPoolTerminatesWithinNodeBudget(): void
    {
        $records = [];
        $symbols = ['A', 'B', 'C', 'D', 'E'];
        for ($index = 0; $index < 60; ++$index) {
            $records[] = GeneratorFactory::record(
                'record-' . $index,
                [$symbols[$index % 5], $symbols[($index + 1) % 5], $symbols[($index + 2) % 5]],
                100_000 - $index,
            );
        }
        $budget = new SearchBudget(2, 2_000, 100, null);
        $result = GeneratorFactory::generator($records)->generate(RequestFactory::free($budget), new NeverCancelled());

        self::assertLessThanOrEqual($budget->maximumNodes, $result->metadata->exploredNodes);
        self::assertNotSame(GenerationStatus::Interrupted, $result->status);
    }

    /** @return list<\Crosseno\Lexicon\Record\AnswerRecord> */
    private static function crossableRecords(): array
    {
        return [
            GeneratorFactory::record('CAT', ['C', 'A', 'T'], 120_000),
            GeneratorFactory::record('EAR', ['E', 'A', 'R'], 110_000),
            GeneratorFactory::record('TEA', ['T', 'E', 'A'], 100_000),
            GeneratorFactory::record('RAT', ['R', 'A', 'T'], 90_000),
            GeneratorFactory::record('ART', ['A', 'R', 'T'], 80_000),
            GeneratorFactory::record('TAR', ['T', 'A', 'R'], 70_000),
            GeneratorFactory::record('CAR', ['C', 'A', 'R'], 60_000),
            GeneratorFactory::record('ARC', ['A', 'R', 'C'], 50_000),
        ];
    }
}
