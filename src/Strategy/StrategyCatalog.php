<?php

declare(strict_types=1);

namespace Crosseno\Generator\Strategy;

final readonly class StrategyCatalog
{
    public static function profile(GenerationStrategy $strategy): StrategyProfile
    {
        return match ($strategy) {
            GenerationStrategy::Fast => new StrategyProfile($strategy, '1.0.0', 64, 2, 550_000, 250_000, 200_000, 450_000, false),
            GenerationStrategy::Balanced => new StrategyProfile($strategy, '1.0.0', 256, 3, 550_000, 300_000, 150_000, 600_000, false),
            GenerationStrategy::HighQuality => new StrategyProfile($strategy, '1.0.0', 512, 4, 650_000, 300_000, 50_000, 750_000, false),
            GenerationStrategy::Dense => new StrategyProfile($strategy, '1.0.0', 512, 4, 750_000, 150_000, 100_000, 700_000, false),
            GenerationStrategy::ThemeFocused => new StrategyProfile($strategy, '1.0.0', 256, 3, 500_000, 400_000, 100_000, 600_000, false),
        };
    }
}
