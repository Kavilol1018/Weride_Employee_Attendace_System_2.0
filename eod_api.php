<?php
// End of Day productivity JSON API. Who can use it is set in eod_config.php.
require_once 'db_connect.php';
require_once 'eod_config.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function eod_out($data, $code = 200) { http_response_code($code); echo json_encode($data); exit(); }

$emp_id = strtoupper($_SESSION['emp_id'] ?? '');
$access = isset($_SESSION['user_id']) ? eod_access($emp_id, $_SESSION['role'] ?? '') : null;
if (!$access) eod_out(['error' => 'You do not have access to the End of Day form.'], 403);
$is_admin = $access === 'admin';

$action = $_GET['action'] ?? '';
$post = $_SERVER['REQUEST_METHOD'] === 'POST';
$b = [];
if ($post) {
    // JSON plus the CSRF token: stops other websites from posting as a signed-in person.
    $tok = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!str_starts_with($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') || !hash_equals($_SESSION['csrf_token'] ?? '', $tok)) {
        eod_out(['error' => 'Please refresh the page and try again.'], 403);
    }
    $b = json_decode(file_get_contents('php://input'), true);
    if (!is_array($b)) $b = [];
}
session_write_close();

eod_ensure_tables($conn);
$me = eod_me($conn, $emp_id);
$today = date('Y-m-d');

function eod_row($r) {
    return ['id' => (int)$r['id'], 'emp_id' => $r['emp_id'], 'name' => $r['name'], 'welabel' => $r['welabel_id'], 'leader' => $r['leader_name'],
        'date' => $r['work_date'], 'shift' => $r['shift'], 'project' => $r['project'], 'status' => $r['status'], 'reason' => $r['reason'],
        'hours' => (float)$r['hours'], 'boxes' => $r['boxes'] === null ? null : (int)$r['boxes'], 'tasks' => $r['tasks'] === null ? null : (int)$r['tasks'],
        'frames' => $r['frames'] === null ? null : (int)$r['frames'], 'remarks' => $r['remarks'], 'at' => $r['created_at']];
}
function eod_rows($conn, $sql, $types, ...$args) {
    $st = $conn->prepare($sql);
    if ($types) $st->bind_param($types, ...$args);
    $st->execute();
    return $st->get_result()->fetch_all(MYSQLI_ASSOC);
}
function eod_day_total($conn, $emp_id, $date) {
    $r = eod_rows($conn, "SELECT COALESCE(SUM(hours), 0) h FROM eod_entries WHERE emp_id = ? AND work_date = ?", 'ss', $emp_id, $date);
    return (float)$r[0]['h'];
}
function eod_valid_date($d) {
    $x = DateTime::createFromFormat('Y-m-d', (string)$d);
    return $x && $x->format('Y-m-d') === $d;
}

// Today's total for the signed-in person (the dashboard asks before Clock Out).
if ($action === 'today') {
    $short = eod_rows($conn, "SELECT id FROM eod_short_days WHERE emp_id = ? AND work_date = ? LIMIT 1", 'ss', $emp_id, $today);
    eod_out(['date' => $today, 'hours' => eod_day_total($conn, $emp_id, $today), 'day' => EOD_DAY_HOURS, 'short' => (bool)$short, 'form' => $access === 'user']);
}

// The person's own forms (last 60 days).
if ($action === 'mine') {
    $rows = eod_rows($conn, "SELECT * FROM eod_entries WHERE emp_id = ? AND work_date >= DATE_SUB(CURDATE(), INTERVAL 60 DAY) ORDER BY work_date DESC, id DESC", 's', $emp_id);
    eod_out(['rows' => array_map('eod_row', $rows)]);
}

// Admin: every form and every short day in a date range (default: last 90 days).
if ($action === 'report') {
    if (!$is_admin) eod_out(['error' => 'Only admin can see the report.'], 403);
    $from = eod_valid_date($_GET['from'] ?? '') ? $_GET['from'] : date('Y-m-d', strtotime('-90 days'));
    $to = eod_valid_date($_GET['to'] ?? '') ? $_GET['to'] : $today;
    $rows = eod_rows($conn, "SELECT * FROM eod_entries WHERE work_date BETWEEN ? AND ? ORDER BY work_date DESC, id DESC LIMIT 20000", 'ss', $from, $to);
    $short = eod_rows($conn, "SELECT emp_id, name, work_date, hours, reason, created_at FROM eod_short_days WHERE work_date BETWEEN ? AND ? ORDER BY id", 'ss', $from, $to);
    $leaders = array_column(eod_rows($conn, "SELECT DISTINCT name FROM employees WHERE role = 'gl' ORDER BY name", ''), 'name');
    eod_out(['from' => $from, 'to' => $to, 'rows' => array_map('eod_row', $rows), 'short' => $short, 'leaders' => $leaders]);
}

if (!$post) eod_out(['error' => 'Unknown action.'], 400);

// Submit one activity.
if ($action === 'add') {
    if ($access !== 'user') eod_out(['error' => 'This account does not fill in the form.'], 403);
    $date = (string)($b['date'] ?? '');
    if (!eod_valid_date($date) || $date > $today || $date < date('Y-m-d', strtotime('-14 days'))) eod_out(['error' => 'Pick a date from the last 14 days.'], 400);
    $shift = (string)($b['shift'] ?? '');
    if (!in_array($shift, EOD_SHIFTS, true)) eod_out(['error' => 'Please choose a work shift.'], 400);
    $project = (string)($b['project'] ?? '');
    if ($project !== '' && !in_array($project, EOD_PROJECTS, true)) eod_out(['error' => 'Unknown project ID.'], 400);
    $status = (string)($b['status'] ?? '');
    if ($status !== '' && !in_array($status, EOD_STATUSES, true)) eod_out(['error' => 'Unknown work status.'], 400);
    $reason = (string)($b['reason'] ?? '');
    if ($reason !== '' && !in_array($reason, EOD_REASONS, true)) eod_out(['error' => 'Unknown non production status.'], 400);
    if ($status !== 'Non Production') $reason = '';
    if ($shift === 'Absent') { $status = ''; $reason = ''; }
    $hours = $b['hours'] ?? null;
    if (!is_numeric($hours) || $hours < 0 || $hours > 24) eod_out(['error' => 'Enter hours as a number, for example 8.'], 400);
    $hours = round((float)$hours, 2);
    if ($hours == 0 && $shift !== 'Absent') eod_out(['error' => 'Hours must be more than 0.'], 400);
    $n = function ($k) use ($b, $project, $shift) {
        $v = $b[$k] ?? null;
        if ($v === null || $v === '' || $project === '' || $shift === 'Absent') return null;
        if (!is_numeric($v) || (int)$v != $v || $v < 0 || $v > 100000000) eod_out(['error' => 'Boxes, tasks and frames must be whole numbers.'], 400);
        return (int)$v;
    };
    $boxes = $n('boxes'); $tasks = $n('tasks'); $frames = $n('frames');
    $remarks = trim((string)($b['remarks'] ?? ''));
    if (mb_strlen($remarks) > 2000) eod_out(['error' => 'Remarks are too long.'], 400);
    $now = date('Y-m-d H:i:s');
    $st = $conn->prepare("INSERT INTO eod_entries (emp_id, name, welabel_id, leader_id, leader_name, work_date, shift, project, status, reason, hours, boxes, tasks, frames, remarks, created_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $st->bind_param('ssssssssssdiiiss', $emp_id, $me['name'], $me['welabel_id'], $me['leader_id'], $me['leader_name'], $date, $shift, $project, $status, $reason, $hours, $boxes, $tasks, $frames, $remarks, $now);
    if (!$st->execute()) eod_out(['error' => 'Could not save. Please try again.'], 500);
    $id = $conn->insert_id;
    $row = eod_rows($conn, "SELECT * FROM eod_entries WHERE id = ?", 'i', $id)[0];
    eod_out(['row' => eod_row($row), 'total' => eod_day_total($conn, $emp_id, $date)]);
}

// Delete: admin any form; staff only their own from today (to fix a mistake).
if ($action === 'del') {
    $id = (int)($b['id'] ?? 0);
    $r = eod_rows($conn, "SELECT emp_id, work_date FROM eod_entries WHERE id = ?", 'i', $id);
    if (!$r) eod_out(['error' => 'Already deleted.'], 404);
    if (!$is_admin && ($r[0]['emp_id'] !== $emp_id || $r[0]['work_date'] !== $today)) eod_out(['error' => 'You can only delete your own forms from today.'], 403);
    $st = $conn->prepare("DELETE FROM eod_entries WHERE id = ?");
    $st->bind_param('i', $id);
    $st->execute();
    eod_out(['ok' => true]);
}

// Clock out without 8 hours: keep the reason so admin sees it in the report.
if ($action === 'short') {
    if ($access !== 'user') eod_out(['error' => 'Not needed for this account.'], 403);
    $reason = trim((string)($b['reason'] ?? ''));
    if (mb_strlen($reason) < 5) eod_out(['error' => 'Please say why you are clocking out before 8 hours.'], 400);
    if (mb_strlen($reason) > 500) eod_out(['error' => 'Please keep the reason short.'], 400);
    $hours = eod_day_total($conn, $emp_id, $today);
    $now = date('Y-m-d H:i:s');
    $st = $conn->prepare("INSERT INTO eod_short_days (emp_id, name, work_date, hours, reason, created_at) VALUES (?, ?, ?, ?, ?, ?)");
    $st->bind_param('sssdss', $emp_id, $me['name'], $today, $hours, $reason, $now);
    $st->execute();
    eod_out(['ok' => true]);
}

eod_out(['error' => 'Unknown action.'], 400);
