<?php
include_once __DIR__ . '/db_connect.php';
if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit();
}
/** @var mysqli $conn */

$current_employee_id = $_SESSION['emp_id'];
$role_slug = $_SESSION['role'];

// Handle CSV Export for Admin
if (isset($_POST['export_leaves']) && $role_slug !== 'employee') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="leave_applications.csv"');
    $output = fopen('php://output', 'w');
    fputcsv($output, ['ID', 'Employee ID', 'Employee Name', 'Leave Type', 'Start Date', 'Start Time', 'End Date', 'End Time', 'Duration', 'Reason', 'Application Date', 'Status']);
    
    $query = mysqli_query($conn, "SELECT r.*, e.name as emp_name FROM leave_requests r JOIN employees e ON r.emp_id = e.emp_id ORDER BY r.id DESC");
    while ($row = mysqli_fetch_assoc($query)) {
        fputcsv($output, [
            $row['id'], $row['emp_id'], $row['emp_name'], $row['leave_type'], 
            $row['start_date'], $row['start_time'], $row['end_date'], $row['end_time'], 
            $row['duration'], $row['reason'], $row['application_date'], $row['status']
        ]);
    }
    fclose($output);
    exit();
}

// Fetch all employees for dropdown
$all_emp_query = mysqli_query($conn, "SELECT emp_id, name FROM employees ORDER BY name ASC");
$all_employees = [];
while ($row = mysqli_fetch_assoc($all_emp_query)) {
    $all_employees[] = $row;
}

$msg = "";
$error = "";

// Handle Leave Approval/Rejection on this page
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['leave_action']) && $role_slug !== 'employee') {
    $leave_id = (int)$_POST['leave_id'];
    $emp_id = mysqli_real_escape_string($conn, $_POST['emp_id']);
    $action = $_POST['action'];
    $leave_type = mysqli_real_escape_string($conn, $_POST['leave_type']);
    $start_date = mysqli_real_escape_string($conn, $_POST['start_date']);
    $end_date = isset($_POST['end_date']) && !empty($_POST['end_date']) ? mysqli_real_escape_string($conn, $_POST['end_date']) : $start_date;

    if ($action == 'approve') {
        if (in_array($role_slug, ['gl', 'tl'])) {
            mysqli_query($conn, "UPDATE leave_requests SET status = 'pending_hr' WHERE id = $leave_id");
            log_leave_action($conn, $leave_id, 'leader_approved');
            $msg = "Leave request approved and forwarded to HR.";
            notify_employee($conn, $emp_id, "Leave Request Update", "Your $leave_type request ($start_date) was approved by your leader and forwarded to HR.", "employee_leave_history.php");
        } else {
            // Check previous status to prevent double-deducting balance on re-approval
            $lr_data_q = @mysqli_query($conn, "SELECT status, duration, start_date, end_date FROM leave_requests WHERE id = $leave_id");
            $lr_data = $lr_data_q ? mysqli_fetch_assoc($lr_data_q) : null;
            $prev_status = strtolower($lr_data['status'] ?? '');

            if ($prev_status === 'approved') {
                $msg = "Leave request is already approved.";
            } else {
                mysqli_query($conn, "UPDATE leave_requests SET status = 'approved' WHERE id = $leave_id");
                log_leave_action($conn, $leave_id, 'approved');

                // Fetch the stored duration directly from the leave request (safely)
                if ($lr_data && !empty($lr_data['duration']) && (float)$lr_data['duration'] > 0) {
                    $days = (float)$lr_data['duration'];
                } else {
                    $fallback_start = $lr_data['start_date'] ?? $start_date;
                    $fallback_end = $lr_data['end_date'] ?? $end_date ?? $fallback_start;
                    
                    $start_dt = new DateTime($fallback_start);
                    $end_dt = new DateTime($fallback_end);
                    $days = 0;
                    $current_dt = clone $start_dt;
                    while ($current_dt <= $end_dt) {
                        $dow = (int)$current_dt->format('w');
                        if ($dow !== 0 && $dow !== 6) $days++; // Skip weekends
                        $current_dt->modify('+1 day');
                    }
                }

                $start_dt = new DateTime($start_date);
                $end_dt = new DateTime($end_date);
                $abbr = 'L';
                $lt = strtoupper($leave_type);
                if (strpos($lt, 'HALF') !== false) { $abbr = 'HD'; $days = 0.5; }
                elseif (strpos($lt, 'EMERGENCY') !== false) { $abbr = 'EMERGENCY'; $days = 0; }
                elseif (strpos($lt, 'ANNUAL') !== false) { $abbr = 'AL'; }
                elseif (strpos($lt, 'SICK') !== false) { $abbr = 'SL'; }
                elseif (strpos($lt, 'UNPLANNED') !== false) { $abbr = 'UL'; }

                $log_status = $abbr;
                if ($days == 0.5) {
                    if ($abbr === 'AL' || $abbr === 'SL') {
                        $log_status = '0.5 ' . $abbr;
                    } elseif ($abbr === 'UL' || $abbr === 'UPL') {
                        $log_status = '0.5UPL';
                    } else {
                        $log_status = 'HD';
                    }
                }

                $current_dt = clone $start_dt;
                while ($current_dt <= $end_dt) {
                    $day_of_week = (int)$current_dt->format('w'); // 0=Sun, 6=Sat
                    if ($day_of_week !== 0 && $day_of_week !== 6) {
                        $date_str = $current_dt->format('Y-m-d');
                        $concat_sql = "IF(status LIKE '0.5%' AND '$log_status' LIKE '0.5%' AND status != '$log_status' AND status NOT LIKE '%$log_status%', CONCAT(status, ' / ', '$log_status'), '$log_status')";
                        mysqli_query($conn, "INSERT INTO attendance_logs (emp_id, date, status) VALUES ('$emp_id', '$date_str', '$log_status') ON DUPLICATE KEY UPDATE status = $concat_sql");
                    }
                    $current_dt->modify('+1 day');
                }

                $emp_q = mysqli_query($conn, "SELECT employment_type FROM employees WHERE emp_id = '$emp_id'");
                $emp_d = mysqli_fetch_assoc($emp_q);
                $emp_type = strtolower($emp_d['employment_type'] ?? 'full_time');

                if ($abbr === 'AL') {
                    mysqli_query($conn, "UPDATE employees SET annual_leave_balance = GREATEST(0, annual_leave_balance - $days) WHERE emp_id = '$emp_id'");
                } elseif ($abbr === 'SL' || $abbr === 'UL') {
                    if ($emp_type !== 'intern') {
                        mysqli_query($conn, "UPDATE employees SET sick_leave_balance = GREATEST(0, sick_leave_balance - $days) WHERE emp_id = '$emp_id'");
                    }
                }
                $msg = "Leave request approved successfully.";
                notify_employee($conn, $emp_id, "Leave Request Approved", "Your leave request ($leave_type for $start_date) was approved.", "employee_leave_history.php");
            }
        }
    } elseif ($action == 'reject') {
        $rejection_topic = mysqli_real_escape_string($conn, $_POST['rejection_topic'] ?? 'Other');
        $rejection_reason = mysqli_real_escape_string($conn, $_POST['rejection_reason'] ?? '');
        mysqli_query($conn, "UPDATE leave_requests SET status = 'rejected', rejection_topic = '$rejection_topic', rejection_reason = '$rejection_reason' WHERE id = $leave_id");
        log_leave_action($conn, $leave_id, 'rejected');
        $msg = "Leave request rejected.";
        notify_employee($conn, $emp_id, "Leave Request Update", "Your leave request ($leave_type for $start_date) was rejected: $rejection_topic", "employee_leave_history.php");
    } elseif ($action == 'cancel') {
        $lr_data_q = @mysqli_query($conn, "SELECT * FROM leave_requests WHERE id = $leave_id AND status = 'approved'");
        if ($lr_data = mysqli_fetch_assoc($lr_data_q)) {
            $duration = (float)$lr_data['duration'];
            if ($duration <= 0) {
                $s = new DateTime($lr_data['start_date']);
                $e = new DateTime($lr_data['end_date']);
                $duration = 0;
                while ($s <= $e) {
                    $dow = (int)$s->format('w');
                    if ($dow !== 0 && $dow !== 6) $duration++;
                    $s->modify('+1 day');
                }
            }
            
            $lt = strtoupper($lr_data['leave_type']);
            $abbr = 'L';
            if (strpos($lt, 'EMERGENCY') !== false) { $abbr = 'AL'; }
            elseif (strpos($lt, 'ANNUAL') !== false) { $abbr = 'AL'; }
            elseif (strpos($lt, 'SICK') !== false) { $abbr = 'SL'; }
            elseif (strpos($lt, 'UNPLANNED') !== false) { $abbr = 'UL'; }
            elseif (strpos($lt, 'UNPAID') !== false) { $abbr = 'UPL'; }
            elseif (strpos($lt, 'HOSPITALIZATION') !== false) { $abbr = 'HL'; }

            $emp_q = mysqli_query($conn, "SELECT employment_type FROM employees WHERE emp_id = '$emp_id'");
            $emp_d = mysqli_fetch_assoc($emp_q);
            $emp_type = strtolower($emp_d['employment_type'] ?? 'full_time');

            if ($abbr === 'AL') {
                mysqli_query($conn, "UPDATE employees SET annual_leave_balance = annual_leave_balance + $duration WHERE emp_id = '$emp_id'");
            } elseif ($abbr === 'SL' || $abbr === 'UL') {
                if ($emp_type !== 'intern') {
                    mysqli_query($conn, "UPDATE employees SET sick_leave_balance = sick_leave_balance + $duration WHERE emp_id = '$emp_id'");
                }
            } elseif ($abbr === 'UPL') {
                mysqli_query($conn, "UPDATE employees SET unpaid_leave_balance = GREATEST(0, unpaid_leave_balance - $duration) WHERE emp_id = '$emp_id'");
            } elseif ($abbr === 'HL') {
                if ($emp_type !== 'intern') {
                    mysqli_query($conn, "UPDATE employees SET hospitalization_leave_balance = hospitalization_leave_balance + $duration WHERE emp_id = '$emp_id'");
                }
            }
            
            $s = new DateTime($lr_data['start_date']);
            $e = new DateTime($lr_data['end_date']);
            while ($s <= $e) {
                $dow = (int)$s->format('w');
                if ($dow !== 0 && $dow !== 6) {
                    $d_str = $s->format('Y-m-d');
                    mysqli_query($conn, "DELETE FROM attendance_logs WHERE emp_id = '$emp_id' AND date = '$d_str' AND clock_in IS NULL AND clock_out IS NULL AND status != 'P'");
                    mysqli_query($conn, "UPDATE attendance_logs SET status = 'P' WHERE emp_id = '$emp_id' AND date = '$d_str' AND (clock_in IS NOT NULL OR clock_out IS NOT NULL)");
                }
                $s->modify('+1 day');
            }

            mysqli_query($conn, "UPDATE leave_requests SET status = 'cancelled' WHERE id = $leave_id");
            log_leave_action($conn, $leave_id, 'cancelled');
            $msg = "Leave request cancelled and balances restored.";
        }
    }
}

// Filtering for Admins
$start_date = isset($_GET['start_date']) ? mysqli_real_escape_string($conn, $_GET['start_date']) : '';
$end_date = isset($_GET['end_date']) ? mysqli_real_escape_string($conn, $_GET['end_date']) : '';
$selected_employees = isset($_GET['employees']) ? (array)$_GET['employees'] : [];

// Fetch past leave requests
if ($role_slug === 'employee') {
    $history_query = mysqli_query($conn, "SELECT * FROM leave_requests WHERE emp_id='$current_employee_id' ORDER BY id DESC LIMIT 20");
} else {
    $is_manager = in_array($role_slug, ['gl', 'tl']);
    $target_status = $is_manager ? 'pending' : 'pending_hr';
    $where_clauses = ["r.status = '$target_status'"];
    if ($is_manager) {
        $where_clauses[] = "e.group_leader_id = '$current_employee_id'";
    }
    
    if (!empty($start_date)) {
        $where_clauses[] = "DATE(r.start_date) >= '$start_date'";
    }
    if (!empty($end_date)) {
        $where_clauses[] = "DATE(r.start_date) <= '$end_date'";
    }
    if (!empty($selected_employees)) {
        $safe_emps = array_map(function($emp) use ($conn) {
            return "'" . mysqli_real_escape_string($conn, $emp) . "'";
        }, $selected_employees);
        $where_clauses[] = "r.emp_id IN (" . implode(',', $safe_emps) . ")";
    }
    $where_sql = implode(' AND ', $where_clauses);
    $history_query = mysqli_query($conn, "SELECT r.*, e.name as emp_name FROM leave_requests r JOIN employees e ON r.emp_id=e.emp_id WHERE $where_sql ORDER BY r.id DESC");
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="icon" type="image/png" href="pic/logo_only.png">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover">
    <title>Leave Application - WeRide</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/dark_mode.css">
    
    
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Segoe UI', Tahoma, sans-serif; }
        body { display: flex; height: 100vh; background-color: #eef2f6; color: #334155; }
        .main-content { flex: 1; display: flex; flex-direction: column; overflow-y: auto; }

        @media (max-width: 1024px) {
            body { display: block !important; height: auto !important; min-height: 100vh !important; width: 100% !important; overflow-x: hidden !important; }
            .main-content { width: 100% !important; max-width: 100vw !important; height: auto !important; overflow-y: visible !important; min-height: 100vh !important; padding-bottom: calc(80px + env(safe-area-inset-bottom, 0px)) !important; }
            .topbar { padding: 14px 16px !important; }
            .content { padding: 12px 14px 40px 14px !important; }
            .table-container, .history-container { overflow-x: auto !important; -webkit-overflow-scrolling: touch !important; width: 100% !important; }
        }
        
        .topbar { padding: 25px 40px; display: flex; justify-content: space-between; align-items: center; }
        .page-title { font-size: 26px; font-weight: 700; color: #0f172a; }
        .toast { padding: 15px 20px; border-radius: 8px; font-weight: 600; margin-bottom: 25px; }
        .toast-success { background: #dcfce7; color: #166534; border: 1px solid #bbf7d0; }
        .toast-error { background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; }

        .leave-form-container {
            max-width: 650px;
            margin: 0 auto;
            background-color: #ffffff;
            padding: 40px;
            border-radius: 12px;
            box-shadow: 0 4px 6px -1px rgba(0,0,0,0.1);
        }
        
        .leave-form-title {
            text-align: center;
            font-size: 26px;
            font-weight: 800;
            margin-bottom: 20px;
            color: #0f172a;
        }

        .leave-instructions {
            font-size: 13px;
            line-height: 1.6;
            color: #64748b;
            margin-bottom: 30px;
        }
        .leave-instructions ol {
            padding-left: 20px;
            margin: 0;
        }

        .form-group {
            margin-bottom: 20px;
        }
        
        .form-label {
            display: block;
            font-size: 13px;
            font-weight: 600;
            color: #475569;
            margin-bottom: 8px;
        }
        .form-label span.req { color: #ef4444; }

        .form-control {
            width: 100%;
            padding: 12px 14px;
            background-color: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 6px;
            color: #0f172a;
            font-size: 14px;
            outline: none;
            transition: border-color 0.2s;
        }
        
        .form-control:focus {
            border-color: #3b82f6;
        }

        select.form-control {
            appearance: none;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 24 24' stroke='%2364748b'%3E%3Cpath stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M19 9l-7 7-7-7'%3E%3C/path%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right 14px center;
            background-size: 16px;
        }

        /* File dropzone */
        .file-dropzone {
            border: 1px dashed #cbd5e1;
            padding: 40px 20px;
            text-align: center;
            border-radius: 8px;
            cursor: pointer;
            background-color: #f8fafc;
            transition: 0.2s;
            position: relative;
        }
        .file-dropzone:hover {
            background-color: #f1f5f9;
        }
        .file-dropzone input[type="file"] {
            position: absolute;
            top: 0; left: 0; width: 100%; height: 100%;
            opacity: 0;
            cursor: pointer;
        }
        .file-dropzone-text {
            color: #64748b;
            font-size: 14px;
        }

        .btn-submit {
            width: 100%;
            padding: 14px;
            background-color: #3b82f6;
            color: white;
            border: none;
            border-radius: 6px;
            font-weight: 600;
            font-size: 16px;
            cursor: pointer;
            margin-top: 10px;
            transition: background 0.2s;
        }
        .btn-submit:hover {
            background-color: #2563eb;
        }

        /* Admin / History Section */
        .history-container {
            width: 100%;
            padding: 0;
        }

        .calendar-wrapper {
            background: var(--bg-card, #ffffff);
            padding: 16px;
            border-radius: 16px;
            box-shadow: 0 4px 15px -3px rgba(0, 0, 0, 0.05);
            border: 1px solid var(--border-color, rgba(226, 232, 240, 0.5));
            margin-bottom: 24px;
            max-width: 100%;
        }
        .btn-export {
            padding: 8px 16px;
            background-color: #10b981;
            color: white;
            border: none;
            border-radius: 6px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
        }
        .btn-export:hover { background-color: #059669; }

        .empty-state { text-align: center; padding: 60px 20px; color: #94a3b8; }
        .empty-state-icon { font-size: 48px; margin-bottom: 16px; opacity: 0.8; }
        .empty-state-text { font-size: 16px; font-weight: 600; }

        .content { padding: 0 40px 40px 40px; }

        .table-container { background: transparent; padding: 10px 0; }
        table { width: 100%; border-collapse: separate; border-spacing: 0 14px; text-align: left; }
        th { padding: 0 20px 10px 20px; color: #94a3b8; font-weight: 600; font-size: 13px; text-transform: uppercase; letter-spacing: 0.5px; }
        td { padding: 18px 20px; background: #ffffff; border-top: 1px solid rgba(226, 232, 240, 0.6); border-bottom: 1px solid rgba(226, 232, 240, 0.6); transition: all 0.3s ease; vertical-align: middle; }
        td:first-child { border-radius: 20px 0 0 20px; border-left: 1px solid rgba(226, 232, 240, 0.6); box-shadow: -10px 10px 20px -10px rgba(0,0,0,0.04); }
        td:last-child { border-radius: 0 20px 20px 0; border-right: 1px solid rgba(226, 232, 240, 0.6); box-shadow: 10px 10px 20px -10px rgba(0,0,0,0.04); }
        tr:hover td { transform: translateY(-3px); box-shadow: 0 15px 30px -10px rgba(0,0,0,0.08); }
        
        .badge { padding: 4px 8px; border-radius: 6px; font-size: 12px; font-weight: 700; text-transform: uppercase; }
        .badge-pending { background: #fef3c7; color: #92400e; }
        .badge-pending_hr { background: #e0e7ff; color: #3730a3; }
        .badge-approved { background: #dcfce7; color: #166534; }
        .badge-rejected { background: #fee2e2; color: #991b1b; }
        
        .mc-link {
            color: #3b82f6;
            text-decoration: none;
        }
        .mc-link:hover { text-decoration: underline; }

    </style>
    <link rel="stylesheet" href="assets/css/global_fixes.css?v=<?php echo time(); ?>">
    </head>
<body>

    <?php include 'sidebar.php'; ?>

    <div class="main-content">
        <?php if($msg): ?><div class="toast toast-success"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
        <?php if($error): ?><div class="toast toast-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>




        <!-- History & Admin View -->
        <header class="topbar">
            <div class="page-title"><?= $role_slug === 'employee' ? 'My Leave History' : 'All Leave Applications' ?></div>
            <?php if ($role_slug !== 'employee'): ?>
            <form method="POST" action="">
                <button type="submit" name="export_leaves" class="btn-export bg-transparent text-slate-600" style="  border: 1px solid #cbd5e1; padding: 10px 16px; font-size: 14px; text-decoration: none; border-radius: 8px; font-weight: 600; box-shadow: none;">Export to CSV</button>
            </form>
            <?php endif; ?>
        </header>

        <div class="content">
            <div class="history-container">
            <?php if ($role_slug !== 'employee'): ?>
            <div class="calendar-wrapper no-print">
                <form method="GET" action="">
                    <div style="display: flex; gap: 20px; align-items: flex-start; flex-wrap: wrap;">
                        <div>
                            <label style="display:block; font-weight: 600; margin-bottom: 8px;">Start Date</label>
                            <input type="date" name="start_date" value="<?php echo htmlspecialchars($start_date); ?>" style="padding: 10px; border-radius: 8px; border: 1px solid #e2e8f0; font-family: inherit;">
                        </div>
                        <div>
                            <label style="display:block; font-weight: 600; margin-bottom: 8px;">End Date</label>
                            <input type="date" name="end_date" value="<?php echo htmlspecialchars($end_date); ?>" style="padding: 10px; border-radius: 8px; border: 1px solid #e2e8f0; font-family: inherit;">
                        </div>
                        <div style="flex: 1; min-width: 250px;">
                            <label style="display:block; font-weight: 600; margin-bottom: 8px;">Filter by Employee</label>
                            <select name="employees[]" id="employee_select" multiple>
                                <?php foreach ($all_employees as $emp): ?>
                                    <?php $selected = in_array($emp['emp_id'], $selected_employees) ? 'selected' : ''; ?>
                                    <option value="<?php echo htmlspecialchars($emp['emp_id']); ?>" <?php echo $selected; ?>>
                                        <?php echo htmlspecialchars($emp['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div style="padding-top: 29px;">
                            <button type="submit" class="bg-blue-600 text-white" style="  border: none; padding: 10px 20px; border-radius: 10px; font-weight: 700; cursor: pointer; transition: 0.2s; font-size: 14px; box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);">Apply Filter</button>
                        </div>
                    </div>
                </form>
            </div>
            <?php endif; ?>

            <div class="bg-transparent" style=" padding: 10px 0;">
            <table>
                <thead>
                    <tr>
                        <?php if ($role_slug !== 'employee'): ?>
                        <th>Employee</th>
                        <?php endif; ?>
                        <th>Type</th>
                        <th>Duration</th>
                        <th>Start DateTime</th>
                        <th>End DateTime</th>
                        <th>App Date</th>
                        <th>MC</th>
                        <th>Status</th>
                        <?php if ($role_slug !== 'employee'): ?>
                        <th>Action</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php if (mysqli_num_rows($history_query) > 0): ?>
                    <?php while($row = mysqli_fetch_assoc($history_query)): ?>
                    <tr>
                        <?php if ($role_slug !== 'employee'): ?>
                        <td><strong><?= htmlspecialchars($row['emp_name']) ?></strong><br><span style="font-size:12px; color:#9ca3af;"><?= $row['emp_id'] ?></span></td>
                        <?php endif; ?>
                        <td><?= htmlspecialchars($row['leave_type']) ?></td>
                        <td><?= htmlspecialchars($row['duration']) ?></td>
                        <td>
                            <?= date('d M Y', strtotime($row['start_date'])) ?><br>
                            <span style="font-size:12px; color:#9ca3af;"><?= date('H:i', strtotime($row['start_time'] ?? '00:00:00')) ?></span>
                        </td>
                        <td>
                            <?= date('d M Y', strtotime($row['end_date'])) ?><br>
                            <span style="font-size:12px; color:#9ca3af;"><?= date('H:i', strtotime($row['end_time'] ?? '00:00:00')) ?></span>
                        </td>
                        <td><?= date('d M Y', strtotime($row['application_date'] ?? $row['created_at'])) ?></td>
                        <td>
                            <?php if (!empty($row['mc_attachment'])): ?>
                                <?php 
                                    $mc_url = '/' . ltrim($row['mc_attachment'], '/\\');
                                ?>
                                <a href="<?= htmlspecialchars($mc_url) ?>" target="_blank" class="mc-link">View File</a>
                            <?php else: ?>
                                <span style="color:#6b7280;">-</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <span class="badge badge-<?= strtolower($row['status']) ?>">
                                <?= ucfirst($row['status']) ?>
                            </span>
                            <?php if ($row['status'] === 'rejected'): ?>
                                <div style="font-size: 11px; color: #ef4444; margin-top: 4px; line-height: 1.2; font-weight: 600;">
                                    Topic: <?= htmlspecialchars($row['rejection_topic'] ?? 'Other') ?>
                                    <?php if (!empty($row['rejection_reason'])): ?>
                                        <br><a href="javascript:void(0)" onclick="viewRejectionReason(`<?= htmlspecialchars(addslashes($row['rejection_reason'])) ?>`)" style="color: #dc2626; text-decoration: underline; font-size: 10px;">View Description</a>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        </td>
                        <?php if ($role_slug !== 'employee'): ?>
                        <td>
                            <?php if ($row['status'] === 'pending' || $row['status'] === 'pending_hr'): ?>
                            <form method="POST" style="display:inline;" class="action-form">
                                <input type="hidden" name="leave_action" value="1">
                                <input type="hidden" name="leave_id" value="<?= $row['id'] ?>">
                                <input type="hidden" name="emp_id" value="<?= htmlspecialchars($row['emp_id']) ?>">
                                <input type="hidden" name="leave_type" value="<?= htmlspecialchars($row['leave_type']) ?>">
                                <input type="hidden" name="start_date" value="<?= $row['start_date'] ?>">
                                <input type="hidden" name="end_date" value="<?= $row['end_date'] ?>">
                                
                                <button type="submit" name="action" value="approve" class="btn" style="padding: 4px 8px; font-size: 12px; min-width: auto; background-color: #10b981;">Accept</button>
                                <button type="button" class="btn btn-outline text-red-500" style="padding: 4px 8px; font-size: 12px; min-width: auto; border: none;" onclick="openRejectModal(this)">Reject</button>
                            </form>
                            <?php elseif ($row['status'] === 'approved'): ?>
                            <form method="POST" style="display:inline;" class="action-form" onsubmit="return confirm('Are you sure you want to cancel this approved leave and restore the balance?');">
                                <input type="hidden" name="leave_action" value="1">
                                <input type="hidden" name="leave_id" value="<?= $row['id'] ?>">
                                <input type="hidden" name="emp_id" value="<?= htmlspecialchars($row['emp_id']) ?>">
                                <input type="hidden" name="leave_type" value="<?= htmlspecialchars($row['leave_type']) ?>">
                                <input type="hidden" name="start_date" value="<?= $row['start_date'] ?>">
                                <input type="hidden" name="end_date" value="<?= $row['end_date'] ?>">
                                <button type="submit" name="action" value="cancel" class="btn" style="padding: 4px 8px; font-size: 12px; min-width: auto; background-color: #f59e0b; color: white; border: none;">Cancel</button>
                            </form>
                            <?php else: ?>
                            <span style="color:#9ca3af; font-size: 12px;">Processed</span>
                            <?php endif; ?>
                        </td>
                        <?php endif; ?>
                    </tr>
                    <?php endwhile; ?>
                    <?php else: ?>
                    <tr>
                        <td colspan="<?= $role_slug !== 'employee' ? '9' : '7' ?>">
                            <div class="empty-state">
                                <div class="empty-state-icon">📭</div>
                                <div class="empty-state-text">No pending leave requests found.</div>
                            </div>
                        </td>
                    </tr>
                    <?php endif; ?>
                </tbody>
            </table>
            </div>
            </div>
        </div>

    </div>

    <script>
        let currentRejectForm = null;

        function openRejectModal(btn) {
            currentRejectForm = btn.closest('form');
            document.getElementById('rejectLeaveModal').style.display = 'flex';
        }
        
        function viewRejectionReason(reason) {
            document.getElementById('rejectionDescriptionText').innerText = reason;
            document.getElementById('rejectionModal').style.display = 'flex';
        }
    </script>
    
    <!-- Reject Leave Modal -->
    <div id="rejectLeaveModal" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(15,23,42,0.5); backdrop-filter:blur(4px); align-items:center; justify-content:center; z-index:1000;">
        <div class="modal-box bg-white" style="padding:30px; border-radius:20px; width:450px; max-width:90%; position:relative; box-shadow:0 10px 25px rgba(0,0,0,0.1);">
            <button type="button" class="close-btn" onclick="document.getElementById('rejectLeaveModal').style.display='none'" style="position:absolute; top:20px; right:20px; background:none; border:none; font-size:24px; cursor:pointer; color:#ef4444;">&times;</button>
            <h2 style="color: #ef4444; font-size: 20px; font-weight: 700; margin-bottom: 20px;">Reject Leave Request</h2>
            
            <form method="POST" action="" onsubmit="if(currentRejectForm) { 
                let topic = document.createElement('input'); topic.type='hidden'; topic.name='rejection_topic'; topic.value = this.rejection_topic.value; currentRejectForm.appendChild(topic);
                let reason = document.createElement('input'); reason.type='hidden'; reason.name='rejection_reason'; reason.value = this.rejection_reason.value; currentRejectForm.appendChild(reason);
                let act = document.createElement('input'); act.type='hidden'; act.name='action'; act.value='reject'; currentRejectForm.appendChild(act);
                currentRejectForm.submit(); return false; 
            }">
                
                <div style="margin-bottom: 15px;">
                    <label style="display: block; font-size: 13px; font-weight: 600; color: #475569; margin-bottom: 6px;">Rejection Topic</label>
                    <select name="rejection_topic" class="form-input" style="width: 100%; padding: 10px; border-radius: 8px; border: 1px solid #cbd5e1;" required>
                        <option value="">-- Select a Topic --</option>
                        <option value="Insufficient Leave Balance">Insufficient Leave Balance</option>
                        <option value="High Workload / Team Shortage">High Workload / Team Shortage</option>
                        <option value="Invalid Reason / Missing Document">Invalid Reason / Missing Document</option>
                        <option value="Late Notice">Late Notice</option>
                        <option value="Other">Other</option>
                    </select>
                </div>
                
                <div style="margin-bottom: 20px;">
                    <label style="display: block; font-size: 13px; font-weight: 600; color: #475569; margin-bottom: 6px;">Description (Reason)</label>
                    <textarea name="rejection_reason" class="form-input" rows="4" style="width: 100%; padding: 10px; border-radius: 8px; border: 1px solid #cbd5e1; resize: none;" required placeholder="Please provide specific details..."></textarea>
                </div>
                
                <button type="submit" class="btn btn-outline text-red-500" style="width: 100%; padding: 12px; border-radius: 8px; font-size: 15px; background: #fef2f2; border: 1px solid #fecaca; font-weight: bold;">Confirm Rejection</button>
            </form>
        </div>
    </div>
    
    <!-- View Description Modal -->
    <div id="rejectionModal" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(15,23,42,0.5); backdrop-filter:blur(4px); align-items:center; justify-content:center; z-index:1000;">
        <div class="modal-box bg-white" style="padding:30px; border-radius:20px; width:400px; max-width:90%; position:relative; box-shadow:0 10px 25px rgba(0,0,0,0.1);">
            <button class="close-btn" onclick="document.getElementById('rejectionModal').style.display='none'" style="position:absolute; top:20px; right:20px; background:none; border:none; font-size:24px; cursor:pointer; color:#ef4444;">&times;</button>
            <h2 style="color: #ef4444; font-size: 18px; font-weight: 700; margin-bottom: 15px;">Rejection Description</h2>
            <div id="rejectionDescriptionText" style="font-size: 14px; color: #475569; line-height: 1.5; white-space: pre-wrap; word-wrap: break-word; overflow-wrap: break-word; word-break: break-all; text-align: justify; max-height: 300px; overflow-y: auto; padding-right: 5px;"></div>
        </div>
    </div>
    <script src="assets/js/theme_toggle.js"></script>
</body>
</html>
