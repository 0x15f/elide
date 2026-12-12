#!/usr/bin/env python3
"""Optional same-host baselines. Never starts a build implicitly or reads host .env files."""
import argparse
import json
import pathlib
import shutil
import subprocess
import sys
import urllib.parse

HERE = pathlib.Path(__file__).resolve().parent
PIN = "820bd6cde24f4b7cd7d0956874f724309ea0cb3e"


def call(args, capture=False):
    return subprocess.run([str(a) for a in args], check=True, text=True, capture_output=capture)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("action", choices=["prepare", "build", "inspect", "migrate", "start", "stop"])
    parser.add_argument("language", choices=["go", "rust"])
    parser.add_argument("--state", required=True, type=pathlib.Path)
    parser.add_argument("--confirmed-server-env", type=pathlib.Path,
                        help="JSON object of source-verified listen env settings; required for start")
    args = parser.parse_args()
    state = json.loads(args.state.read_text())
    if state["upstream_commit"] != PIN or not state["project"].startswith("elide-bench-"):
        raise RuntimeError("Requires the owned pinned upstream runner state")
    root = pathlib.Path(state["root"])
    source = root / "upstream" / ("laravel-" + args.language)
    config = json.loads(pathlib.Path(state["compose"]).read_text())
    db = config["services"]["db"]["environment"]
    app = config["services"]["app"]["environment"]
    project = state["project"]
    service = "baseline-" + args.language
    target = root / (service + "-context")
    image = project + ":" + args.language
    # The shared database is read-only benchmark data after native PHP migration.
    # Do not execute other frameworks' migrations against the PHP schema.
    env = {"APP_ENV": "production", "APP_DEBUG": "false", "APP_KEY": app["APP_KEY"],
           "APP_URL": "http://" + service + ":8000", "DB_CONNECTION": "mysql",
           "DATABASE_URL": "mysql://" + urllib.parse.quote(db["MYSQL_USER"], safe="") + ":" +
           urllib.parse.quote(db["MYSQL_PASSWORD"], safe="") + "@db:3306/" + db["MYSQL_DATABASE"],
           "DB_HOST": "db", "DB_PORT": "3306", "DB_DATABASE": db["MYSQL_DATABASE"],
           "DB_USERNAME": db["MYSQL_USER"], "DB_PASSWORD": db["MYSQL_PASSWORD"],
           "DB_MAX_CONNECTIONS": "40" if args.language == "go" else "20",
           "LOG_CHANNEL": "stderr", "LOG_LEVEL": "warning"}
    if args.action == "prepare":
        if call(["git", "-C", root / "upstream", "rev-parse", "HEAD"], True).stdout.strip() != PIN:
            raise RuntimeError("Unexpected source revision")
        if target.exists():
            raise RuntimeError("Refusing to replace an existing context")
        def public_source_only(directory, names):
            excluded = {name for name in names if name in {".env", "target", "vendor"}}
            if pathlib.Path(directory) == source and "app" in names and (source / "app").is_file():
                excluded.add("app")
            return excluded
        shutil.copytree(source, target, ignore=public_source_only)
        shutil.copy2(HERE / ("Dockerfile." + args.language), target / "Dockerfile")
        print(target)
    elif args.action == "build":
        call(["docker", "build", "--tag", image, target])
        result = call(["docker", "image", "inspect", image], True)
        (root / (service + "-image.json")).write_text(result.stdout)
    elif args.action == "inspect":
        # Dependency sources can be inspected in the builder stage without running load.
        call(["docker", "build", "--target", "build", "--tag", image + "-builder", target])
        shell = ("grep -R -n -E 'LISTEN_ADDR|HTTP_ADDR|PORT|HOST|BIND' /go/pkg/mod/go.laravel.com@v0.1.1/config /go/pkg/mod/go.laravel.com@v0.1.1/foundation 2>/dev/null || true"
                 if args.language == "go" else
                 "grep -R -n -E 'LISTEN_ADDR|HTTP_ADDR|PORT|HOST|BIND' /usr/local/cargo/registry/src/*/laravel* 2>/dev/null || true")
        result = call(["docker", "run", "--rm", "--network", "none", "--entrypoint", "sh", image + "-builder", "-c", shell], True)
        (root / (service + "-listen-source.txt")).write_text(result.stdout)
        print("Review listen-source evidence and supply verified JSON via --confirmed-server-env before start.")
    elif args.action == "migrate":
        raise RuntimeError("Shared seeded PHP database: baseline migrations deliberately prohibited; validate 10 authors/200 chirps and read-only API parity instead")
    elif args.action == "start":
        if not args.confirmed_server_env:
            raise RuntimeError("Source-verified server env required; run inspect and review dependency source first")
        extra = json.loads(args.confirmed_server_env.read_text())
        if not isinstance(extra, dict) or not extra or any(not isinstance(k, str) or not isinstance(v, str) for k, v in extra.items()):
            raise RuntimeError("Expected nonempty string-to-string server environment JSON")
        if any(k not in {"HOST", "PORT", "APP_HOST", "APP_PORT", "LISTEN_ADDR", "HTTP_ADDR", "BIND_ADDR", "SERVER_HOST", "SERVER_PORT"} for k in extra):
            raise RuntimeError("Only source-verified listen settings may be overridden")
        env.update(extra)
        argv = ["docker", "run", "--detach", "--name", project + "-" + service,
                "--network", project + "_default", "--network-alias", service,
                "--cpus=1", "--memory=4g", "--publish", "127.0.0.1::8000"]
        for key, value in env.items():
            argv += ["--env", key + "=" + value]
        argv += [image] + (["serve"] if args.language == "rust" else [])
        # Credentials are supplied to subprocess, never printed or saved as run evidence.
        call(argv)
        call(["docker", "port", project + "-" + service, "8000"])
        print("Untimed HTTP parity and upstream k6 preflight are required before any load run.")
    else:
        call(["docker", "rm", "--force", project + "-" + service])


if __name__ == "__main__":
    main()
