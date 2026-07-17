<?php

declare(strict_types=1);

namespace Crosseno\Generator\Result;

enum GenerationStatus: string
{
    case Success = 'success';
    case InvalidGrid = 'invalid_grid';
    case Unsatisfiable = 'unsatisfiable';
    case BudgetExhausted = 'budget_exhausted';
    case Interrupted = 'interrupted';
    case InsufficientCandidates = 'insufficient_candidates';
}
