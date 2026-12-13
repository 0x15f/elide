"""Compare optimized PHP instructions for the original and optional fallback."""
import argparse
import hashlib
from pathlib import Path
import re
import subprocess

from experiment import HELPER, HERE, check


def instructions(path, expected):
    path = path.resolve(strict=True)
    check(hashlib.sha256(path.read_bytes()).hexdigest() == expected, 'Unexpected helper source')
    result = subprocess.run([
        'php', '-d', 'opcache.enable_cli=1', '-d', 'opcache.file_update_protection=0',
        '-d', 'opcache.jit=off', '-d', 'opcache.opt_debug_level=0x20000', str(path),
    ], capture_output=True, check=True)
    check(not result.stdout, 'Unexpected output from helper declaration')
    lines = result.stderr.decode().splitlines()
    check(lines.count('Rawdog\\rawdog:') == 1, 'Expected one OPcache function dump')
    body = lines[lines.index('Rawdog\\rawdog:') + 1:]
    check('     ; (after optimizer)' in body, 'Expected optimized opcodes')
    location = re.compile(r'^\s*; ' + re.escape(str(path)) + r':\d+-\d+$')
    normalized = [line for line in body if not location.fullmatch(line)]
    check(len(normalized) == len(body) - 1, 'Unrecognized source location')
    count = sum(bool(re.match(r'^\d{4} ', line)) for line in normalized)
    check(count and any('VERIFY_RETURN_TYPE' in line for line in normalized),
          'Missing expression return type check')
    return normalized, count


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--helper', required=True, type=Path)
    args = parser.parse_args()
    upstream, count = instructions(args.helper, HELPER)
    bridge, _ = instructions(HERE.parents[1] / 'src/Runtime/rawdog.php',
                             '08b9d948210d863bf9adf0a245efa6e6c594ea2decfc1f5e7cf228dca96de24d')
    check(upstream == bridge, 'Optimized helper changed')
    print(f'PASS {count} optimized instructions and identical live ranges')
