"""Select reviewed evidence in the prepared release checkout before creating the PR."""
import hashlib
import json
import os
import re
import runpy
import subprocess
import sys

from run import ROOT, require
from verify import matrix


def encode(data):
    return (json.dumps(data, indent=2, ensure_ascii=False) + '\n').encode()


def checked_inputs(root, record):
    source = record['commit']
    require(re.fullmatch('[0-9a-f]{40}', source), 'Invalid rehearsal SHA')
    require(not list((root / '.changeset').glob('*.json')), 'Unconsumed changesets')
    for name in ('.release/release.json', 'CHANGELOG.md', 'src/Compiler/Compiler.php'):
        expected = subprocess.check_output(['git', '--no-replace-objects', 'show', source + ':' + name], cwd=root)
        require((root / name).read_bytes() == expected, 'Prepared file differs from rehearsal: ' + name)
    pointer = record['pointer']
    require(pointer['status'] == 'current' and
            {item['source_commit'] for item in pointer['proofs'].values()} == {source},
            'Mixed or inactive proof sources')
    require(record['release_scenarios']['commit'] == source, 'Wrong scenario source')
    return source


def stage(root, record):
    source = checked_inputs(root, record)
    compat = root / 'compatibility'
    pointer = compat / 'current-proof.json'
    mapping = compat / 'map.json'
    options = compat / 'options/stability.json'
    original = {p: p.read_bytes() for p in (pointer, mapping, options)}
    linked = json.loads(original[mapping])
    config = json.loads(original[options])
    config['release_scenarios'] = record['release_scenarios']
    checks = runpy.run_path(str(compat / 'options/validate.py'))
    folders = checks['scenario_index'](root, config)
    for row in config['release_scenarios']['manifests']:
        require(hashlib.sha256((root / row['path']).read_bytes()).hexdigest() == row['sha256'],
                'Release manifest digest changed')
    matrix(list(folders.values()), source, published=True)
    data = encode(record['pointer'])
    linked['current_proof'].update(sha256=hashlib.sha256(data).hexdigest(),
                                   note=f'Reviewed release rehearsal {source}. See the scope in current-proof.json.')
    try:
        pointer.write_bytes(data)
        mapping.write_bytes(encode(linked))
        options.write_bytes(encode(config))
        subprocess.run([sys.executable, '-B', 'tools/installed-integration/validate_current_proof.py'],
                       cwd=root, check=True)
    except BaseException:
        for path, content in original.items():
            path.write_bytes(content)
        raise


def main():
    os.environ['GIT_NO_REPLACE_OBJECTS'] = '1'
    release = json.loads(subprocess.check_output(['php', 'tools/release.php', 'check'], cwd=ROOT))
    version = release['version']
    require(re.fullmatch(r'[0-9]+\.[0-9]+\.[0-9]+(?:-(?:alpha|beta|rc)\.[0-9]+)?', version),
            'Invalid release version')
    descriptor = ROOT / 'compatibility/release-proofs' / (version + '.json')
    if not descriptor.exists():
        print('No reviewed descriptor. Publication still requires exact current proof.')
        return
    stage(ROOT, json.loads(descriptor.read_bytes()))


if __name__ == '__main__':
    main()
