"""Host orchestration for a single fixed Swoole comparison."""
import hashlib
import json
import os
import pathlib
import subprocess
import sys

from analyze import analyze, schedule


def main(work, image):
    scripts = pathlib.Path(__file__).resolve().parent
    results = work / 'results'
    databases = [work / 'apps' / arm / 'database/fixture.sqlite' for arm in ('rawdog', 'elide')]
    digest = hashlib.sha256(databases[0].read_bytes()).hexdigest()

    def check_database():
        for path in databases:
            if hashlib.sha256(path.read_bytes()).hexdigest() != digest:
                raise ValueError('Database differs across workers')

    check_database()
    (results / 'database.sha256').write_text(digest)
    for pair, arm in schedule():
        out = results / f'{pair:02}-{arm}'
        out.mkdir()
        command = ['docker', 'run', '--rm', '--network=none',
                   '-v', f'{work}:/work', '-v', f'{scripts}:/scripts:ro',
                   image, 'python3', '-B', '/scripts/run_arm.py', arm, f'/work/results/{out.name}']
        if os.getenv('OCTANE_OWNERSHIP') == 'true':
            command.append('--ownership')
        with (out / 'server.log').open('xb') as log:
            status = subprocess.run(command, stdout=log, stderr=subprocess.STDOUT)
        (out / 'exit').write_text(str(status.returncode))
        status.check_returncode()
        check_database()
    summary = json.dumps(analyze(results), indent=2)
    (results / 'summary.json').write_text(summary + '\n')
    print(summary)


if __name__ == '__main__':
    main(pathlib.Path(sys.argv[1]).resolve(), sys.argv[2])
