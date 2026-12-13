# Installed Laravel web sessions

This scenario drives the production HTTP kernel through 27 sequential requests in each of two fresh PHP processes. The native process uses the installed Laravel framework. The production process activates a verified Elide artifact built from the same five fixture classes. Both use OPcache with tracing JIT, production mode and the default Laravel web middleware group. Testing mode would bypass the CSRF check.

Two independent cookie jars exercise real session authentication through the Eloquent provider and an in-memory SQLite database. Logins use generated passwords, Laravel's bcrypt driver and an encrypted XSRF cookie returned as a header. The fixture checks session and token rotation, missing and cross-session tokens, stale tokens, a tampered cookie, guest and authenticated requests, rejected and allowed policies, model binding, logout, invalidated cookie replay and subsequent recovery. The evidence excludes secrets, raw cookies and session identifiers.

The independent Python oracle checks every status, JSON body, authenticated actor, session transition, scoped middleware and policy trace, termination and database write count. Matching errors in both arms fail the gate. Reflection and manifest digests verify the deployed application, controller dispatcher, account controller, facade and scoped service sources. These observations identify loaded files. They cannot establish that every specialized branch ran.

## Local use

The parent [installed consumer runner](../run.py) provides a fresh application copy and records dependency and distribution identities. To run only this scenario, use an unused disposable copy of that installed Laravel scaffold. The script writes `app/StableWeb` and `.elide-web` in the copy and refuses an existing output directory.

```sh
python3 -B tools/stable/web/run.py /path/to/disposable/application /path/to/new-output
python3 -B -m unittest discover -s tools/stable/web
```

Only a successful run produces `summary.json`. The parent runner retains failed attempts in its private output. Its [offline verifier](../verify.py) checks published scenario evidence.

## Scope

Requests run through Laravel’s in-process kernel with SQLite, an array-backed session handler and encrypted cookies. The harness explicitly resets guards, in-memory session attributes, queued cookies and scoped instances before each request. The session handler keeps its saved records. This does not prove automatic worker cleanup, concurrent requests, browser cookie enforcement, network transport, external session backends or production password hashing performance.
