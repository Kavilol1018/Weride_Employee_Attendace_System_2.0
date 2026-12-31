<?php
mysqli_report(MYSQLI_REPORT_OFF);
if ($_SERVER['SERVER_NAME'] === 'localhost' || $_SERVER['SERVER_NAME'] === '127.0.0.1') {
    // Local XAMPP Credentials
    $host = "localhost";
    $username = "root";
    $password = "";
    $database = "u251904595_lunchbreak"; 
} else {
    // Hostinger Live Credentials
    $host = "localhost"; // Usually localhost on Hostinger as well
    $username = "u251904595_phase2_1";
    $password = "Weridekl1234"; 
    $database = "u251904595_phase2_1";
}

$conn = @mysqli_connect($host, $username, $password, $database);

if (!$conn) {
    die("Connection failed: " . mysqli_connect_error());
}

// FORCE CORRECT TIMEZONE GLOBALLY
date_default_timezone_set('Asia/Kuala_Lumpur');
mysqli_query($conn, "SET time_zone = '+08:00'");



// Ensure session is active with 30-day lifetime
if (session_status() === PHP_SESSION_NONE) {
    $cookie_lifetime = 60 * 60 * 24 * 30; // 30 days
    ini_set('session.gc_maxlifetime', $cookie_lifetime);
    if (!headers_sent()) {
        session_set_cookie_params([
            'lifetime' => $cookie_lifetime,
            'path' => '/',
            'domain' => '',
            'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on',
            'httponly' => true,
            'samesite' => 'Lax'
        ]);
    }
    session_start();
}

// Auto Schema Migration Setup (run once per session to maintain high page loading speed)
// Bump this version whenever db_setup.php changes, so already logged-in sessions pick up new columns
$db_setup_version = '2026-12-notifications';
if (($_SESSION['db_setup_done'] ?? '') !== $db_setup_version) {
    include_once __DIR__ . '/db_setup.php';
    $_SESSION['db_setup_done'] = $db_setup_version;
}

// Check for Persistent "Stay Logged In" Cookie if session is empty
if (empty($_SESSION['user_id']) && !empty($_COOKIE['weride_remember'])) {
    $cookie_parts = explode(':', $_COOKIE['weride_remember']);
    if (count($cookie_parts) === 2) {
        $selector = mysqli_real_escape_string($conn, $cookie_parts[0]);
        $validator = $cookie_parts[1];
        
        $token_query = mysqli_query($conn, "SELECT id, emp_id, token_hash, expires_at FROM remember_tokens WHERE selector = '$selector' AND expires_at > NOW() LIMIT 1");
        if ($token_query && mysqli_num_rows($token_query) > 0) {
            $token_row = mysqli_fetch_assoc($token_query);
            if (hash_equals($token_row['token_hash'], hash('sha256', $validator))) {
                // Token matches! Auto-login the employee
                $saved_emp_id = mysqli_real_escape_string($conn, $token_row['emp_id']);
                $emp_query = mysqli_query($conn, "SELECT id, emp_id, name, role, profile_picture FROM employees WHERE emp_id = '$saved_emp_id' LIMIT 1");
                if ($emp_query && $emp_row = mysqli_fetch_assoc($emp_query)) {
                    $_SESSION['user_id'] = $emp_row['id'];
                    $_SESSION['emp_id'] = $emp_row['emp_id'];
                    $_SESSION['name'] = $emp_row['name'];
                    $_SESSION['role'] = $emp_row['role'];
                    $_SESSION['profile_picture'] = $emp_row['profile_picture'] ?? null;
                    if (empty($_SESSION['csrf_token'])) {
                        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                    }
                }
            }
        }
    }
}

$role_slug = isset($_SESSION['role']) ? $_SESSION['role'] : 'employee';

// CSRF Token Generation
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/**
 * Global helper to insert in-app notification AND send Direct Web Push to employee's mobile/desktop devices
 */
function notify_employee($conn, $emp_id, $title, $message, $url = './', $tag = null) {
    if (!$conn || empty($emp_id)) return false;
    $escaped_emp = mysqli_real_escape_string($conn, $emp_id);
    $escaped_msg = mysqli_real_escape_string($conn, $message);
    @mysqli_query($conn, "INSERT INTO employee_notifications (emp_id, message, is_read, created_at) VALUES ('$escaped_emp', '$escaped_msg', 0, NOW())");
    
    if (file_exists(__DIR__ . '/vapid_config.php')) {
        require_once __DIR__ . '/vapid_config.php';
        WebPushSender::sendToEmployee($conn, $emp_id, $title, $message, $url, $tag ?: ('notif-' . time()));
    }
    return true;
}

/**
 * Copies employees into deleted_employees before they are deleted, so their names stay in old reports.
 * The two tables have different columns, so they are listed by name. Returns false if the copy failed;
 * callers must then NOT delete.
 */
function archive_employees($conn, $where_sql) {
    $cols = 'id, emp_id, welabel_id, name, password, employment_type, role, lunch_window, created_at, phone_number, login_attempts, lockout_time, phone_verified, phone_verification_code, phone_verification_expiry';
    return (bool)mysqli_query($conn, "INSERT INTO deleted_employees ($cols, deleted_at) SELECT $cols, NOW() FROM employees WHERE $where_sql");
}

function leave_actions_table($conn) {
    static $done = false;
    if ($done) return;
    $done = true;
    @mysqli_query($conn, "CREATE TABLE IF NOT EXISTS leave_request_actions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        leave_id INT NOT NULL,
        action VARCHAR(30) NOT NULL,
        by_emp_id VARCHAR(50) NOT NULL,
        by_name VARCHAR(150) NOT NULL,
        by_role VARCHAR(20) NOT NULL,
        created_at DATETIME NOT NULL,
        KEY idx_leave (leave_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
}

/**
 * Records who acted on a leave request, using the signed-in user.
 * $action: leader_approved, approved, rejected, cancelled or applied_on_behalf.
 */
function log_leave_action($conn, $leave_id, $action) {
    $leave_id = (int)$leave_id;
    if (!$conn || $leave_id <= 0) return;
    leave_actions_table($conn);
    $by = mysqli_real_escape_string($conn, $_SESSION['emp_id'] ?? '');
    $name = mysqli_real_escape_string($conn, $_SESSION['name'] ?? '');
    $role = mysqli_real_escape_string($conn, $_SESSION['role'] ?? '');
    $action = mysqli_real_escape_string($conn, $action);
    @mysqli_query($conn, "INSERT INTO leave_request_actions (leave_id, action, by_emp_id, by_name, by_role, created_at) VALUES ($leave_id, '$action', '$by', '$name', '$role', NOW())");
}

/** [leave_id => [action => latest row]] for the given leave IDs (all when null). */
function get_leave_actions($conn, $leave_ids = null) {
    leave_actions_table($conn);
    $where = '';
    if (is_array($leave_ids)) {
        $ids = array_filter(array_map('intval', $leave_ids));
        if (!$ids) return [];
        $where = 'WHERE leave_id IN (' . implode(',', $ids) . ')';
    }
    $out = [];
    $res = @mysqli_query($conn, "SELECT leave_id, action, by_emp_id, by_name, by_role, created_at FROM leave_request_actions $where ORDER BY id ASC");
    while ($res && $r = mysqli_fetch_assoc($res)) {
        $out[$r['leave_id']][$r['action']] = $r;
    }
    return $out;
}

function check_leave_capacity(mysqli $conn, string $start_date, string $end_date, string $emp_id, string $leave_type = 'Annual Leave') {
    // Capacity limit of 5 only applies to Annual Leave
    if (!empty($leave_type) && strpos(strtoupper($leave_type), 'ANNUAL') === false) {
        return true;
    }
    try {
        $gl_query = mysqli_query($conn, "SELECT IFNULL(NULLIF(group_leader_id, ''), emp_id) as gl_id FROM employees WHERE emp_id = '$emp_id'");
        $gl_row = mysqli_fetch_assoc($gl_query);
        if (!$gl_row) return true; // Safety check
        
        $gl_id = $gl_row['gl_id'];
        
        $start_dt = new DateTime($start_date);
        $end_dt = new DateTime($end_date);
        $end_dt->modify('+1 day'); // Make interval inclusive of end date
        
        $period = new DatePeriod($start_dt, new DateInterval('P1D'), $end_dt);
        
        foreach ($period as $dt) {
            $date_str = $dt->format('Y-m-d');
            
            $query = "SELECT COUNT(DISTINCT l.emp_id) as count 
                      FROM leave_requests l
                      JOIN employees e ON l.emp_id = e.emp_id
                      WHERE l.leave_type = 'Annual Leave'
                      AND l.status IN ('approved', 'pending', 'pending_hr') 
                      AND l.start_date <= '$date_str' AND l.end_date >= '$date_str'
                      AND (e.emp_id = '$gl_id' OR e.group_leader_id = '$gl_id')";
            $result = mysqli_query($conn, $query);
            
            if ($result) {
                $row = mysqli_fetch_assoc($result);
                if ($row['count'] >= 5) {
                    return "Action Denied: The Annual Leave capacity (5 people) for your team on " . $dt->format('d M Y') . " has already been reached. Please choose different dates.";
                }
            }
        }
    } catch (Exception $e) {
        return "Invalid date format.";
    }
    return true;
}

// --- SCHEDULED CHANGES & PER-WEEK SHIFT HISTORY LOGIC ---
mysqli_query($conn, "CREATE TABLE IF NOT EXISTS scheduled_changes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    emp_id VARCHAR(50),
    change_type VARCHAR(50),
    new_value VARCHAR(100),
    effective_date DATE,
    week_end DATE DEFAULT NULL,
    applied TINYINT(1) DEFAULT 0
)");

if (!function_exists('preload_employee_shift_history')) {
    function preload_employee_shift_history($conn, $force_reload = false) {
        if (!$force_reload && isset($GLOBALS['__weride_shift_history_all_loaded']) && $GLOBALS['__weride_shift_history_all_loaded']) {
            return;
        }
        $cache = [];
        $res = @mysqli_query($conn, "SELECT emp_id, shift_hour, effective_from, effective_to FROM employee_shift_history ORDER BY emp_id ASC, effective_from DESC, id DESC");
        if ($res) {
            while ($row = mysqli_fetch_assoc($res)) {
                $cache[$row['emp_id']][] = $row;
            }
            $GLOBALS['__weride_shift_history_cache'] = $cache;
            $GLOBALS['__weride_shift_history_all_loaded'] = true;
        }
    }
}

if (!function_exists('get_employee_shift_for_date')) {
    /**
     * Resolve the active shift schedule for an employee on a given date (Y-m-d).
     * Uses per-week shift history so previous weeks remain untouched by later shift changes.
     */
    function get_employee_shift_for_date($conn, $emp_id, $date = null, $fallback_shift = null) {
        if (empty($date)) {
            $date = date('Y-m-d');
        }
        $date = substr((string)$date, 0, 10);

        if (!isset($GLOBALS['__weride_shift_history_cache']) || !is_array($GLOBALS['__weride_shift_history_cache'])) {
            $GLOBALS['__weride_shift_history_cache'] = [];
        }

        if (!array_key_exists($emp_id, $GLOBALS['__weride_shift_history_cache'])) {
            $GLOBALS['__weride_shift_history_cache'][$emp_id] = [];
            $esc_emp = mysqli_real_escape_string($conn, $emp_id);
            $res = @mysqli_query($conn, "SELECT shift_hour, effective_from, effective_to FROM employee_shift_history WHERE emp_id = '$esc_emp' ORDER BY effective_from DESC, id DESC");
            if ($res) {
                while ($row = mysqli_fetch_assoc($res)) {
                    $GLOBALS['__weride_shift_history_cache'][$emp_id][] = $row;
                }
            }
        }

        foreach ($GLOBALS['__weride_shift_history_cache'][$emp_id] as $entry) {
            if ($entry['effective_from'] <= $date && ($entry['effective_to'] === null || $entry['effective_to'] >= $date)) {
                return !empty($entry['shift_hour']) ? $entry['shift_hour'] : '09:00-18:00';
            }
        }

        if (!empty($fallback_shift)) {
            return $fallback_shift;
        }

        $esc_emp = mysqli_real_escape_string($conn, $emp_id);
        $emp_res = @mysqli_query($conn, "SELECT shift_hour FROM employees WHERE emp_id = '$esc_emp' LIMIT 1");
        if ($emp_res && ($emp_row = mysqli_fetch_assoc($emp_res)) && !empty($emp_row['shift_hour'])) {
            return $emp_row['shift_hour'];
        }
        return '09:00-18:00';
    }
}

if (!function_exists('get_notification_types')) {
    /** Manager pop-ups the admin can switch on or off. 'on' is the default until the admin saves a choice. */
    function get_notification_types() {
        return [
            'late'          => ['on' => true,  'label' => 'Late or not clocked in', 'help' => 'Someone clocks in late, or has not clocked in after their shift starts.'],
            'early_out'     => ['on' => true,  'label' => 'Clocked out early', 'help' => 'Someone clocks out before their shift ends.'],
            'auto_checkout' => ['on' => true,  'label' => 'Forgot to clock out', 'help' => 'The system clocked someone out automatically.'],
            'short_break'   => ['on' => true,  'label' => 'Short break too long', 'help' => 'Someone is over 30 minutes on a short break, or came back late from one.'],
            'lunch_return'  => ['on' => true,  'label' => 'Came back late from lunch', 'help' => 'Someone returned after their lunch limit.'],
            'lunch_over'    => ['on' => false, 'label' => 'Still at lunch after 60 minutes', 'help' => 'Someone is on lunch for more than 60 minutes and has not returned.'],
            'missed_lunch'  => ['on' => false, 'label' => 'Missed lunch', 'help' => 'Someone at work has no lunch recorded when their lunch time ends. This can be a lot of pop-ups at once.'],
            'break_request' => ['on' => true,  'label' => 'Break and prayer requests', 'help' => 'Someone asks to extend, move or start a break.'],
            'leave_shift'   => ['on' => true,  'label' => 'Leave and shift requests', 'help' => 'Someone asks for leave or a shift change.'],
            'record_edit'   => ['on' => true,  'label' => 'Break record edited', 'help' => 'Someone edits a break record.'],
        ];
    }

    /** Current on/off state per type: [key => bool]. */
    function get_notification_settings($conn) {
        $settings = array_map(function ($type) { return $type['on']; }, get_notification_types());
        $res = mysqli_query($conn, "SELECT setting_key, setting_value FROM system_settings WHERE setting_key LIKE 'notify\\_%'");
        while ($res && $row = mysqli_fetch_assoc($res)) {
            $key = substr($row['setting_key'], 7);
            if (isset($settings[$key])) $settings[$key] = $row['setting_value'] === '1';
        }
        return $settings;
    }

    /** Which type a system_alerts message belongs to, or null if unknown (unknown alerts always show). */
    function get_alert_type($message) {
        // Requests first: they end with a reason typed by staff, which could contain any of the other phrases
        $patterns = [
            'break_request' => '/^(New Override Request|Emergency Force Start)/',
            'auto_checkout' => '/^System Auto-Checkout/',
            'late'          => '/ is late for their .* shift!$| has clocked in late at /',
            'early_out'     => '/ has clocked out early at /',
            'short_break'   => '/ exceeded their Short Break limit| returned from break late /',
            'lunch_over'    => '/ exceeded their Lunch Break limit/',
            'lunch_return'  => '/ returned from lunch late /',
            'record_edit'   => '/ edited a .* record\.$/',
            'leave_shift'   => '/ requested /',
        ];
        foreach ($patterns as $key => $pattern) {
            if (preg_match($pattern, $message)) return $key;
        }
        return null;
    }
}

if (!function_exists('get_shift_bounds')) {
    /** Split a shift such as "09:00-18:00" into zero-padded [start, end] times. */
    function get_shift_bounds($shift) {
        preg_match_all('/(\d{1,2}):(\d{2})/', (string)$shift, $m, PREG_SET_ORDER);
        $start = isset($m[0]) ? sprintf('%02d:%s', $m[0][1], $m[0][2]) : '09:00';
        $end = isset($m[1]) ? sprintf('%02d:%s', $m[1][1], $m[1][2]) : '18:00';
        return [$start, $end];
    }
}

if (!function_exists('get_late_cutoff')) {
    /**
     * Last on-time clock-in ("HH:MM"). Normally the shift start. With an approved half-day (status 0.5 ...), arriving
     * 3+ hours after the start means the morning was the leave, so they are due back 4 hours before the shift end.
     */
    function get_late_cutoff($clock_in, $shift, $status = '') {
        [$start, $end] = get_shift_bounds($shift);
        if (strpos((string)$status, '0.5') === 0 && !empty($clock_in)
            && date('H:i', strtotime($clock_in)) >= date('H:i', strtotime($start) + 3 * 3600)) {
            return max($start, date('H:i', strtotime($end) - 4 * 3600));
        }
        return $start;
    }
}

if (!function_exists('is_late_clock_in')) {
    /** True when the clock-in is after the time they were due. Clocking in during that exact minute is on time. */
    function is_late_clock_in($clock_in, $shift, $status = '') {
        if (empty($clock_in)) return false;
        return date('H:i', strtotime($clock_in)) > get_late_cutoff($clock_in, $shift, $status);
    }
}

if (!function_exists('is_early_clock_out')) {
    /** True when the clock-out is before the shift end on $date. The exact end minute, or later, is fine. */
    function is_early_clock_out($clock_out, $shift, $date, $status = '', $clock_in = null) {
        if (empty($clock_out) || strpos($clock_out, '0000-00-00') === 0) return false;
        // Approved half-day (status 0.5 AL / 0.5 SL / 0.5UPL): someone who worked the morning may leave early.
        // Starting 3+ hours after shift start means the morning was the leave, so the normal shift end still applies.
        if (strpos((string)$status, '0.5') === 0 && !empty($clock_in)
            && strtotime($clock_in) < strtotime(substr((string)$date, 0, 10) . ' ' . get_shift_bounds($shift)[0]) + 3 * 3600) return false;
        // Compare full date and time, so clocking out past midnight does not count as early
        return date('Y-m-d H:i', strtotime($clock_out)) < substr((string)$date, 0, 10) . ' ' . get_shift_bounds($shift)[1];
    }
}

if (!function_exists('record_employee_shift_change')) {
    /**
     * Record a shift schedule starting at $effective_from without overwriting previous weeks.
     * When $week_only is true, applies for that 7-day week (Mon-Sun) and schedules revert afterward.
     */
    function record_employee_shift_change($conn, $emp_id, $new_shift, $effective_from, $week_only = false, $source = 'shift_request', $previous_default_shift = null) {
        $esc_emp = mysqli_real_escape_string($conn, $emp_id);
        $esc_shift = mysqli_real_escape_string($conn, $new_shift);
        $esc_from = mysqli_real_escape_string($conn, $effective_from);
        $esc_src = mysqli_real_escape_string($conn, $source);

        if ($previous_default_shift === null) {
            $emp_res = @mysqli_query($conn, "SELECT shift_hour FROM employees WHERE emp_id = '$esc_emp' LIMIT 1");
            if ($emp_res && ($emp_row = mysqli_fetch_assoc($emp_res)) && !empty($emp_row['shift_hour'])) {
                $previous_default_shift = $emp_row['shift_hour'];
            } else {
                $previous_default_shift = '09:00-18:00';
            }
        }

        // Seed baseline if this employee has no prior shift history so earlier weeks stay intact
        $cnt_res = @mysqli_query($conn, "SELECT COUNT(*) as cnt FROM employee_shift_history WHERE emp_id = '$esc_emp'");
        $cnt_row = $cnt_res ? mysqli_fetch_assoc($cnt_res) : null;
        if (!$cnt_row || (int)$cnt_row['cnt'] === 0) {
            $day_before = date('Y-m-d', strtotime($effective_from . ' -1 day'));
            $esc_prev = mysqli_real_escape_string($conn, $previous_default_shift);
            if ($day_before >= '2026-01-01') {
                @mysqli_query($conn, "INSERT INTO employee_shift_history (emp_id, shift_hour, effective_from, effective_to, source) VALUES ('$esc_emp', '$esc_prev', '2026-01-01', '$day_before', 'baseline')");
            }
        }

        $prev_day = date('Y-m-d', strtotime($effective_from . ' -1 day'));
        $esc_prev_day = mysqli_real_escape_string($conn, $prev_day);

        if ($week_only) {
            $week_end = date('Y-m-d', strtotime($effective_from . ' +6 days'));
            $resume_from = date('Y-m-d', strtotime($effective_from . ' +7 days'));
            // Revert to whatever was already planned for the following week. Looking at the previous week
            // instead would wrongly make a temporary shift permanent after two one-week changes in a row.
            $revert_shift = get_employee_shift_for_date($conn, $emp_id, $resume_from, $previous_default_shift);

            // Close any existing open period spanning into $effective_from
            @mysqli_query($conn, "UPDATE employee_shift_history SET effective_to = '$esc_prev_day' WHERE emp_id = '$esc_emp' AND effective_from < '$esc_from' AND (effective_to IS NULL OR effective_to >= '$esc_from')");
            // Clear overlapping entries within this single week
            @mysqli_query($conn, "DELETE FROM employee_shift_history WHERE emp_id = '$esc_emp' AND effective_from >= '$esc_from' AND effective_from <= '$week_end'");
            @mysqli_query($conn, "INSERT INTO employee_shift_history (emp_id, shift_hour, effective_from, effective_to, source) VALUES ('$esc_emp', '$esc_shift', '$esc_from', '$week_end', '$esc_src')");

            // Ensure following week reverts unless a later schedule already exists
            $after_res = @mysqli_query($conn, "SELECT id FROM employee_shift_history WHERE emp_id = '$esc_emp' AND effective_from >= '$resume_from' LIMIT 1");
            if (!$after_res || mysqli_num_rows($after_res) === 0) {
                $esc_rev = mysqli_real_escape_string($conn, $revert_shift);
                @mysqli_query($conn, "INSERT INTO employee_shift_history (emp_id, shift_hour, effective_from, effective_to, source) VALUES ('$esc_emp', '$esc_rev', '$resume_from', NULL, 'week_revert')");
                // Also queue revert in scheduled_changes if not already queued
                @mysqli_query($conn, "DELETE FROM scheduled_changes WHERE emp_id = '$esc_emp' AND change_type = 'shift_hour' AND effective_date = '$resume_from' AND applied = 0");
                @mysqli_query($conn, "INSERT INTO scheduled_changes (emp_id, change_type, new_value, effective_date) VALUES ('$esc_emp', 'shift_hour', '$esc_rev', '$resume_from')");
            }
        } else {
            @mysqli_query($conn, "UPDATE employee_shift_history SET effective_to = '$esc_prev_day' WHERE emp_id = '$esc_emp' AND effective_from < '$esc_from' AND (effective_to IS NULL OR effective_to >= '$esc_from')");
            @mysqli_query($conn, "DELETE FROM employee_shift_history WHERE emp_id = '$esc_emp' AND effective_from >= '$esc_from'");
            // Queued changes this one replaces must not be applied later
            @mysqli_query($conn, "DELETE FROM scheduled_changes WHERE emp_id = '$esc_emp' AND change_type = 'shift_hour' AND effective_date >= '$esc_from' AND applied = 0");
            @mysqli_query($conn, "INSERT INTO employee_shift_history (emp_id, shift_hour, effective_from, effective_to, source) VALUES ('$esc_emp', '$esc_shift', '$esc_from', NULL, '$esc_src')");
        }

        unset($GLOBALS['__weride_shift_history_cache'][$emp_id]);
        $GLOBALS['__weride_shift_history_all_loaded'] = false;
    }
}

// Apply any scheduled changes that are due today or earlier
$sch_query = mysqli_query($conn, "SELECT id, emp_id, change_type, new_value FROM scheduled_changes WHERE effective_date <= CURDATE() AND applied = 0 ORDER BY effective_date ASC, id ASC");
if ($sch_query && mysqli_num_rows($sch_query) > 0) {
    while ($sch = mysqli_fetch_assoc($sch_query)) {
        $e_id = mysqli_real_escape_string($conn, $sch['emp_id']);
        $val = mysqli_real_escape_string($conn, $sch['new_value']);
        $ctype = $sch['change_type'];
        
        if ($ctype == 'shift_hour') {
            mysqli_query($conn, "UPDATE employees SET shift_hour = '$val' WHERE emp_id = '$e_id'");
        } elseif ($ctype == 'lunch_window') {
            mysqli_query($conn, "UPDATE employees SET lunch_window = '$val' WHERE emp_id = '$e_id'");
        }
        
        $s_id = $sch['id'];
        mysqli_query($conn, "UPDATE scheduled_changes SET applied = 1 WHERE id = $s_id");
    }
}
