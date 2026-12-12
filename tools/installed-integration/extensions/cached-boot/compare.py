#!/usr/bin/env python3
"""Compare fresh-process reports; no application execution or mutation."""
import json
import sys
from pathlib import Path


def compare(native, eager, lazy):
    for report, mode in ((native, 'native'), (eager, 'production'), (lazy, 'lazy-production')):
        if report.get('mode') != mode:
            raise ValueError('Wrong mode report')
        for key in ('authoritative', 'config_cached', 'routes_cached'):
            if report.get(key) is not True:
                raise ValueError(f'{mode}: {key} not established')
    for key in ('behavior', 'fallback', 'provider_trace'):
        if not native.get(key) or native[key] != eager.get(key) or native[key] != lazy.get(key):
            raise ValueError(f'Parity failed: {key}')
    if native['dispatcher'] != 'Illuminate\\Routing\\ControllerDispatcher':
        raise ValueError('Native dispatcher is not native')
    for report in (eager, lazy):
        if report['dispatcher'] != 'Elide\\Generated\\ControllerDispatcher' or report.get('artifact', {}).get('normal_verified') is not True:
            raise ValueError('Generated dispatcher/verification activation absent')
    if set(lazy['artifact']['intrinsics']) != set(eager['artifact']['intrinsics']) | {'controllers.lazy'}:
        raise ValueError('Lazy profile must add only controllers.lazy')
    if eager['artifact']['controller_sha256'] != lazy['artifact']['controller_sha256']:
        raise ValueError('Lazy profile changed generated controller coverage')
    for stage in ('after_bootstrap', 'after_kernel_boot'):
        for report, visible in ((native, False), (eager, True), (lazy, False)):
            if report['declaration_visibility'][stage] != {'definitions': visible, 'dispatcher': visible}:
                raise ValueError('Declaration visibility mismatch')
    for report, visible in ((native, False), (eager, True), (lazy, True)):
        if report['declaration_visibility']['after_dispatcher_resolution'] != {'definitions': visible, 'dispatcher': visible}:
            raise ValueError('First-resolution activation mismatch')
    return {'passed': True, 'behavior_parity': True, 'cached_real_bootstrap': True,
            'authoritative_loader': True, 'discovered_deferred_provider_fixture': True,
            'controllers_lazy_declaration_activation': True,
            'generated_branch_invocation_counter_claim': False,
            'scope': 'Controlled installed consumer fixture, not all-provider conformance or performance evidence'}


if __name__ == '__main__':
    if len(sys.argv) != 4:
        raise SystemExit('Usage: compare.py NATIVE.json EAGER.json LAZY.json')
    print(json.dumps(compare(*(json.loads(Path(p).read_text()) for p in sys.argv[1:])), indent=2))


def compare_diagnostic(native, eager, lazy, diagnostic, instrumentation):
    summary = compare(native, eager, lazy)
    for key in ('behavior', 'fallback', 'provider_trace'):
        if diagnostic.get(key) != native.get(key):
            raise ValueError('Diagnostic parity failed: ' + key)
    expected = {'controller:show': 2, 'controller:fallback': 1}
    if diagnostic.get('diagnostic_counters') != expected:
        raise ValueError('Positive/fallback counts differ from exact reviewed requests')
    if instrumentation.get('selectors') != {'controller:show': 1, 'controller:fallback': 1}:
        raise ValueError('Syntactic selector counts differ')
    if instrumentation.get('counter_removed_ast_exact') is not True or instrumentation.get('normal_verification') is not True:
        raise ValueError('Diagnostic AST/verification proof absent')
    for report in (native, eager, lazy):
        if report.get('diagnostic_counters') not in ({}, []):
            raise ValueError('Production/native diagnostic contamination')
    summary.update(generated_branch_invocation_counter_claim=True, actual_selector_counts=expected, counter_removal_ast_exact=True)
    return summary
