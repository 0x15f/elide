"""Verify installed evidence, identities and each scenario's independent oracle."""
import argparse
import hashlib
import json
from pathlib import Path
import re
import runpy

from run import HERE, ROOT, SCENARIOS, inventory, require

PAIRS = {
    ('8.5', '12.77.0'): ('v12.12.2', '13b943329224ce9908dc72fadf34c1d4f90c07b9'),
    ('8.5', '13.46.0'): ('v13.11.0', '7129f8a374a0fa604800440050edb827a3d9113e'),
    ('8.6', '13.46.0'): ('v13.11.0', '7129f8a374a0fa604800440050edb827a3d9113e'),
}


def identity(record, commit):
    require(record['schema'] == 1 and record['status'] == 'pass', 'Incomplete gate')
    require(re.fullmatch('[0-9a-f]{40}', commit) and record['commit'] == commit, 'Wrong commit')
    require(record['production_files'] == inventory(ROOT), 'Production tree changed')
    pair = record['runtime']['php'], record['runtime']['framework']
    require(pair in PAIRS and (record['scaffold'], record['framework_ref']) == PAIRS[pair],
            'Unexpected Laravel version or source')
    require(record['php'].startswith(pair[0] + '.'), 'PHP version drift')
    for field in ('archive_sha256', 'lock_sha256'):
        require(re.fullmatch('[a-f0-9]{64}', record[field]), 'Bad source identity')
    require(set(record['scenarios']) == set(SCENARIOS), 'Missing or unknown scenario')
    return pair


PUBLISHED = {
    'a0964f9b459cbafdfa03a7f3300d727e4de003a9': {
        ('8.5', '12.77.0'): 'c2a138305d55f7954fd3c02463996b6fa2117df2c2adf0dd3f7a4868ab60a87c',
        ('8.5', '13.46.0'): 'fdd6a80517771d8d157b298b77d33ada8ba828ab5d2fdb78f7ec089da7c963bd',
        ('8.6', '13.46.0'): '5523bca81e1e455ceb759e688b0d518a373b98cd52ff34e351cc2b6098e666e0',
    },
    '0a7cbc8cb3a50ee45583b406433e9c68d504712f': {
        ('8.5', '12.77.0'): 'b18166d760a27529b843aee16f723216b84f3ff5fe379fdf10eeed6fd6e4a260',
        ('8.5', '13.46.0'): '7f9a46bfc583bf9b52b4eaf2e867a3ace106ff7a35fabe843ba2baddaa001a67',
        ('8.6', '13.46.0'): 'f48c05f6dbf2bdc2369437896e7bb6a273e4ae7032b2076bf442d8e3b656fccb',
    },
    '17e105212a4ebbfcbc61d7b527e051ab79809270': {
        ('8.5', '12.77.0'): '0efc5167109898446d1e52d24b12edc0139aa4f7b5e24135c1995ad4626945d1',
        ('8.5', '13.46.0'): '6e746e02bceabe34441651e7e2c5702c6bbb62a52f1b67ae305b0c474607fac5',
        ('8.6', '13.46.0'): '631a6a5b899316f5efc7ab1ce0983765c887d240ca1343ee7a3a67a369f21455',
    },
    '26517c5a1bf069ff3cb114245507d68f5e1b5f1f': {
        ('8.5', '12.77.0'): '19aeffb685411da099f2696b3067d4404da2acb41dda89bd7da14534273f7251',
        ('8.5', '13.46.0'): '60bb562ca21d16a4c39aa87b6dee12292eae54f3693629e202a31027f9e37c14',
        ('8.6', '13.46.0'): 'e33ba49231a26048cecf01bc04d78e0b0cc3014613554390e0b414f89e14e21e',
    },
    '23b0c4a2d70e265f641011058d3b15d2e973dcab': {
        ('8.5', '12.77.0'): 'db6c8ccc14ddd38d323cd80fe1ae8b8e227ee6c89b0f3421f851560cdbdc2624',
        ('8.5', '13.46.0'): '3c708d3b483102bb022f7a3a2c8b3d2f9e874f35b7326892bc800a65d2ea1b9b',
        ('8.6', '13.46.0'): 'a2308c3eef239013782bae7326df1cfb6985ce852fbd27e49cef0205b9d5e497',
    },
    'fd37cc58190e9729d04c0572aeeae1a89d7718d9': {
        ('8.5', '12.77.0'): '30e23342901767d1b532028a3ba7e16d1b5c01142c743e7bd2ff8f04f7926d77',
        ('8.5', '13.46.0'): '5dae6a9c9011b235f2e6dc62d887bce04c0fc727053423deeb383d64e8bd230d',
        ('8.6', '13.46.0'): 'a703ec577acdfacfc107f87387766a254b132e073383d0b7de6c11c2f92562c7',
    },
}


def verify(folder, commit, published=False):
    expected = {'manifest.json'} | {name + '.json' for name in SCENARIOS}
    require({f.name for f in folder.iterdir()} == expected
            and all(f.is_file() and not f.is_symlink() for f in folder.iterdir()), 'Unexpected proof files')
    manifest = (folder / 'manifest.json').read_bytes()
    record = json.loads(manifest)
    pair = identity(record, commit)
    if published:
        require(hashlib.sha256(manifest).hexdigest() == PUBLISHED.get(commit, {}).get(pair),
                'Unrecognized published manifest')
    source = (ROOT / 'src/Compiler/Compiler.php').read_text()
    artifact_format = int(re.search(r'public const FORMAT = ([0-9]+);', source).group(1))
    for name in SCENARIOS:
        raw = (folder / (name + '.json')).read_bytes()
        require(record['scenarios'][name] == {'status': 'pass', 'sha256': hashlib.sha256(raw).hexdigest()},
                'Scenario evidence changed')
        report = json.loads(raw)
        require(report['status'] == 'pass', 'Incomplete scenario')
        build = report
        if name in ('web', 'transactions'):
            build = report['preparation']
        elif name == 'queue':
            build = report['arms']['production']['compiler']
        require(build['format'] == artifact_format, 'Artifact format mismatch')
        version = report
        if name in ('transactions', 'web'):
            version = report['arms']['native']
        if name == 'queue':
            version = report['arms']['native']['producer']
        require((version['php'], version['laravel']) == (record['php'], pair[1]),
                'Worker runtime differs from installed baseline')
        runpy.run_path(str(HERE / name / 'run.py'))['verify'](report)
    return pair


def matrix(folders, commit, published=False):
    pairs = [verify(folder, commit, published) for folder in folders]
    require(len(pairs) == len(PAIRS) and set(pairs) == set(PAIRS), 'Incomplete or duplicate runtime matrix')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--commit', required=True)
    parser.add_argument('--matrix', action='store_true')
    parser.add_argument('folders', type=Path, nargs='+')
    parser.add_argument('--published', action='store_true')
    args = parser.parse_args()
    if args.matrix:
        matrix(args.folders, args.commit, args.published)
    else:
        for folder in args.folders:
            print(verify(folder, args.commit, args.published))
    print('Verified installed scenario evidence')
