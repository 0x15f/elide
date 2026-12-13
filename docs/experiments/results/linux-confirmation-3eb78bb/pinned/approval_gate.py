"""Root approval polling only; no benchmark commands or artifact mutation."""
import base64, datetime, hashlib, json, re, time, urllib.error, urllib.parse, urllib.request
REPOSITORY = "0x15f/elide"
WORKFLOW_PATH = ".github/workflows/synthetic-confirmation-linux.yml"
WAIT_SECONDS = 1800
POLL_SECONDS = 15
class GateError(RuntimeError): pass
def require(ok, reason):
    if not ok: raise GateError(reason)
def sha(path): return hashlib.sha256(path.read_bytes()).hexdigest()
def parse_stamp(value):
    require(isinstance(value,str), "Approval timestamp missing")
    try: stamp = datetime.datetime.fromisoformat(value.replace("Z", "+00:00"))
    except ValueError as e: raise GateError("Invalid approval timestamp") from e
    require(stamp.tzinfo is not None, "Approval timestamp must have a timezone")
    return stamp
class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl): return None
class GitHub:
    """Only fixed GitHub API main-ref and immutable contents endpoints are used."""
    def __init__(self, token):
        self.token = token
        self.opener = urllib.request.build_opener(NoRedirect())
    def get(self, suffix, missing=False):
        request = urllib.request.Request("https://api.github.com/repos/"+REPOSITORY+suffix,
            headers={"Accept":"application/vnd.github+json","Authorization":"Bearer "+self.token,
                     "X-GitHub-Api-Version":"2022-11-28","User-Agent":"elide-confirmation-approval"})
        try:
            with self.opener.open(request, timeout=10) as response:
                raw=response.read(262145)
                require(len(raw)<=262144, "Approval API response is too large")
                return json.loads(raw)
        except urllib.error.HTTPError as e:
            if missing and e.code==404: return None
            raise GateError("Approval API HTTP status "+str(e.code)) from None
    def fetch(self, path):
        ref=self.get("/git/ref/heads/main")
        commit=ref.get("object",{}).get("sha","")
        require(re.fullmatch(r"[a-f0-9]{40}",commit) is not None,"Invalid main ref")
        item=self.get("/contents/"+urllib.parse.quote(path,safe="/")+"?ref="+commit,missing=True)
        if item is None: return None
        require(item.get("type")=="file" and item.get("encoding")=="base64", "Approval must be one contents file")
        try: raw=base64.b64decode("".join(item["content"].split()),validate=True)
        except (KeyError,ValueError) as e: raise GateError("Invalid approval contents") from e
        require(len(raw)<=16384, "Approval file is too large")
        blob=hashlib.sha1(b"blob "+str(len(raw)).encode()+b"\0"+raw).hexdigest()
        require(blob==item.get("sha"), "Approval Git blob hash mismatch")
        return {"raw":raw,"main_commit":commit,"blob_sha":blob}
    def close(self):
        self.token=None
        self.opener=None

def context(environ):
    require(environ.get("GITHUB_ACTIONS")=="true", "Formal prototype requires GitHub Actions")
    require(environ.get("GITHUB_REPOSITORY")==REPOSITORY, "Repository mismatch")
    require(environ.get("GITHUB_RUN_ATTEMPT")=="1", "A rerun is not a new preregistered attempt")
    run_id=environ.get("GITHUB_RUN_ID","")
    require(re.fullmatch(r"[1-9][0-9]*",run_id) is not None,"Invalid workflow run ID")
    workflow_sha=environ.get("GITHUB_WORKFLOW_SHA","")
    require(re.fullmatch(r"[a-f0-9]{40}",workflow_sha) is not None,"Executed workflow commit missing")
    workflow_ref=REPOSITORY+"/"+WORKFLOW_PATH+"@refs/heads/main"
    require(environ.get("GITHUB_WORKFLOW_REF")==workflow_ref,"Executed workflow ref is not reviewed public main")
    return {"repository":REPOSITORY,"run_id":run_id,"run_attempt":1,"workflow_sha":workflow_sha,"workflow_ref":workflow_ref}

def approval_path(ready, ctx):
    experiment=ready["experiment_id"]
    require(re.fullmatch(r"[a-z0-9][a-z0-9-]{5,63}",experiment) is not None,"Invalid experiment ID")
    return "benchmarks/confirmations/approvals/"+experiment+"/"+ctx["run_id"]+"-v1.json"

def validate(raw, ready, ready_sha, upload, ctx, now):
    try: data=json.loads(raw)
    except (ValueError,UnicodeError) as e: raise GateError("Approval is not valid JSON") from e
    require(isinstance(data,dict),"Approval is not an object")
    expected={"schema":1,"decision":"approve-one-execution","approval_version":1,
        "repository":ctx["repository"],"workflow_run_id":ctx["run_id"],"workflow_run_attempt":1,
        "experiment_id":ready["experiment_id"],"candidate_commit":ready["candidate_commit"],
        "preregistration_commit":ready["preregistration_commit"],"plan_sha256":ready["plan_sha256"],
        "ready_sha256":ready_sha,"runner_sha256":ready["runner_sha256"],
        "workflow_sha256":ready["workflow_sha256"],"prepared_artifact_id":upload["artifact_id"],
        "prepared_artifact_digest":upload["artifact_digest"],"executed_workflow_commit":ctx["workflow_sha"],"executed_workflow_ref":ctx["workflow_ref"],"genuine_executed_change_reviewed":True}
    for key,value in expected.items():
        require(type(data.get(key)) is type(value) and data.get(key)==value,"Approval binding mismatch: "+key)
    approved=parse_stamp(data.get("approved_at_utc"));expires=parse_stamp(data.get("expires_at_utc"))
    require(approved<=now<expires,"Approval is future-dated or expired")
    require(0<(expires-approved).total_seconds()<=WAIT_SECONDS,"Approval validity exceeds maximum")
    return data

def wait(ready_path, ready, initial_ready_sha, upload, ctx, client, output, monotonic=time.monotonic,
         sleep=time.sleep, utcnow=lambda:datetime.datetime.now(datetime.timezone.utc)):
    require(not output.exists(),"Approval record already exists")
    expected_path=approval_path(ready,ctx)
    deadline=monotonic()+WAIT_SECONDS
    polls=0
    while monotonic()<deadline:
        require(sha(ready_path)==initial_ready_sha,"Ready bytes changed while waiting")
        found=client.fetch(expected_path);polls+=1
        require(sha(ready_path)==initial_ready_sha,"Ready bytes changed during approval fetch")
        if found is not None:
            require(monotonic()<deadline,"Approval arrived after bounded wait")
            data=validate(found["raw"],ready,initial_ready_sha,upload,ctx,utcnow())
            record={"status":"ROOT-APPROVAL-VALIDATED","path":expected_path,
                "approval":data,"approval_bytes_sha256":hashlib.sha256(found["raw"]).hexdigest(),
                "public_main_commit":found["main_commit"],"public_blob_sha":found["blob_sha"],
                "polls":polls,"polling_ended_at_utc":utcnow().isoformat()}
            output.write_text(json.dumps(record,indent=2)+"\n")
            client.close()
            return record
        sleep(min(POLL_SECONDS,max(0,deadline-monotonic())))
    client.close()
    raise GateError("Bounded root approval wait expired; no measurement authorized")
