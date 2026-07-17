# ADR 0003: V1 strategy capability mapping

Status: Accepted

All five public strategies map to the bounded greedy crossing engine with distinct pool sizes, entry minima, score weights, and targets. `theme_focused` applies theme constraints and lexical weighting but does not yet optimize advanced theme topology; capability reporting says so explicitly. Both free-form and fixed-grid modes are implemented. Bars, circles, rebus interpretation, disconnected free-form layouts, clue scoring, and language-specific heuristics are unsupported.
