"""Original fixed-sample arithmetic; no old attempts/platforms enter this audit."""
import datetime, math, re, statistics
from approval_gate import require
FLAGS={"opcache.enable_cli":"1","opcache.file_update_protection":"0","opcache.jit":"tracing","opcache.jit_buffer_size":"64M"}
def stamp(value): return datetime.datetime.fromisoformat(value.replace("Z","+00:00"))
def rows_for(stage,data):
    if stage=="kernel":
        require(data.get("smoke") is False and data.get("trials")==20 and data.get("requests_per_process")==18000,"Kernel fixed count mismatch")
        rows=data.get("samples",[])
        require(len(rows)==40,"Kernel must retain40 rows")
        for i in range(20):
            pair=rows[2*i:2*i+2];expected=["native","stock"] if i%2==0 else ["stock","native"]
            require([r.get("trial") for r in pair]==[i+1,i+1] and [r.get("mode") for r in pair]==expected,"Kernel order/pair mismatch")
        return rows
    require(data.get("smoke") is False and data.get("diagnostics") is False,"Socket smoke/diagnostics not formal")
    require(data.get("options")=={"mode":"stock","pairs":20,"requests":20000,"concurrency":8,"warmup":256},"Socket fixed settings mismatch")
    raw=data.get("raw",{});require(set(raw)=={"native","stock"},"Socket modes mismatch")
    require(all(len(raw[m])==20 for m in raw),"Socket must retain40 rows")
    order=data.get("execution_order",[]);require(len(order)==40,"Socket execution order missing")
    rows=[]
    for i in range(20):
        modes=["native","stock"] if i%2==0 else ["stock","native"]
        for position,mode in enumerate(modes):
            row=raw[mode][i];event=order[2*i+position]
            require(row.get("pair")==i and row.get("mode")==mode and row.get("order")==position,"Socket row order mismatch")
            require(event.get("pair")==i and event.get("mode")==mode and event.get("order")==position,"Socket event order mismatch")
            require(row.get("started_at_utc")==event.get("started_at_utc") and row.get("ended_at_utc")==event.get("ended_at_utc"),"Socket row/event timestamps differ")
            require(stamp(event["started_at_utc"])<stamp(event["ended_at_utc"]),"Socket timestamp order invalid")
            if rows:require(stamp(rows[-1]["ended_at_utc"])<=stamp(row["started_at_utc"]),"Socket worker chronology overlaps")
            rows.append(row)
    return rows

def stage_correctness(stage,data,ready):
    """No ratios, bounds or performance values are consulted before both stages end."""
    rows=rows_for(stage,data);expected_requests=18000 if stage=="kernel" else 20000
    pids=[];hashes=[]
    for row in rows:
        require(row.get("requests")==expected_requests,"Worker request count mismatch")
        require(row.get("php")=="8.5.13" and row.get("laravel")=="v13.46.0","Worker runtime mismatch")
        require(row.get("runtime_flags")==FLAGS and row.get("opcache") is True and row.get("jit") is True,"Worker flags/JIT mismatch")
        proof=row.get("formal_startup",{})
        pid=proof.get("worker_pid");require(type(pid) is int and pid>0,"Fresh worker PID proof missing");pids.append(pid)
        require(proof.get("os_family")=="Linux" and proof.get("architecture")=="x86_64","Worker platform mismatch")
        before=proof.get("timed_artifacts_before");after=proof.get("timed_artifacts_after")
        if row.get("mode")=="stock":require(isinstance(before,dict) and before and before==after,"Actual artifact before/after witness missing or changed")
        else:require(before==after==[],"Native worker must not claim an active generated artifact")
        require(isinstance(proof.get("fixture_root"),str),"Actual fixture root proof missing")
        owners=proof.get("frozen_elide_owners",{})
        if owners==[]: owners={}
        require(isinstance(owners,dict),"Owner proof invalid")
        require(all(ready["elide_source_owners"].get(n)==h for n,h in owners.items()),"Loaded SDK source mismatch")
        if row.get("mode")=="stock":
            for name in ["constructor_ready","method_ready","graph_ready","validation_success_ready","validation_results_ready"]:
                require(row.get(name) is True,"Compiled readiness missing: "+name)
            require(proof.get("callback_ready") is True and proof.get("validation_paths5_ready") is True and proof.get("method_case_count")==8,"Original canonical readiness mismatch")
            require(set(ready["expected_stock_owners"])<=set(owners),"Compiled owner set missing")
        digest=row.get("response_hash","");require(isinstance(digest,str) and re.fullmatch(r"[a-f0-9]{64}",digest) is not None,"Response hash missing");hashes.append(digest)
        if stage=="socket":require(row.get("internal_warmup_requests")==1024,"Socket internal warmup mismatch")
    require(len(set(pids))==40,"Workers are not40 distinct processes")
    require(len(set(hashes))==1,"Native/stock response hashes differ")
    return rows

def calculation(ratios,critical):
    require(len(ratios)==20 and all(math.isfinite(x) and x>0 for x in ratios),"Invalid paired ratios")
    logs=[math.log(x) for x in ratios];mean=math.fsum(logs)/20
    sd=math.sqrt(math.fsum((x-mean)**2 for x in logs)/19)
    lower=math.exp(mean-critical*sd/math.sqrt(20))
    return {"pairs":20,"paired_ratios":ratios,"geometric_mean":math.exp(mean),"log_sample_sd":sd,
        "sample_variance_denominator":19,"one_sided_95_critical":critical,"one_sided_95_lower":lower,
        "required_lower":1.60,"criterion_met":lower>=1.60}

def audit(kernel,socket,ready):
    all_rows={s:stage_correctness(s,d,ready) for s,d in [("kernel",kernel),("socket",socket)]}
    results={}
    for stage,rows in all_rows.items():
        ratios=[]
        for i in range(20):
            pair={r["mode"]:r for r in rows[2*i:2*i+2]}
            for row in pair.values():
                value=row.get("throughput")
                require(type(value) in [int,float] and math.isfinite(value) and value>0,"Invalid throughput")
                require(0<row["p50_us"]<=row["p95_us"]<=row["p99_us"],"Invalid latency percentiles")
                if stage=="socket":
                    elapsed=row.get("elapsed_ms");require(type(elapsed) in [int,float] and math.isfinite(elapsed) and elapsed>0,"Missing socket elapsed wall time")
                    require(math.isclose(value,20000*1000/elapsed,rel_tol=1e-10),"Socket throughput is not requests/elapsed")
            ratios.append(pair["stock"]["throughput"]/pair["native"]["throughput"])
        results[stage]=calculation(ratios,1.7291328 if stage=="kernel" else 1.96)
    return {"scope":"One preregistered Linuxx64 custom persistent-worker realTCP HTTP experiment; not FPM/Octane/universal", "protocol_data_valid":True,
        "kernel_cycles_verified":720000,"socket_responses_verified":800000,
        "kernel":results["kernel"],"socket":results["socket"],"target_met":results["socket"]["criterion_met"],
        "exclusions":0,"retries":0,"mixed_platform_pooling":False}
