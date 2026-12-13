"""Exercise two browser sessions in a disposable installed Laravel application."""
import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import sys

HERE = Path(__file__).resolve().parent
PHP = ['php', '-d', 'opcache.enable_cli=1', '-d', 'opcache.file_update_protection=0',
       '-d', 'opcache.jit=tracing', '-d', 'opcache.jit_buffer_size=64M']
SDK = 'vendor/laravel/framework/src/Illuminate/'
OVERLAY = '.elide-web/'
SOURCE = 'app/StableWeb/'


def require(value, reason):
    if not value:
        raise ValueError(reason)


def digest(file):
    return hashlib.sha256(file.read_bytes()).hexdigest()


def oracle():
    errors = {
        401: 'Unauthenticated.',
        403: 'This action is unauthorized.',
        404: r'No query results for model [App\StableWeb\Member] 3',
        419: 'CSRF token mismatch.',
    }
    rows = []
    writes = [0, 0]

    def request(label, status, actor=None, event=None, session='same', target=None):
        trace = ['before']
        if target:
            trace.append(f'policy:{actor}:{target}')
        if event:
            trace.append(event)
        trace.append(f'terminate:{status}')
        body = {'actor': actor}
        if status in errors:
            body = {'message': errors[status]}
        elif status == 422:
            body = {'authenticated': False}
        elif event == 'change':
            writes[target - 1] += 1
            body['edits'] = writes[target - 1]
        rows.append(dict(label=label, status=status, actor=actor, session=session,
                         trace=trace, body=body, writes=writes.copy()))

    request('guest-a', 200, None, 'state', 'new')
    request('guest-b', 200, None, 'state', 'new')
    request('anonymous', 401)
    request('missing-token', 419)
    request('other-token', 419)
    request('bad-password', 422, None, 'login')
    request('login-a', 200, 1, 'login', 'rotated')
    request('stale-login-token', 419, 1)
    request('prior-cookie', 200, None, 'state', 'new')
    request('guest-after-login', 200, None, 'state')
    request('login-b', 200, 2, 'login', 'rotated')
    request('denied-a', 403, 1, target=2)
    request('allowed-b', 200, 2, 'change', target=2)
    request('denied-b', 403, 2, target=1)
    request('allowed-a', 200, 1, 'change', target=1)
    request('absent', 404, 1)
    request('tampered-cookie', 200, None, 'state', 'new')
    request('logout-other-token', 419, 1)
    request('still-a', 200, 1, 'state')
    request('logout-a', 200, None, 'logout', 'rotated')
    request('after-logout', 200, None, 'state')
    request('replay', 200, None, 'state', 'new')
    request('anonymous-again', 401)
    request('still-b', 200, 2, 'state')
    request('allowed-b-again', 200, 2, 'change', target=2)
    request('logout-b', 200, None, 'logout', 'rotated')
    request('last-guest', 200, None, 'state')
    return rows


def owners(mode):
    deployed = mode == 'production'
    sources = OVERLAY + 'source/' if deployed else ''
    return {
        'application': (r'Elide\Generated\Application', OVERLAY + 'Application.php') if deployed else
                       (r'Illuminate\Foundation\Application', SDK + 'Foundation/Application.php'),
        'dispatcher': (r'Elide\Generated\ControllerDispatcher', OVERLAY + 'ControllerDispatcher.php') if deployed else
                      (r'Illuminate\Routing\ControllerDispatcher', SDK + 'Routing/ControllerDispatcher.php'),
        'account': (r'App\StableWeb\Account', sources + SOURCE + 'Account.php'),
        'scope': (r'App\StableWeb\Scope', sources + SOURCE + 'Scope.php'),
        'facade': (r'Illuminate\Support\Facades\Facade', OVERLAY + 'framework/Facade.php' if deployed else
                   SDK + 'Support/Facades/Facade.php'),
    }


def fixture_hashes():
    return {SOURCE + file.stem: digest(file) for file in sorted((HERE / 'app').glob('*.php.stub'))}


def verify(report):
    require(report['schema'] == 1 and report['status'] == 'pass', 'Incomplete web proof')
    require(report['fixture_sha256'] == fixture_hashes(), 'Web fixture drift')
    preparation = report['preparation']
    require(type(preparation['format']) is int and preparation['format'] > 0, 'Invalid artifact format')
    require(re.fullmatch(r'[0-9a-f]{64}', preparation['manifest_sha256']) and
            re.fullmatch(r'[0-9a-f]{64}', preparation['compiler_sha256']), 'Invalid source hashes')
    arms = report['arms']
    require(set(arms) == {'native', 'production'}, 'Missing web arm')
    expected = oracle()
    for mode, arm in arms.items():
        require(arm['mode'] == mode and arm['jit'] is True, 'Unexpected runtime')
        require(re.fullmatch(r'8\.[56]\.[0-9]+', arm['php']) and
                arm['laravel'] in ('12.77.0', '13.46.0'), 'Unsupported runtime')
        require({key: (item['class'], item['file']) for key, item in arm['owners'].items()} == owners(mode),
                'Unexpected framework or application owners')
        for owner in arm['owners'].values():
            name = owner['file']
            require(re.fullmatch(r'[0-9a-f]{64}', owner['sha256']), 'Owner hash missing')
            if mode == 'production':
                require(owner['sha256'] == preparation['owners'][name], 'Artifact owner differs')
            elif name.startswith(SOURCE):
                require(owner['sha256'] == report['fixture_sha256'][name], 'Native fixture differs')
        require(len(arm['rows']) == len(expected), 'Unexpected web request count')
        for actual, wanted in zip(arm['rows'], expected):
            require(json.dumps(actual, sort_keys=True) == json.dumps(wanted, sort_keys=True),
                    f"Unexpected {mode} behavior for {wanted['label']}")
    for key in ('php', 'laravel', 'rows'):
        require(arms['native'][key] == arms['production'][key], 'Different web arm ' + key)


def run(root, output):
    require((root / 'vendor/0x15f/elide/composer.json').is_file() and (root / 'bootstrap/app.php').is_file(),
            'Disposable installed Laravel scaffold required')
    require(not (root / OVERLAY).exists() and not (root / SOURCE).exists(), 'Clean application required')
    output.mkdir(parents=True, mode=0o700, exist_ok=False)
    (root / SOURCE).mkdir()
    for name in fixture_hashes():
        shutil.copyfile(HERE / 'app' / (Path(name).name + '.stub'), root / name)

    def invoke(name, script, *args):
        path = output / (name + '.json')
        errors = output / (name + '.stderr')
        env = dict(os.environ, APP_ENV='production', APP_DEBUG='false')
        with path.open('xb') as out, errors.open('xb') as err:
            subprocess.run([*PHP, HERE / script, *args], cwd=root, env=env, stdout=out, stderr=err,
                           timeout=60, check=True)
        require(not errors.stat().st_size, 'Unexpected diagnostics in ' + name)
        return json.loads(path.read_bytes())

    arms = {'native': invoke('native', 'probe.php', 'native')}
    preparation = invoke('compile', 'compile.php')
    manifest = root / OVERLAY / 'manifest.json'
    require(digest(manifest) == preparation['manifest_sha256'], 'Unexpected manifest')
    artifacts = json.loads(manifest.read_bytes())['artifacts']
    preparation['owners'] = {name: artifacts[name.removeprefix(OVERLAY)] for _, name in owners('production').values()}
    arms['production'] = invoke('production', 'probe.php', 'production')
    require(digest(manifest) == preparation['manifest_sha256'], 'Manifest changed during execution')
    for name, sha in artifacts.items():
        path = (root / OVERLAY / name).resolve(strict=True)
        require(path.is_relative_to(root / '.elide-web') and digest(path) == sha, 'Artifact drift')
    for mode, arm in arms.items():
        for role, (_, name) in owners(mode).items():
            require(arm['owners'][role]['sha256'] == digest(root / name), 'Unexpected loaded source')
    report = {'schema': 1, 'status': 'pass', 'fixture_sha256': fixture_hashes(),
              'arms': arms, 'preparation': preparation}
    verify(report)
    (output / 'summary.json').write_text(json.dumps(report, indent=2) + '\n')


if __name__ == '__main__':
    run(Path(sys.argv[1]).resolve(strict=True), Path(sys.argv[2]).resolve())
