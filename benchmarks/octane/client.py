"""One fixed Octane HTTP sample. No reconnects, retries or discarded responses."""

import argparse
import concurrent.futures
import hashlib
import http.client
import json
import pathlib
import re
import time

CONCURRENCY = 8
WARMUP = 256
MEASURED = 5000


def article(i):
    author = (i - 1) % 10 + 1
    return {
        "id": i,
        "author_id": author,
        "title": f"Article {i:04d}",
        "published_at": "2024-01-02T03:04:05.123456Z",
        "expires_at": "2025-07-08T09:10:11.654321Z",
        "metadata": {"rank": i % 7, "active": i % 2 == 0},
        "title_length": 12,
        "author": {"id": author, "name": f"Author {author:04d}"},
    }


def request_case(n):
    rid = f"request-{n:010d}"
    if n % 5 == 4:
        i = n % 200 + 1
        return "GET", f"/bench/item/{i}", None, {
            "request": rid, "graph": 21, "data": article(i)
        }
    if n % 5 == 3:
        payload = {"name": " Example ", "items": [{"count": i} for i in (1, 2, 3)]}
        return "POST", "/bench/framework", payload, {
            "request": rid, "name": "Example", "counts": [1, 2, 3], "graph": 21,
            "data": [{"id": i, "title_length": 12} for i in (1, 2, 3)],
        }
    page = n % 10 + 1
    return "GET", f"/bench/feed?page={page}", None, {
        "request": rid, "graph": 21, "page": page,
        "data": [article(i) for i in range((page - 1) * 20 + 1, page * 20 + 1)],
    }


def prepare(n):
    method, path, payload, expected = request_case(n)
    headers = {
        "X-Bench-Request": expected["request"],
        "Accept": "application/json",
        "Content-Type": "application/json",
        "Connection": "keep-alive",
    }
    body = json.dumps(payload).encode() if payload is not None else None
    # Exact bytes also reject reordered or duplicate keys, and booleans as integers.
    return method, path, body, headers, json.dumps(expected, separators=(",", ":")).encode()


def lane(connection, cases, rows, indices):
    for n in indices:
        method, path, payload, headers, expected = cases[n]
        try:
            connection.request(method, path, payload, headers)
            response = connection.getresponse()
            body = response.read(len(expected) + 1)
            if response.status != 200 or body != expected or not response.isclosed():
                raise ValueError(f"status={response.status} body_prefix_sha256={hashlib.sha256(body).hexdigest()}")
            if response.will_close or connection.sock is None:
                raise ValueError("connection was closed")
            generation = response.getheader("X-Bench-Generation", "")
            count = response.getheader("X-Bench-Worker-Count", "")
            if not re.fullmatch(r"[1-9][0-9]*-[0-9a-f]{12}", generation):
                raise ValueError("invalid worker generation")
            if not re.fullmatch("[1-9][0-9]{0,3}", count):
                raise ValueError("invalid worker counter")
            rows[n] = (generation, int(count), body)
        except Exception as error:
            return {"request": n, "error": type(error).__name__, "reason": str(error)}
    return None


def check(rows, start, end, generation):
    digest = hashlib.sha256()
    counters = set()
    for n in range(start, end):
        current, count, body = rows[n]
        if current != generation:
            raise ValueError(f"worker generation changed at request {n}")
        if not start < count <= end or count in counters:
            raise ValueError(f"duplicate or out-of-range worker count {count} at request {n}")
        counters.add(count)
        digest.update(body)
    return digest.hexdigest()


def run(port, result):
    cases = [prepare(i) for i in range(WARMUP + MEASURED)]
    rows = [None] * len(cases)
    connections = [http.client.HTTPConnection("127.0.0.1", port, timeout=30)
                   for _ in range(CONCURRENCY)]
    try:
        for connection in connections:
            connection.connect()
            connection.auto_open = False
        with concurrent.futures.ThreadPoolExecutor(max_workers=CONCURRENCY) as pool:
            for start, end in ((0, WARMUP), (WARMUP, len(cases))):
                result["phase"] = "warmup" if start == 0 else "measured"
                before = time.perf_counter_ns()
                futures = [pool.submit(lane, connection, cases, rows, range(start + i, end, CONCURRENCY))
                           for i, connection in enumerate(connections)]
                errors = [error for future in futures if (error := future.result()) is not None]
                elapsed = time.perf_counter_ns() - before
                if start:
                    result["elapsed_ns"] = elapsed
                if errors:
                    result["failures"] = errors
                    raise ValueError("HTTP verification failed")
                if not start:
                    result["generation"] = rows[0][0]
                digest = check(rows, start, end, result["generation"])
                if start:
                    result.update(response_sha256=digest, verified=end - start)
                else:
                    result.update(warmup_sha256=digest, warmup=end)
        result.update(status="ok", phase="complete")
    finally:
        for connection in connections:
            connection.close()
        if result["status"] != "ok":
            result["partial_counts"] = [
                [n, row[0], row[1]] for n, row in enumerate(rows) if row is not None
            ]


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--port", type=int, required=True)
    parser.add_argument("--output", type=pathlib.Path, required=True)
    args = parser.parse_args()
    result = {"status": "failed", "phase": "setup", "concurrency": CONCURRENCY,
              "verified": 0, "warmup": 0}
    args.output.parent.mkdir(parents=True, exist_ok=True)
    with args.output.open("x") as stream:
        try:
            run(args.port, result)
        except BaseException as error:
            result.update(error=type(error).__name__, reason=str(error))
            raise
        finally:
            json.dump(result, stream, indent=2)
            stream.write("\n")


if __name__ == "__main__":
    main()
