# ADR 0002: Integer scoring and deterministic randomness

Status: Accepted

All scores use integer millionths from zero through one million; larger is better. A legal placement receives 300000 per crossing plus a center bonus of `max(0, 200000 - 10000 × doubled-center-distance)`, capped at one million. Structural score weights fill ratio 40%, checked-cell ratio 35%, and bounding-box compactness 25%. Lexical rank maps with `clamp(500000 + rank/2)`. Search feasibility increases by 125000 per placed entry. Strategy profile weights combine structural, lexical, and feasibility scores using integer division (rounding down). Ranking compares final, structural, lexical, then a bytewise stable crossword signature.

Randomness uses `sha256-counter-v1`: SHA-256 over the canonical 16-hex seed, stream number, and counter. The first 48 digest bits feed integer selection. Free-form attempt number is the stream. No ambient PHP random API participates.
