# Events and synchronous jobs extension

The bounded fixture passed all three supported pairs in
[run 49016796339](https://github.com/0x15f/elide/actions/runs/49016796339);
see the [retained matrix](../../../../compatibility/installed-extensions.json).
Opt in through the shared
installed consumer with `--extensions events-jobs`, after both complete baseline
gates. All helper processes reuse its isolated environment, durable logger and
actual owned application. No standalone subprocess runner is used.

Native, untouched production and diagnostic modes run in fresh PHP processes.
Expected listener ordering, interfaces, wildcard delivery, live bindings,
method rebinding, enqueue-intent metadata, failure and recovery are compared.
Actual SyncQueue serialization and CallQueuedHandler delivery are checked
separately from direct dispatchNow calls and recorded enqueue intent.

The diagnostic copy counts only the accepted event-interface expression,
loaded queue-policy intrinsic and accepted BusPlans trait expression. Original
and derived artifact hashes remain recorded and normal verification remains
active. Neither class loading nor generic method entry can satisfy these
positive gates. Production artifacts and the dependency lock remain unchanged.

This does not establish Redis/database/SQS execution, retries, timeouts,
reservation semantics, daemon reset, real after-commit transactions or any
asynchronous worker lifecycle. Successful raw helper transcripts remain private;
public reports contain aggregate comparison results and counts. Failed or
malformed stdout and stderr use normal path redaction. Privacy review is
required before publishing evidence. Baseline gates remain retained on failure.
