# Security and controller compatibility extension

The bounded fixture passed all three supported pairs in
[run 49016796339](https://github.com/0x15f/elide/actions/runs/49016796339);
see the [retained matrix](../../../../compatibility/installed-extensions.json).
Opt in through the shared
installed consumer with `--extensions security`, after both complete baseline
gates. No standalone subprocess runner is used.

The fixture exercises an actual request guard and policy middleware, real
FormRequest validation callbacks, DB-free implicit model binding, contextual
parameter attributes and explicit guard/scope resets. Native, untouched
production and diagnostic modes each run in fresh PHP processes using the same
owned installed archive and scaffold. The production artifact is frozen before
diagnostic preparation; normal verification remains enabled.

Diagnostic counters establish only accepted generated controller dependency
plans and a runtime-only controller's native metadata fallback. Auth, policy,
model binding and validation correctness come from independent expected
outcomes and native/production parity, not a claim that their bodies were
optimized. No login/session/CSRF, real database or general security-completeness
claim follows.

The shared runner retains raw successful transcripts privately and publishes
aggregate comparison results, behavior hashes and branch counters. Failed or
malformed stdout and stderr receive normal path redaction for diagnosis. All
public output needs privacy review before evidence publication. Baseline gates
and its immutable report remain recorded if this extension fails.
