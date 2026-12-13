"""Restore the exact public PR 10 snapshot in a fresh, remote-free clone."""
import argparse
import os
from pathlib import Path
import subprocess

from prepare_preview import prepare
from run import require

BASE = '73fe59ffd49d4ff4f8aacb54238485e242d1f2a4'
HEAD = '73d29254a70fe9063c3bcdd772ab6a70eb878c49'
VERSION = '0.1.0-alpha.5'

# The release bot refreshes the branch after changes to main. Preserve the
# original public Git object so a full checkout of main alone suffices.
OBJECT = b"""tree d9207622556205dd823c6b1bbda46c400075a81d
parent 73fe59ffd49d4ff4f8aacb54238485e242d1f2a4
author 0x15f <17521434+0x15f@users.noreply.github.com> 1797146429 +0000
committer github-actions[bot] <41898282+github-actions[bot]@users.noreply.github.com> 1797146430 +0000

chore(release): prepare next Elide version
"""


def restore(destination):
    os.environ['GIT_NO_REPLACE_OBJECTS'] = '1'
    destination = destination.resolve()
    prepare(BASE, destination, VERSION)

    def git(*args, **kwargs):
        return subprocess.check_output(['git', *args], cwd=destination, **kwargs).decode().strip()

    tree = git('rev-parse', 'HEAD^{tree}')
    require(OBJECT.startswith(f'tree {tree}\nparent {BASE}\n'.encode()), 'Release tree differs from PR 10')
    actual = git('hash-object', '-t', 'commit', '-w', '--stdin', input=OBJECT)
    require(actual == HEAD, 'Release commit differs from PR 10')
    git('checkout', '-q', '--detach', HEAD)
    require(git('rev-parse', 'HEAD') == HEAD and not git('status', '--porcelain') and not git('remote'),
            'Expected a clean, detached local checkout')
    return HEAD


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('destination', type=Path)
    print(restore(parser.parse_args().destination))
