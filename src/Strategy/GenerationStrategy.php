<?php

declare(strict_types=1);

namespace Crosseno\Generator\Strategy;

enum GenerationStrategy: string
{
    case Fast = 'fast';
    case Balanced = 'balanced';
    case HighQuality = 'high_quality';
    case Dense = 'dense';
    case ThemeFocused = 'theme_focused';
}
