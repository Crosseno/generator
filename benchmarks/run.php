<?php

declare(strict_types=1);

use Crosseno\Generator\Budget\NeverCancelled;
use Crosseno\Generator\Budget\SearchBudget;
use Crosseno\Generator\DeterministicGenerator;
use Crosseno\Generator\Request\GenerationRequest;
use Crosseno\Generator\Seed\GenerationSeed;
use Crosseno\Generator\Strategy\GenerationStrategy;
use Crosseno\Generator\Strategy\StrategyCatalog;
use Crosseno\Generator\Tests\Support\GeneratorFactory;
use Crosseno\Generator\Tests\Support\RequestFactory;

require \dirname(__DIR__) . '/vendor/autoload.php';

$records = [];
$symbols = ['A', 'B', 'C', 'D', 'E'];
for ($index = 0; $index < 60; ++$index) {
    $records[] = GeneratorFactory::record(
        'benchmark-' . $index,
        [$symbols[$index % 5], $symbols[($index + 1) % 5], $symbols[($index + 2) % 5]],
        100_000 - $index,
    );
}
$generator = GeneratorFactory::generator($records);
$base = RequestFactory::free(new SearchBudget(3, 5_000, 500, null));

$run = static function (int $seed) use ($generator, $base): array {
    $request = new GenerationRequest(
        $base->dimensions,
        $base->minimumEntryLength,
        $base->maximumEntryLength,
        $base->constraints,
        GenerationSeed::fromInteger($seed),
        $base->budget,
        StrategyCatalog::profile(GenerationStrategy::Fast),
        $base->validationProfile,
        $base->resourceLimits,
        $base->clueLanguage,
    );
    $started = hrtime(true);
    $result = $generator->generate($request, new NeverCancelled());
    $duration = (hrtime(true) - $started) / 1_000_000;
    $occupied = $result->crossword?->grid->occupiedCellCount() ?? 0;
    $coverage = [];
    foreach ($result->crossword?->entries() ?? [] as $entry) {
        foreach ($entry->placement->positions() as $position) {
            $coverage[$position->key()] = ($coverage[$position->key()] ?? 0) + 1;
        }
    }
    $intersections = \count(array_filter($coverage, static fn(int $count): bool => $count > 1));

    return [
        'success' => $result->succeeded(),
        'duration_ms' => $duration,
        'fill_ratio' => $occupied / $request->dimensions->cellCount(),
        'checked_ratio' => $occupied === 0 ? 0 : $intersections / $occupied,
        'intersections' => $intersections,
        'attempts' => $result->metadata->attempts,
        'nodes' => $result->metadata->exploredNodes,
        'backtracks' => $result->metadata->backtracks,
        'final_score' => $result->metadata->scores?->final->millionths,
    ];
};

for ($warmup = 0; $warmup < 3; ++$warmup) {
    $run($warmup);
}
$runs = [];
for ($index = 0; $index < 30; ++$index) {
    $runs[] = $run(10_000 + $index);
}

$percentile = static function (array $values, float $percentile): int|float|null {
    $values = array_values(array_filter($values, static fn(mixed $value): bool => \is_int($value) || \is_float($value)));
    if ($values === []) {
        return null;
    }
    sort($values, SORT_NUMERIC);

    return $values[(int) ceil((\count($values) * $percentile) - 1)];
};
$metrics = static function (string $field) use ($runs, $percentile): array {
    $values = array_column($runs, $field);

    return ['p50' => $percentile($values, 0.50), 'p95' => $percentile($values, 0.95)];
};

echo json_encode([
    'environment' => ['php' => PHP_VERSION, 'generator' => DeterministicGenerator::VERSION, 'fixture_answers' => \count($records)],
    'protocol' => ['warmups' => 3, 'measured_runs' => \count($runs)],
    'completion_rate' => \count(array_filter($runs, static fn(array $result): bool => $result['success'])) / \count($runs),
    'duration_ms' => $metrics('duration_ms'),
    'fill_ratio' => $metrics('fill_ratio'),
    'checked_ratio' => $metrics('checked_ratio'),
    'intersections' => $metrics('intersections'),
    'attempts' => $metrics('attempts'),
    'nodes' => $metrics('nodes'),
    'backtracks' => $metrics('backtracks'),
    'final_score' => $metrics('final_score'),
    'peak_memory_bytes' => memory_get_peak_usage(true),
], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . PHP_EOL;
