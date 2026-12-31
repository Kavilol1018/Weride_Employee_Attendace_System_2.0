<?php
// End of Day productivity form (staff) and Productivity Report (admin). Shown inside eod.php, and as the pop-up before Clock Out (?pop=1).
// Who can use it is set in eod_config.php; data goes through eod_api.php.
require_once 'db_connect.php';
require_once 'eod_config.php';
if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit();
}
$eod_access = eod_access($_SESSION['emp_id'] ?? '', $_SESSION['role'] ?? '');
if (!$eod_access) {
    http_response_code(403);
    exit('You do not have access to the End of Day form.');
}
if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
eod_ensure_tables($conn);
$eod_me = eod_me($conn, strtoupper($_SESSION['emp_id']));
$eod_conf = [
    'mode' => $eod_access === 'admin' ? 'admin' : (isset($_GET['pop']) ? 'pop' : 'form'),
    'name' => $eod_me['name'],
    'leader' => $eod_me['leader_name'] !== '' ? $eod_me['leader_name'] : 'Not assigned',
    'role' => strtolower($eod_me['role']),
    'today' => date('Y-m-d'),
    'minDate' => date('Y-m-d', strtotime('-14 days')),
    'csrf' => $_SESSION['csrf_token'],
    'day' => EOD_DAY_HOURS,
    'projects' => EOD_PROJECTS, 'shifts' => EOD_SHIFTS, 'statuses' => EOD_STATUSES, 'reasons' => EOD_REASONS,
];
session_write_close();
header('Cache-Control: no-store');
?>
<!DOCTYPE html>
<html lang="en" class="<?php echo (($_COOKIE['theme'] ?? '') === 'light') ? 'light' : ''; ?>">
<head>
<meta charset="utf-8">
<title>End of Day Productivity - WeRide</title>
<meta name="viewport" content="width=device-width,initial-scale=1"><link rel="icon" type="image/png" href="pic/logo_only.png">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Sora:wght@600;700&display=swap">
<style>
:root{color-scheme:dark;--bg:#050a14;--pane:#0b1424;--well:#101c31;--line:#22334f;--ink:#eaf2ff;--soft:#a3b4cf;--ice:#5ef0e0;--blue:#2f6bff;--red:#ff8a8a;--disp:Oxanium,"Segoe UI",system-ui,sans-serif}
*{box-sizing:border-box;min-width:0}
[hidden]{display:none!important}
body{margin:0;background:var(--bg);color:var(--ink);font:16px/1.55 Sora,"Segoe UI",system-ui,sans-serif;overflow-x:clip}
button,input,textarea{font:inherit;color:inherit}
button{cursor:pointer}
:focus-visible{outline:2px solid var(--ice);outline-offset:2px}
h1,h2{font-family:var(--disp);line-height:1.08;margin:0}
.rings{position:absolute;top:0;left:0;width:100%;height:1000px;pointer-events:none}
.top,main{position:relative;width:min(100% - 32px,1200px);margin-inline:auto}
.top{display:flex;flex-wrap:wrap;gap:16px;align-items:center;justify-content:space-between;padding:24px 0}
.top h1{font-size:clamp(26px,4vw,38px);font-weight:700}
nav{display:flex;background:var(--pane);border:1px solid var(--line);border-radius:12px;padding:4px}
nav button{min-height:44px;padding:0 18px;border:0;border-radius:9px;background:none;color:var(--soft);font-weight:600}
nav button[aria-pressed=true]{background:var(--blue);color:#fff}
@media(prefers-reduced-motion:reduce){*,*::before,*::after{animation:none!important;transition:none!important}}
</style>
<style>
html.light{color-scheme:light;--bg:#f1f5f9;--pane:#ffffff;--well:#ffffff;--up:#e2e8f0;--line:#cbd5e1;--ink:#0f172a;--soft:#475569;--ice:#0284c7;--red:#dc2626}
html.light body{background:radial-gradient(900px 420px at 85% -120px,#bfdbfe66,transparent 70%),radial-gradient(700px 380px at -10% 110%,#ddd6fe55,transparent 70%),#f1f5f9!important;color:#0f172a}
html.light .pane,html.light .side{background:#ffffff!important;box-shadow:0 0 0 1px #e2e8f0,0 10px 28px #0f172a12!important}
html.light nav{background:#ffffff;box-shadow:inset 0 0 0 1px #e2e8f0}html.light nav button{color:#475569}html.light nav button[aria-pressed=true]{color:#fff}
html.light .steps li{background:#ffffff!important;box-shadow:inset 0 0 0 1px #e2e8f0!important;color:#475569}html.light .steps b{background:#e2e8f0;color:#334155}
html.light .steps li.on{color:#fff;background:linear-gradient(135deg,#2563eb,#4f46e5)!important;box-shadow:0 8px 20px #2563eb33,inset 0 0 0 1px #3b82f6!important}html.light .steps li.on b{background:#fff!important;color:#1d4ed8!important}html.light .steps li.done{color:#047857}
html.light .ic{background:#dbeafe;color:#1d4ed8;box-shadow:inset 0 0 0 1px #bfdbfe}
html.light .f>label,html.light .f>.lab{color:#334155}html.light .help{color:#64748b}html.light .intro{color:#475569}
html.light .in,html.light .pick{background:#ffffff!important;border-color:#cbd5e1!important;color:#0f172a}
html.light .in::placeholder,html.light .ph{color:#94a3b8}
html.light .in.me{background:#f1f5f9!important;color:#0f172a}
html.light .pick::after{border-color:#64748b}
html.light .pop{background:#ffffff;border-color:#cbd5e1;box-shadow:0 18px 40px #0f172a22}html.light .pop input{border-color:#e2e8f0}
html.light .opts button.on,html.light .opts button:hover{background:#eff6ff}
html.light .chips button{background:#f8fafc!important;box-shadow:inset 0 0 0 1px #cbd5e1!important;color:#0f172a}
html.light .chips button[aria-pressed=true]{background:linear-gradient(135deg,#2563eb,#4f46e5)!important;color:#fff;box-shadow:0 8px 18px #2563eb33!important}
html.light .tiles small{color:#64748b}html.light .tiles [aria-pressed=true] small{color:#dbeafe}
html.light .btn{background:#ffffff!important;box-shadow:inset 0 0 0 1px #cbd5e1!important;color:#0f172a}
html.light .go.out:disabled{background:#e2e8f0!important;box-shadow:none!important;color:#64748b!important}
html.light .dial path{stroke:#e2e8f0}html.light .state{color:#334155}
html.light .acct{background:#f1f5f9}html.light .log li{border-color:#e2e8f0}
html.light .msg.ok{background:#ecfdf5;color:#065f46;box-shadow:inset 0 0 0 1px #a7f3d0}
html.light .err,html.light .req::after{color:#dc2626}html.light summary{color:#2563eb}html.light .otnote{color:#7c3aed}
html.light .tiles4 div{background:#f1f5f9}html.light .vsw{background:#f1f5f9;box-shadow:inset 0 0 0 1px #e2e8f0}html.light .vsw button{color:#475569}html.light .vsw button[aria-pressed=true]{color:#fff}
html.light th{color:#64748b}html.light th,html.light td{border-color:#e2e8f0}html.light .del{color:#dc2626}
html.light .pill.ok8{background:#d1fae5;color:#065f46}html.light .pill.low{background:#fef3c7;color:#92400e}html.light .pill.otp{background:#ede9fe;color:#6d28d9}
html.light .where{color:#64748b}
</style>
<script>
// Light or dark: the same as the WeRide page around this form (its Dark mode switch), and it follows the switch live.
(function(){var h=document.documentElement;function pb(){try{return parent!==window&&parent.document.body}catch(e){return null}}
function apply(){var b=pb(),dark;if(b)dark=b.classList.contains('dark-mode');else{var t=null;try{t=localStorage.getItem('theme')}catch(e){}dark=t?t==='dark':!/(^|;\s*)theme=light/.test(document.cookie)}h.classList.toggle('light',!dark)}
apply();var b=pb();if(b)new MutationObserver(apply).observe(b,{attributes:true,attributeFilter:['class']});else document.addEventListener('DOMContentLoaded',apply)})();
</script>
</head>
<body>
<svg class="rings" aria-hidden="true"><g id="rings" fill="none" stroke="#2f6bff"></g></svg>
<header class="top"><h1 id="ttl">End of Day Productivity</h1><nav><button id="navForm" aria-pressed="true">Form</button><button id="navResp" aria-pressed="false">Responses</button></nav></header>

<main id="formView">
<style>
#formView{display:grid;grid-template-columns:minmax(0,380px) minmax(0,1fr);gap:28px;padding-bottom:64px;align-items:start}
.side{position:sticky;top:20px;text-align:center}
.dial{display:block;width:min(100%,330px);margin:0 auto}
.dial path{stroke:#1b2a45;stroke-width:15;fill:none;transition:stroke .35s}
.dial .has{stroke:var(--ice)}.dial .next{stroke:var(--blue)}.dial.full .has{filter:drop-shadow(0 0 5px #5ef0e0aa)}
.dial text{fill:var(--ink);text-anchor:middle;font-family:var(--disp);font-weight:700;font-size:66px}
.dial .sub{font:400 15px Sora,"Segoe UI",sans-serif;fill:var(--soft)}
.state{margin:0 0 18px;min-height:1.55em}
.acct{background:var(--pane);border:1px solid var(--line);border-radius:14px;padding:14px 16px;text-align:left}
.acct span{color:var(--soft);font-size:14px;display:block}.acct b{font-weight:600;overflow-wrap:anywhere}
.log{list-style:none;margin:12px 0 0;padding:0;text-align:left}
.log li{display:flex;justify-content:space-between;gap:12px;padding:9px 16px;border-bottom:1px solid var(--line);font-size:15px}
.log b{font-family:var(--disp);white-space:nowrap}
.pane{background:var(--pane);border:1px solid var(--line);border-radius:20px;padding:28px;margin-bottom:20px}
.pane h2{font-size:23px;font-weight:600;margin-bottom:20px}
.intro{margin:0 0 20px;padding:0 0 0 20px;color:var(--soft)}
.f{margin-bottom:26px;position:relative}.f:last-child{margin-bottom:0}
.f>label,.f>.lab{display:block;font-weight:600}
.req::after{content:" *";color:var(--ice)}
.help{color:var(--soft);font-size:15px;margin:2px 0 10px}.help:empty{margin:0 0 8px}
.help ul{margin:0 0 10px;padding-left:18px}
.in,.pick{width:100%;min-height:50px;border:1px solid var(--line);border-radius:12px;padding:10px 14px;background:var(--well);text-align:left;transition:border-color .2s}
textarea.in{display:block;resize:vertical}
.in::placeholder,.ph{color:#8597b5;opacity:1}
.in:hover,.pick:hover,.pick[aria-expanded=true]{border-color:var(--ice)}
.pick{display:flex;align-items:center;justify-content:space-between;gap:8px}
.pick::after{content:"";width:9px;height:9px;border:solid var(--ice);border-width:0 2px 2px 0;transform:rotate(45deg) translate(-2px,-2px);flex:none}
.pop{position:absolute;z-index:5;left:0;right:0;margin-top:6px;background:#0f1b30;border:1px solid #38527c;border-radius:14px;box-shadow:0 18px 50px #000a;overflow:hidden}
.pop input{width:100%;min-height:48px;border:0;border-bottom:1px solid var(--line);padding:10px 14px;background:none;outline:0}
.opts{max-height:300px;overflow:auto;padding:6px}
.opts button{display:block;width:100%;min-height:44px;border:0;border-radius:9px;background:none;text-align:left;padding:8px 10px;overflow-wrap:anywhere}
.opts button.on,.opts button:hover{background:#1d3157}.opts .help{padding:8px 10px;margin:0}
.chips{display:flex;flex-wrap:wrap;gap:8px}
.chips button{min-height:46px;padding:8px 18px;border:1px solid var(--line);border-radius:12px;background:var(--well);font-weight:600;transition:background .2s,border-color .2s}
.chips button:hover{border-color:var(--ice)}
.chips button[aria-pressed=true]{background:var(--ice);border-color:var(--ice);color:#04211e}
.tiles{display:grid;grid-template-columns:repeat(auto-fill,minmax(132px,1fr))}
.tiles button{text-align:left;padding:10px 14px;min-height:72px;display:flex;flex-direction:column;justify-content:center}
.tiles b{font:600 19px/1.2 var(--disp)}.tiles small{font-size:13px;font-weight:400;color:var(--soft);line-height:1.35}
.tiles [aria-pressed=true] small{color:#04211e}
.quick{margin-top:8px}.quick button{min-height:44px;padding:6px 14px}
.three{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:18px;margin-bottom:26px}.three .f{margin:0}
details{margin-bottom:10px}summary{cursor:pointer;color:var(--ice);min-height:32px}
.err{color:var(--red);font-size:15px;margin:8px 0 0}
.bad .in,.bad .pick,.bad .chips button{border-color:var(--red)}
.go{width:100%;min-height:58px;border:0;border-radius:14px;background:var(--blue);color:#fff;font:700 20px var(--disp);transition:background .2s}
.go:hover{background:#1f58e6}.go:disabled{opacity:.6;cursor:default}
.msg{margin:14px 0 0;text-align:center}.ok{background:#0d3431;color:#a9fbf0;border-radius:12px;padding:12px 16px}
.where{color:var(--soft);font-size:14px;text-align:center}
@media(max-width:880px){#formView{grid-template-columns:minmax(0,1fr)}.side{position:static}.dial{width:240px}.pane{padding:22px 18px}}
</style>
<div class="popbar" id="popbar"><span class="pbi" aria-hidden="true"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 4h6v3H9zM7 5H5v16h14V5h-2M8 12l2.5 2.5L16 9"/></svg></span><div><h2>Before you clock out</h2><p>Fill in what you did today, one form per activity. Clock Out opens when your day adds up to 8 hours. Anything over 8 hours shows as OT.</p><button type="button" class="lnk" id="shortBtn">Can't make 8 hours today?</button><div id="shortBox" hidden><textarea class="in" id="shortWhy" rows="2" maxlength="500" placeholder="For example: half-day leave this afternoon" aria-label="Why you are clocking out before 8 hours"></textarea><button type="button" class="go out" id="shortGo">Clock Out with this reason</button><p class="err" id="shortErr" role="status"></p></div></div><button type="button" class="x" id="popx" aria-label="Close, stay clocked in">×</button></div><aside class="side">
<svg class="dial" id="dial" viewBox="0 0 330 290" role="img" aria-labelledby="filled dsub"><defs><linearGradient id="dgB" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#38bdf8"/><stop offset="1" stop-color="#6366f1"/></linearGradient><linearGradient id="dgG" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#34d399"/><stop offset="1" stop-color="#2dd4bf"/></linearGradient><linearGradient id="dgP" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#c084fc"/><stop offset="1" stop-color="#818cf8"/></linearGradient></defs><g id="segs"></g><text x="165" y="176" id="filled">0.00</text><text class="sub" x="165" y="206" id="dsub">of 8 hours filled</text></svg>
<p class="state" id="state"></p><button type="button" class="go out" id="clockout" disabled>Clock Out</button>
<div class="acct"><span>Signed in to WeRide Space as</span><b id="acct"></b></div>
<ul class="log" id="log"></ul>
</aside>
<form id="form" novalidate>
<ol class="steps" id="steps"><li data-s="1"><b>1</b>Who and when</li><li data-s="2"><b>2</b>What you worked on</li><li data-s="3"><b>3</b>Hours and output</li></ol><ul class="intro" data-only="1"><li>One project/activity per submission</li><li>Please fill in 30 mins before end of your shift</li></ul>
<section class="pane" data-step="1"><h2><span class="ic" aria-hidden="true"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2M12 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8"/></svg></span>Who and when</h2>
<div class="f" data-k="name"><span class="lab req" id="l-name">Respondent</span><div class="help">Filled in from your WeRide Space login</div><div class="in me" id="meBox"></div></div>
<div class="f" data-k="leader"><span class="lab req" id="l-leader">Group Leader</span><div class="help">Filled in from WeRide Space</div><div class="in me" id="leadBox"></div></div>
<div class="f" data-k="date"><label class="req" for="date">Date</label><div class="help"></div><input class="in" type="date" id="date"></div>
<div class="f" data-k="shift"><span class="lab req" id="l-shift">Work Shift</span><div class="help"></div></div>
<div class="stepnav"><span></span><button type="button" class="go nx" data-go="2">Next: what you worked on</button></div></section>
<section class="pane" data-step="2"><h2><span class="ic" aria-hidden="true"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 7h18v13H3zM8 7V4h8v3M3 12h18"/></svg></span>What you worked on</h2>
<div class="f" data-k="project"><span class="lab" id="l-project">Project ID</span><div class="help">For others/non production related, pick Blank. Submit separately if you're working on multiple projects.</div></div>
<div class="f" data-k="status"><span class="lab" id="l-status">Work Status</span><div class="help">If you picked Blank, this is set to Non Production for you</div></div>
<div class="f" data-k="reason"><span class="lab" id="l-reason">For Non Production, select relevant status from below</span><div class="help"></div></div>
<div class="stepnav"><button type="button" class="btn bk" data-go="1">Back</button><button type="button" class="go nx" data-go="3">Next: hours</button></div></section>
<section class="pane" data-step="3"><h2><span class="ic" aria-hidden="true"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20zM12 6v6l4 2"/></svg></span>Hours and output</h2>
<div class="f" data-k="hours"><label class="req" for="hours">Work Hours</label><div class="help">This should be 8 unless there are non-production activities or half day leave. Anything over 8 hours in the day counts as OT.
<details><summary>How to split your hours</summary><ul><li>For meetings/other activities/prayers, submit separately for each one with approximate hours, and pick Blank for project ID</li><li>Break time is already included so no need to submit</li><li>Use hour format: 30 mins is 30 ÷ 60 = 0.5 hour</li><li>Example with a meeting: one form for Label/Audit at 6 hours, one for Non Production, Meeting at 2 hours. Total 8 hours</li></ul></details></div>
<input class="in" id="hours" inputmode="decimal" autocomplete="off" placeholder="Type here"><div class="chips quick" id="quick"></div><p class="otnote" id="otnote"></p></div>
<div class="three" id="out">
<div class="f" data-k="boxes"><label for="boxes">Total Boxes</label><div class="help">New label + modified</div><input class="in" id="boxes" inputmode="numeric" autocomplete="off" placeholder="If relevant"></div>
<div class="f" data-k="tasks"><label for="tasks">Total Tasks</label><div class="help">Tasks/episodes, new label + modified, without skipped/pending</div><input class="in" id="tasks" inputmode="numeric" autocomplete="off" placeholder="If relevant"></div>
<div class="f" data-k="frames"><label for="frames">Total Frames</label><div class="help">New label + modified, without skipped/pending</div><input class="in" id="frames" inputmode="numeric" autocomplete="off" placeholder="If relevant"></div>
</div>
<div class="f" data-k="remarks"><label for="remarks">Remarks</label><div class="help">If you will not be getting 8 hours today, need to submit a link for productivity, or want to note something. Ignore if irrelevant</div><textarea class="in" id="remarks" rows="2" maxlength="2000" placeholder="Type here"></textarea></div>
</section>
<div class="stepnav last"><button type="button" class="btn bk" data-go="2">Back</button><button class="go" id="submit">Submit</button></div>
<p class="msg" id="msg" role="status"></p>
<p class="where" id="where">Saved to WeRide Space.</p>
</form>
</main>

<main id="respView" hidden>
<style>
#respView{padding-bottom:64px}
.tools{display:flex;flex-wrap:wrap;gap:12px;align-items:end;margin-bottom:20px}
.tools label{font-weight:600;font-size:15px;flex:1 1 160px}.tools .in{display:block;margin-top:4px;font-weight:400}
.btn{min-height:50px;border:1px solid var(--line);background:var(--well);border-radius:12px;padding:0 18px;font-weight:600}.btn:hover{border-color:var(--ice)}
.sum{font:600 22px/1.3 var(--disp);margin:0 0 16px}
.scroll{overflow-x:auto}
table{border-collapse:collapse;width:100%;font-size:15px}
th,td{text-align:left;padding:12px 14px 12px 0;border-bottom:1px solid var(--line);vertical-align:top;white-space:nowrap}
th{color:var(--soft)}.n{text-align:right;font-variant-numeric:tabular-nums}
.name{min-width:150px}td.r{min-width:150px}td.name,td.r{white-space:normal;overflow-wrap:anywhere}
.del{border:0;background:none;color:var(--red);min-height:36px;padding:0 8px;font-weight:600}
</style>
<section class="pane">
<div class="tiles4" id="tiles4"></div><div class="vsw" id="vsw"><button type="button" data-v="rows" aria-pressed="true">All submissions</button><button type="button" data-v="days" aria-pressed="false">Daily total per person</button></div><div class="tools"><label>From<input class="in" type="date" id="from"></label><label>To<input class="in" type="date" id="to"></label><label>Name or leader<input class="in" id="q" placeholder="Search" autocomplete="off"></label><label class="adm">Group leader<select class="in" id="fLeader"></select></label><label class="adm">Project<select class="in" id="fProject"></select></label><label class="adm">Work status<select class="in" id="fStatus"></select></label><button class="btn adm" id="copy">Copy for spreadsheet</button><button class="btn go2 adm" id="csv">Download CSV</button><button class="btn adm" id="clr">Clear filters</button></div>
<p class="sum" id="sum" role="status"></p>
<div class="scroll"><table id="tbl"></table></div>
</section>
</main>

<style>
/* WeRide new design skin */
.top h1{display:block!important}
.top{padding:22px 110px 18px 30px!important}main{width:calc(100% - 40px)!important;max-width:none!important}@media(max-width:880px){main{width:calc(100% - 8px)!important}}body.pop .top{display:none!important}
#formView,#respView{padding-left:14px;padding-right:14px}
@media(max-width:880px){.top{padding:14px 100px 12px 12px!important}.top h1{font-size:22px!important}#formView,#respView{padding-left:0;padding-right:0}}
body.admin .top{display:flex!important}body.admin nav{display:none}
.lnk{border:0;background:none;color:#93c5fd;font-weight:600;padding:8px 0 0;min-height:36px;text-decoration:underline;text-underline-offset:3px}
#shortBox{margin-top:10px}#shortBox textarea{margin-bottom:10px}#shortBox .go{width:100%}

.top{padding:4px 0 18px;justify-content:flex-start}.top h1{display:none}
.top,main{width:min(100% - 8px,1200px)}
.in.me{display:flex;align-items:center;font-weight:600;color:#f8fafc;background:#1e293b;border-color:#1e293b}
.in.me::before{content:"";width:9px;height:9px;border-radius:9px;background:#6ee7b7;margin-right:10px;box-shadow:0 0 8px #6ee7b7}
select.in{appearance:none;background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%23a3b1c6' stroke-width='2'%3E%3Cpath d='M6 9l6 6 6-6'/%3E%3C/svg%3E");background-repeat:no-repeat;background-position:right 12px center;background-size:16px;padding-right:36px}
.otnote{color:#d8b4fe;font-size:14px;font-weight:600;margin:10px 0 0}.otnote:empty{display:none}
.dial.full.ot .has{stroke:#c084fc;filter:drop-shadow(0 0 8px #c084fc99)}
.pill.otp{background:#3b0764;color:#d8b4fe}
.go.out{background:#dc2626;margin:0 0 16px;font-size:17px;min-height:52px}.go.out:hover{background:#b91c1c}.go.out:disabled{background:#1e293b;color:#a3b1c6;opacity:1}
#clockout,.popbar{display:none}
body.pop #clockout{display:block}
body.pop .popbar{display:flex;grid-column:1/-1;gap:16px;align-items:flex-start;justify-content:space-between;background:#1e293b;border-radius:20px;padding:18px 20px}
.popbar h2{font:700 22px var(--disp);margin:0 0 4px}.popbar p{margin:0;color:#cbd5e1}
.popbar .x{flex:none;width:44px;height:44px;border:0;border-radius:99px;background:#0b1120;color:#f8fafc;font-size:24px;line-height:1}
body.pop .top,body.pop .where{display:none}
body.pop{padding-top:16px}
.steps{list-style:none;display:flex;gap:8px;margin:0 0 16px;padding:0;counter-reset:x}
.steps li{flex:1;display:flex;align-items:center;gap:10px;padding:10px 14px;border-radius:16px;background:#111c2e;box-shadow:inset 0 0 0 1px #1e293b;color:var(--soft);font-weight:600;font-size:14px;cursor:pointer}
.steps b{flex:none;width:26px;height:26px;border-radius:99px;display:grid;place-items:center;background:#1e293b;color:#cbd5e1;font-size:13px}
.steps li.on{color:#fff;box-shadow:inset 0 0 0 1px #2563eb}.steps li.on b{background:#2563eb;color:#fff}.steps li.done b{background:#064e3b;color:#6ee7b7}
#form .pane{display:none;margin-bottom:12px}#form[data-at="1"] [data-step="1"],#form[data-at="2"] [data-step="2"],#form[data-at="3"] [data-step="3"]{display:block}
#form:not([data-at="1"]) [data-only="1"]{display:none}
#form:not([data-at="3"]) .stepnav.last{display:none}
.stepnav{display:flex;gap:12px;justify-content:space-between;align-items:center;margin-top:24px}.stepnav .go{width:auto;flex:1;max-width:340px;margin-left:auto;font-size:17px;min-height:52px}.stepnav .btn{min-width:110px}
.stepnav.last{margin-top:0}.stepnav.last .go{max-width:none}
@media(max-width:600px){.steps li{font-size:0;justify-content:center;padding:8px}.steps b{font-size:13px}}
body.pop #formView{gap:20px}body.pop .side{padding:18px}body.pop .dial{width:min(100%,240px)}body.pop .state{margin-bottom:12px}
@media(max-width:880px){body.pop .dial{width:112px}body.pop .side{padding:10px 16px!important;display:grid;grid-template-columns:112px 1fr;gap:4px 14px;align-items:center;text-align:left}body.pop .side .dial{grid-row:span 3}body.pop .side .acct,body.pop .side .log{grid-column:1/-1}body.pop #clockout{margin:0;min-height:46px;font-size:15px}body.pop .state{margin:0 0 6px!important;min-height:0}body.pop .popbar{padding:10px 14px!important}body.pop .popbar p{font-size:13px}body.pop .steps{margin-bottom:10px}body.pop #formView{gap:12px!important}}
html{height:auto;overflow-y:auto}
/* ---- polish ---- */
body{background:radial-gradient(900px 420px at 85% -120px,#1e3a8a33,transparent 70%),radial-gradient(700px 380px at -10% 110%,#4c1d9522,transparent 70%),#0b1120;background-attachment:fixed}
.pane,.side{background:linear-gradient(180deg,#131f35,#0f192c)!important;box-shadow:inset 0 0 0 1px #ffffff12,0 12px 30px #0006!important}
#form .pane h2{display:flex;align-items:center;gap:12px;font-size:19px;letter-spacing:-.01em}
.ic{width:36px;height:36px;flex:none;border-radius:12px;display:grid;place-items:center;color:#bfdbfe;background:linear-gradient(135deg,#2563eb55,#6366f133);box-shadow:inset 0 0 0 1px #60a5fa44}
.popbar{background:linear-gradient(120deg,#1d4ed8,#4f46e5 60%,#7c3aed)!important;box-shadow:0 14px 34px #1d4ed844;color:#fff}
.popbar p{color:#dbeafe!important}.popbar .lnk{color:#fff}.popbar .x{background:#ffffff22!important;box-shadow:inset 0 0 0 1px #ffffff33}.popbar .x:hover{background:#ffffff33!important}
.pbi{width:44px;height:44px;flex:none;border-radius:14px;display:grid;place-items:center;background:#ffffff22;box-shadow:inset 0 0 0 1px #ffffff33;color:#fff}
body.pop .popbar{gap:14px!important;align-items:center}
.dial path{stroke:#1e293b}.dial .has{stroke:url(#dgB)!important;filter:drop-shadow(0 0 6px #38bdf855)!important}.dial .next{stroke:#2563eb88!important}
.dial.full .has{stroke:url(#dgG)!important;filter:drop-shadow(0 0 8px #34d39977)!important}.dial.full.ot .has{stroke:url(#dgP)!important;filter:drop-shadow(0 0 8px #c084fc77)!important}
.state{font-weight:600;color:#cbd5e1}
.steps{position:relative}
.steps li{background:#0f192c!important;box-shadow:inset 0 0 0 1px #ffffff12!important;transition:box-shadow .2s,background .2s}
.steps li:hover{box-shadow:inset 0 0 0 1px #60a5fa66!important}
.steps li.on{background:linear-gradient(135deg,#1e40af,#3730a3)!important;box-shadow:0 8px 20px #1d4ed844,inset 0 0 0 1px #60a5fa88!important}
.steps li.on b{background:#fff!important;color:#1e40af!important}.steps li.done{color:#a7f3d0}.steps li.done b{background:#059669!important;color:#fff!important}
.f>label,.f>.lab{font-size:13px;letter-spacing:.02em;text-transform:uppercase;color:#cbd5e1}
.help{color:#8fa3bf}
.in,.pick{background:#0a1322!important;border:1px solid #ffffff14!important;border-radius:14px!important;transition:border-color .15s,box-shadow .15s}
.in:focus,.pick[aria-expanded=true],.in:hover,.pick:hover{border-color:#3b82f6!important;box-shadow:0 0 0 4px #3b82f622}
.in.me{background:#16233b!important;border-color:transparent!important;gap:10px}.in.me::before{display:none}
.av{width:30px;height:30px;flex:none;border-radius:99px;display:grid;place-items:center;font-size:12px;font-weight:700;color:#fff;background:linear-gradient(135deg,#38bdf8,#6366f1)}
.chips button{background:#16233b!important;box-shadow:inset 0 0 0 1px #ffffff12!important;transition:transform .12s,box-shadow .15s,background .15s}
.chips button:hover{transform:translateY(-1px);box-shadow:inset 0 0 0 1px #60a5fa88!important}
.chips button[aria-pressed=true]{background:linear-gradient(135deg,#2563eb,#4f46e5)!important;box-shadow:0 8px 18px #2563eb44!important;color:#fff}
.tiles button{position:relative;min-height:78px}
.tiles button[aria-pressed=true]::after{content:"";position:absolute;top:10px;right:10px;width:18px;height:18px;border-radius:99px;background:#fff url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%232563eb' stroke-width='3.5' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M5 12l5 5L20 7'/%3E%3C/svg%3E") center/12px no-repeat}
.go{background:linear-gradient(135deg,#2563eb,#4f46e5)!important;box-shadow:0 10px 24px #2563eb44;transition:transform .12s,box-shadow .15s,filter .15s}
.go:hover{filter:brightness(1.08);transform:translateY(-1px)}
.go.out{background:linear-gradient(135deg,#ef4444,#dc2626)!important;box-shadow:0 10px 24px #dc262644}
.go.out:disabled{background:#16233b!important;box-shadow:inset 0 0 0 1px #ffffff12!important;color:#8fa3bf!important;transform:none;filter:none}
.btn{background:#16233b!important;box-shadow:inset 0 0 0 1px #ffffff14!important}
.quick button{min-width:52px}
.log li{border-color:#ffffff10}
.msg.ok{background:linear-gradient(135deg,#064e3b,#065f46);box-shadow:inset 0 0 0 1px #34d39955}
@media(max-width:880px){.side{padding:12px 16px!important;display:grid;grid-template-columns:112px 1fr;gap:4px 14px;align-items:center;text-align:left}.side .dial{width:112px!important;grid-row:span 2}.side .acct{display:none}.side .log{grid-column:1/-1}.state{margin:0!important;min-height:0}}
body{min-height:100%;overflow-y:visible}
#form .pane{padding:22px 24px}#form .pane h2{margin-bottom:14px}#form .f{margin-bottom:18px}
#form[data-at="1"] [data-step="1"]{display:grid;grid-template-columns:1fr 1fr;gap:0 18px}#form [data-step="1"]>h2,#form [data-step="1"]>.stepnav{grid-column:1/-1}
#form .three{margin-bottom:18px}#form .three .help{font-size:13px;min-height:2.7em}
body.pop .popbar{padding:12px 18px;align-items:center}body.pop .popbar h2{font-size:19px;margin:0}body.pop .popbar p{font-size:14px}body.pop .popbar .lnk{padding-top:2px;min-height:30px}
body.pop [data-only="1"]{display:none!important}body.pop .side .acct{display:none}body.pop .side{padding:16px}body.pop .dial{width:min(100%,220px)}
@media(max-width:700px){#form[data-at="1"] [data-step="1"]{grid-template-columns:1fr}}
.tiles4{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px;margin-bottom:18px}
.tiles4 div{background:#1e293b;border-radius:18px;padding:14px 16px}.tiles4 span{display:block;color:var(--soft);font-size:13px}.tiles4 b{font:700 26px/1.2 var(--disp)}
.vsw{display:inline-flex;background:#0b1426;border-radius:14px;padding:4px;margin-bottom:16px;box-shadow:inset 0 0 0 1px var(--line)}
.vsw button{min-height:40px;padding:0 16px;border:0;border-radius:10px;background:none;color:var(--soft);font-weight:600}.vsw button[aria-pressed=true]{background:var(--blue);color:#fff}
.go2{background:var(--blue);box-shadow:none;color:#fff}.go2:hover{background:#1d4ed8;box-shadow:none}
.pill{display:inline-block;padding:3px 10px;border-radius:999px;font-size:13px;font-weight:600}.pill.ok8{background:#064e3b;color:#6ee7b7}.pill.low{background:#451a03;color:#fbbf24}.pill.over{background:#450a0a;color:#fca5a5}
body:not(.admin) .adm,body:not(.admin) .tiles4,body:not(.admin) .vsw{display:none!important}
body.admin .top{display:none}

:root{--bg:#0b1120;--pane:#111c2e;--well:#0b1426;--up:#1e293b;--line:#24324a;--ink:#f8fafc;--soft:#a3b1c6;--ice:#38bdf8;--blue:#2563eb;--red:#fca5a5;--disp:Sora,Inter,sans-serif}
body{font:15px/1.55 Inter,"Segoe UI",system-ui,sans-serif;background:var(--bg)}
.rings{display:none}
.top{padding:28px 0 20px}
.top h1{font:700 clamp(26px,3.4vw,34px)/1.1 var(--disp);letter-spacing:-.01em}
nav{background:var(--pane);border:0;box-shadow:inset 0 0 0 1px var(--up);border-radius:16px;padding:5px}
nav button{border-radius:12px;color:var(--soft)}
nav button[aria-pressed=true]{background:var(--blue);color:#fff}
.side{background:var(--pane);border-radius:24px;padding:26px 22px 22px;box-shadow:inset 0 0 0 1px var(--up)}
.dial path{stroke:var(--up);stroke-linecap:round}
.dial .has{stroke:#38bdf8;filter:drop-shadow(0 0 6px #38bdf866)}
.dial .next{stroke:#2563eb}
.dial.full .has{stroke:#6ee7b7;filter:drop-shadow(0 0 8px #6ee7b799)}
.dial text{font:700 62px var(--disp)}
.dial .sub{font:500 14px Inter,sans-serif}
.state{color:var(--soft);font-weight:500}
.acct{background:var(--up);border:0;border-radius:16px}
.log li{border-color:var(--up)}
.log b{font-family:var(--disp)}
.pane{border:0;box-shadow:inset 0 0 0 1px var(--up);border-radius:24px}
.pane h2{font:700 20px var(--disp);margin-bottom:18px}
.req::after{color:#f87171}
.f>label,.f>.lab{font-weight:700;font-size:14px;margin-bottom:2px}
.help{font-size:14px}
.in,.pick{border:1px solid var(--line);border-radius:14px;background:var(--well);min-height:48px}
.in:hover,.pick:hover,.pick[aria-expanded=true],.in:focus{border-color:var(--blue);outline:0}
.pick::after{border-color:var(--soft)}
.pop{background:var(--pane);border:1px solid var(--line);border-radius:16px;box-shadow:0 24px 60px #000b}
.opts button.on,.opts button:hover{background:var(--up)}
.chips button{border:0;box-shadow:inset 0 0 0 1px var(--line);background:var(--up);border-radius:14px;color:#e2e8f0}
.chips button:hover{box-shadow:inset 0 0 0 1px var(--blue)}
.chips button[aria-pressed=true]{background:var(--blue);color:#fff;box-shadow:none}
.tiles b{font:700 18px/1.2 var(--disp)}
.tiles [aria-pressed=true] small{color:#dbeafe}
summary{color:var(--ice);font-weight:600}
.bad .in,.bad .pick{border-color:#f87171}.bad .chips button{box-shadow:inset 0 0 0 1px #f87171}
.err{color:var(--red)}
.go{border-radius:16px;background:var(--blue);font:700 18px var(--disp);min-height:56px}
.go:hover{background:#1d4ed8}
.ok{background:#064e3b;color:#a7f3d0;border-radius:14px}
.btn{border:0;box-shadow:inset 0 0 0 1px var(--line);background:var(--up);border-radius:14px}
.btn:hover{box-shadow:inset 0 0 0 1px var(--blue)}
.sum{font:700 20px/1.3 var(--disp)}
th{font-size:13px;font-weight:600;color:var(--soft)}
th,td{border-color:var(--up)}
.del{color:#f87171}

@media(max-width:600px){
html:has(body.pop){scrollbar-width:none}body.pop::-webkit-scrollbar{width:0;height:0}
body.pop{padding-top:6px!important}body.pop main{width:calc(100% - 4px)!important}
body.pop #formView{gap:10px!important}
body.pop .popbar{position:relative;display:block!important;padding:14px 54px 14px 16px!important;border-radius:18px!important}
body.pop .popbar .pbi{display:none!important}
body.pop .popbar h2{font-size:17px!important;margin:0 0 3px!important}
body.pop .popbar p{font-size:12.5px!important;line-height:1.45}
body.pop .popbar .x{position:absolute;top:10px;right:10px;width:34px!important;height:34px!important;font-size:20px!important}
body.pop .side{grid-template-columns:76px 1fr!important;gap:10px 12px!important;padding:12px 14px!important;border-radius:18px!important}
body.pop .side .dial{width:76px!important;grid-row:auto!important}
body.pop .state{font-size:15px!important;font-weight:700;line-height:1.3}
body.pop #clockout{grid-column:1/-1;width:100%;min-height:44px!important;font-size:14px!important;margin:0!important}
body.pop .steps{gap:6px!important}
body.pop .steps li{flex:1;padding:7px!important;border-radius:14px!important}
body.pop .steps li.on{flex:2.6;font-size:13px!important;justify-content:flex-start;gap:8px}
body.pop .pane{padding:16px 14px!important;border-radius:18px!important}
}
</style>
<script>
{
// ---------- Settings from the server (eod_config.php) ----------
const CONF=<?php echo json_encode($eod_conf, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
// ---------- Lists ----------
const NAMES=[];
const LISTS={
 name:NAMES,
 leader:[],
 project:['Blank',...CONF.projects],
 shift:CONF.shifts,
 status:CONF.statuses,
 reason:CONF.reasons
};
const ABOUT={'Blank':'No project ID / non production','1684':'2D crown (traffic light)','1825':'Requirement 5120/5395','1792':'Requirement 5146','573':'Requirement 4477','1938':'Egocentric Data','2016':'T1'};
const DAY=CONF.day, DROPS=['status','reason'], CHIPS=['project','shift'];
const LABELS={name:'your name',leader:'your group leader',date:'a date',shift:'a work shift'};
const TEXT=['date','hours','boxes','tasks','frames','remarks'];

const $=i=>document.getElementById(i), box=k=>document.querySelector(`[data-k=${k}]`);
const pad=n=>String(n).padStart(2,'0');
const today=()=>{const d=new Date;return `${d.getFullYear()}-${pad(d.getMonth()+1)}-${pad(d.getDate())}`};
const el=(t,c,x)=>{const e=document.createElement(t);if(c)e.className=c;if(x!=null)e.textContent=x;return e};
const num=x=>x.trim().replace(',','.');

// ---------- WeRide Space: who is signed in (from the server) ----------
const ADMIN=CONF.mode==='admin',POP=CONF.mode==='pop',ME=CONF.name,ROLE=CONF.role,LEAD=CONF.leader,DATE0=CONF.today;
const f1=t=>{const r=Math.round(t*100)/100;return Math.round(r*10)===r*10?r.toFixed(1):r.toFixed(2)};
const tell=m=>{if(parent!==window)parent.postMessage({eod:m},location.origin)};
const API=(a,q,body)=>fetch('eod_api.php?action='+a+(q||''),body?{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-CSRF-Token':CONF.csrf},body:JSON.stringify(body)}:{credentials:'same-origin',cache:'no-store'})
  .then(async r=>{const j=await r.json().catch(()=>({error:'The server did not answer. Please try again.'}));if(!r.ok||j.error)throw new Error(j.error||('Error '+r.status));return j});
let SHORT=[];
// ---------- Storage (sample, in this page only) ----------
const LOCAL=true, KEY='eod-entries';
const disk=()=>{const t=localStorage.getItem(KEY);return t?JSON.parse(t):[]};
const localStore={
  mine:async()=>disk(), all:async()=>disk(),
  add:async r=>{const a=disk();a.push(r);localStorage.setItem(KEY,JSON.stringify(a))},
  del:async r=>localStorage.setItem(KEY,JSON.stringify(disk().filter(x=>x.id!==r.id)))
};
function sharedStore(db,uid){
  const read=async u=>(await db.collection(`submissions/${u}/entries`).get()).docs.map(d=>({...d.data(),id:d.id,uid:u}));
  return{
    mine:()=>read(uid),
    all:async()=>{let ids=[uid];try{ids=[...new Set([uid,...(await db.collection('submissions').get()).docs.map(d=>d.id)])]}catch{}return(await Promise.all(ids.map(read))).flat()},
    add:async r=>{const {id,uid:_,...row}=r;await db.doc('submissions/'+uid).set({name:r.name,at:r.at});await db.doc(`submissions/${uid}/entries/${id}`).set(row)},
    del:r=>db.doc(`submissions/${r.uid}/entries/${r.id}`).delete()
  };
}

let s={name:ME,leader:LEAD,project:'',shift:'',status:'',reason:'',date:DATE0,hours:'',boxes:'',tasks:'',frames:'',remarks:''};
let store={mine:async()=>ADMIN?[]:(await API('mine')).rows,all:async()=>{if(!ADMIN)return (await API('mine')).rows;const j=await API('report');SHORT=j.short||[];LISTS.leader=[...new Set([...(j.leaders||[]),...j.rows.map(r=>r.leader).filter(Boolean)])].sort();const keep=$('fLeader').value;fillSel('fLeader','All group leaders',LISTS.leader);$('fLeader').value=keep;return j.rows},add:async r=>(await API('add','',r)).row,del:async r=>API('del','',{id:r.id})}, uid='me', ready=true, mine=[], open=null;

// ---------- Drawn parts ----------
$('rings').innerHTML=[230,340,470,620,790,980,1190].map((r,i)=>`<circle r="${r}" stroke-opacity="${(.5-i*.06).toFixed(2)}" stroke-width="2" stroke-linecap="round" stroke-dasharray="${i%2?'1 13':'1 8'}"/>`).join('');
const aim=()=>{if($('formView').hidden)return;const d=$('dial').getBoundingClientRect();$('rings').setAttribute('transform',`translate(${d.left+d.width/2} ${d.top+scrollY+d.height*.56})`)};
const SEG=16,at=(a,r=135)=>[165+r*Math.sin(a),160-r*Math.cos(a)].map(n=>n.toFixed(1)).join(' ');
$('segs').innerHTML=Array.from({length:SEG},(_,i)=>{const w=4.5/SEG,a=-2.25+i*w+.03,b=a+w-.06;return `<path d="M${at(a)}A135 135 0 0 1 ${at(b)}"/>`}).join('');

// ---------- Choices ----------
function choose(k,v){s[k]=v;if(k==='project'&&v==='Blank'){s.status='Non Production'}fault(k);if(k==='name'||k==='leader')remember();paint()}
for(const k of CHIPS){
  const g=el('div','chips'+(k==='project'?' tiles':''));g.setAttribute('role','group');g.setAttribute('aria-labelledby','l-'+k);
  for(const v of LISTS[k]){const b=el('button');b.type='button';b.dataset.v=v;if(k==='project'){b.append(el('b','',v));if(ABOUT[v])b.append(el('small','',ABOUT[v]))}else b.textContent=v;b.onclick=()=>choose(k,s[k]===v?'':v);g.append(b)}
  box(k).append(g);
}
for(const h of['0.5','1','2','6','8']){const b=el('button','',h);b.type='button';b.setAttribute('aria-label',h+' hours');b.onclick=()=>choose('hours',h);$('quick').append(b)}
for(const k of DROPS){
  const b=el('button','pick');b.type='button';b.id='p-'+k;b.setAttribute('aria-haspopup','listbox');b.setAttribute('aria-expanded','false');b.setAttribute('aria-labelledby',`l-${k} p-${k}`);
  b.onclick=()=>open&&open.k===k?close():show(k);box(k).append(b);
}
function close(focus){if(!open)return;const {k,pop}=open;open=null;pop.remove();$('p-'+k).setAttribute('aria-expanded','false');if(focus)$('p-'+k).focus()}
function show(k){
  close();
  const pop=el('div','pop'),inp=el('input'),ul=el('div','opts');inp.placeholder='Search';inp.setAttribute('aria-label','Search options');ul.setAttribute('role','listbox');
  let hits=[],i=0;
  const mark=()=>[...ul.children].forEach((c,n)=>{c.classList.toggle('on',n===i&&hits.length>0);if(n===i)c.scrollIntoView({block:'nearest'})});
  const take=v=>{close(true);choose(k,v)};
  const list=()=>{
    const q=inp.value.trim().toLowerCase();hits=LISTS[k].filter(v=>v.toLowerCase().includes(q));if(!q&&s[k])hits=['',...hits];i=q?0:Math.max(0,hits.indexOf(s[k]));
    ul.replaceChildren(...hits.map(v=>{const o=el('button',v?'':'ph',v||'Clear');o.type='button';o.tabIndex=-1;o.setAttribute('role','option');o.setAttribute('aria-selected',v===s[k]);o.onclick=()=>take(v);return o}));
    if(!hits.length)ul.append(el('p','help','No match'));mark();
  };
  inp.oninput=list;
  inp.onkeydown=e=>{
    if(e.key==='ArrowDown'||e.key==='ArrowUp'){e.preventDefault();i=Math.max(0,Math.min(hits.length-1,i+(e.key==='ArrowDown'?1:-1)));mark()}
    else if(e.key==='Enter'){e.preventDefault();if(hits.length)take(hits[i])}
    else if(e.key==='Escape'){e.preventDefault();close(true)}
    else if(e.key==='Tab')close();
  };
  pop.append(inp,ul);box(k).append(pop);open={k,pop};$('p-'+k).setAttribute('aria-expanded','true');list();inp.focus({preventScroll:true});
}
addEventListener('pointerdown',e=>{if(open&&!box(open.k).contains(e.target))close()});

// ---------- Form ----------
const visible=()=>{const here=s.shift!=='Absent',p=here&&!!s.project&&s.project!=='Blank';return{status:here,reason:here&&s.status==='Non Production',boxes:p,tasks:p,frames:p}};
const dayRows=()=>mine.filter(r=>s.name&&r.name===s.name&&r.date===s.date);
const total=a=>a.reduce((t,r)=>t+(+r.hours||0),0);
const what=r=>[r.project,r.reason||r.status].filter(Boolean).join(', ')||r.shift;
function paint(){
  for(const k of DROPS){const b=$('p-'+k);b.replaceChildren(el('span',s[k]?'':'ph',s[k]||(k==='name'?'Find your name':'Please select')))}
  for(const k of CHIPS)for(const b of box(k).querySelectorAll('.chips button'))b.setAttribute('aria-pressed',b.dataset.v===s[k]);
  for(const k of TEXT)if($(k).value!==s[k])$(k).value=s[k];
  for(const b of $('quick').children)b.setAttribute('aria-pressed',b.textContent===num(s.hours));
  const v=visible();for(const k in v)box(k).hidden=!v[k];$('out').hidden=!v.boxes;
  const rows=dayRows(),t=total(rows),add=Math.max(0,+num(s.hours)||0);
  $('filled').textContent=f1(t);
  [...$('segs').children].forEach((p,i)=>{const h=i*.5+.25;p.setAttribute('class',h<=t+1e-6?'has':h<=t+add+1e-6?'next':'')});
  $('dial').classList.toggle('full',t>=DAY);$('dial').classList.toggle('ot',t>DAY+1e-6);$('dsub').textContent=t>DAY+1e-6?`8 + ${f1(t-DAY)} OT`:'of 8 hours filled';const tt=t+add;$('otnote').textContent=add&&tt>DAY+1e-6?`This makes ${f1(tt)} hours today. ${f1(tt-Math.max(DAY,t))}h of this will show as OT.`:'';const co=$('clockout');co.disabled=t<DAY-1e-6;co.textContent=t<DAY-1e-6?`Clock Out (fill ${f1(DAY-t)}h more)`:t>DAY+1e-6?`Clock Out (${f1(t-DAY)}h OT)`:'Clock Out';
  $('state').textContent=t>DAY+1e-6?`Day complete, ${f1(t-DAY)}h OT`:t>=DAY-1e-6?'Your day is complete':`${f1(DAY-t)} hours left to fill`;
  $('acct').textContent=s.name;const av=(b,n)=>{const ini=String(n||'').split(/\s+/).filter(w=>/^[A-Za-z]/.test(w)).slice(0,2).map(w=>w[0].toUpperCase()).join('')||'?';b.replaceChildren(el('span','av',ini),el('span','',n))};av($('meBox'),s.name);av($('leadBox'),s.leader);
  $('log').replaceChildren(...rows.map(r=>{const li=el('li');li.append(el('span','',what(r)),el('b','',r.hours+' h'));return li}));
}
for(const k of TEXT)$(k).addEventListener('input',e=>{s[k]=e.target.value;fault(k);paint()});
function fault(k,m){const b=box(k);b.classList.toggle('bad',!!m);b.querySelector('.err')?.remove();if(m)b.append(el('p','err',m))}
function remember(){}
function check(){
  const bad={},v=visible();
  for(const k in LABELS)if(!s[k])bad[k]='Please choose '+LABELS[k]+'.';
  const h=num(s.hours);
  if(!/^(\d+(\.\d*)?|\.\d+)$/.test(h))bad.hours='Enter hours as a number, for example 7.5.';
  else if(+h>24)bad.hours='That is more than 24 hours. 30 mins is 0.5.';
  else if(+h===0&&s.shift!=='Absent')bad.hours='Hours must be more than 0.';
  
  for(const k of['boxes','tasks','frames'])if(v[k]&&s[k].trim()&&!/^\d+$/.test(s[k].trim()))bad[k]='Enter a whole number, or leave it empty.';
  const all=[...document.querySelectorAll('[data-k]')];for(const b of all)fault(b.dataset.k,bad[b.dataset.k]);
  const first=all.find(b=>bad[b.dataset.k]);if(first){const st=first.closest('[data-step]');if(st)setStep(+st.dataset.step,true);setTimeout(()=>first.scrollIntoView({block:'center'}),30)}return !first;
}
let STEP=1;
function setStep(n,quiet){STEP=n;$('form').dataset.at=n;for(const li of $('steps').children){const k=+li.dataset.s;li.classList.toggle('on',k===n);li.classList.toggle('done',k<n);if(k===n)li.setAttribute('aria-current','step');else li.removeAttribute('aria-current')}close();if(!quiet)say('');scrollTo({top:0,behavior:'smooth'})}
function stepOK(n){if(n>=2){const miss={};if(!s.date)miss.date='Please choose a date.';if(!s.shift)miss.shift='Please choose a work shift.';for(const k of['date','shift'])fault(k,miss[k]);if(Object.keys(miss).length){setStep(1,true);return false}}return true}
$('form').addEventListener('click',e=>{const b=e.target.closest('[data-go]');if(!b)return;let n=+b.dataset.go;if(n>STEP&&!stepOK(n))return;if(n===2&&s.shift==='Absent')n=b.classList.contains('bk')?1:3;setStep(n)});
$('steps').addEventListener('click',e=>{const li=e.target.closest('[data-s]');if(!li)return;const n=+li.dataset.s;if(n>STEP&&!stepOK(n))return;setStep(n)});
$('steps').after($('msg'));setStep(1,true);
function say(t,ok){$('msg').textContent=t;$('msg').className='msg'+(ok===true?' ok':ok===false?' err':'')}
$('form').onsubmit=async e=>{
  e.preventDefault();if($('submit').disabled)return;
  if(!check()){say('Please fix the fields marked in red.',false);return}
  if(!store){say(ready?'This form cannot save here. Open it while signed in to Claude, with permission to contribute.':'Still connecting. Try again in a moment.',false);return}
  const v=visible(),n=k=>v[k]&&s[k].trim()?+s[k]:null;
  const row={id:Date.now().toString(36)+Math.random().toString(36).slice(2,8),uid,name:s.name,leader:s.leader,role:ROLE,project:s.project==='Blank'?'':s.project,date:s.date,shift:s.shift,status:v.status?s.status:'',reason:v.reason?s.reason:'',hours:+num(s.hours),boxes:n('boxes'),tasks:n('tasks'),frames:n('frames'),remarks:s.remarks.trim(),at:new Date().toISOString()};
  $('submit').disabled=true;say('Submitting…');
  try{
    const saved=await store.add(row);mine.push(saved);
    s={...s,project:'',status:'',reason:'',hours:'',boxes:'',tasks:'',frames:'',remarks:''};paint();setStep(s.shift==='Absent'?1:2,true);
    const t=total(dayRows());
    if(POP)scrollTo({top:0,behavior:'smooth'});say(t>DAY+1e-6?`Submitted. ${f1(t)} hours for ${row.date}: 8 normal + ${f1(t-DAY)}h OT.`:t>=DAY-1e-6?`Submitted. ${f1(t)} hours filled for ${row.date}. You're done for the day.`:`Submitted. ${f1(t)} of ${f1(DAY)} hours filled for ${row.date}. Fill the form again for your next activity.`,true);
  }catch(x){say('Not saved: '+(x&&x.message||'unknown error')+'. Your answers are still here, so you can try again.',false)}
  $('submit').disabled=false;
};

// ---------- Responses ----------
const COLS=[['Date','date'],['Name','name'],...(ADMIN?[['Welabel ID','welabel']]:[]),['Leader','leader'],['Project','project'],['Shift','shift'],['Status','status'],['Reason','reason'],['Hours','hours'],['Boxes','boxes'],['Tasks','tasks'],['Frames','frames'],['Remarks','remarks']];
let rows=[],armed=null;
async function load(){
  if(!store){$('sum').textContent=ready?'Responses are not available here. Open this page while signed in to Claude.':'Loading…';return}
  $('sum').textContent='Loading…';
  try{rows=await store.all();if(!ADMIN)mine=rows;paint();table()}
  catch(x){$('sum').textContent='Could not load responses: '+(x&&x.message||'unknown error')}
}
let VIEW='rows';const shown=()=>{const q=$('q').value.trim().toLowerCase(),a=$('from').value,b=$('to').value,fl=$('fLeader').value,fp=$('fProject').value,fs=$('fStatus').value;return rows.filter(r=>(!a||r.date>=a)&&(!b||r.date<=b)&&(!q||`${r.name} ${r.leader}`.toLowerCase().includes(q))&&(!fl||r.leader===fl)&&(!fp||(fp==='Blank'?!r.project:r.project===fp))&&(!fs||r.status===fs)).sort((x,y)=>String(y.date).localeCompare(String(x.date))||String(y.at).localeCompare(String(x.at)))};
const days=list=>{const m=new Map;for(const r of list){const k=r.date+'|'+r.name;const d=m.get(k)||{date:r.date,name:r.name,leader:r.leader,hours:0,n:0,acts:[],get ot(){return Math.max(0,this.hours-DAY)}};d.hours+=+r.hours||0;d.n++;d.acts.push(what(r)+' '+r.hours+'h');m.set(k,d)}if(ADMIN){const a=$('from').value,b=$('to').value,q=$('q').value.trim().toLowerCase();for(const x of SHORT){const date=x.work_date;if((a&&date<a)||(b&&date>b))continue;const k=date+'|'+x.name;let d=m.get(k);if(!d){if(q&&!x.name.toLowerCase().includes(q))continue;if($('fLeader').value||$('fProject').value||$('fStatus').value)continue;d={date,name:x.name,leader:'',hours:0,n:0,acts:[],get ot(){return Math.max(0,this.hours-DAY)}};m.set(k,d)}d.note=(d.note?d.note+' / ':'')+x.reason}}return [...m.values()].sort((x,y)=>y.date.localeCompare(x.date)||x.name.localeCompare(y.name))};
const pill=(h,note)=>note&&h<DAY-1e-6?['low','Left early, '+f1(DAY-h)+'h short']:h>=DAY-1e-6?(h>DAY+1e-6?['otp',f1(h-DAY)+'h OT']:['ok8','Complete']):['low',f1(DAY-h)+'h short'];
function tiles(list){const D=days(list),late=D.filter(d=>d.hours<DAY-1e-6).length;$('tiles4').innerHTML=[['Submissions',list.length],['People',new Set(list.map(r=>r.name)).size],['Hours in total',f1(total(list))],['Days under 8h',late],['Left early',D.filter(d=>d.note).length],['OT hours',f1(D.reduce((a,d)=>a+d.ot,0))]].map(([a,b])=>`<div><span>${a}</span><b>${b}</b></div>`).join('')}
function table(){
  const list=shown(),t=$('tbl'),people=new Set(list.map(r=>r.name)).size;if(ADMIN)tiles(list);
  if(VIEW==='days'){const D=days(list);$('sum').textContent=D.length?`${D.length} day${D.length>1?'s':''} from ${people} ${people>1?'people':'person'}`:'No submissions match these filters.';t.replaceChildren();if(!D.length)return;const hr=t.createTHead().insertRow();for(const [l,c] of [['Date',''],['Name','name'],['Leader',''],['Forms','n'],['Hours','n'],['OT','n'],['Status',''],['What they did','r'],['Note','r']])hr.append(el('th',c,l));const tb=t.createTBody();for(const d of D){const tr=tb.insertRow();const [pc,pt]=pill(d.hours,d.note);tr.append(el('td','',d.date),el('td','name',d.name),el('td','',d.leader),el('td','n',d.n),el('td','n',f1(d.hours)),el('td','n',d.ot?f1(d.ot):''));const st=el('td');st.append(el('span','pill '+pc,pt));tr.append(st,el('td','r',d.acts.join(', ')),el('td','r',d.note?'Clocked out early: '+d.note:''))}return}
  $('sum').textContent=list.length?`${list.length} submission${list.length>1?'s':''} from ${people} ${people>1?'people':'person'}, ${+total(list).toFixed(2)} hours in total`:rows.length?'No submissions match these filters.':'No submissions yet. They appear here after someone submits the form.';
  t.replaceChildren();if(!list.length)return;
  const N=['hours','boxes','tasks','frames'],cls=k=>k==='name'?'name':k==='remarks'?'r':N.includes(k)?'n':'';
  const hr=t.createTHead().insertRow();for(const [l,k] of COLS)hr.append(el('th',cls(k),l));hr.append(el('th'));
  const tb=t.createTBody();
  for(const r of list){
    const tr=tb.insertRow();for(const [,k] of COLS)tr.append(el('td',cls(k),k==='project'&&!r.project?'Blank':r[k]??''));if(!ADMIN&&r.date!==DATE0){tr.append(el('td'));continue}
    const b=el('button','del',armed===r.id?'Confirm delete':'Delete');
    b.onclick=async()=>{if(armed!==r.id){armed=r.id;table();return}armed=null;b.disabled=true;
      try{await store.del(r);rows=rows.filter(x=>x.id!==r.id);mine=mine.filter(x=>x.id!==r.id);table();paint()}
      catch(x){table();$('sum').textContent='Not deleted: '+(x&&x.message||'unknown error')}};
    const td=el('td');td.append(b);tr.append(td);
  }
}
for(const i of['from','to','q','fLeader','fProject','fStatus'])$(i).oninput=table;
const fillSel=(id,all,list)=>{$(id).replaceChildren(...[['',all],...list.map(v=>[v,v])].map(([v,t])=>{const o=el('option','',t);o.value=v;return o}))};
fillSel('fLeader','All group leaders',LISTS.leader);fillSel('fProject','All projects',LISTS.project);fillSel('fStatus','All work status',LISTS.status);
$('clr').onclick=()=>{for(const i of['from','to','q','fLeader','fProject','fStatus'])$(i).value='';table()};
$('vsw').onclick=e=>{const b=e.target.closest('[data-v]');if(!b)return;VIEW=b.dataset.v;for(const x of $('vsw').children)x.setAttribute('aria-pressed',x===b);table()};
const cell=v=>{v=String(v??'').replace(/[\t\r\n]+/g,' ');return /^[=+@-]/.test(v)?"'"+v:v};
const grid=()=>VIEW==='days'?[['Date','Name','Leader','Forms','Hours','OT','Status','What they did','Note'],...days(shown()).map(d=>[d.date,d.name,d.leader,d.n,f1(d.hours),d.ot?f1(d.ot):'',pill(d.hours,d.note)[1],d.acts.join('; '),d.note?'Clocked out early: '+d.note:''].map(cell))]:[COLS.map(c=>c[0]),...shown().map(r=>COLS.map(([,k])=>cell(k==='project'&&!r.project?'Blank':r[k])))];
$('copy').onclick=async()=>{
  try{await navigator.clipboard.writeText(grid().map(a=>a.join('\t')).join('\n'));$('copy').textContent='Copied, now paste'}
  catch{$('copy').textContent='Copy was blocked'}
  setTimeout(()=>$('copy').textContent='Copy for spreadsheet',2500);
};

$('csv').onclick=()=>{const a=el('a');a.href=URL.createObjectURL(new Blob(['\ufeff'+grid().map(r=>r.map(c=>`"${c.replace(/"/g,'""')}"`).join(',')).join('\r\n')],{type:'text/csv'}));a.download=`productivity-report${VIEW==='days'?'-daily':''}-${$('from').value||'all'}-to-${$('to').value||'all'}.csv`;a.click();setTimeout(()=>URL.revokeObjectURL(a.href),5000)};
function view(resp){close();$('formView').hidden=resp;$('respView').hidden=!resp;$('navForm').setAttribute('aria-pressed',!resp);$('navResp').setAttribute('aria-pressed',resp);if(resp)load();else aim()}
$('navForm').onclick=()=>view(false);$('navResp').onclick=()=>view(true);

// ---------- Start ----------

$('navResp').textContent='My submissions';$('date').max=DATE0;$('date').min=CONF.minDate;if(POP){document.body.classList.add('pop');$('clockout').onclick=()=>tell('go');$('popx').onclick=()=>tell('close');$('shortBtn').onclick=()=>{$('shortBox').hidden=!$('shortBox').hidden;if(!$('shortBox').hidden)$('shortWhy').focus()};$('shortGo').onclick=async()=>{const why=$('shortWhy').value.trim();if(why.length<5){$('shortErr').textContent='Please say why, for example half-day leave.';return}$('shortGo').disabled=true;try{await API('short','',{reason:why});tell('go')}catch(x){$('shortErr').textContent=x.message;$('shortGo').disabled=false}}}if(ADMIN){document.body.classList.add('admin');$('ttl').textContent='Productivity Report';document.title='Productivity Report - WeRide';$('from').value=DATE0;$('to').value=DATE0}
paint();aim();
const ro=new ResizeObserver(()=>{if(scrollY<5)aim()});ro.observe(document.body);
const hot=window.claude?.hot;
hot?.snapshot?.(()=>({s}));
const restore=d=>{if(d?.s){for(const k in s)if(typeof d.s[k]==='string')s[k]=d.s[k];paint()}};
if(hot?.ready)hot.ready(restore);else restore(hot?.data);
(async()=>{try{mine=await store.mine()}catch(x){say('Could not load your forms: '+x.message,false)}paint();if(ADMIN)view(true)})();
}
</script>
</body>
</html>
