"""Prepare a reproducible, untagged prerelease only in a new detached clone."""
import argparse
import json
import os
from pathlib import Path
import re
import subprocess

from run import ROOT, require

COMPILER = 'src/Compiler/Compiler.php'


def prepare(base, destination, version):
    require(re.fullmatch('[a-f0-9]{40}', base) is not None, 'Use a full commit ID')
    require(re.fullmatch(r'[0-9]+\.[0-9]+\.[0-9]+-(alpha|beta|rc)\.[1-9][0-9]*', version) is not None,
            'Only prerelease rehearsals are supported')
    require(not destination.exists() and not destination.is_relative_to(ROOT), 'Use a new external directory')
    # Composer archives a linked worktree's .git pointer file. A full local
    # clone keeps Git metadata in the excluded directory instead.
    subprocess.run(['git', 'clone', '-q', '--no-hardlinks', '--no-checkout', ROOT, destination], check=True)

    def git(*args, **kwargs):
        return subprocess.check_output(['git', *args], cwd=destination, **kwargs).decode().strip()

    git('remote', 'remove', 'origin')
    git('checkout', '-q', '--detach', base)
    require((destination / '.git').is_dir(), 'Expected private Git directory')
    require(git('rev-parse', 'HEAD') == base and git('rev-parse', '--abbrev-ref', 'HEAD') == 'HEAD',
            'Expected a detached checkout')
    compiler = destination / COMPILER
    original = compiler.read_bytes()
    before = {p.name: json.loads(p.read_bytes()) for p in (destination / '.changeset').glob('*.json')}
    command = ['php', 'tools/release.php']
    prepared = subprocess.check_output([*command, 'prepare', '--version=' + version], cwd=destination)
    require(prepared == subprocess.check_output([*command, 'check'], cwd=destination), 'Release metadata drift')
    record = json.loads(prepared)
    require(record['version'] == version and before and before == record['changesets'], 'Changeset drift')
    previous = f"public const VERSION = '{record['previous']}';".encode()
    expected = original.replace(previous, f"public const VERSION = '{version}';".encode())
    require(original.count(previous) == 1 and expected == compiler.read_bytes(), 'Unexpected compiler change')
    git('add', '--', '.changeset', '.release/release.json', 'CHANGELOG.md', COMPILER)
    paths = set(git('diff', '--cached', '--name-only', '--no-renames').splitlines())
    require(paths == {COMPILER, '.release/release.json', 'CHANGELOG.md'} | {'.changeset/' + k for k in before},
            'Release rehearsal changed unrelated files')
    stamp = git('show', '-s', '--format=%ct', base) + ' +0000'
    env = os.environ.copy()
    for role in ('AUTHOR', 'COMMITTER'):
        env.update({f'GIT_{role}_NAME': 'Elide rehearsal', f'GIT_{role}_EMAIL': 'preview@example.invalid',
                    f'GIT_{role}_DATE': stamp})
    tree = git('write-tree')
    commit = git('commit-tree', tree, '-p', base, '-m', 'test: rehearse ' + version, env=env)
    git('checkout', '-q', '--detach', commit)
    require(not git('status', '--porcelain'), 'Unexpected rehearsal changes')
    return commit


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('base')
    parser.add_argument('destination', type=Path)
    parser.add_argument('version')
    args = parser.parse_args()
    print(prepare(args.base, args.destination.resolve(), args.version))
