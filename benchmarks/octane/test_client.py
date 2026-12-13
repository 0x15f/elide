"""Loopback simulations only. A mock server is never benchmark evidence."""

import contextlib
import http.server
import json
import pathlib
import subprocess
import sys
import tempfile
import threading
import unittest

import client

GENERATION = "23-abcabc123123"
WARM_HASH = "8edc65fdc0db183de28227223b61b813a46780cb2f357ca65ac54f42e5b60540"
BODY_HASH = "7289505abf5cb41a0c74ed76eedf3f473914681206cc2420ba72add72f83d261"


class Handler(http.server.BaseHTTPRequestHandler):
    protocol_version = "HTTP/1.1"
    disable_nagle_algorithm = True

    def log_message(self, *args):
        pass

    def do_GET(self):
        n = int(self.headers["X-Bench-Request"].removeprefix("request-"))
        method, path, payload, expected = client.request_case(n)
        actual = self.rfile.read(int(self.headers.get("Content-Length", 0)))
        if (self.command, self.path, json.loads(actual or b"null")) != (method, path, payload):
            self.send_error(400)
            return
        with self.server.lock:
            self.server.calls.append(n)
            self.server.lanes.add(self.client_address)
            count = len(self.server.calls)
        fault = self.server.fault if n == self.server.fault_at else None
        generation = GENERATION if fault != "recycle" else "24-abcdef123456"
        if fault == "stale":
            expected["request"] = "request-0000000001"
        if fault == "type":
            expected["data"][0]["metadata"]["active"] = 0
        body = json.dumps(expected, separators=(",", ":")).encode()
        self.send_response(500 if fault == "status" else 200)
        self.send_header("X-Bench-Generation", generation)
        self.send_header("X-Bench-Worker-Count", str(0 if fault == "count" else count))
        if fault == "close":
            self.send_header("Connection", "close")
        self.send_header("Content-Length", str(len(body)))
        self.end_headers()
        self.wfile.write(body)

    do_POST = do_GET


@contextlib.contextmanager
def mock(fault=None, at=0):
    with http.server.ThreadingHTTPServer(("127.0.0.1", 0), Handler) as server:
        server.lock = threading.Lock()
        server.fault, server.fault_at = fault, at
        server.calls, server.lanes = [], set()
        thread = threading.Thread(target=server.serve_forever, args=(0.02,))
        thread.start()
        try:
            yield server
        finally:
            server.shutdown()
            thread.join()


class ClientTests(unittest.TestCase):
    def test_fixed_sample(self):
        with mock() as server:
            result = {"status": "failed"}
            client.run(server.server_port, result)
            self.assertEqual(sorted(server.calls), list(range(5256)))
            self.assertEqual(len(server.lanes), 8)
            self.assertEqual(result["warmup"], 256)
            self.assertEqual(result["verified"], 5000)
            self.assertEqual(result["status"], "ok")
            self.assertEqual(result["generation"], GENERATION)
            self.assertGreater(result["elapsed_ns"], 0)
            self.assertEqual(result["warmup_sha256"], WARM_HASH)
            self.assertEqual(result["response_sha256"], BODY_HASH)

    def test_bad_warmup_stops_before_measurement(self):
        for fault in ("stale", "type", "recycle", "count", "close", "status"):
            with self.subTest(fault=fault), mock(fault) as server:
                result = {"status": "failed"}
                with self.assertRaises(ValueError):
                    client.run(server.server_port, result)
                self.assertEqual(result["status"], "failed")
                self.assertNotIn("elapsed_ns", result)
                self.assertLess(max(server.calls), 256)
                self.assertEqual(server.calls.count(0), 1)

    def test_counter_coverage(self):
        rows = [(GENERATION, n, b"body") for n in (2, 1, 2)]
        client.check(rows, 0, 2, GENERATION)
        with self.assertRaises(ValueError):
            client.check(rows, 0, 3, GENERATION)
        with self.assertRaises(ValueError):
            client.check(rows, 2, 3, GENERATION)

    def test_retain_failed_sample_and_refuse_overwrite(self):
        with tempfile.TemporaryDirectory() as tmp, mock("stale", 257) as server:
            path = pathlib.Path(tmp) / "result.json"
            command = [sys.executable, "-B", client.__file__, "--port",
                       str(server.server_port), "--output", str(path)]
            self.assertNotEqual(subprocess.run(command, capture_output=True).returncode, 0)
            original = path.read_bytes()
            result = json.loads(original)
            self.assertEqual(result["status"], "failed")
            self.assertEqual(result["warmup"], 256)
            self.assertEqual(result["failures"][0]["request"], 257)
            self.assertEqual(server.calls.count(257), 1)
            self.assertGreater(len(result["partial_counts"]), 256)
            calls = len(server.calls)
            self.assertNotEqual(subprocess.run(command, capture_output=True).returncode, 0)
            self.assertEqual(path.read_bytes(), original)
            self.assertEqual(len(server.calls), calls)


if __name__ == "__main__":
    unittest.main()
