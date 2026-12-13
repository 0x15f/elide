# Transaction compatibility

Run against a **disposable copy** of the installed integration scaffold. The command creates a fixture and a verified production overlay inside the copy. Give it an unused output directory outside the application. PHP needs PDO SQLite and tracing JIT. No separate database server is required.

```sh
python3 -B tools/stable/transactions/run.py "$APP_COPY" "$OUTPUT"
python3 -B tools/stable/transactions/replay.py "$OUTPUT/summary.json"
```

Each fresh PHP process uses two independent SQLite connections to a single file. Native and production arms use different files. Ten labeled writes exercise root commit and rollback, nested savepoint rollback, savepoint release followed by root rollback or commit, rollback on exception, and a successful subsequent transaction. Each trace entry records the action, write label, transaction depth, writer visibility and observer visibility.

- Immediate listeners and jobs see pending writes only on the writer.
- Database commit callbacks, deferred listeners, queued listeners, deferred event dispatch and deferred jobs must observe committed rows on both connections in the expected order.
- Rolled back rows must be absent from both connections. A released savepoint followed by outer rollback invokes the child's rollback hook on Laravel 13.46.0. Laravel 12.77.0 only invokes the parent's hook. The oracle checks 64 and 63 trace entries per arm respectively, plus the same five durable rows.

The runner checks the installed compiler, loaded application, event and bus dispatchers, fixture source, event guard state and production artifact inventory. The replay checks the retained behavior against the version-specific oracle and rejects nine mutations, including faults shared by both arms. The guard records readiness. It does not count individual optimized branches. This scenario covers serialized Laravel SyncQueue jobs and SQLite. Real queue workers, other drivers and concurrent writers need separate checks. Only the summary is intended for publication.
