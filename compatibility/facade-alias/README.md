# Replaying the warm facade alias regression

An accessor supplied by a trait can have the same reflected lines as a different method. In formats 95 and 96, Elide could use the wrong warm service key. The ordinary facade control always matched Laravel.

| Source | Ordinary accessor | Neighbor on same line | Inactive copy in a separate trait file |
| --- | --- | --- | --- |
| Native on all three revisions | Correct | Correct | Correct |
| Format 95, `26517c5` | Correct | Wrong service | Wrong service |
| Format 96, `2150286` | Correct | Correct | Wrong service |
| Format 97, `0a7cbc8` | Correct | Correct | Correct |

[The driver](replay.py) exports only the tracked Elide source files from each pinned commit into a temporary directory. With the same external dependencies, separate PHP processes build the facade overlay and execute native and generated dispatch. In each of two successive applications the test clears all facade roots, then warms the decoy service by calling another facade. Three accessors should return the intended service and the correct generation. [The probe](probe.php) verifies that dispatch belongs to the expected file.

This isolates the SDK facade overlay using controlled PHP fixtures. It does not compile an entire application, exercise Octane, benchmark throughput or prove that every project will encounter either failure. Old failures are expected in this regression replay. Do not deploy the old artifacts.

From the checkout root, use full Git history and the reviewed dependencies, PHP 8.5.13, Laravel 13.46.0 and nikic/php-parser 5.10.0. The driver checks PHP and both Composer package references. Run `python3 -B compatibility/facade-alias/replay.py`. Success requires reproducing all six rows of raw outcomes, including both historical failures, and both application generations.

The current [facade tests](../../tests/facade-roots.php) and [method ownership tests](../../tests/sdk-method-ownership.php) cover the associated guards in ordinary CI.
