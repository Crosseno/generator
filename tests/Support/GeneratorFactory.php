<?php

declare(strict_types=1);

namespace Crosseno\Generator\Tests\Support;

use Crosseno\Core\Answer\Answer;
use Crosseno\Core\Grid\CellSymbol;
use Crosseno\Core\ResourceLimits;
use Crosseno\Generator\DeterministicGenerator;
use Crosseno\Generator\Random\Sha256CounterRandomizerFactory;
use Crosseno\Generator\Score\DeterministicCrosswordScorer;
use Crosseno\Generator\Time\SystemClock;
use Crosseno\Lexicon\Candidate\AnswerClass;
use Crosseno\Lexicon\Candidate\Difficulty;
use Crosseno\Lexicon\Candidate\TriStateFlag;
use Crosseno\Lexicon\Identity\StableKeyAlgorithmVersion;
use Crosseno\Lexicon\Identity\StableKeyFactory;
use Crosseno\Lexicon\InMemory\InMemoryLexicon;
use Crosseno\Lexicon\Language\LanguageCode;
use Crosseno\Lexicon\Manifest\LanguagePackManifest;
use Crosseno\Lexicon\Manifest\LanguagePackMetadata;
use Crosseno\Lexicon\Record\AnswerProfile;
use Crosseno\Lexicon\Record\AnswerRecord;

final readonly class GeneratorFactory
{
    /** @param non-empty-list<string> $cells */
    public static function record(string $id, array $cells, int $rank = 100_000): AnswerRecord
    {
        $factory = new StableKeyFactory();
        $version = StableKeyAlgorithmVersion::v1();
        $key = $factory->answer('generator-test', [$id], $version);
        $answer = new Answer(
            $key->coreKey,
            array_map(static fn(string $cell): CellSymbol => new CellSymbol($cell), $cells),
            $id,
            ResourceLimits::standard(),
        );
        $profile = new AnswerProfile(
            new Difficulty(30),
            [new AnswerClass('standard')],
            TriStateFlag::No,
            TriStateFlag::No,
            [],
            [],
            [],
            $rank,
        );

        return new AnswerRecord(
            $key,
            $answer,
            $factory->lexeme('generator-test', [$id], $version),
            [],
            $profile,
        );
    }

    /** @param list<AnswerRecord> $records */
    public static function generator(array $records): DeterministicGenerator
    {
        return new DeterministicGenerator(
            new InMemoryLexicon($records),
            self::manifest(\count($records)),
            new Sha256CounterRandomizerFactory(),
            new DeterministicCrosswordScorer(),
            new SystemClock(),
        );
    }

    private static function manifest(int $records): LanguagePackManifest
    {
        return new LanguagePackManifest(
            new LanguagePackMetadata(
                'generator.test',
                new LanguageCode('en'),
                '2026.07.1',
                'nfc-v1',
                'test-cells-v1',
                StableKeyAlgorithmVersion::v1(),
            ),
            '0.1.0',
            '0.1.0',
            '0.1.0',
            [],
            $records,
            0,
            [],
            str_repeat('a', 64),
            'generator-test-space',
        );
    }
}
