"""Fail closed on original-harness identities and protected measured source regions."""
import hashlib
from pathlib import Path
from approval_gate import require,sha
from patch_harness import expected
CANONICAL={"application.php":"64191b402fea03884339b7adc457bbe321b1f942410c5d9601fa31fd21b377ef","http.php":"f650bc0e1b750b950eeeed2d6126291739d3247b8ccd9dedf12a03803d1d094d"}
CYCLE_SHA="c7aa8e1162f124039aa14f93543816515264132733d1d86e2d89b73e418b85a5"
WORKLOAD_SHA="337ee63a3c10456de4e65dfc8856155f2bd8c617296c2073a62227131d99d366"
def region(data,start,end=None):
    require(data.count(start)==1,"Canonical region start changed")
    tail=data[data.index(start):]
    if end is not None:
        require(tail.count(end)==1,"Canonical region end changed")
        tail=tail[:tail.index(end)]
    return tail

def verify(ready):
    originals=Path(ready["canonical_originals_root"]);patched=Path(ready["frozen_root"])/"benchmarks"
    for name,h in CANONICAL.items():require(sha(originals/name)==h,"Original harness identity changed")
    for name in CANONICAL:
        require((patched/name).read_text()==expected((originals/name).read_text(),name,ready["source_sdk_root"]),"Harness differs from exact startup/report-only transformation")
    before=(originals/'application.php').read_bytes();after=(patched/'application.php').read_bytes()
    start=b'$cycle = static function ()'
    left=region(before,start);left=left[:left.index(b'\n};')+3]
    right=region(after,start);right=right[:right.index(b'\n};')+3]
    require(left==right and hashlib.sha256(left).hexdigest()==CYCLE_SHA,"Timed kernel cycle changed")
    for snippet in [b'for ($i = 0; $i < ($smoke ? 8 : 1024); $i++) { $cycle(); }',b'$samples = [];\nfor ($i = 0; $i < $requests; $i++) { $samples[] = $cycle(); }']:
        require(before.count(snippet)==after.count(snippet)==1,"Kernel warmup/measurement loop changed")
    before=(originals/'http.php').read_bytes();after=(patched/'http.php').read_bytes()
    require(region(before,b'$clients = []; $buffers = [];',b'\nSERVER;')==region(after,b'$clients = []; $buffers = [];',b'\nSERVER;'),"Server request/response loop changed")
    require(region(before,b'function loadHttp(')==region(after,b'function loadHttp('),"Socket timing/client/response verification changed")
    require(sha(Path(ready['canonical_fixture_workload_path']))==WORKLOAD_SHA,"Independent canonical application workload changed")
