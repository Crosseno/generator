<?php

declare(strict_types=1);

namespace Crosseno\Generator\Request;

enum GenerationMode: string
{
    case FreeForm = 'free_form';
    case FixedGrid = 'fixed_grid';
}
