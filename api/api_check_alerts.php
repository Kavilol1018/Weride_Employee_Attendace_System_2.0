<?php
session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'hr', 'tl', 'gl'])) {
    echo json_encode(['error' => 'Unauthorized']);
    exit();
}

include '../db_connect.php';
/** @var mysqli $conn */

$notify = get_notification_settings($conn);
$last_check = $_SESSION['last_alert_check'] ?? date('Y-m-d H:i:s', strtotime('-1 minute'));
$now = date('Y-m-d H:i:s');

$violations = [];

// 1. OVERTIME VIOLATIONS (Active Breaks)
$sql_overtime_lunch = "SELECT lb.break_id, e.name, TIMESTAMPDIFF(MINUTE, lb.break_start, NOW()) as duration
        FROM lunch_breaks lb
        JOIN employees e ON lb.employee_id = e.emp_id
        WHERE lb.status = 'on_break' 
        AND DATE(lb.break_start) = CURDATE()
        AND TIMESTAMPDIFF(MINUTE, lb.break_start, NOW()) > 60 
        AND lb.overtime_notified = 0";

$res_overtime_lunch = $notify['lunch_over'] ? mysqli_query($conn, $sql_overtime_lunch) : false;
if ($res_overtime_lunch) {
    while ($row = mysqli_fetch_assoc($res_overtime_lunch)) {
        $bid = $row['break_id'];
        $alert_msg = mysqli_real_escape_string($conn, $row['name'] . " has exceeded their Lunch Break limit (" . $row['duration'] . " mins and counting)!");
        mysqli_query($conn, "INSERT INTO system_alerts (message) VALUES ('$alert_msg')");
        mysqli_query($conn, "UPDATE lunch_breaks SET overtime_notified = 1 WHERE break_id = $bid");
        
        $row['type'] = 'overtime';
        $violations[] = $row;
    }
}

$sql_overtime_sb = "SELECT sb.id, e.name, TIMESTAMPDIFF(MINUTE, sb.break_start, NOW()) as duration
        FROM short_breaks sb
        JOIN employees e ON sb.emp_id = e.emp_id
        WHERE sb.status = 'on_break' 
        AND TIMESTAMPDIFF(MINUTE, sb.break_start, NOW()) > 30 
        AND sb.overtime_notified = 0";

$res_overtime_sb = mysqli_query($conn, $sql_overtime_sb);
if ($res_overtime_sb) {
    while ($row = mysqli_fetch_assoc($res_overtime_sb)) {
        $bid = $row['id'];
        $alert_msg = mysqli_real_escape_string($conn, $row['name'] . " has exceeded their Short Break limit (" . $row['duration'] . " mins and counting)!");
        mysqli_query($conn, "INSERT INTO system_alerts (message) VALUES ('$alert_msg')");
        mysqli_query($conn, "UPDATE short_breaks SET overtime_notified = 1 WHERE id = $bid");
        
        if ($notify['short_break']) {
            $row['type'] = 'overtime';
            $violations[] = $row;
        }
    }
}

// 2. MISSED LUNCH: lunch time ended since the last check, for people at work now with no lunch recorded today
if ($notify['missed_lunch']) {
    $last_time = substr($last_check, 0, 10) === date('Y-m-d') ? date('H:i', strtotime($last_check)) : date('H:i', strtotime('-1 minute')); // new day: no backlog
    $now_time = date('H:i', strtotime($now));
    $res_missed = mysqli_query($conn, "SELECT e.name, e.lunch_window FROM employees e
        JOIN attendance_logs a ON a.emp_id = e.emp_id AND a.date = CURDATE()
        WHERE e.role = 'employee' AND a.clock_in IS NOT NULL AND a.clock_out IS NULL
        AND NOT EXISTS (SELECT 1 FROM lunch_breaks lb WHERE lb.employee_id = e.emp_id AND DATE(lb.break_start) = CURDATE())");
    while ($res_missed && $emp = mysqli_fetch_assoc($res_missed)) {
        $window = $emp['lunch_window'] ?: '12:00-13:00';
        $end_time = trim(explode('-', $window)[1] ?? '13:00');
        if ($end_time >= $last_time && $end_time < $now_time) {
            $violations[] = ['name' => $emp['name'], 'type' => 'missed', 'window' => $window];
        }
    }
}
$_SESSION['last_alert_check'] = $now;

echo json_encode(['violations' => $violations]);
?>

