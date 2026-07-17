# Repository guidance

- Depend only on public core and lexicon contracts; never query SQLite or clue text in search.
- Keep randomness injected, fixed-width seeded, named, and versioned.
- Every search path must obey deterministic operation budgets and safety interrupts.
- Use integer fixed-point scores and stable-key final tie-breaks.
- Keep fixed-grid and free-form failures structured and distinct.
- Run `composer check` before handoff.
