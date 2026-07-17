# Generator benchmark

Run `php benchmarks/run.php` after `composer install`. The harness performs three warm-up generations followed by 30 measured runs over a deterministic 60-answer synthetic fixture with distinct seeds.

It reports PHP and generator versions, fixture size, run count, completion rate, duration p50/p95, peak memory, fill ratio, checked-cell ratio, intersections, attempts, nodes, backtracks, and score distributions. Results are observational and must be recorded with hardware/software context when setting profile thresholds; they are not portable test assertions.
