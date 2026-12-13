"""Audit the published aggregate records without executing historical benchmark code."""
import math
import statistics

from prepare import BASE, HERE, UTC, check, digest, read

ROOT = HERE / 'records'
INVENTORY = 'f91a5aae8b97d6814ad869120f03254fe9f2b2f933d9571bd6f2bfb83fb0e164'
MEASURED = '7289505abf5cb41a0c74ed76eedf3f473914681206cc2420ba72add72f83d261'
WARM = '8edc65fdc0db183de28227223b61b813a46780cb2f357ca65ac54f42e5b60540'


def audit():
    index = ROOT / 'inventory.json'
    check(digest(index) == INVENTORY, 'Inventory mismatch')
    files = {}
    for path in ROOT.rglob('*'):
        check(not path.is_symlink(), 'Symlink in evidence')
        if path.is_file() and path != index:
            files[path.relative_to(ROOT).as_posix()] = digest(path)
    check(files == read(index), 'Record content or membership changed')
    check(files['before.json'] == files['after.json'], 'Install drift')
    plan = read(ROOT / 'plan.json')
    for filename in ('screen.py', 'witness.php', 'immutable-utc.patch'):
        path = HERE / (filename + '.txt' if filename == 'witness.php' else filename)
        check(digest(path) == plan['files'][filename], filename)
    schedule = [[i, arm] for i in range(20)
                for arm in (('utc', 'base') if i % 2 else ('base', 'utc'))]
    check(plan['schedule'] == schedule, 'Order changed')
    installs = read(ROOT / 'before.json')
    seen = set()
    costs = {'base': [], 'utc': []}
    for i, arm in schedule:
        label = f'{i:02}-{arm}'
        folder = ROOT / label
        health = read(folder / 'health.json')
        worker = read(folder / 'ownership.json')
        trait = read(folder / 'creator.json')
        result = read(folder / 'result.json')
        install = installs[arm]
        utc = arm == 'utc'
        check(install['commit'] == (UTC if utc else BASE), label)
        check((folder / 'exit').read_text() == '0' and health == read(folder / 'after.json'), label)
        check(health['elide_installed'] and health['raw_compiled'] and health['jit']
              and not health['rawdog_installed'] and not health['rawdog_function'], label)
        check(install['compiled']['source/app/Workload.php'] == health['workload_sha256'], label)
        check(worker['verified_sources'] == dict.fromkeys(
            ('attribute', 'array', 'string', 'casts', 'recursion'), 'compiled'), label)
        check(health['pid'] == trait['pid'] == worker['worker']['pid'], label)
        generation = result['generation']
        check(generation == worker['worker']['generation'] == trait['generation']
              and generation not in seen, label)
        seen.add(generation)
        check(trait['handled'] == worker['worker']['count'] == 5256, label)
        check(trait['file'] == install['origin'] and trait['sha256'] == install['creator'], label)
        check(not trait['excimer'] and not trait['xdebug'], label)
        check(trait['utc_ready'] is (True if utc else None)
              and trait['utc_primed'] is (True if utc else None), label)
        check(result['status'] == 'ok' and result['phase'] == 'complete', label)
        check(result['concurrency'] == plan['concurrency'] == 8
              and result['verified'] == plan['count'] == 5000
              and result['warmup'] == plan['warm'] == 256, label)
        check(result['response_sha256'] == MEASURED and result['warmup_sha256'] == WARM, label)
        check(result['elapsed_ns'] > 0, label)
        costs[arm].append(result['elapsed_ns'])
    return costs


def summarize(costs):
    expected = read(ROOT / 'summary.json')
    ratios = [a / b for a, b in zip(costs['base'], costs['utc'], strict=True)]
    for ratio, stored in zip(ratios, expected['ratios'], strict=True):
        check(math.isclose(ratio, stored, rel_tol=1e-12), 'Pair ratio')
    logs = list(map(math.log, ratios))
    mean = statistics.mean(logs)
    se = statistics.stdev(logs) / math.sqrt(20)
    stats = dict(mean=math.exp(mean), low=math.exp(mean - 2.093024054408263 * se),
                 high=math.exp(mean + 2.093024054408263 * se),
                 conservative=math.exp(mean - 1.96 * se),
                 baseFirst=math.exp(statistics.mean(logs[::2])),
                 utcFirst=math.exp(statistics.mean(logs[1::2])),
                 wins=sum(x > 0 for x in logs))
    for key, value in stats.items():
        check(math.isclose(value, expected[key], rel_tol=1e-12), key)
    for arm, values in costs.items():
        median = statistics.median(5e12 / ns for ns in values)
        check(math.isclose(median, expected['median_rps'][arm], rel_tol=1e-12), arm)
    print('20 pairs, 40 workers, 200000 measured and 10240 warm responses')
    print(stats)


if __name__ == '__main__':
    summarize(audit())
