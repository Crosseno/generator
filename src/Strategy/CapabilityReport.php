<?php

declare(strict_types=1);

namespace Crosseno\Generator\Strategy;

final readonly class CapabilityReport
{
    /** @return array<string, string> */
    public function strategyImplementations(): array
    {
        return [
            'fast' => 'greedy_crossing_v1',
            'balanced' => 'greedy_crossing_v1',
            'high_quality' => 'greedy_crossing_v1',
            'dense' => 'greedy_crossing_v1',
            'theme_focused' => 'greedy_crossing_v1_without_advanced_theme_optimization',
        ];
    }

    public function supportsFreeForm(): bool
    {
        return true;
    }

    public function supportsFixedGrid(): bool
    {
        return true;
    }
}
