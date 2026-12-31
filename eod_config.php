<?php
// End of Day productivity form: settings and shared helpers. Used by eod.php, eod_form.php, eod_api.php and sidebar.php.

// Test: only these employee IDs fill in the form (and get it before Clock Out). null opens it to everyone.
const EOD_USERS = ['JSMY019']; // Tan Chun Hao

// Roles that see the Productivity Report (every submission, filters, CSV).
const EOD_REPORT_ROLES = ['admin'];

const EOD_DAY_HOURS = 8;
// true = Clock Out is blocked until the day's forms add up to 8 hours. false = Clock Out works as normal.
const EOD_CLOCKOUT_LOCK = false;

const EOD_PROJECTS = ['1684', '1825', '1839', '2DGripper', '1903', '573', '1902', '1792', '1938', '5395', '1992', '2016'];
const EOD_SHIFTS = ['Regular', 'Overtime', 'Absent'];
const EOD_STATUSES = ['Label', 'Audit', 'Non Production', 'Non Output - Project'];
const EOD_REASONS = ['Theory Training', '3D CompassX Training', 'DL3DV Video Collection', 'Meeting', 'Team Building', 'Other', 'Prayers', 'Coaching',
    'Technical issue/System downtime', 'Reading Guidelines', 'Annotating training data', 'Location Scouting Updates', 'Working on platform data'];

/** 'admin' (report), 'user' (form) or null (no access). */
function eod_access($emp_id, $role) {
    if (in_array(strtolower((string)$role), EOD_REPORT_ROLES, true)) return 'admin';
    $emp_id = strtoupper(trim((string)$emp_id));
    if ($emp_id === '') return null;
    if (EOD_USERS === null || in_array($emp_id, EOD_USERS, true)) return 'user';
    return null;
}

function eod_ensure_tables($conn) {
    static $done = false;
    if ($done) return;
    $done = true;
    mysqli_query($conn, "CREATE TABLE IF NOT EXISTS eod_entries (
        id INT AUTO_INCREMENT PRIMARY KEY,
        emp_id VARCHAR(50) NOT NULL,
        name VARCHAR(150) NOT NULL,
        welabel_id VARCHAR(150) NOT NULL DEFAULT '',
        leader_id VARCHAR(50) NOT NULL DEFAULT '',
        leader_name VARCHAR(150) NOT NULL DEFAULT '',
        work_date DATE NOT NULL,
        shift VARCHAR(20) NOT NULL,
        project VARCHAR(40) NOT NULL DEFAULT '',
        status VARCHAR(40) NOT NULL DEFAULT '',
        reason VARCHAR(60) NOT NULL DEFAULT '',
        hours DECIMAL(5,2) NOT NULL,
        boxes INT NULL,
        tasks INT NULL,
        frames INT NULL,
        remarks TEXT NOT NULL,
        created_at DATETIME NOT NULL,
        KEY idx_emp_date (emp_id, work_date),
        KEY idx_date (work_date)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
    // Clocked out without filling 8 hours (half-day leave, sent home sick...): the reason they gave.
    mysqli_query($conn, "CREATE TABLE IF NOT EXISTS eod_short_days (
        id INT AUTO_INCREMENT PRIMARY KEY,
        emp_id VARCHAR(50) NOT NULL,
        name VARCHAR(150) NOT NULL,
        work_date DATE NOT NULL,
        hours DECIMAL(5,2) NOT NULL,
        reason TEXT NOT NULL,
        created_at DATETIME NOT NULL,
        KEY idx_emp_date (emp_id, work_date),
        KEY idx_date (work_date)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
}

/** The signed-in person from the database: name, Welabel ID and group leader. */
function eod_me($conn, $emp_id) {
    $st = $conn->prepare("SELECT e.emp_id, e.name, e.role, COALESCE(e.welabel_id, '') welabel_id, COALESCE(e.group_leader_id, '') leader_id, COALESCE(g.name, '') leader_name
        FROM employees e LEFT JOIN employees g ON g.emp_id = e.group_leader_id WHERE e.emp_id = ? LIMIT 1");
    $st->bind_param('s', $emp_id);
    $st->execute();
    return $st->get_result()->fetch_assoc() ?: ['emp_id' => $emp_id, 'name' => $_SESSION['name'] ?? $emp_id, 'role' => $_SESSION['role'] ?? 'employee', 'welabel_id' => '', 'leader_id' => '', 'leader_name' => ''];
}
