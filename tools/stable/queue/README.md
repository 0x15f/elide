# SQLite queue worker lifecycle

Use the installed consumer from the distribution gate. Each arm uses that consumer’s Composer autoloader with a fresh synthetic application, isolated SQLite file and empty application cache. A producer exits after persisting three jobs. A separate PHP process boots the application and calls Laravel’s console kernel with `queue:work --stop-when-empty --tries=2`. One worker handles all five attempts in order.

| Attempt | Job | Expected outcome |
| --- | --- | --- |
| 1 | poison | Exception and release |
| 2 | recover | Exception and release |
| 3 | bound | Runtime method binding overrides the compiled method plan |
| 4 | poison | Retries exhausted, failed hook and one matching failed-job row |
| 5 | recover | Successful retry on the same worker after the failure |

The oracle checks the event sequence, attempt numbers, successful flags, database job type, empty queue, stop reason and exit status. A scoped service must retain its identity through container injection and a facade within each attempt, then change on the next attempt. The fixture never clears scoped bindings or facade roots itself.

The fixture inspects its immediate caller on all four ordinary job calls. Native calls must originate in Laravel’s `BoundMethod.php`. Compiled calls must originate in the generated `CallsServices.php`. The live method binding is required for the fifth call, since entering that handler body would throw. Both plans must exist. Source and generated files are hashed before enqueue and after drain. No generated code is edited. The report omits payloads, exception traces, absolute paths and random UUIDs.

```sh
python3 -B tools/stable/queue/run.py /path/to/installed/application /tmp/fresh-worker-results
```

The output directory must be new. The parent stable runner verifies the distribution and lockfile. Offline `verify(report)` checks protocol hashes, file inventory and expected transcripts in `summary.json`. Rebuilding against the installed consumer is required to inspect the generated files themselves.

This exercises the database queue on SQLite with zero backoff and no concurrent writers. Signals, timeouts, crashes, delayed redelivery, multiple consumers, other drivers and cross-release payload compatibility remain outside this check.
