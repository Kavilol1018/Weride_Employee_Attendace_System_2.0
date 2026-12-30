<?php
// IT tickets JSON API. Access rules and settings are in it_tickets_config.php.
require_once 'db_connect.php';
require_once 'it_tickets_config.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

class ItBad extends Exception {}
function it_out($data, $code = 200) { http_response_code($code); echo json_encode($data); exit(); }

$emp_id = strtoupper($_SESSION['emp_id'] ?? '');
$access = isset($_SESSION['user_id']) ? it_ticket_access($emp_id) : null;
if (!$access) it_out(['error' => 'You do not have access to IT tickets.'], 403);
$is_it = $access === 'it';

it_tickets_ensure_tables($conn);

// The person's current name and role come from the database, not from the browser.
$st = $conn->prepare("SELECT name, role FROM employees WHERE emp_id = ? LIMIT 1");
$st->bind_param('s', $emp_id);
$st->execute();
$meRow = $st->get_result()->fetch_assoc() ?: ['name' => $_SESSION['name'] ?? $emp_id, 'role' => $_SESSION['role'] ?? 'employee'];
$myName = $meRow['name'];
$myRole = strtolower($meRow['role']);

$action = $_GET['action'] ?? '';
$post = $_SERVER['REQUEST_METHOD'] === 'POST';
$b = [];
if ($post) {
    // JSON plus the CSRF token: stops other websites from posting as a signed-in person.
    $tok = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!str_starts_with($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') || !hash_equals($_SESSION['csrf_token'] ?? '', $tok)) {
        it_out(['error' => 'Please refresh the page and try again.'], 403);
    }
    $b = json_decode(file_get_contents('php://input'), true);
    if (!is_array($b)) $b = [];
}
// The session is not needed after this point; release its lock so polling does not block other pages.
session_write_close();

function it_text($v, $max, $label, $need = true) {
    $s = is_string($v) ? trim($v) : '';
    if ($need && $s === '') throw new ItBad("Fill in: $label.");
    if (mb_strlen($s) > $max) throw new ItBad("$label is too long (max $max characters).");
    return $s;
}
function it_q($conn, $sql, $types = '', ...$args) {
    $st = $conn->prepare($sql);
    if ($types !== '') $st->bind_param($types, ...$args);
    $st->execute();
    return $st;
}
function it_event($conn, $id, $name, $what) {
    it_q($conn, "INSERT INTO it_ticket_events (ticket_id, name, what, created_at) VALUES (?, ?, ?, NOW())", 'iss', $id, $name, $what);
}
function it_ticket($conn, $id) {
    return it_q($conn, "SELECT * FROM it_tickets WHERE id = ?", 'i', $id)->get_result()->fetch_assoc();
}
function it_link($id) {
    $host = $_SERVER['HTTP_HOST'] ?? 'weride.space';
    return 'https://' . $host . '/it_tickets.php#t' . $id;
}
function it_short($s, $n = 60) { return mb_strlen($s) > $n ? mb_substr($s, 0, $n - 1) . '…' : $s; }

// Alert every IT staff member: in-app bell + phone push, and Pushover if it is set up.
function it_alert_it($conn, $t, $title, $body) {
    foreach (IT_SUPPORT_STAFF as $it_id) {
        if ($it_id === $t['emp_id']) continue; // IT testing their own ticket still gets the dashboard alarm
        notify_employee($conn, $it_id, $title, $body, 'it_tickets.php#t' . $t['id'], 'it-ticket-' . $t['id']);
    }
}

try {
    if ($action === 'list' && !$post) {
        if ($is_it) {
            // Pick up "Acknowledge" taps made in the Pushover app (checked at most every 30 seconds per ticket).
            if (it_pushover_ready()) {
                $r = $conn->query("SELECT id, receipt FROM it_tickets WHERE status = 'new' AND priority = 'red' AND receipt IS NOT NULL
                                   AND (receipt_checked IS NULL OR receipt_checked < NOW() - INTERVAL 30 SECOND) LIMIT 5");
                while ($r && $x = $r->fetch_assoc()) {
                    it_q($conn, "UPDATE it_tickets SET receipt_checked = NOW() WHERE id = ?", 'i', $x['id']);
                    if (it_pushover_acked($x['receipt'])) {
                        $ch = it_q($conn, "UPDATE it_tickets SET status = 'acknowledged', acked_at = COALESCE(acked_at, NOW()) WHERE id = ? AND status = 'new'", 'i', $x['id']);
                        if ($ch->affected_rows) it_event($conn, (int)$x['id'], 'IT phone', 'acknowledged');
                    }
                }
            }
            $where = '1=1'; $types = ''; $args = [];
        } else {
            $where = 't.emp_id = ?'; $types = 's'; $args = [$emp_id];
        }
        $sql = "SELECT t.id, t.emp_id, t.name, t.role, t.title, t.category, t.location, t.priority, t.status, t.assignee,
                       t.created_at, t.acked_at, t.resolved_at, t.push_error, COALESCE(a.name, '') AS assignee_name,
                       (SELECT m.by_it FROM it_ticket_messages m WHERE m.ticket_id = t.id ORDER BY m.id DESC LIMIT 1) AS last_by_it,
                       (SELECT COUNT(*) FROM it_ticket_messages m WHERE m.ticket_id = t.id) AS msg_count,
                       COALESCE(g.name, CASE WHEN e.role = 'gl' THEN e.name END, '') AS team
                FROM it_tickets t LEFT JOIN employees a ON a.emp_id = t.assignee
                LEFT JOIN employees e ON e.emp_id = t.emp_id
                LEFT JOIN employees g ON g.emp_id = e.group_leader_id AND e.group_leader_id <> ''
                WHERE $where
                ORDER BY t.status = 'resolved', FIELD(t.priority, 'red', 'amber', 'normal'),
                         CASE WHEN t.status = 'resolved' THEN -UNIX_TIMESTAMP(t.created_at) ELSE UNIX_TIMESTAMP(t.created_at) END
                LIMIT 500";
        $rows = it_q($conn, $sql, $types, ...$args)->get_result()->fetch_all(MYSQLI_ASSOC);
        foreach ($rows as &$row) {
            $row['id'] = (int)$row['id'];
            $row['mine'] = $row['emp_id'] === $emp_id;
            $row['msg_count'] = (int)$row['msg_count'];
            $row['last_by_it'] = $row['last_by_it'] === null ? null : (int)$row['last_by_it'];
            if (!$is_it) unset($row['push_error']);
        }
        it_out(['tickets' => $rows]);
    }

    if ($action === 'ticket' && !$post) {
        $t = it_ticket($conn, (int)($_GET['id'] ?? 0));
        if (!$t || (!$is_it && $t['emp_id'] !== $emp_id)) it_out(['error' => 'Ticket not found.'], 404);
        $msgs = it_q($conn, "SELECT name, by_it, body, created_at FROM it_ticket_messages WHERE ticket_id = ? ORDER BY id", 'i', $t['id'])->get_result()->fetch_all(MYSQLI_ASSOC);
        $events = it_q($conn, "SELECT name, what, created_at FROM it_ticket_events WHERE ticket_id = ? ORDER BY id", 'i', $t['id'])->get_result()->fetch_all(MYSQLI_ASSOC);
        $itStaff = [];
        if ($is_it) {
            $ph = implode(',', array_fill(0, count(IT_SUPPORT_STAFF), '?'));
            $itStaff = it_q($conn, "SELECT emp_id, name FROM employees WHERE emp_id IN ($ph) ORDER BY name", str_repeat('s', count(IT_SUPPORT_STAFF)), ...IT_SUPPORT_STAFF)->get_result()->fetch_all(MYSQLI_ASSOC);
        }
        unset($t['receipt'], $t['receipt_checked']);
        if (!$is_it) unset($t['push_error']);
        $t['id'] = (int)$t['id'];
        it_out(['ticket' => $t, 'messages' => $msgs, 'events' => $events, 'itStaff' => $itStaff,
                'canReopen' => $t['emp_id'] === $emp_id && $t['status'] === 'resolved']);
    }

    if ($action === 'create' && $post) {
        $n = it_q($conn, "SELECT COUNT(*) c FROM it_tickets WHERE emp_id = ? AND created_at > NOW() - INTERVAL 10 MINUTE", 's', $emp_id)->get_result()->fetch_assoc()['c'];
        if ($n >= 10) throw new ItBad('That is a lot of tickets. Please wait a few minutes.');
        $title = it_text($b['title'] ?? '', 120, 'What is wrong');
        $category = $b['category'] ?? '';
        if (!in_array($category, IT_CATEGORIES, true)) throw new ItBad('Choose a category.');
        $location = it_text($b['location'] ?? '', 80, 'Location');
        $details = it_text($b['details'] ?? '', 2000, 'Details', false);
        // Priority comes from the person's WeRide role, never from the form.
        $priority = in_array($myRole, IT_RED_ROLES, true) ? 'red' : (($b['stopped'] ?? false) === true ? 'amber' : 'normal');
        $assignee = (IT_MAIN !== '' && in_array(IT_MAIN, IT_SUPPORT_STAFF, true)) ? IT_MAIN : '';
        it_q($conn, "INSERT INTO it_tickets (emp_id, name, role, title, category, location, details, priority, assignee, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())",
            'sssssssss', $emp_id, $myName, $myRole, $title, $category, $location, $details, $priority, $assignee);
        $id = $conn->insert_id;
        it_event($conn, $id, $myName, 'raised the ticket');
        if ($assignee !== '') {
            $main = it_q($conn, "SELECT name FROM employees WHERE emp_id = ?", 's', $assignee)->get_result()->fetch_assoc();
            it_event($conn, $id, 'WeRide', 'assigned it to ' . ($main['name'] ?? $assignee));
        }
        $t = it_ticket($conn, $id);
        $roleLabel = strtoupper($myRole === 'employee' ? 'staff' : $myRole);
        $head = $priority === 'red' ? "🔴 $roleLabel ticket #$id" : ($priority === 'amber' ? "🟠 Work stopped #$id" : "IT ticket #$id");
        it_alert_it($conn, $t, $head, "#$id " . it_short($title) . " · $category, $location · " . $myName);
        // Pushover gets only the role, category and location: names and details stay on WeRide.
        [$receipt, $err] = it_pushover_send($head, "$category, $location", $priority, it_link($id));
        if ($receipt || $err) it_q($conn, "UPDATE it_tickets SET receipt = ?, push_error = ? WHERE id = ?", 'ssi', $receipt, $err, $id);
        it_out(['id' => $id, 'priority' => $priority]);
    }

    if (preg_match('/^(reply|update|reopen)$/', $action) && $post) {
        $t = it_ticket($conn, (int)($b['id'] ?? 0));
        if (!$t || (!$is_it && $t['emp_id'] !== $emp_id)) it_out(['error' => 'Ticket not found.'], 404);
        $id = (int)$t['id'];

        if ($action === 'reply') {
            $msg = it_text($b['text'] ?? '', 1000, 'Message');
            $n = it_q($conn, "SELECT COUNT(*) c FROM it_ticket_messages WHERE ticket_id = ? AND created_at > NOW() - INTERVAL 1 MINUTE", 'i', $id)->get_result()->fetch_assoc()['c'];
            if ($n >= 10) throw new ItBad('Please wait a minute before sending more.');
            it_q($conn, "INSERT INTO it_ticket_messages (ticket_id, emp_id, name, by_it, body, created_at) VALUES (?, ?, ?, ?, ?, NOW())", 'issis', $id, $emp_id, $myName, $is_it ? 1 : 0, $msg);
            if ($is_it) {
                if ($t['status'] === 'new') {
                    it_q($conn, "UPDATE it_tickets SET status = 'acknowledged', acked_at = COALESCE(acked_at, NOW()) WHERE id = ?", 'i', $id);
                    it_event($conn, $id, $myName, 'acknowledged');
                    it_pushover_cancel($t['receipt']);
                }
                if ($t['emp_id'] !== $emp_id) notify_employee($conn, $t['emp_id'], "IT replied on ticket #$id", "IT replied on ticket #$id: " . it_short($msg, 90), 'it_tickets.php#t' . $id, 'it-ticket-' . $id);
            } else {
                it_alert_it($conn, $t, "New reply on ticket #$id", "#$id " . $myName . ': ' . it_short($msg, 90));
            }
            it_out(['ok' => true]);
        }

        if ($action === 'reopen') {
            if ($t['emp_id'] !== $emp_id || $t['status'] !== 'resolved') throw new ItBad('You can only reopen your own resolved tickets.');
            it_q($conn, "UPDATE it_tickets SET status = 'new', resolved_at = NULL, receipt = NULL, receipt_checked = NULL, push_error = '' WHERE id = ?", 'i', $id);
            it_event($conn, $id, $myName, 'reopened the ticket');
            $t = it_ticket($conn, $id);
            $head = ($t['priority'] === 'red' ? '🔴 ' : '') . "Ticket #$id reopened";
            it_alert_it($conn, $t, $head, "#$id reopened: " . it_short($t['title']) . ' · ' . $myName);
            [$receipt, $err] = it_pushover_send($head, $t['category'] . ', ' . $t['location'], $t['priority'], it_link($id));
            if ($receipt || $err) it_q($conn, "UPDATE it_tickets SET receipt = ?, push_error = ? WHERE id = ?", 'ssi', $receipt, $err, $id);
            it_out(['ok' => true]);
        }

        // update: IT only. Change status and/or assignee.
        if (!$is_it) it_out(['error' => 'IT only.'], 403);
        $status = array_key_exists('status', $b) ? $b['status'] : $t['status'];
        if (!in_array($status, array_slice(IT_STATUSES, 1), true) && $status !== $t['status']) throw new ItBad('Choose a valid status.');
        $assignee = array_key_exists('assignee', $b) ? strtoupper(trim((string)$b['assignee'])) : $t['assignee'];
        if ($assignee !== '' && !in_array($assignee, IT_SUPPORT_STAFF, true)) throw new ItBad('Choose someone from IT.');
        $acked = $status === 'new' ? $t['acked_at'] : ($t['acked_at'] ?: date('Y-m-d H:i:s'));
        $resolved = $status === 'resolved' ? ($t['resolved_at'] ?: date('Y-m-d H:i:s')) : null;
        it_q($conn, "UPDATE it_tickets SET status = ?, assignee = ?, acked_at = ?, resolved_at = ? WHERE id = ?", 'ssssi', $status, $assignee, $acked, $resolved, $id);
        if ($status !== $t['status']) {
            it_event($conn, $id, $myName, $status === 'in progress' ? 'started work' : $status);
            // Tell the person when IT has seen it and when it is fixed (replies send their own notification).
            if ($t['emp_id'] !== $emp_id && in_array($status, ['acknowledged', 'resolved'], true)) {
                $words = ['acknowledged' => 'IT has seen your ticket', 'resolved' => 'IT marked your ticket as done'];
                notify_employee($conn, $t['emp_id'], ($words[$status] ?? 'Ticket updated') . " (#$id)", ($words[$status] ?? 'Ticket updated') . " (#$id): " . it_short($t['title'], 90), 'it_tickets.php#t' . $id, 'it-ticket-' . $id);
            }
        }
        if ($assignee !== $t['assignee']) {
            $who = $assignee === '' ? null : it_q($conn, "SELECT name FROM employees WHERE emp_id = ?", 's', $assignee)->get_result()->fetch_assoc();
            it_event($conn, $id, $myName, $who ? 'assigned it to ' . $who['name'] : 'removed the assignee');
        }
        if ($t['status'] === 'new' && $status !== 'new') it_pushover_cancel($t['receipt']);
        it_out(['ok' => true]);
    }

    if ($action === 'test-alarm' && $post) {
        if (!$is_it) it_out(['error' => 'IT only.'], 403);
        require_once __DIR__ . '/vapid_config.php';
        $sent = WebPushSender::sendToEmployee($conn, $emp_id, '🔴 Test IT alarm', 'This is how a GL, TL, HR or admin ticket arrives.', 'it_tickets.php', 'it-test-' . time());
        [$receipt, $err] = it_pushover_send('🔴 Test IT alarm', 'Tap Acknowledge to stop it', 'red', it_link(0));
        it_out(['push' => (int)$sent, 'pushover' => it_pushover_ready() ? ($err ?: 'sent') : 'not set up']);
    }

    if ($action === 'export' && !$post) {
        if (!$is_it) it_out(['error' => 'IT only.'], 403);
        $cols = ['id', 'created_at', 'emp_id', 'name', 'role', 'title', 'category', 'location', 'priority', 'status', 'acked_at', 'resolved_at', 'assignee'];
        $rows = $conn->query("SELECT " . implode(',', $cols) . " FROM it_tickets ORDER BY id")->fetch_all(MYSQLI_ASSOC);
        $cell = function ($v) { $c = (string)$v; if (preg_match('/^[=+\-@\t\r]/', $c)) $c = "'" . $c; return '"' . str_replace('"', '""', $c) . '"'; };
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="it-tickets-' . date('Y-m-d') . '.csv"');
        echo "\xEF\xBB\xBF" . implode(',', $cols) . "\r\n";
        foreach ($rows as $r) echo implode(',', array_map($cell, $r)) . "\r\n";
        exit();
    }

    it_out(['error' => 'Not found.'], 404);
} catch (ItBad $e) {
    it_out(['error' => $e->getMessage()], 400);
}
