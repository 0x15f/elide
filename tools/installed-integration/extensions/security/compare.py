"""Pure comparison for shared integration runner; performs no I/O or execution."""
from __future__ import annotations

import hashlib
import json

SUCCESS = {
    'allowed': 'secure', 'allowed-recovery': 'secure',
    'valid': 'submit', 'valid-recovery': 'submit',
    'attribute-first': 'attributed', 'attribute-config': 'attributed',
    'attribute-handler': 'attributed',
}
DENIED = {
    'guest': 401, 'denied': 403, 'guest-after-auth': 401, 'missing': 404,
    'invalid': 422, 'after-error': 422, 'form-denied': 403, 'policy-mutated': 403,
}
SELECTORS = {'controller:secure', 'controller:submit', 'controller:attributed', 'controller:fallback'}
LABELS = set(SUCCESS) | set(DENIED)


def _counts(value, context):
    # PHP json_encode renders an empty associative map as [].
    if value == []:
        return {}
    if not isinstance(value, dict):
        raise ValueError(context + ': counter map required')
    if any(not isinstance(key, str) or type(count) is not int or count < 0 for key, count in value.items()):
        raise ValueError(context + ': counters must be nonnegative integers')
    if set(value) - SELECTORS:
        raise ValueError(context + ': unknown counter selector')
    return value


def compare_modes(native, production, diagnostic, instrumentation) -> dict:
    """Validate parsed outputs. Shared runner owns provenance/hash/owner checks."""
    rows = {'native': native, 'production': production, 'instrumented': diagnostic}
    for mode, row in rows.items():
        if not isinstance(row, dict) or not isinstance(row.get('behavior'), dict) or not isinstance(row.get('evidence'), dict):
            raise ValueError(mode + ': malformed mode output')
        evidence = row['evidence']
        if evidence.get('mode') != mode:
            raise ValueError(mode + ': mismatched mode label')
        requests = row['behavior'].get('requests')
        if not isinstance(requests, dict) or set(requests) != LABELS or row['behavior'].get('runtime') != 'runtime-action':
            raise ValueError(mode + ': missing fixture outcomes')
        for label, result in requests.items():
            if not isinstance(result, dict) or result.get('status') != DENIED.get(label, 200) or result.get('header') != 'stage':
                raise ValueError(mode + ': unexpected fixture status/header for ' + label)
        if not isinstance(evidence.get('snapshots'), dict) or set(evidence['snapshots']) != LABELS | {'runtime-fallback'}:
            raise ValueError(mode + ': missing phase snapshots')
    if native['behavior'] != production['behavior'] or native['behavior'] != diagnostic['behavior']:
        raise ValueError('Native/production/diagnostic behavior drift')
    if not isinstance(instrumentation, dict) or instrumentation.get('diagnostic_only') is not True or instrumentation.get('counter_removed_ast_exact') is not True or instrumentation.get('normal_verification') is not True:
        raise ValueError('Missing verified diagnostic counter-removal proof')
    injections = _counts(instrumentation.get('selectors'), 'instrumentation')
    if set(injections) != SELECTORS or any(count != 1 for count in injections.values()):
        raise ValueError('Diagnostic selectors missing or ambiguous')
    normalized = {
        mode: {label: _counts(value, mode + '/' + label) for label, value in row['evidence']['snapshots'].items()}
        for mode, row in rows.items()
    }
    for mode in ('native', 'production'):
        if any(normalized[mode].values()):
            raise ValueError(mode + ': counters present in untouched mode')
    snapshots = normalized['instrumented']
    for label, action in SUCCESS.items():
        counts = snapshots[label]
        if counts != {'controller:' + action: 1}:
            raise ValueError(label + ': expected exactly one accepted controller case and no fallback')
    for label in DENIED:
        if any(snapshots[label].values()):
            raise ValueError(label + ': denial/error credited as accepted controller metadata path')
    if snapshots['runtime-fallback'] != {'controller:fallback': 1}:
        raise ValueError('Expected exactly one runtime-controller metadata fallback')
    totals = {key: sum(counts.get(key, 0) for counts in snapshots.values()) for key in sorted(SELECTORS)}
    behavior_hash = hashlib.sha256(json.dumps(native['behavior'], sort_keys=True, separators=(',', ':'), ensure_ascii=True).encode()).hexdigest()
    return {
        'status': 'passed',
        'scope': 'public minimal installed application compatibility; not auth/security/throughput completeness',
        'behavior_equal': True,
        'behavior_sha256': behavior_hash,
        'request_count': len(LABELS),
        'status_counts': {str(status): sum(result['status'] == status for result in native['behavior']['requests'].values()) for status in (200, 401, 403, 404, 422)},
        'accepted_controller_requests': len(SUCCESS),
        'denied_or_failed_requests': len(DENIED),
        'diagnostic_counter_totals': totals,
        'controller_accepted_and_fallback_observed': True,
        'counter_removal_ast_exact': True,
    }
