# Crosseno Generator

Deterministic, bounded free-form crossword layout generation and fixed-grid filling for PHP 8.5. It depends only on `crosseno/core` and storage-neutral `crosseno/lexicon` interfaces.

The public API provides `GenerationRequest`, `FixedGridRequest`, fixed-width `GenerationSeed`, `SearchBudget`, five versioned strategies, injected randomizer/cancellation/clock contracts, integer scoring, structured results, metadata, `LayoutGeneratorInterface`, and `GridFillerInterface`.

Free-form generation selects a bounded length-bucket pool, performs seed-ordered randomized restarts, starts centrally, enumerates exact cell crossings, rejects collisions and side/end adjacency, and retains the best connected result. Fixed-grid filling preserves blocks and prefilled symbols, derives deterministic slots, selects the most constrained slot, propagates crossing patterns, and backtracks within the same budgets.

Scores are millionths in `[0, 1_000_000]`; larger is better. See the architecture and ADRs for formulas, budget counters, interruption semantics, and capability mappings.

Non-goals include language rules, SQLite access, clue lookup, CMS persistence, browser generation, and unbounded recursion.
