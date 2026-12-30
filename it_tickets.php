<?php
// IT tickets: staff raise a ticket, IT works on it. Who can use it is set in it_tickets_config.php.
// The look follows the original IT tickets app; data comes from it_tickets_api.php (MySQL).
require_once 'db_connect.php';
require_once 'it_tickets_config.php';
if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit();
}
$it_access = it_ticket_access($_SESSION['emp_id'] ?? '');
if (!$it_access) {
    header("Location: " . ($_SESSION['role'] ?? 'employee') . "_dashboard.php");
    exit();
}
it_tickets_ensure_tables($conn);
$st = $conn->prepare("SELECT emp_id, name, role FROM employees WHERE emp_id = ? LIMIT 1");
$st->bind_param('s', $_SESSION['emp_id']);
$st->execute();
$me = $st->get_result()->fetch_assoc() ?: ['emp_id' => $_SESSION['emp_id'], 'name' => $_SESSION['name'] ?? '', 'role' => $_SESSION['role'] ?? 'employee'];
$conf = [
    'user' => ['id' => $me['emp_id'], 'name' => $me['name'], 'role' => $it_access === 'it' ? 'IT' : strtolower($me['role'])],
    'categories' => IT_CATEGORIES,
    'redRoles' => IT_RED_ROLES,
    'pushover' => it_pushover_ready(),
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>IT tickets - WeRide</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover">
<link rel="icon" type="image/png" href="pic/logo_only.png">
<?php $pwa_head_included = true; include 'pwa_head.php'; /* same phone-app settings as the other WeRide pages */ ?>
<style>
.itapp{color-scheme:dark;--ink:#f5f5f7;--soft:#a9a9b2;--red:#ff3b30;--amber:#ff9f0a;--blue:#0a84ff;--glass:linear-gradient(160deg,#ffffff24,#ffffff0d 45%,#ffffff14);--edge:inset 0 1px 0 #ffffff40,inset 0 0 0 1px #ffffff17}
.itapp,.itapp *{box-sizing:border-box;min-width:0;-webkit-tap-highlight-color:transparent}
[hidden]{display:none!important}
.itapp{margin:0;min-height:100dvh;color:var(--ink);font:17px/1.45 -apple-system,"SF Pro Text",Inter,"Segoe UI",Roboto,sans-serif;overflow-x:clip}
.itapp{background:radial-gradient(90vmax 60vmax at 85% -10%,#1f3c6e 0,transparent 62%),radial-gradient(70vmax 50vmax at -15% 110%,#1a2a4a 0,transparent 60%),#0f172a;background-attachment:local,local,local}
.itapp header,.itapp main{max-width:860px;margin:auto;padding-inline:max(18px,env(safe-area-inset-left))}
.itapp header{display:flex;flex-wrap:wrap;gap:8px;align-items:center;padding-top:max(14px,env(safe-area-inset-top));padding-bottom:6px}
.itapp header b{font-size:17px;margin-right:auto;display:flex;align-items:center;gap:9px}
.itapp header b img{height:26px;width:auto;border-radius:7px;background:#fff;padding:3px}
.itapp #who{color:var(--soft);font-size:15px}
.itapp main{padding-block:14px 64px}
.itapp h1{font-size:clamp(34px,8vw,46px);line-height:1.08;margin:6px 0 20px;letter-spacing:-.025em;font-weight:700}
.itapp h2{font-size:23px;margin:34px 0 12px;letter-spacing:-.015em}
.itapp button,.itapp input,.itapp select,.itapp textarea{font:inherit;color:inherit;min-height:48px;border:0}
.itapp button,.itapp .pill{padding:10px 20px;border-radius:99px;background:var(--glass);box-shadow:var(--edge);font-weight:600;cursor:pointer;transition:transform .15s}
.itapp button:active{transform:scale(.97)}
.itapp button:disabled{opacity:.5}
.itapp button.main{background:#f5f5f7;color:#0b0b0e;box-shadow:none}
.itapp header button,.itapp header .pill{min-height:44px;padding:8px 15px;font-size:15px}
.itapp .pill{display:inline-flex;align-items:center;color:inherit;text-decoration:none}
.itapp :focus-visible{outline:3px solid var(--blue);outline-offset:2px}
.itapp input,.itapp select,.itapp textarea{width:100%;padding:12px 16px;border-radius:16px;background:#ffffff14;box-shadow:var(--edge)}
.itapp select option{background:#1c1c1e}
.itapp ::placeholder{color:#8e8e98;opacity:1}
.itapp textarea{min-height:104px;resize:vertical}
.itapp label{display:block;font-weight:600;font-size:15px;margin-bottom:16px}
.itapp label>input,.itapp label>select,.itapp label>textarea{margin-top:7px;font-weight:400;font-size:17px}
.itapp .check{display:flex;gap:14px;align-items:center;justify-content:space-between;flex-direction:row-reverse;padding:14px 16px;background:var(--glass);box-shadow:var(--edge);border-radius:18px;font-size:16px}
.itapp .check input{appearance:none;-webkit-appearance:none;width:52px;height:32px;min-height:0;margin:0;flex:none;padding:0;border-radius:99px;background:#ffffff2e;box-shadow:none;position:relative;transition:background .2s;cursor:pointer}
.itapp .check input::after{content:"";position:absolute;left:2px;top:2px;width:28px;height:28px;border-radius:50%;background:#fff;transition:transform .2s}
.itapp .check input:checked{background:#30d158}
.itapp .check input:checked::after{transform:translateX(20px)}
.itapp .two{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,240px),1fr));gap:0 14px}
.itapp .row{display:flex;flex-wrap:wrap;gap:8px}
.itapp .err{color:#ff8a82;font-weight:600;font-size:15px;min-height:1.5em;margin:12px 4px}
.itapp #raise button{width:100%}
.itapp .ticket{display:grid;grid-template-columns:54px 1fr auto;gap:1px 13px;width:100%;text-align:left;font-weight:400;padding:14px 16px 14px 14px;margin-bottom:10px;align-items:center;border-radius:24px}
.itapp .ticket strong{font-size:17px;font-weight:600;overflow-wrap:anywhere;line-height:1.3}
.itapp .ticket small{font-size:14px;color:var(--soft);grid-column:2/-1;overflow-wrap:anywhere}
.itapp .tag{display:grid;place-items:center;grid-row:1/3;width:54px;height:54px;border-radius:15px;background:#ffffff1f;font-weight:700;font-size:13px;line-height:1.1;text-align:center}
.itapp .red .tag{background:linear-gradient(160deg,#ff6961,#e0190e);color:#fff}
.itapp .amber .tag{background:linear-gradient(160deg,#ffc04d,#f58a00);color:#1c0f00}
.itapp .ticket.red.new{background:linear-gradient(160deg,#ff3b3066,#ff3b3026);box-shadow:inset 0 1px 0 #ffffff4d,inset 0 0 0 1px #ff6961a0,0 0 34px #ff3b3040}
.itapp .red.new small{color:#ffd0cc}
.itapp .done{opacity:.68}
.itapp .state{font-size:14px;color:var(--soft);white-space:nowrap}
.itapp .new .state{color:#fff;font-weight:600}
.itapp .seg{display:grid;grid-template-columns:repeat(4,1fr);padding:4px;margin-bottom:18px;border-radius:99px;background:#ffffff12;box-shadow:var(--edge)}
.itapp .seg button{min-height:44px;padding:4px;font-size:15px;background:none;box-shadow:none;color:var(--soft)}
.itapp .seg [aria-pressed=true]{background:#ffffff2e;color:#fff;box-shadow:var(--edge)}
.itapp #tabs{margin-bottom:22px}
.itapp #tabs [aria-pressed=true]{background:#f5f5f7;color:#0b0b0e}
.itapp #search{margin-bottom:10px}
.itapp .big{display:grid;place-items:center;min-height:50px;padding:10px 20px;margin-bottom:20px;border-radius:99px;background:#0068d6;color:#fff;font-weight:600;text-decoration:none}
.itapp #csv{margin-top:28px;background:var(--glass);box-shadow:var(--edge)}
.itapp #tiles{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,150px),1fr));gap:10px}
.itapp #tiles div,.itapp .panel{padding:16px;border-radius:24px;background:var(--glass);box-shadow:var(--edge)}
.itapp #tiles span{display:block;font-size:14px;color:var(--soft)}
.itapp #tiles strong{font-size:27px;letter-spacing:-.02em;line-height:1.25}
.itapp #tiles .hot{background:linear-gradient(160deg,#ff3b3080,#ff3b3033)}
.itapp #tiles .hot span{color:#ffd0cc}
.itapp #days{display:grid;grid-template-columns:repeat(14,1fr);gap:4px;align-items:end}
.itapp #days div{display:grid;justify-items:center;font-size:13px}
.itapp #days i{width:100%;max-width:26px;border-radius:5px 5px 0 0;background:#6db3ff;margin:3px 0;min-height:2px}
.itapp #days small{height:18px;color:var(--soft);font-size:13px}
.itapp .bar{display:grid;grid-template-columns:1fr auto;gap:3px 10px;font-size:15px;margin-bottom:12px}
.itapp .bar:last-child{margin:0}
.itapp .bar i{grid-column:1/-1;height:8px;border-radius:9px;background:#6db3ff}
.itapp .bar span{overflow-wrap:anywhere}
.itapp h3{font-size:18px;margin:24px 0 10px}
.itapp #thread{display:grid;gap:8px;margin-bottom:12px}
.itapp #thread p{margin:0}
.itapp .msg{justify-self:start;max-width:86%;padding:10px 14px;border-radius:20px 20px 20px 6px;background:#ffffff1f;white-space:pre-wrap;overflow-wrap:anywhere}
.itapp .msg.me{justify-self:end;border-radius:20px 20px 6px 20px;background:#0068d6}
.itapp .msg small{display:block;font-size:13px;color:#d6d6de}
.itapp #mForm button{margin-top:8px}
.itapp details{margin-top:18px;color:var(--soft);font-size:15px}
.itapp summary{min-height:44px;padding:10px 0;cursor:pointer}
.itapp details ul{margin:0;padding-left:20px}
.itapp #reopen{width:100%}
.itapp .ticket b{color:#8cc4ff}
.itapp .warn{background:#ff9f0a2e;box-shadow:inset 0 0 0 1px #ff9f0a80;color:#ffe0ad;padding:14px 16px;border-radius:18px;margin:0 0 16px;font-size:15px}
.itapp .ok{color:#7ee2a0}
.itapp .empty{padding:40px 20px;background:var(--glass);box-shadow:var(--edge);border-radius:24px;text-align:center;color:var(--soft)}
.itapp dialog{width:min(560px,calc(100vw - 20px));max-height:88dvh;overflow:auto;border:0;border-radius:32px;padding:26px 22px;background:#1d1d22;box-shadow:inset 0 1px 0 #ffffff40,0 30px 80px #000;color:var(--ink)}
.itapp dialog::backdrop{background:#000000a6}
.itapp dialog h2{margin-top:0;overflow-wrap:anywhere}
.itapp dialog p{overflow-wrap:anywhere;white-space:pre-wrap;color:var(--soft)}
.itapp dialog p.err{color:#ff8a82}
.itapp #dDetails{color:var(--ink)}
@media(max-width:600px){.itapp dialog{margin:auto 10px 10px;width:auto;max-width:none}
}
.itapp #alarm{position:fixed;inset:0;z-index:10000;display:flex;flex-direction:column;align-items:center;text-align:center;overflow:hidden;padding:max(52px,env(safe-area-inset-top)) 24px max(30px,env(safe-area-inset-bottom));background:radial-gradient(circle at 50% 38%,#c5140b 0,#6d0803 48%,#1b0201 100%)}
.itapp #alarm::before{content:"";position:absolute;inset:0;background:radial-gradient(circle at 50% 38%,#ff5a4f 0,#ff3b3066 42%,transparent 75%);animation:glow 1s ease-in-out infinite alternate}
.itapp #alarm>*{position:relative}
.itapp #orb{flex:1;display:grid;place-items:center;width:100%;min-height:190px}
.itapp #orb>*{grid-area:1/1}
.itapp #orb i{width:150px;height:150px;border-radius:50%;border:2px solid #fff;opacity:0;animation:ring 2.4s ease-out infinite}
.itapp #orb i+i{animation-delay:.8s}
.itapp #orb i+i+i{animation-delay:1.6s}
.itapp #aRole{display:grid;place-items:center;width:150px;height:150px;border-radius:50%;background:linear-gradient(160deg,#ffffff59,#ffffff1a);box-shadow:inset 0 2px 1px #ffffffa6,inset 0 0 0 1px #ffffff40,0 20px 50px #40000099;font-size:42px;font-weight:700;letter-spacing:-.03em}
.itapp #aRole.long{font-size:27px}
.itapp #alarm h1{margin:0 0 8px;font-size:clamp(32px,9vw,54px);overflow-wrap:anywhere}
.itapp #alarm p{margin:0 0 28px;font-size:18px;overflow-wrap:anywhere;color:#ffe3e0}
.itapp #alarm button{width:min(100%,380px)}
.itapp #ack{background:#fff;color:#a80f07;box-shadow:none;min-height:62px;font-size:20px}
.itapp #later{background:none;box-shadow:none;margin-top:6px}

@keyframes glow{from{opacity:.1}to{opacity:.95}}
@keyframes ring{from{transform:scale(1);opacity:.75}to{transform:scale(2.7);opacity:0}}
@media(prefers-reduced-motion:reduce){.itapp,.itapp *,.itapp *::before,.itapp *::after{animation:none!important;transition:none!important}
}

.itapp{padding:0 0 30px!important}

/* Dashboard layout */
.itapp header,.itapp main{max-width:none;margin:0;padding-inline:36px}
.itapp header.top{display:flex;justify-content:space-between;align-items:flex-end;gap:16px;flex-wrap:wrap;padding-top:30px;padding-bottom:4px}
.itapp .ttl{display:flex;flex-direction:column;gap:2px}
.itapp .kicker{font-size:13px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:#6db3ff}
.itapp header.top h1{font-size:clamp(28px,3.4vw,38px);margin:0;line-height:1.1;letter-spacing:-.02em}
.itapp #who{color:var(--soft);font-size:15px;margin-top:4px}
.itapp .acts{display:flex;gap:8px;flex-wrap:wrap}
.itapp .acts:not(:has(> :not([hidden]))){display:none!important}
.itapp .acts button,.itapp .acts .pill{min-height:40px;padding:8px 16px;font-size:14px}
.itapp main{padding-top:18px}
.itapp #tabs{display:inline-grid;margin:0 0 6px;min-width:min(100%,460px)}
.itapp #tabs button{min-height:40px;padding:4px 22px}
/* Column count comes from --n (not an inline grid style, which the shared phone CSS would force into one column) */
.itapp #tabs{grid-template-columns:repeat(var(--n,2),1fr)!important}
.itapp #tErr{margin:6px 4px 10px;min-height:0}
.itapp h2.sec{font-size:24px;margin:18px 0 14px;letter-spacing:-.015em}
.itapp .mini{display:grid;grid-template-columns:repeat(4,1fr);gap:12px;margin-top:14px}
.itapp .mini div{padding:14px 18px;border-radius:20px;background:var(--glass);box-shadow:var(--edge);display:flex;flex-direction:column}
.itapp .mini strong{font-size:30px;line-height:1.1;letter-spacing:-.02em}.itapp .mini span{font-size:14px;color:var(--soft)}
.itapp .mini .r strong{color:#ff8a82}.itapp .mini .a strong{color:#ffc04d}.itapp .mini .g strong{color:#7ee2a0}
.itapp .mini .hot{background:linear-gradient(160deg,#ff3b3080,#ff3b3033)}
.itapp .tools{display:grid;grid-template-columns:1fr minmax(360px,440px);gap:12px;align-items:center;margin-bottom:16px}
.itapp .tools #search{margin:0}.itapp .tools .seg{margin:0}
.itapp .raiseGrid{display:grid;grid-template-columns:minmax(0,1.25fr) minmax(320px,1fr);gap:36px;align-items:start}
.itapp .recent{padding:0}
.itapp .recent .ticket{grid-template-columns:44px 1fr auto;padding:12px 14px 12px 12px;border-radius:20px}
.itapp .recent .tag{width:44px;height:44px;border-radius:12px;font-size:12px}
.itapp .seeAll{width:100%;margin-top:4px}
.itapp .statusRow{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;padding:12px 14px;border-radius:18px;background:#ffffff0f;box-shadow:var(--edge);margin:4px 0 8px}
.itapp .statusRow>span{font-weight:600;font-size:15px;color:var(--soft)}
.itapp .statusRow button[aria-pressed=true]{opacity:1;background:#30d15833;box-shadow:inset 0 0 0 1px #30d158aa;color:#7ee2a0}
@media(max-width:1100px){.itapp .raiseGrid{grid-template-columns:1fr}}
.itapp #csv{display:none!important} /* Export CSV is in the top-right buttons */
.itapp .ticket{margin-bottom:10px}
.itapp header.top{padding-right:130px} /* room for the refresh and bell buttons */
@media(max-width:900px){.itapp header,.itapp main{padding-inline:16px}.itapp main{padding-bottom:110px}.itapp header.top h1{font-size:28px}.itapp .acts button,.itapp .acts .pill{min-height:36px;padding:6px 13px;font-size:13px}.itapp header.top{padding-right:16px}.itapp .ttl{padding-right:105px}.itapp .acts{width:100%;flex-wrap:nowrap}.itapp #tabs button{min-height:38px;font-size:15px;padding:4px 10px}.itapp header.top{padding-top:18px}.itapp .tools{grid-template-columns:1fr}.itapp .mini{grid-template-columns:repeat(2,1fr)}.itapp #tabs{display:grid;width:100%}}
/* Same page layout as the other WeRide pages: sidebar on the left, this area scrolls on the right. */
.mobile-bottom-nav,.mobile-bottom-nav *,.sidebar,.sidebar *{box-sizing:border-box}
body{margin:0;display:flex;height:100vh;font-family:'Segoe UI',Tahoma,sans-serif;background:#0f172a} /* WeRide dark navy, same as the bottom menu and sidebar */
body{color:#0f172a}body.dark-mode{color:#f8fafc} /* same text colours as the other WeRide pages */
body .sidebar, body .sidebar *{font-family:'Segoe UI',Tahoma,sans-serif}
.itapp.main-content{flex:1;overflow-y:auto;height:100vh}
@media(max-width:1024px){.itapp.main-content{height:auto;min-height:100vh;overflow:visible}.itapp header{padding-right:120px}}
</style>
<link rel="stylesheet" href="assets/css/dark_mode.css?v=<?php echo time(); ?>">
<script src="assets/js/theme_toggle.js"></script>
<link rel="stylesheet" href="assets/css/global_fixes.css?v=<?php echo time(); ?>">
</head>
<body class="<?php echo isset($_COOKIE['theme']) && $_COOKIE['theme'] === 'dark' ? 'dark-mode' : ''; ?>">
<?php include 'sidebar.php'; ?>
<div class="main-content itapp">
<header class="top">
  <div class="ttl"><span class="kicker">IT tickets</span><h1 id="pageTitle"><?php echo $it_access === 'it' ? 'IT Support Dashboard' : 'IT Support'; ?></h1><span id="who"></span></div>
  <div class="acts"><button id="sound" hidden>🔈 Sound on</button><button id="test" hidden>Test alarm</button><a id="csvTop" class="pill" href="it_tickets_api.php?action=export" hidden>Export CSV</a></div>
</header>
<section id="alarm" role="alert" hidden><div id="orb"><i></i><i></i><i></i><span id="aRole"></span></div><h1 id="aTitle"></h1><p id="aText"></p><button id="ack">Acknowledge</button><button id="later">Show all tickets</button></section>
<main>
  <div class="seg" id="tabs" role="group" aria-label="Section"></div>
  <p class="err" id="tErr" role="status"></p>

  <section id="v-raise" hidden><div class="raiseGrid"><div>
    <h2 class="sec">What do you need help with?</h2>
    <p class="warn" id="ringNote" hidden></p>
    <form id="raise">
      <label>What is wrong<input id="title" maxlength="120" placeholder="Laptop won't turn on" required></label>
      <div class="two"><label>Category<select id="category"></select></label>
      <label>Desk or location<input id="location" maxlength="80" placeholder="D045" required></label></div>
      <label>Details (optional)<textarea id="details" maxlength="2000" placeholder="What happened, and any error message. Don't include passwords."></textarea></label>
      <label class="check" id="stopRow"><input type="checkbox" id="stopped">I can't work until this is fixed</label>
      <button class="main">Send ticket</button><p class="err" id="rErr" role="status"></p>
    </form></div>
    <aside class="recent"><h2 class="sec">Your recent tickets</h2><div id="recent"></div><button type="button" id="seeAll" class="seeAll">See all my tickets</button></aside>
  </div></section>

  <section id="v-tickets" hidden>
    <div id="mini" class="mini" hidden></div>
    <h2 class="sec" id="count">Tickets</h2>
    <p class="warn" id="warn" hidden></p>
    <div class="tools"><input id="search" type="search" placeholder="Search name, title, desk…" aria-label="Search tickets">
    <div class="seg" id="filter" role="group" aria-label="Show"><button data-f="open" aria-pressed="true">Open</button><button data-f="red" aria-pressed="false">Red</button><button data-f="resolved" aria-pressed="false">Done</button><button data-f="all" aria-pressed="false">All</button></div></div>
    <div id="list"></div>
  </section>

  <section id="v-report" hidden>
    <h2 class="sec">Office overview</h2>
    <div id="tiles"></div>
    <h2>Tickets raised each day, last 14 days</h2><div id="days" class="panel"></div>
    <div class="two"><div><h2>By category, last 30 days</h2><div id="cats" class="panel"></div></div><div><h2>By team, last 30 days</h2><div id="teams" class="panel"></div></div></div>
    <a id="csv" class="big" href="it_tickets_api.php?action=export">Download all tickets (CSV)</a>
  </section>
</main>

<dialog id="tDlg"><h2 id="dTitle"></h2><p id="dMeta"></p><p id="dDetails"></p>
  <div id="dIT"><label hidden>Assigned to<select id="assignee"></select></label>
  <div class="statusRow"><span>Update status</span><div class="row"><button data-s="in progress">🛠 In progress</button><button data-s="resolved" class="main">✓ Done</button></div></div></div>
  <button id="reopen" class="main">Still broken? Reopen</button>
  <div id="dTalk"><h3>Messages</h3><div id="thread"></div>
  <form id="mForm"><textarea id="msg" maxlength="1000" placeholder="Write a message" aria-label="Message" required></textarea><button>Send message</button></form></div>
  <details><summary>History</summary><ul id="events"></ul></details>
  <p class="err" id="dErr" role="alert"></p><button class="close">Close</button></dialog>
</div>
<script>
{
const $ = (id) => document.getElementById(id);
const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const conf = <?php echo json_encode($conf, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
const CSRF = <?php echo json_encode($_SESSION['csrf_token']); ?>;
const user = conf.user;
let tickets = [], last = '', tab = '', filter = 'open', openId = null, audio, lastBeep = 0;
const hiddenAlarms = new Set();
const LABEL = { new: 'New', acknowledged: 'Seen', 'in progress': 'In progress', resolved: 'Done' };
const TAB = { raise: 'New ticket', tickets: 'Tickets', report: 'Overview' };
// WeRide role names as people know them.
const ROLE = (r) => ({ employee: 'Staff', qa: 'QA', gl: 'GL', tl: 'TL', hr: 'HR', admin: 'Admin', IT: 'IT' }[r] || String(r || '').toUpperCase());
// Server times are Malaysia time.
const ms = (s) => s ? Date.parse(s.replace(' ', 'T') + '+08:00') : null;

// Talks to it_tickets_api.php and returns data in the shape the screens below use.
async function call(route, body) {
  let action, payload = body, query = '';
  const m = /^tickets\/(\d+)(\/messages|\/reopen)?$/.exec(route);
  if (route === 'tickets') action = body ? 'create' : 'list';
  else if (route === 'test-alarm') action = 'test-alarm';
  else if (m && !m[2]) { action = body ? 'update' : 'ticket'; if (body) payload = { id: +m[1], ...body }; else query = '&id=' + m[1]; }
  else if (m && m[2] === '/messages') { action = 'reply'; payload = { id: +m[1], text: body.text }; }
  else if (m && m[2] === '/reopen') { action = 'reopen'; payload = { id: +m[1] }; }
  let r;
  try {
    r = await fetch('it_tickets_api.php?action=' + action + query, { credentials: 'same-origin',
      ...(payload ? { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF }, body: JSON.stringify(payload) } : {}) });
  } catch { throw new Error("Can't reach the server. Check your connection."); }
  const d = await r.json().catch(() => ({ error: 'Server error.' }));
  if (!r.ok) throw new Error(d.error || 'Server error.');
  if (action === 'list') d.tickets = d.tickets.map((t) => ({ ...t, role: ROLE(t.role), created: ms(t.created_at), acked: ms(t.acked_at), resolved: ms(t.resolved_at),
    last_by: t.last_by_it === null ? null : t.last_by_it ? 'it' : 'staff' }));
  if (action === 'ticket') return { details: d.ticket.details, read: true, assignee: d.ticket.assignee, canReopen: d.canReopen,
    messages: d.messages.map((x) => ({ name: x.name, by_it: +x.by_it, text: x.body, at: ms(x.created_at) })),
    events: d.events.map((x) => ({ name: x.name, what: x.what, at: ms(x.created_at) })),
    itStaff: d.itStaff.map((x) => ({ id: x.emp_id, name: x.name })) };
  return d;
}
const isIT = () => user.role === 'IT';
// IT only manages tickets (no New ticket tab); everyone else raises and follows their own.
const tabsFor = () => isIT() ? ['tickets', 'report'] : ['raise', 'tickets'];
const ago = (t) => { const m = Math.max(0, Math.round((Date.now() - t) / 6e4)); return m < 1 ? 'just now' : m < 60 ? m + ' min ago' : m < 1440 ? Math.floor(m / 60) + ' h ago' : new Date(t).toLocaleDateString('en-MY'); };
const span = (ms) => { const m = Math.round(ms / 6e4); return m < 1 ? 'Under 1 min' : m < 60 ? m + ' min' : m < 1440 ? Math.floor(m / 60) + ' h ' + (m % 60) + ' min' : (m / 1440).toFixed(1) + ' days'; };
const fresh = (t) => t.last_by && t.status !== 'resolved' && t.last_by === (isIT() ? 'staff' : 'it');
const card = (t) => `<button class="ticket ${t.priority} ${t.status === 'new' ? 'new' : ''} ${t.status === 'resolved' ? 'done' : ''}" data-id="${Number(t.id)}"><span class="tag">${t.priority === 'normal' ? '#' + Number(t.id) : t.priority === 'amber' ? 'Can’t work' : esc(t.role)}</span><strong>${esc(t.title)}</strong><span class="state">${LABEL[t.status]}</span><small>${t.mine ? '' : esc(t.name) + ', '}${esc(t.location)} · ${ago(t.created)}${t.assignee_name && !isIT() ? ' · ' + esc(t.assignee_name) : ''}${fresh(t) ? ' · <b>New message</b>' : ''}</small></button>`;

function show() {
  $('sound').hidden = !isIT();
  $('who').textContent = isIT() ? 'Every ticket from staff. GL, TL, HR and admin tickets ring the red alarm.' : 'Tell IT what is wrong and follow the reply here.';
  const t = tabsFor(); if (!t.includes(tab)) tab = t[0];
  $('tabs').innerHTML = t.map((x) => `<button data-t="${x}" aria-pressed="${x === tab}">${TAB[x]}</button>`).join('');
  $('tabs').style.setProperty('--n', t.length);
  for (const x in TAB) $('v-' + x).hidden = x !== tab;
  $('test').hidden = $('csv').hidden = $('csvTop').hidden = $('mini').hidden = !isIT();
  const ring = conf.redRoles.includes(user.role);
  $('stopRow').hidden = ring;
  $('ringNote').hidden = !ring;
  $('ringNote').textContent = `You're ${ROLE(user.role)}, so your ticket rings IT's phone until they respond.`;
  render();
}
function render() {
  const s = $('search').value.trim().toLowerCase();
  const list = tickets.filter((t) => (filter === 'all' || (filter === 'resolved' ? t.status === 'resolved' : t.status !== 'resolved' && (filter !== 'red' || t.priority === 'red')))
    && (!s || ['#' + t.id, t.title, t.name, t.role, t.team, t.location, t.category, t.assignee_name].join(' ').toLowerCase().includes(s)));
  $('list').innerHTML = list.slice(0, 200).map(card).join('') + (list.length > 200 ? '<div class="empty">Showing the first 200. Search to find older ones.</div>' : '') || `<div class="empty">${s ? 'No tickets match that search.' : filter === 'open' ? 'Nothing is waiting right now.' : 'Nothing here yet.'}</div>`;
  const open = tickets.filter((t) => t.status !== 'resolved').length;
  $('count').textContent = (open || 'No') + ' open ticket' + (open === 1 ? '' : 's');
  const mine = tickets.filter((t) => t.mine).sort((a, b) => b.created - a.created);
  $('recent').innerHTML = mine.slice(0, 5).map(card).join('') || '<div class="empty">No tickets yet. When you send one, you can follow it here.</div>';
  $('seeAll').hidden = mine.length <= 5 || isIT();
  if (isIT()) {
    const today = new Date().toDateString(), o = tickets.filter((t) => t.status !== 'resolved');
    const chips = [['Open', o.length, ''], ['Red, waiting', o.filter((t) => t.priority === 'red' && t.status === 'new').length, 'r'],
      ["Can't work", o.filter((t) => t.priority === 'amber').length, 'a'], ['Done today', tickets.filter((t) => t.resolved && new Date(t.resolved).toDateString() === today).length, 'g']];
    $('mini').innerHTML = chips.map(([k, v, c]) => `<div class="${c}${v && c === 'r' ? ' hot' : ''}"><strong>${v}</strong><span>${k}</span></div>`).join('');
  }
  if (!isIT()) { $('warn').hidden = $('alarm').hidden = true; return; }
  report();
  const bad = tickets.find((t) => t.status === 'new' && t.push_error);
  $('warn').hidden = !bad;
  $('warn').textContent = bad ? `Phone alert for #${bad.id} failed: ${bad.push_error}` : '';
  const reds = tickets.filter((t) => t.status === 'new' && t.priority === 'red' && !hiddenAlarms.has(t.id)), a = reds[0];
  $('alarm').hidden = !a;
  document.title = a ? `🔴 ${a.role} ticket #${a.id}` : 'IT tickets - WeRide';
  if (a) {
    $('aRole').textContent = a.role; $('aRole').className = a.role.length > 3 ? 'long' : '';
    $('aTitle').textContent = a.title;
    $('aText').textContent = `${a.name}, ${a.location}, ${ago(a.created)}.${reds.length > 1 ? ` ${reds.length - 1} more waiting.` : ''}`;
    $('ack').dataset.id = a.id;
  }
}
function report() {
  const month = tickets.filter((t) => t.created > Date.now() - 30 * 864e5), avg = (a) => a.length ? span(a.reduce((x, y) => x + y, 0) / a.length) : 'None yet';
  const tiles = [['Open now', tickets.filter((t) => t.status !== 'resolved').length], ['Red, not seen yet', tickets.filter((t) => t.status === 'new' && t.priority === 'red').length],
    ['Average first response', avg(month.filter((t) => t.acked).map((t) => t.acked - t.created))], ['Average time to fix', avg(month.filter((t) => t.resolved).map((t) => t.resolved - t.created))]];
  $('tiles').innerHTML = tiles.map(([k, v], i) => `<div class="${i === 1 && v ? 'hot' : ''}"><span>${k}</span><strong>${v}</strong></div>`).join('');
  const days = [...Array(14)].map((_, i) => { const d = new Date(); d.setHours(0, 0, 0, 0); d.setDate(d.getDate() - 13 + i); return { d, n: 0 }; });
  for (const t of tickets) { const k = new Date(t.created).toDateString(), x = days.find((y) => y.d.toDateString() === k); if (x) x.n++; }
  const top = Math.max(1, ...days.map((x) => x.n));
  $('days').innerHTML = days.map((x, i) => `<div><span>${x.n || ''}</span><i style="height:${x.n / top * 110}px"></i><small>${i % 2 ? x.d.getDate() : ''}</small></div>`).join('');
  const bars = (key) => { const c = {}; for (const t of month) { const k = t[key] || 'No team'; c[k] = (c[k] || 0) + 1; } const e = Object.entries(c).sort((a, b) => b[1] - a[1]).slice(0, 8), m = e[0]?.[1];
    return e.map(([k, n]) => `<div class="bar"><span>${esc(k)}</span><b>${n}</b><i style="width:${n / m * 100}%"></i></div>`).join('') || 'No tickets yet.'; };
  $('cats').innerHTML = bars('category'); $('teams').innerHTML = bars('team');
}
async function load() {
  try {
    const d = await call('tickets'), j = JSON.stringify(d.tickets) + Math.floor(Date.now() / 6e4);
    tickets = d.tickets;
    if (j !== last) { last = j; render(); }
    if (isIT() && !$('alarm').hidden) beep();
  } catch (e) { $('warn').hidden = false; $('warn').textContent = e.message; last = ''; }
}
function beep() {
  if (!audio || audio.state !== 'running' || Date.now() - lastBeep < 3000) return;
  lastBeep = Date.now();
  for (let i = 0; i < 6; i++) {
    const o = audio.createOscillator(), g = audio.createGain(), t = audio.currentTime + i * .3;
    o.type = 'square'; o.frequency.value = i % 2 ? 660 : 990; g.gain.setValueAtTime(.15, t); g.gain.setValueAtTime(0, t + .26);
    o.connect(g).connect(audio.destination); o.start(t); o.stop(t + .28);
  }
}
async function openTicket(id) {
  const t = tickets.find((x) => x.id === id); if (!t) return;
  let d; try { d = await call('tickets/' + id); } catch (e) { $('tErr').textContent = e.message; return; }
  openId = id;
  $('dTitle').textContent = `#${t.id} ${t.title}`;
  $('dMeta').textContent = `${t.name} (${t.role}${t.team && t.team !== t.name ? ', team ' + t.team : ''}), ${t.location}\n${t.category}, ${new Date(t.created).toLocaleString('en-MY')}\nStatus: ${LABEL[t.status]}${t.assignee_name && !isIT() ? ', ' + t.assignee_name : ''}`;
  $('dDetails').textContent = d.details;
  $('dIT').hidden = !isIT();
  document.querySelectorAll('#dIT [data-s]').forEach((b) => { const on = b.dataset.s === t.status; b.setAttribute('aria-pressed', on); b.disabled = on; }); $('reopen').hidden = !d.canReopen; $('dTalk').hidden = !d.read;
  $('assignee').innerHTML = '<option value="">Nobody yet</option>' + d.itStaff.map((p) => `<option value="${esc(p.id)}">${esc(p.name)}</option>`).join(''); $('assignee').value = d.assignee;
  $('thread').innerHTML = d.messages.map((m) => `<div class="msg ${!!m.by_it === isIT() ? 'me' : ''}"><small>${esc(m.name)}, ${ago(m.at)}</small>${esc(m.text)}</div>`).join('') || '<p>No messages yet.</p>';
  $('events').innerHTML = d.events.map((e) => `<li>${esc(e.name)} ${esc(e.what)}, ${esc(new Date(e.at).toLocaleString('en-MY'))}</li>`).join('');
  $('dErr').textContent = ''; if (!$('tDlg').open) { $('msg').value = ''; $('tDlg').showModal(); $('tDlg').scrollTop = 0; }
}
async function act(route, body, err) { try { await call(route, body); await load(); return true; } catch (e) { err.textContent = e.message; } }
const fromHash = () => { const m = /^#t(\d+)$/.exec(location.hash); if (m) { tab = 'tickets'; show(); openTicket(Number(m[1])); } };
const go = (t) => { tab = t; show(); };

$('tabs').onclick = (e) => { const b = e.target.closest('[data-t]'); if (b) go(b.dataset.t); };
$('raise').onsubmit = async (e) => { e.preventDefault(); const b = e.submitter; if (b) b.disabled = true;
  try { const d = await call('tickets', { title: $('title').value, category: $('category').value, location: $('location').value, details: $('details').value, stopped: $('stopped').checked });
    e.target.reset(); $('rErr').className = 'err ok'; $('rErr').textContent = `Ticket #${d.id} sent${d.priority === 'red' ? ' and IT\'s phone is ringing' : ''}. Follow it under Tickets.`; await load();
  } catch (x) { $('rErr').className = 'err'; $('rErr').textContent = x.message; } if (b) b.disabled = false; };
$('recent').onclick = (e) => { const b = e.target.closest('[data-id]'); if (b) openTicket(Number(b.dataset.id)); };
$('seeAll').onclick = () => go('tickets');
$('list').onclick = (e) => { const b = e.target.closest('[data-id]'); if (b) openTicket(Number(b.dataset.id)); };
$('ack').onclick = (e) => act('tickets/' + e.target.dataset.id, { status: 'acknowledged' }, $('tErr'));
$('later').onclick = () => { tickets.forEach((t) => { if (t.priority === 'red' && t.status === 'new') hiddenAlarms.add(t.id); }); render(); };
$('dIT').onclick = async (e) => { const s = e.target.dataset?.s; if (s && await act('tickets/' + openId, { status: s }, $('dErr'))) $('tDlg').close(); };
$('assignee').onchange = async () => { if (await act('tickets/' + openId, { assignee: $('assignee').value }, $('dErr'))) openTicket(openId); };
$('reopen').onclick = async () => { hiddenAlarms.delete(openId); if (await act(`tickets/${openId}/reopen`, {}, $('dErr'))) $('tDlg').close(); };
$('mForm').onsubmit = async (e) => { e.preventDefault(); const b = e.submitter; if (b) b.disabled = true; if (await act(`tickets/${openId}/messages`, { text: $('msg').value }, $('dErr'))) { $('msg').value = ''; await openTicket(openId); } if (b) b.disabled = false; };
$('tDlg').onclose = () => { if (location.hash) history.replaceState(null, '', location.pathname); };
document.querySelectorAll('.close').forEach((b) => b.onclick = () => b.closest('dialog').close());
$('search').oninput = render;
$('filter').onclick = (e) => { const b = e.target.closest('[data-f]'); if (!b) return; filter = b.dataset.f; for (const x of $('filter').children) x.setAttribute('aria-pressed', x === b); render(); };
$('sound').onclick = async () => { audio ||= new (window.AudioContext || window.webkitAudioContext)(); await audio.resume(); $('sound').textContent = 'Sound is on'; lastBeep = 0; beep(); };
$('test').onclick = async () => { $('tErr').textContent = 'Sending…'; try { const r = await call('test-alarm', {});
  $('tErr').textContent = r.push ? `Sent to ${r.push} device(s). Your phone should buzz now.${conf.pushover ? '' : ' (Pushover siren not set up yet.)'}` : 'No phone is set up yet. Open WeRide on your phone and turn on push alerts.'; } catch (x) { $('tErr').textContent = x.message; } };
addEventListener('hashchange', fromHash);
document.addEventListener('visibilitychange', () => { if (!document.hidden) load(); });
setInterval(load, isIT() ? 5000 : 15000);

$('category').innerHTML = conf.categories.map((c) => `<option>${esc(c)}</option>`).join('');
show(); load().then(fromHash);
}
</script>
</body>
</html>
