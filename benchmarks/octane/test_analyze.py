"""Synthetic records exercise the analysis only. No HTTP timings are collected."""

import hashlib
import json
import math
import os
import pathlib
import tempfile
import unittest
from unittest.mock import patch

import analyze
import client


def write(directory, filename, record):
    (directory / filename).write_text(json.dumps(record))


class AnalysisTests(unittest.TestCase):
    def setUp(self):
        self.enterContext(patch.dict(os.environ, OCTANE_EXTENSION="swoole"))
        tmp = tempfile.TemporaryDirectory()
        self.addCleanup(tmp.cleanup)
        self.root = pathlib.Path(tmp.name)
        (self.root / "database.sha256").write_text("d" * 64)
        for i, (pair, arm) in enumerate(analyze.schedule()):
            folder = self.root / f"{pair:02}-{arm}"
            folder.mkdir()
            (folder / "exit").write_text("0")
            base = arm == "rawdog"
            health = dict(
                php="8.5.13", swoole="6.3.1", octane="v2.27.0",
                rawdog_installed=base, rawdog_function=base, elide_installed=not base,
                app_class=r"Illuminate\Foundation\Application" if base else r"Elide\Generated\Application",
                pid=23, opcache=True, jit=True, jit_kind=5, jit_buffer_size=67108848,
                raw_compiled=not base, rawdog_calls=3 if base else 0,
                workload_sha256=("a" if base else "b") * 64,
            )
            write(folder, "health.json", health)
            write(folder, "after.json", health)
            # Alternating ratios of 1 and 2, so log sample variance is known.
            seconds = 1 + pair % 2 if base else 1
            write(folder, "result.json", dict(
                analyze.EXPECTED, elapsed_ns=seconds * 10**9, generation=f"23-{i:012x}"
            ))

    def test_selected_extension_and_version(self):
        with patch.dict(os.environ, OCTANE_EXTENSION="openswoole"):
            with self.assertRaises(ValueError):
                analyze.analyze(self.root)
            for path in self.root.glob("*/*.json"):
                if path.name in ("health.json", "after.json"):
                    health = json.loads(path.read_text())
                    del health["swoole"]
                    health["openswoole"] = "26.11.1"
                    write(path.parent, path.name, health)
            self.assertEqual(analyze.analyze(self.root)["pairs"], 20)
            health["openswoole"] = "26.11.0"
            write(self.root / "19-elide", "after.json", health)
            with self.assertRaises(ValueError):
                analyze.analyze(self.root)

    def test_expected_body_hashes(self):
        for start, end, key in [(0, 256, "warmup_sha256"), (256, 5256, "response_sha256")]:
            digest = hashlib.sha256()
            for n in range(start, end):
                digest.update(client.prepare(n)[-1])
            self.assertEqual(digest.hexdigest(), analyze.EXPECTED[key])

    def test_balance_and_log_statistics(self):
        self.assertEqual(list(analyze.schedule()), [
            (pair, arm) for pair in range(20) for arm in
            (["elide", "rawdog"] if pair % 2 else ["rawdog", "elide"])
        ])
        summary = analyze.analyze(self.root)
        self.assertEqual(summary["verified"], 200000)
        self.assertEqual(summary["warmup"], 10240)
        self.assertEqual(summary["paired_speedups"], [1, 2] * 10)
        self.assertEqual(summary["median_rps"], {"rawdog": 3750, "elide": 5000})
        self.assertAlmostEqual(summary["geometric_mean"], math.sqrt(2))
        lower = 2 ** (0.5 - 1.96 / (2 * math.sqrt(19)))
        self.assertAlmostEqual(summary["conservative_lower_95"], lower)
        self.assertTrue(summary["improvement"])
        self.assertTrue(summary["noninferiority"])

    def test_full_precision_boundaries(self):
        for ns, gain, passes in [(1000000000, False, True), (950000000, False, True),
                                 (949999999, False, False), (1000000001, True, True)]:
            for folder in self.root.glob("*-rawdog"):
                result = json.loads((folder / "result.json").read_text())
                write(folder, "result.json", dict(result, elapsed_ns=ns))
            summary = analyze.analyze(self.root)
            self.assertEqual(summary["improvement"], gain)
            self.assertEqual(summary["noninferiority"], passes)

    def test_reject_corrupt_or_reused_samples(self):
        folder = self.root / "00-rawdog"
        for filenames, changes in [
            (["result.json"], {"warmup": 255}),
            (["result.json"], {"concurrency": 4}),
            (["result.json"], {"verified": 5000.0}),
            (["result.json"], {"response_sha256": "b" * 64}),
            (["result.json"], {"warmup_sha256": "a" * 64}),
            (["result.json"], {"generation": "23-000000000001"}),
            (["result.json"], {"generation": "24-000000000000"}),
            (["result.json"], {"elapsed_ns": True}),
            (["result.json"], {"elapsed_ns": 0}),
            (["result.json"], {"status": "failed"}),
            (["result.json"], {"failures": [1]}),
            (["health.json"], {"rawdog_installed": False}),
            (["after.json"], {"pid": 22}),
            (["after.json"], {"jit": 1}),
            (["health.json", "after.json"], {"workload_sha256": "c" * 64}),
            (["health.json", "after.json"], {"jit_buffer_size": 64 * 1024**2}),
        ]:
            with self.subTest(changes=changes):
                originals = {name: json.loads((folder / name).read_text()) for name in filenames}
                for name, record in originals.items():
                    write(folder, name, record | changes)
                with self.assertRaises(ValueError):
                    analyze.analyze(self.root)
                for name, record in originals.items():
                    write(folder, name, record)

    def test_no_exclusions_or_retries(self):
        exit_file = self.root / "19-elide" / "exit"
        exit_file.write_text("1")
        with self.assertRaises(ValueError):
            analyze.analyze(self.root)
        exit_file.write_text("0")
        (self.root / "retry").mkdir()
        with self.assertRaises(ValueError):
            analyze.analyze(self.root)
        (self.root / "retry").rmdir()
        (self.root / "19-elide").rename(self.root / "wrong-arm")
        with self.assertRaises(ValueError):
            analyze.analyze(self.root)


if __name__ == "__main__":
    unittest.main()
