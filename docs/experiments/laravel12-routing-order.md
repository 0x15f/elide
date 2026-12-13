# Why Laravel 12 reports 20 errors in isolated routing tests

Both native Laravel and Elide report the same 20 missing `CallableDispatcher` errors in the [isolated run](../../tools/upstream-tests/results/ci49062988422-php8.5-laravel12-production-selected.json). All 339 routing cases pass in the [full suite](../../tools/upstream-tests/results/ci49062988422-php8.5-laravel12-full.json). This supplemental diagnostic preserves both outcomes and leaves compatibility gates unchanged.

The Laravel 12.77 [test setup](https://github.com/laravel/framework/blob/13b943329224ce9908dc72fadf34c1d4f90c07b9/tests/Routing/RouteRegistrarTest.php#L24-L29) reuses the global container. A fresh container lacks the dispatcher [needed by closure routes](https://github.com/laravel/framework/blob/13b943329224ce9908dc72fadf34c1d4f90c07b9/src/Illuminate/Routing/Route.php#L243). In the full run, [the immediately preceding test class](https://github.com/laravel/framework/blob/13b943329224ce9908dc72fadf34c1d4f90c07b9/tests/Redis/RedisManagerExtensionTest.php#L18-L23) constructs an application. Laravel [sets the global instance and registers routing](https://github.com/laravel/framework/blob/13b943329224ce9908dc72fadf34c1d4f90c07b9/src/Illuminate/Foundation/Application.php#L282-L304), which [binds the dispatcher](https://github.com/laravel/framework/blob/13b943329224ce9908dc72fadf34c1d4f90c07b9/src/Illuminate/Routing/RoutingServiceProvider.php#L186-L191). [Laravel 13.46 explicitly binds it in the test](https://github.com/laravel/framework/blob/7129f8a374a0fa604800440050edb827a3d9113e/tests/Routing/RouteRegistrarTest.php#L30-L36).

## Order controls

Each row used a fresh process per arm. The predecessor uses a fake Redis connector. No Redis service, additional bindings or altered upstream tests were needed.

| Selection | Actual first group | Native routing errors | Elide routing errors |
| --- | --- | ---: | ---: |
| Routing alone | Routing | 20 | 20 |
| Predecessor then routing, two suites | Predecessor | 0 | 0 |
| Routing then predecessor, two suites | Routing | 20 | 20 |
| Predecessor file declared first, one suite | Routing | 20 | 20 |
| Routing directory declared first, one suite | Routing | 20 | 20 |

PHPUnit scheduled the directory before the file in both single-suite controls. The [compact evidence](results/laravel12-routing-order.json) retains all ten runs and twelve preliminary runs. The ordered SHA-256 digests of the 339 routing case IDs and the 20 affected IDs match the corresponding CI JUnit records. All error arms exited 2. All Elide arms loaded three generated definitions. That verifies activation only.

## Reproduce

Use PHP 8.5.13, a clean checkout of Laravel framework commit `13b943329224ce9908dc72fadf34c1d4f90c07b9` with development dependencies installed, and a new output directory outside the repository. The recorded run used PHPUnit 12.5.48 and Elide production files from `24d2f00`. The [diagnostic](../../tools/upstream-tests/routing_order.py) uses the checkout’s own Elide compiler and uninstrumented upstream bootstrap.

```sh
python3 -B tools/upstream-tests/routing_order.py /path/to/framework /tmp/laravel-routing-new
```

Inspect `summary.json` for the individual PHPUnit exit codes and actual predecessor positions. The script reports observations and makes no pass decision. Keep the XML and raw logs local because they contain filesystem paths.
