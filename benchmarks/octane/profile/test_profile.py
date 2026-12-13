"""Negative controls for the diagnostic only. No servers or timers."""
from pathlib import Path
import sys
import unittest

sys.path.insert(0, str(Path(__file__).resolve().parent))
from replay import ROUTES, profile
from run import wrap_server


class CheckProfile(unittest.TestCase):
    def setUp(self):
        self.data = {
            'arch': 'x86_64', 'arm': 'elide', 'pid': 7, 'count': 5256,
            'generation': '7-123456789abc', 'event': 'EXCIMER_CPU', 'period_ms': 2,
            'excimer': '1.2.6', 'events': 123,
            'routes': {key: {'requests': count, 'queries': count * (1 if key == 'framework' else 2),
                             'sql_us': count * 20, 'callback_ns': count * 200_000}
                       for key, count in ROUTES.items()},
            'stacks': {r'Bench\FeedController::__invoke;Illuminate\Foundation\Http\Kernel::handle;'
                       r'OctaneDiagnostic\Observer::' + key: 40 for key in ROUTES},
        }
        self.data['stacks']['{closure}'] = 3

    def replay(self):
        return profile(self.data, 'elide', 'amd64', '7-123456789abc', 7)

    def test_counts(self):
        output = self.replay()
        self.assertEqual(output['outside_callbacks'], 3)
        self.assertEqual(output['routes']['feed']['query_percent_of_callback_wall'], 10)
        self.assertEqual(output['routes']['framework']['callback_us_per_request'], 200)

    def test_invalid_profile(self):
        for key, value in [('arch', 'aarch64'), ('generation', '7-aaaaaaaaaaaa'),
                           ('count', 5255), ('arm', 'rawdog'), ('event', 'EXCIMER_REAL'),
                           ('events', 124), ('pid', 1), ('stacks', {})]:
            with self.subTest(key=key), self.assertRaises(ValueError):
                profile({**self.data, key: value}, 'elide', 'amd64', '7-123456789abc', 7)

    def test_invalid_queries(self):
        self.data['routes']['item']['queries'] = 1000
        with self.assertRaises(ValueError):
            self.replay()

    def test_untrusted_frames(self):
        for key in ['/untrusted/file.php', 'Secret::method(arg)',
                    r'OctaneDiagnostic\Observer::feed;OctaneDiagnostic\Observer::item']:
            stacks = self.data['stacks'].copy()
            stacks[key] = stacks.pop('{closure}')
            with self.subTest(key=key), self.assertRaises(ValueError):
                profile({**self.data, 'stacks': stacks}, 'elide', 'amd64', '7-123456789abc', 7)

    def test_insufficient_kernel_coverage(self):
        self.data['stacks'] = {key.replace('::handle', '::missing'): n
                               for key, n in self.data['stacks'].items()}
        with self.assertRaises(ValueError):
            self.replay()

    def test_no_unrecognized_adapter(self):
        with self.assertRaises(ValueError):
            wrap_server(b'<?php')


if __name__ == '__main__':
    unittest.main()
