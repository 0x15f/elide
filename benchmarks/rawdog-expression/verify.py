"""Verify every published observation and recompute its paired summary. No timing."""
import hashlib
import json
import math
import pathlib

from analysis import summarize

ROOT = pathlib.Path(__file__).resolve().parent


def close(actual, expected):
    if isinstance(expected, bool) or expected is None or isinstance(expected, str):
        assert type(actual) is type(expected) and actual == expected
    elif isinstance(expected, (int, float)):
        assert math.isclose(actual, expected, rel_tol=1e-12, abs_tol=1e-12)
    elif isinstance(expected, list):
        assert len(actual) == len(expected)
        for a, e in zip(actual, expected):
            close(a, e)
    else:
        assert actual.keys() == expected.keys()
        for key in expected:
            close(actual[key], expected[key])


def verify():
    manifest = json.loads((ROOT / 'manifest.json').read_text())
    for name, record in manifest['files'].items():
        path = ROOT / name
        assert path.is_file() and not path.is_symlink()
        content = path.read_bytes()
        assert len(content) == record['bytes'] and hashlib.sha256(content).hexdigest() == record['sha256'], name
    protocol = json.loads((ROOT / 'data/protocol.json').read_text())
    provenance = json.loads((ROOT / 'data/provenance.json').read_text())
    protocol_hash = hashlib.sha256((ROOT / 'data/protocol.json').read_bytes()).hexdigest()
    assert protocol_hash == provenance['original_protocol_sha256']
    assert protocol['blocks'] == 30 and len(protocol['arm_orders']) == 30
    assert protocol['measured_iterations_per_worker'] == 1_000_000 and protocol['warm_iterations_per_worker'] == 4096
    assert protocol['noninferiority_margin'] == 1.05
    observations = json.loads((ROOT / 'data/observations.json').read_text())['observations']
    assert len(observations) == 180 and len({r['id'] for r in observations}) == 180
    certificate = json.loads((ROOT / 'data/source-certificate.json').read_text())
    expected_sources = {'rawdog': certificate['files']['app/RawdogCase.php'], 'elide': certificate['compiled_source_sha256'], 'direct': certificate['direct_source_sha256']}
    empty_sha = hashlib.sha256(b'').hexdigest()
    originals = {r['id']: r for r in provenance['workers']}
    assert len(originals) == 180
    status_bytes = (json.dumps({'exit': 0}, indent=2) + '\n').encode()
    status_record = {'sha256': hashlib.sha256(status_bytes).hexdigest(), 'bytes': len(status_bytes)}
    for row in observations:
        assert row['configuration'] in protocol['configs']
        assert row['id'] == f"{row['configuration']}/{row['block']:02d}-{row['position']}-{row['arm']}"
        assert row['iterations'] == 1_000_000 and row['warm_iterations'] == 4096 and row['checksum'] == 9_000_000 and row['exit'] == 0
        assert type(row['elapsed_ns']) is int and row['elapsed_ns'] > 0
        assert row['checked_loop_ns_per_operation'] == row['elapsed_ns'] / row['iterations']
        assert row['php'] == '8.5.13' and row['opcache_enabled'] is True and row['rawdog_loaded'] is True
        tracing = row['configuration'] == 'opcache-tracing-jit'
        assert row['jit']['enabled'] is tracing and row['jit']['on'] is tracing
        assert row['jit']['kind'] == (5 if tracing else 0)
        assert row['loaded_source_sha256'] == expected_sources[row['arm']]
        assert row['loaded_kind'] == ('compiled_application_overlay' if row['arm'] == 'elide' else 'original_application_source')
        flags = protocol['configs'][row['configuration']]
        assert len(flags) % 2 == 0 and all(flags[i] == '-d' for i in range(0, len(flags), 2))
        settings = dict(flags[i + 1].split('=', 1) for i in range(0, len(flags), 2))
        assert row['settings'] == settings
        stderr = originals[row['id']]['original_records']['stderr']
        assert stderr == {'sha256': empty_sha, 'bytes': 0}
        assert originals[row['id']]['original_records']['status.json'] == status_record
    assert sum(r['iterations'] for r in observations) == 180_000_000
    terminal = json.loads((ROOT / 'data/terminal.json').read_text())
    assert terminal['status'] == 'COMPLETE' and terminal['failure'] is None and terminal['protocol_sha256'] == protocol_hash
    close(summarize(observations, protocol), json.loads((ROOT / 'data/summary.json').read_text()))
    print('PASS: all 180 compact observations, 180M operations, retained outliers, provenance hashes and paired estimates verify.')
    print('Scope: compact views omit local paths; original raw record hashes are retained. No HTTP or constructor-only conclusion.')


if __name__ == '__main__':
    verify()
