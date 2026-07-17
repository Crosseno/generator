# ADR 0001: Search accounting and interruption

Status: Accepted

An attempt increments immediately before a free-form restart or fixed-grid solve starts. A free-form node increments before checking one concrete candidate crossing placement. A fixed-grid node increments before assigning one candidate to the selected slot. A backtrack increments when an accepted fixed assignment is removed after descendant failure.

Attempt, node, and backtrack ceilings are deterministic. They are checked before incrementing, so observed values never exceed their limits. Duration is checked at search boundaries using a monotonic clock; cancellation is checked at the same points. Duration/cancellation produce `interrupted`, discard partial output, and set `strictlyReproducible=false`. Operation-budget exhaustion is deterministic and may still return the best completed valid free-form result.
