# Architecture

`DeterministicGenerator` implements both layout and grid-filler interfaces against `SolverIndexInterface`. Requests carry every structural policy, resource limit, candidate constraint, strategy profile, seed, and search budget. The generator returns core `Crossword` aggregates and validates them with composable core validators.

Free-form attempts are independent deterministic random streams. Fixed-grid search uses slot patterns and stable catalog candidates without storage knowledge. `SearchTracker` centralizes deterministic counters and observational safety interrupts. Scoring is isolated behind `CrosswordScorerInterface`; all ranking values are integer millionths.

Metadata records package/profile/pack versions, languages, seed and algorithm, dimensions, requested budgets, actual counters, duration, scores, and whether strict reproducibility may be claimed.
