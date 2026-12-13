# Replacing Rawdog in an Octane application

The [live check](https://github.com/0x15f/elide/actions/runs/49070578890) passed on Swoole 6.3.1 and OpenSwoole 26.11.1 at [d9209e5](https://github.com/0x15f/elide/commit/d9209e5a6e3d13709a17c2e11a4a72f01499d0b5). Both applications used PHP 8.5.13, Laravel 13.46, Octane 2.27 and the same 77 shared packages. This is an untimed compatibility check.

Each extension ran the [same controller](BridgeController.php) on two workers in separate containers. One application installed 0x15f/rawdog 0.1.0. The other removed it and used an [application bootstrap](rawdog.php) in Composer's `autoload.files` to register Elide’s implementation. The compiler converted the imported literal call into one direct Laravel expression constructor. Variable and named arguments, a first-class callable and an invalid two-argument call retained the helper.

All 36 HTTP responses matched the expected status, worker generation, request sequence and body. The controller returned the SQLite result for valid calls and handled an invalid binding attempt with HTTP 422. All 12 rejections were followed immediately by successful queries on the same worker. This check covers sequential requests. It does not establish coroutine isolation or a throughput gain.

## Replay

The [retained files](../../../docs/experiments/results/octane-bridge-49070578890) include both lockfiles, source and artifact hashes, the generated controller and every response per runtime. Setup logs are omitted.

```sh
for extension in swoole openswoole; do
    python3 -B benchmarks/octane/bridge/probe.py verify \
        "docs/experiments/results/octane-bridge-49070578890/$extension" "$extension"
done
```

| Original archive | SHA-256 |
| --- | --- |
| [Swoole](https://github.com/0x15f/elide/actions/runs/49070578890/artifacts/16658405448) | `229b44257403914445de88a01cdc53791a57f34658c9f08a26980505743b0bc7` |
| [OpenSwoole](https://github.com/0x15f/elide/actions/runs/49070578890/artifacts/16658066572) | `bedba4efcc9cbb33f400d10ded77ebd81040030e849f8326c4ada2e9bfeef6bf` |

See [removing the separate package](../../../docs/reference.md#removing-the-separate-package) for installation and rollout constraints.
