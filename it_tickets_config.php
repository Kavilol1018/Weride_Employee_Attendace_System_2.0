<?php
// IT tickets: settings and shared helpers. Used by it_tickets.php, it_tickets_api.php and sidebar.php.

// Who works on tickets (sees every ticket, replies, changes status, gets the alarm). Employee IDs.
const IT_SUPPORT_STAFF = ['JSMY040']; // Varmen

// The main IT person: every new ticket is assigned to them automatically. Set to '' for no automatic assignment.
const IT_MAIN = 'JSMY040'; // Varmen

// Who may raise tickets. IT staff can always raise them too.
// Pilot: only these employee IDs. null opens it to every signed-in employee.
// Opens to everyone automatically at IT_TICKET_LAUNCH (Kuala Lumpur time); until then only the pilot list.
const IT_TICKET_LAUNCH = '2027-01-01 08:00:00';
define('IT_TICKET_USERS', time() >= (new DateTime(IT_TICKET_LAUNCH, new DateTimeZone('Asia/Kuala_Lumpur')))->getTimestamp()
    ? null
    : ['JSMY030']); // Shiva

// WeRide roles whose tickets set off the red alarm.
const IT_RED_ROLES = ['gl', 'tl', 'hr', 'admin'];

const IT_CATEGORIES = ['PC or laptop', 'Monitor or accessories', 'Network or Wi-Fi', 'Software or login', 'Printer', 'Other'];
const IT_STATUSES = ['new', 'acknowledged', 'in progress', 'resolved'];

// Optional siren on the IT iPhone through Pushover. The keys are kept in a file OUTSIDE the web folder,
// so they never reach GitHub or the browser. Create it next to public_html as it_tickets_secrets.php with:
//   <?php const PUSHOVER_USER = 'your user key'; const PUSHOVER_TOKEN = 'your app token';
if (is_file(dirname(__DIR__) . '/it_tickets_secrets.php')) require_once dirname(__DIR__) . '/it_tickets_secrets.php';

/** 'it', 'user' or null (no access) for an employee ID. */
function it_ticket_access($emp_id) {
    $emp_id = strtoupper(trim((string)$emp_id));
    if ($emp_id === '') return null;
    if (in_array($emp_id, IT_SUPPORT_STAFF, true)) return 'it';
    if (IT_TICKET_USERS === null || in_array($emp_id, IT_TICKET_USERS, true)) return 'user';
    return null;
}

function it_tickets_ensure_tables($conn) {
    static $done = false;
    if ($done) return;
    $done = true;
    mysqli_query($conn, "CREATE TABLE IF NOT EXISTS it_tickets (
        id INT AUTO_INCREMENT PRIMARY KEY,
        emp_id VARCHAR(50) NOT NULL,
        name VARCHAR(150) NOT NULL,
        role VARCHAR(20) NOT NULL,
        title VARCHAR(120) NOT NULL,
        category VARCHAR(40) NOT NULL,
        location VARCHAR(80) NOT NULL,
        details TEXT NOT NULL,
        priority VARCHAR(10) NOT NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'new',
        assignee VARCHAR(50) NOT NULL DEFAULT '',
        created_at DATETIME NOT NULL,
        acked_at DATETIME NULL,
        resolved_at DATETIME NULL,
        receipt VARCHAR(64) NULL,
        receipt_checked DATETIME NULL,
        push_error VARCHAR(255) NOT NULL DEFAULT '',
        KEY idx_emp (emp_id),
        KEY idx_status (status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
    mysqli_query($conn, "CREATE TABLE IF NOT EXISTS it_ticket_messages (
        id INT AUTO_INCREMENT PRIMARY KEY,
        ticket_id INT NOT NULL,
        emp_id VARCHAR(50) NOT NULL,
        name VARCHAR(150) NOT NULL,
        by_it TINYINT(1) NOT NULL DEFAULT 0,
        body TEXT NOT NULL,
        created_at DATETIME NOT NULL,
        KEY idx_ticket (ticket_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
    mysqli_query($conn, "CREATE TABLE IF NOT EXISTS it_ticket_events (
        id INT AUTO_INCREMENT PRIMARY KEY,
        ticket_id INT NOT NULL,
        name VARCHAR(150) NOT NULL,
        what VARCHAR(160) NOT NULL,
        created_at DATETIME NOT NULL,
        KEY idx_ticket (ticket_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
}

function it_pushover_ready() {
    return defined('PUSHOVER_USER') && defined('PUSHOVER_TOKEN') && PUSHOVER_USER !== '' && PUSHOVER_TOKEN !== '';
}

/** Sends a Pushover alert. Red = emergency: rings every 30 s for up to 3 h until acknowledged. Returns [receipt, error]. */
function it_pushover_send($title, $message, $priority, $url) {
    if (!it_pushover_ready() || !function_exists('curl_init')) return [null, ''];
    $red = $priority === 'red';
    $fields = ['token' => PUSHOVER_TOKEN, 'user' => PUSHOVER_USER, 'title' => $title, 'message' => $message,
        'url' => $url, 'url_title' => 'Open ticket', 'priority' => $red ? 2 : ($priority === 'amber' ? 1 : 0),
        'sound' => $red ? 'siren' : 'pushover'];
    if ($red) { $fields['retry'] = 30; $fields['expire'] = 10800; }
    $ch = curl_init('https://api.pushover.net/1/messages.json');
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($fields), CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10]);
    $out = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($code !== 200) return [null, "Pushover refused the alert ($code). Check the keys."];
    $j = json_decode($out, true);
    return [$j['receipt'] ?? null, ''];
}

function it_pushover_cancel($receipt) {
    if (!$receipt || !it_pushover_ready() || !function_exists('curl_init')) return;
    $ch = curl_init('https://api.pushover.net/1/receipts/' . rawurlencode($receipt) . '/cancel.json');
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query(['token' => PUSHOVER_TOKEN]), CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8]);
    curl_exec($ch);
    curl_close($ch);
}

/** True if someone tapped Acknowledge in the Pushover app. */
function it_pushover_acked($receipt) {
    if (!$receipt || !it_pushover_ready() || !function_exists('curl_init')) return false;
    $ch = curl_init('https://api.pushover.net/1/receipts/' . rawurlencode($receipt) . '.json?token=' . rawurlencode(PUSHOVER_TOKEN));
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8]);
    $out = curl_exec($ch);
    curl_close($ch);
    $j = json_decode((string)$out, true);
    return is_array($j) && (int)($j['acknowledged'] ?? 0) === 1;
}
