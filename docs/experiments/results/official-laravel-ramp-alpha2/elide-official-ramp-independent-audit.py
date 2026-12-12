import argparse,datetime as dt,gzip,hashlib,json,math,pathlib,statistics,subprocess

def moment(s):
 x=dt.datetime.fromisoformat(s.strip().replace('Z','+00:00'));assert x.tzinfo is not None;return x

def percentile(values,p):
 a=values;position=(len(a)-1)*p/100;lo=math.floor(position);hi=math.ceil(position)
 return a[lo]+(a[hi]-a[lo])*(position-lo) if a else None

def stream_hash(path):
 h=hashlib.sha256()
 with path.open('rb') as f:
  while b:=f.read(1048576):h.update(b)
 return h.hexdigest()

def audit_run(path):
 start=moment((path/'start-utc.txt').read_text());end=moment((path/'end-utc.txt').read_text());assert start<end
 raw=path/'samples.json.gz';raw=raw if raw.exists() else path/'samples.json'
 count=int((end-start).total_seconds()//10)
 windows=[{'index':i,'successful_requests':0,'http_failures':0,'failed_checks':0,'dropped_arrivals':0} for i in range(count)]
 totals={'successful_requests':0,'http_failures':0,'failed_checks':0,'dropped_arrivals':0,'http_5xx':0,'timeouts_error_code_1050':0}
 durations=[[] for _ in windows];whole_latencies=[];load_http_reqs=0;checks=0
 outside=0;metric_counts={};outside_detail={'early':{},'late':{}};status_hist={};check_groups={};drop_groups={}
 opener=gzip.open if raw.suffix=='.gz' else open
 with opener(raw,'rt') as f:
  for line in f:
   point=json.loads(line)
   if point.get('type')!='Point':continue
   metric=point['metric'];d=point['data'];tags=d.get('tags',{});t=moment(d['time']);v=d['value']
   assert isinstance(v,(int,float)) and math.isfinite(v),(metric,v)
   metric_counts[metric]=metric_counts.get(metric,0)+1
   if metric!='dropped_iterations' and tags.get('phase')!='load':continue
   i=math.floor((t-start).total_seconds()/10);w=windows[i] if 0<=i<count else None
   if w is None:
    side='early' if i<0 else 'late';slot=outside_detail[side];slot[metric]=slot.get(metric,0)+v if metric=='dropped_iterations' else slot.get(metric,0)+1
   if metric=='http_req_duration':
    assert v>=0;whole_latencies.append(v)
    if w is not None:durations[i].append(v)
   elif metric=='http_reqs':load_http_reqs+=v
   elif metric=='checks':
    assert v in (0,1);checks+=1;totals['failed_checks']+=int(v==0)
    group=tags.get('check','<absent>')+'|'+tags.get('scenario','<absent>');entry=check_groups.setdefault(group,{'total':0,'failed':0});entry['total']+=1;entry['failed']+=int(v==0)
    if w is not None:w['failed_checks']+=int(v==0)
   elif metric=='dropped_iterations':
    assert v>=0 and v==int(v);totals['dropped_arrivals']+=v
    group=tags.get('scenario','<absent>');drop_groups[group]=drop_groups.get(group,0)+v
    if w is not None:w['dropped_arrivals']+=v
   elif metric=='http_req_failed':
    assert v in (0,1);key='http_failures' if v else 'successful_requests';totals[key]+=1
    code=str(tags.get('status','<absent>'));status_hist[code]=status_hist.get(code,0)+1
    if w is not None:w[key]+=1
    else:outside+=1
    status=str(tags.get('status',''));totals['http_5xx']+=int(status.isdigit() and 500<=int(status)<=599);totals['timeouts_error_code_1050']+=int(str(tags.get('error_code',''))=='1050')
 assert load_http_reqs==totals['successful_requests']+totals['http_failures']==len(whole_latencies)
 assert count>=120 and windows
 eligible=[w for w in windows if w['http_failures']==0];winner=max(eligible,key=lambda w:(w['successful_requests'],-w['index']),default=None);selected=None
 if winner is not None:
  selected=dict(winner);vals=sorted(durations[winner['index']])
  assert len(vals)==winner['successful_requests']+winner['http_failures']
  selected.update(start_utc=(start+dt.timedelta(seconds=winner['index']*10)).isoformat(),end_utc=(start+dt.timedelta(seconds=(winner['index']+1)*10)).isoformat(),successful_rps=winner['successful_requests']/10,duration_samples_including_failures=len(vals),latency_ms_including_failures={f'p{p}':percentile(vals,p) for p in [50,95,99]})
 selection_context={'command_window_duration_seconds':(end-start).total_seconds(),'nominal_ramp_seconds':1200,'nominal_boundary_reference':'1200 seconds after recorded generator command start; setup is inside command wall time, so this anchor does not independently establish exact load-scenario start','selection_candidate_scope':'ALL complete 10-second command-anchored windows, including any completion/drain windows; unchanged frozen selection'}
 if selected is not None:
  begin=selected['index']*10;finish=begin+10
  selection_context.update(winner_start_elapsed_seconds=begin,winner_end_elapsed_seconds=finish,entirely_within_nominal_command_anchored_ramp=finish<=1200,window_phase_by_command_anchor='within_nominal_ramp' if finish<=1200 else ('completion_drain_after_nominal_ramp' if begin>=1200 else 'straddles_nominal_ramp_boundary'))
 whole_latencies.sort()
 inspect=json.loads((path/'generator-inspect.json').read_text())[0];assert inspect['State']['ExitCode']==0 and not inspect['State'].get('OOMKilled',False)
 launch=' '.join(inspect['Config'].get('Cmd',[]));assert '--env PROFILE=ramp' in launch and '--include-system-env-vars=false' in launch
 assert (path/'k6-version.txt').read_text().startswith('k6 v2.3.0')
 assert hashlib.sha256((path/'benchmark.js').read_bytes()).hexdigest()=='29e9c9deea8cf5d71d650011139c5f516e92e4a97418e78d97a6c0bcaa8c0ead'
 return {'run_directory':str(path.resolve()),'start_utc':start.isoformat(),'end_utc':end.isoformat(),'command_wall_seconds':(end-start).total_seconds(),'full_window_count':count,'whole_run':totals,'load_http_request_count':load_http_reqs,'load_check_count':checks,'outside_full_windows_http_outcomes':outside,'outside_full_windows_by_side_and_metric':outside_detail,'http_status_histogram':status_hist,'checks_by_name_and_scenario':check_groups,'dropped_arrivals_by_scenario':drop_groups,'selected_window':selected,'selection_context':selection_context,'whole_run_latency_ms_including_failures':{f'p{p}':percentile(whole_latencies,p) for p in [50,95,99]},'raw_sha256':stream_hash(raw),'metric_point_counts':metric_counts,'all_full_windows':windows}

def main():
 p=argparse.ArgumentParser();p.add_argument('root',type=pathlib.Path);p.add_argument('--summarizer',type=pathlib.Path,required=True);a=p.parse_args();root=a.root
 dirs=[root/'ramp-00-native',root/'ramp-00-elide'];results=[audit_run(d) for d in dirs]
 assert moment(results[0]['end_utc'])<moment(results[1]['start_utc'])
 reported=json.loads(subprocess.check_output(['python3',str(a.summarizer),'--profile','ramp',*[str(d) for d in dirs]],text=True))
 for own,given in zip(results,reported):
  for key in ['start_utc','end_utc','full_window_count','whole_run','selected_window']:assert own[key]==given[key],(key,own[key],given[key])
 metadata=root.parent if root.name.startswith('attempt-') else root
 manifest=json.loads((root/'protocol-manifest.json').read_text());runtime=json.loads((metadata/'runtime.json').read_text());seed=json.loads((metadata/'seed-counts.json').read_text())
 assert hashlib.sha256((root/'protocol-manifest.json').read_bytes()).hexdigest()=='cb43a2b3106baa5d2eb01dc57eea8df6acfcb3b3c46a9ee1e0ee49bfd015d568'
 overall=json.loads((root/'attempt-status.json').read_text());assert overall['state']=='completed' and overall['profile']=='ramp' and overall['pairs']==1
 assert [q['mode'] for q in overall['trials']]==['native','elide'] and all(q['state']=='completed' for q in overall['trials'])
 for f in ['prerun-freeze.json','postrun-freeze.json']:assert json.loads((root/f).read_text())['matches_frozen_protocol'] is True
 for directory,mode in zip(dirs,['native','elide']):
  status=json.loads((directory/'status.json').read_text());assert status['state']=='completed' and status['primary_verified'] is True and status['attach_exit_code']==status['workload_exit_code']==0 and status['oom_killed'] is False
  assert status['mode']==mode and status['profile']=='ramp' and status['pair']==0 and status['primary']['k6_exit_code']==0
  for n,h in status['primary']['sha256'].items():assert stream_hash(directory/n)==h,(mode,n)
  assert json.loads((directory/'postrun-freeze.json').read_text())['matches_frozen_protocol'] is True
  inspection=json.loads((directory/'generator-inspect.json').read_text())[0];assert inspection['HostConfig']['NanoCpus']==2000000000 and inspection['HostConfig']['Memory']==8589934592
  assert inspection['HostConfig']['LogConfig']=={'Type':'json-file','Config':{'max-size':'10m','max-file':'3'}}
  assert status['generator_logging']==inspection['HostConfig']['LogConfig']
  assert any(m.get('Destination')=='/results' and pathlib.Path(m['Source']).resolve()==directory.resolve() for m in inspection['Mounts'])
 expected_logging={'driver':'json-file','options':{'max-size':'10m','max-file':'3'}};assert manifest['docker_logging']['expected']==expected_logging
 for role,proof in manifest['docker_logging']['effective'].items():assert proof=={'Type':'json-file','Config':expected_logging['options']},role
 assert manifest['docker_resources']['NCPU']==5 and manifest['docker_resources']['MemTotal']==8393412608
 for n,h in manifest['harness_sha256'].items():assert hashlib.sha256((a.summarizer.parent/n).read_bytes()).hexdigest()==h,n
 assert runtime['octane']=='v2.24.0' and runtime['elide_reference']=='3f99156d3a6e47edd0acbfb06f3b88b0ccbc7020' and runtime['jit']=='disable' and runtime['max_requests']==500
 assert manifest['upstream_commit']=='820bd6cde24f4b7cd7d0956874f724309ea0cb3e' and manifest['workload_sha256']=='29e9c9deea8cf5d71d650011139c5f516e92e4a97418e78d97a6c0bcaa8c0ead'
 assert seed=={'authors':10,'chirps':200};assert runtime['php']=='8.5.13' and runtime['laravel']=='v13.42.0' and runtime['workers']==4
 assert runtime['elide']=='0.1.0-alpha.2' or runtime['elide']=='v0.1.0-alpha.2'
 for key in ['parity','preflight']:assert json.loads((metadata/(key+'.json')).read_text())['passed'] is True
 report={'auditor':'independent formal_audit','auditor_script_sha256':hashlib.sha256(pathlib.Path(__file__).read_bytes()).hexdigest(),'audited_at_utc':dt.datetime.now(dt.timezone.utc).isoformat(),'runs':results,'runtime':runtime,'manifest':manifest,'seed':seed,'independent_matches_public_summarizer':True,'durability_all_primary_sha256_and_status_checks_passed':True,'frozen_ramp_assumptions':{'profile':'ramp','nominal_start_rps':1,'nominal_end_rps':2000,'duration_seconds':1200,'nominal_integrated_arrivals_per_variant':1200600,'window_seconds':10,'eligibility':'zero HTTP failures only; failed response checks and dropped arrivals reported separately','tie_break':'earliest complete window','percentiles':'linear interpolation at (n-1)*p/100; includes failure durations','candidate_window_scope':'all full command-anchored windows including post-nominal completion/drain; no post-freeze exclusion','original_failed_steady_attempt_excluded':True,'later_valid_steady_pair_separate':True},'telemetry':{'availability':'UNAVAILABLE','reason':'Raw optional telemetry lacks per-sample timestamps; complete exact-window CPU/memory coverage cannot be established.'},'scope':'One native then Elide 20-minute 1-to-2000RPS ramp per variant on shared local Docker Orb VM, not Laravel Cloud. Observed highest successful completion count per full10s zero-HTTP-failure window follows official selection; failed response checks and drops remain separate. Highest successful completion-window RPS is not sustainable throughput or capacity. No confidence interval or causal conclusion from one ordered pair; shape/ID/gzip checks do not establish exact payload equality for every response.'}
 (root/'independent-ramp-audit.json').write_text(json.dumps(report,indent=2)+'\n');print(json.dumps({'audit':str(root/'independent-ramp-audit.json'),'runs':[{k:r[k] for k in ['run_directory','whole_run','selected_window','selection_context','load_http_request_count']} for r in results]},indent=2))
if __name__=='__main__':main()
