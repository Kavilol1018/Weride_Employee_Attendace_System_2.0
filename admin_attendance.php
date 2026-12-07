<?php
session_start();
require 'db_connect.php';

// Ensure user is logged in
if (!isset($_SESSION['user_id'])) {
    if (isset($_POST['action']) || (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false)) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => 'Unauthorized or session expired.']);
        exit();
    }
    header("Location: index.php");
    exit();
}

$role_slug = strtolower($_SESSION['role'] ?? 'employee');
$current_page = 'admin_attendance.php';
$can_edit_calendar = in_array($role_slug, ['admin', 'hr', 'tl']);

// Handle AJAX inline edits
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'inline_edit') {
    if (!$can_edit_calendar) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => 'Unauthorized. Only Admin, HR, and Team Leaders can make changes in the calendar.']);
        exit();
    }
    
    $emp_id = mysqli_real_escape_string($conn, $_POST['emp_id']);
    $date = mysqli_real_escape_string($conn, $_POST['date']);
    $status = mysqli_real_escape_string($conn, $_POST['status']);
    
    // Check if record exists
    $check = mysqli_query($conn, "SELECT id, status, source FROM attendance_logs WHERE emp_id = '$emp_id' AND `date` = '$date'");
    $old_status = '';
    $old_source = 'manual';
    $source_col_exists = ($check !== false && !mysqli_error($conn));
    
    if ($check && mysqli_num_rows($check) > 0) {
        $row = mysqli_fetch_assoc($check);
        $old_status = $row['status'];
        $old_source = $row['source'] ?? 'manual';
        if ($source_col_exists) {
            $res = mysqli_query($conn, "UPDATE attendance_logs SET status = '$status', source = 'manual' WHERE emp_id = '$emp_id' AND `date` = '$date'");
        } else {
            $res = mysqli_query($conn, "UPDATE attendance_logs SET status = '$status' WHERE emp_id = '$emp_id' AND `date` = '$date'");
        }
    } elseif (!$check) {
        // SELECT failed (e.g. source column missing) - retry without source
        $check2 = mysqli_query($conn, "SELECT id, status FROM attendance_logs WHERE emp_id = '$emp_id' AND `date` = '$date'");
        $source_col_exists = false;
        if ($check2 && mysqli_num_rows($check2) > 0) {
            $row = mysqli_fetch_assoc($check2);
            $old_status = $row['status'];
            $res = mysqli_query($conn, "UPDATE attendance_logs SET status = '$status' WHERE emp_id = '$emp_id' AND `date` = '$date'");
        } else {
            $res = mysqli_query($conn, "INSERT INTO attendance_logs (emp_id, `date`, status) VALUES ('$emp_id', '$date', '$status')");
        }
    } else {
        if ($source_col_exists) {
            $res = mysqli_query($conn, "INSERT INTO attendance_logs (emp_id, `date`, status, source) VALUES ('$emp_id', '$date', '$status', 'manual')");
        } else {
            $res = mysqli_query($conn, "INSERT INTO attendance_logs (emp_id, `date`, status) VALUES ('$emp_id', '$date', '$status')");
        }
    }
    
    // Adjust leave balances incrementally based on old vs new status.
    if ($old_status !== $status) {
        $al_diff = 0;
        $sl_diff = 0;
        $upl_diff = 0;
        $hl_diff = 0;
        
        // Remove old status impact (give back what was consumed)
        $old_parts = explode('/', $old_status);
        foreach ($old_parts as $op) {
            $op = trim($op);
            if ($op === 'AL') $al_diff += 1;
            elseif ($op === '0.5 AL' || $op === '0.5AL') $al_diff += 0.5;
            elseif ($op === 'SL') $sl_diff += 1;
            elseif ($op === '0.5 SL' || $op === '0.5SL') $sl_diff += 0.5;
            elseif ($op === 'UPL') $upl_diff -= 1;
            elseif ($op === '0.5 UPL' || $op === '0.5UPL') $upl_diff -= 0.5;
            elseif ($op === 'HL') $hl_diff += 1;
        }

        // Add new status impact (consume leave)
        $new_parts = explode('/', $status);
        foreach ($new_parts as $np) {
            $np = trim($np);
            if ($np === 'AL') $al_diff -= 1;
            elseif ($np === '0.5 AL' || $np === '0.5AL') $al_diff -= 0.5;
            elseif ($np === 'SL') $sl_diff -= 1;
            elseif ($np === '0.5 SL' || $np === '0.5SL') $sl_diff -= 0.5;
            elseif ($np === 'UPL') $upl_diff += 1;
            elseif ($np === '0.5 UPL' || $np === '0.5UPL') $upl_diff += 0.5;
            elseif ($np === 'HL') $hl_diff -= 1;
        }
        
        if ($al_diff != 0 || $sl_diff != 0 || $upl_diff != 0 || $hl_diff != 0) {
            mysqli_query($conn, "
                UPDATE employees 
                SET 
                    annual_leave_balance = GREATEST(0, annual_leave_balance + ($al_diff)),
                    sick_leave_balance = GREATEST(0, sick_leave_balance + ($sl_diff)),
                    unpaid_leave_balance = GREATEST(0, unpaid_leave_balance + ($upl_diff)),
                    hospitalization_leave_balance = GREATEST(0, hospitalization_leave_balance + ($hl_diff))
                WHERE emp_id = '$emp_id'
            ");
        }
    }
    
    ob_clean(); // Clear any warnings/notices to ensure clean JSON
    header('Content-Type: application/json');
    if (isset($res) && $res) {
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'error' => mysqli_error($conn)]);
    }
    exit();
}



// Filter logic
$selected_month = isset($_GET['month']) ? (int)$_GET['month'] : (int)date('m');
$selected_year = isset($_GET['year']) ? (int)$_GET['year'] : (int)date('Y');

// Get number of days in selected month
$days_in_month = cal_days_in_month(CAL_GREGORIAN, $selected_month, $selected_year);

// Fetch all employees
$employees = [];
$emp_names = [];
$all_leaders = [];
$emp_query = mysqli_query($conn, "SELECT emp_id, name, employment_type, onboarding_date, group_leader_id, role FROM employees ORDER BY name ASC");
if ($emp_query) {
    while ($row = mysqli_fetch_assoc($emp_query)) {
        $emp_names[$row['emp_id']] = $row['name'];
        if (!in_array($row['role'], ['admin', 'hr'])) {
            $employees[$row['emp_id']] = $row;
        }
    }
    foreach ($employees as $emp) {
        if (!empty($emp['group_leader_id']) && isset($emp_names[$emp['group_leader_id']])) {
            $all_leaders[$emp['group_leader_id']] = $emp_names[$emp['group_leader_id']];
        }
    }
}

// Fetch Attendance Logs (for P, A, WO, PH overrides)
// We will assume `status` column can hold P, A, WO, PH, UPL, AL, etc. from manual overrides
$attendance = [];
$att_query = mysqli_query($conn, "SELECT emp_id, DAY(date) as day, status FROM attendance_logs WHERE MONTH(date) = $selected_month AND YEAR(date) = $selected_year");
if ($att_query) {
    while ($row = mysqli_fetch_assoc($att_query)) {
        $attendance[$row['emp_id']][$row['day']] = $row['status'];
    }
}

// Fetch Leave Requests (Approved only)
$month_start_str = sprintf("%04d-%02d-01", $selected_year, $selected_month);
$month_end_str = sprintf("%04d-%02d-%02d", $selected_year, $selected_month, $days_in_month);
$leaves = [];
$leave_query = mysqli_query($conn, "SELECT emp_id, start_date, end_date, leave_type, duration FROM leave_requests WHERE status = 'approved' AND start_date <= '$month_end_str' AND end_date >= '$month_start_str'");
if ($leave_query) {
    while ($row = mysqli_fetch_assoc($leave_query)) {
        $emp_id = $row['emp_id'];
        $start = strtotime($row['start_date']);
        $end = strtotime($row['end_date']);
        $lt = strtoupper($row['leave_type']);
        $duration = (float)($row['duration'] ?? 1.0);
        $is_half = ($duration == 0.5 || strpos($lt, 'HALF') !== false);

        if (strpos($lt, 'ANNUAL') !== false || strpos($lt, 'EMERGENCY') !== false) $abbr = 'AL';
        elseif (strpos($lt, 'SICK') !== false) $abbr = 'SL';
        elseif (strpos($lt, 'UNPAID') !== false) $abbr = 'UPL';
        elseif (strpos($lt, 'HOSPITAL') !== false) $abbr = 'HL';
        else $abbr = 'L';

        if ($is_half && in_array($abbr, ['AL', 'SL'])) {
            $cell_abbr = '0.5 ' . $abbr;
        } elseif ($is_half && $abbr === 'UPL') {
            $cell_abbr = '0.5UPL';
        } elseif ($is_half) {
            $cell_abbr = 'HD';
        } else {
            $cell_abbr = $abbr;
        }

        for ($i = $start; $i <= $end; $i += 86400) {
            if ((int)date('Y', $i) === $selected_year && (int)date('n', $i) === $selected_month) {
                $day = (int)date('j', $i);
                if (!$is_half) {
                    $leaves[$emp_id][$day] = $cell_abbr;
                } elseif (!isset($leaves[$emp_id][$day])) {
                    $leaves[$emp_id][$day] = $cell_abbr;
                } elseif (strpos($leaves[$emp_id][$day], '0.5') !== false && $leaves[$emp_id][$day] !== $cell_abbr && strpos($leaves[$emp_id][$day], $cell_abbr) === false) {
                    $leaves[$emp_id][$day] .= ' / ' . $cell_abbr;
                }
            }
        }
    }
}

// Fetch Public Holidays
$public_holidays_db = [];
$ph_query = mysqli_query($conn, "SELECT DAY(holiday_date) as day FROM public_holidays WHERE MONTH(holiday_date) = $selected_month AND YEAR(holiday_date) = $selected_year");
if ($ph_query) {
    while ($row = mysqli_fetch_assoc($ph_query)) {
        $public_holidays_db[$row['day']] = true;
    }
}

// Map short codes to colors based on screenshot
$color_map = [
    'P' => '#ffffff', // White
    'WO' => '#716018', // Olive
    'UPL' => '#0891b2', // Teal
    'PH' => '#166534', // Dark Green
    'AL' => '#7e22ce', // Bright Purple
    'SL' => '#ea580c', // Orange
    'HL' => '#334155', // Dark Gray/Blue
    'A' => '#fca5a5', // Light Pink/Red
    'HD' => '#fde047',
    '0.5' => '#fde047',
    '0.5 AL' => '#4c1d95', // Dark Purple
    '0.5AL' => '#4c1d95',
    '0.5 SL' => '#713f12', // Brown
    '0.5SL' => '#713f12',
    '0.5UPL' => '#164e63', // Dark Teal
    '0.5 UPL' => '#164e63',
    'EMERGENCY' => '#fbcfe8',
    'BO' => '#e5e7eb'
];

$text_color_map = [
    'P' => '#333333',
    'WO' => '#ffffff',
    'UPL' => '#ffffff',
    'PH' => '#ffffff',
    'AL' => '#ffffff',
    'SL' => '#ffffff',
    'HL' => '#ffffff',
    '0.5 AL' => '#ffffff',
    '0.5AL' => '#ffffff',
    '0.5 SL' => '#ffffff',
    '0.5SL' => '#ffffff',
    '0.5UPL' => '#ffffff',
    '0.5 UPL' => '#ffffff',
    'A' => '#000000',
    'BO' => '#333333'
];

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <title>Attendance Grid - WeRide</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Segoe UI', Tahoma, sans-serif; background-color: #f8fafc; margin: 0; display: flex; color: #0f172a; }
        .main-content { flex: 1; padding: 20px; overflow: hidden; display: flex; flex-direction: column; height: 100vh; box-sizing: border-box; }
        
        .header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; }
        .header h1 { margin: 0; font-size: 24px; color: #0f172a; }
        
        .filters { display: flex; gap: 10px; align-items: center; background: white; padding: 15px; border-radius: 12px; box-shadow: 0 1px 3px rgba(0,0,0,0.1); margin-bottom: 20px;}
        .form-select, .btn { padding: 8px 12px; border: 1px solid #e2e8f0; border-radius: 6px; font-size: 14px; }
        .btn { background: #3b82f6; color: white; border: none; cursor: pointer; font-weight: 600; }
        .btn:hover { background: #2563eb; }
        .btn-outline { background: white; color: #3b82f6; border: 1px solid #3b82f6; }
        
        /* High-Performance Table Container with GPU Compositing */
        .table-container { 
            flex: 1; 
            overflow: auto; 
            background: white; 
            border-radius: 12px; 
            box-shadow: 0 4px 6px -1px rgba(0,0,0,0.08); 
            position: relative;
            transform: translateZ(0);
            -webkit-transform: translateZ(0);
            will-change: scroll-position;
            contain: paint layout;
            overscroll-behavior-x: contain;
            -webkit-overflow-scrolling: touch;
        }
        
        /* Separate borders prevent expensive border reconciliation recalculations on scroll */
        table { 
            border-collapse: separate; 
            border-spacing: 0; 
            width: 100%; 
            white-space: nowrap; 
            font-size: 12px; 
            border-top: 1px solid #e2e8f0;
            border-left: 1px solid #e2e8f0;
        }
        th, td { 
            border-right: 1px solid #e2e8f0; 
            border-bottom: 1px solid #e2e8f0; 
            padding: 12px 10px; 
            text-align: center; 
            box-sizing: border-box;
        }
        .date-col { min-width: 44px; max-width: 44px; width: 44px; }
        
        /* Sticky Headers & Columns with Hardware Layer Promotion */
        thead th { 
            position: sticky; 
            top: 0; 
            background: #f1f5f9; 
            z-index: 10; 
            font-weight: 600;
            will-change: transform;
            transform: translateZ(0);
        }
        
        /* Sticky Left Columns */
        .sticky-col-1 { 
            position: sticky; 
            left: 0; 
            background: white; 
            z-index: 5; 
            text-align: left; 
            min-width: 220px; 
            max-width: 220px;
            width: 220px;
            font-weight: 600; 
            cursor: pointer; 
            box-sizing: border-box;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            will-change: transform;
            transform: translateZ(0);
        }
        .sticky-col-2 { 
            position: sticky; 
            left: 220px; 
            background: white; 
            z-index: 5; 
            min-width: 110px;
            max-width: 110px;
            width: 110px;
            cursor: pointer; 
            box-sizing: border-box;
            white-space: nowrap;
            will-change: transform;
            transform: translateZ(0);
        }
        .sticky-col-3 { 
            position: sticky; 
            left: 330px; 
            background: white; 
            z-index: 5; 
            min-width: 120px;
            max-width: 120px;
            width: 120px;
            cursor: pointer; 
            box-sizing: border-box;
            white-space: nowrap;
            will-change: transform;
            transform: translateZ(0);
        }
        .sticky-col-4 { 
            position: sticky; 
            left: 450px; 
            background: white; 
            z-index: 5; 
            min-width: 160px;
            max-width: 160px;
            width: 160px;
            cursor: pointer; 
            box-sizing: border-box;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            will-change: transform;
            transform: translateZ(0);
            box-shadow: 3px 0 6px -2px rgba(0,0,0,0.1);
        }
        
        /* Z-index fix for top-left intersection */
        thead th.sticky-col-1, thead th.sticky-col-2, thead th.sticky-col-3, thead th.sticky-col-4 {
            z-index: 20;
            background: #e2e8f0;
        }
        thead th.sticky-col-4 {
            box-shadow: 3px 0 6px -2px rgba(0,0,0,0.1);
        }
        
        .summary-header { background: #dcfce7 !important; color: #166534; }
        
        /* Sleek scrollbars for PC */
        .table-container::-webkit-scrollbar,
        .top-scrollbar-wrapper::-webkit-scrollbar {
            width: 8px;
            height: 8px;
        }
        .table-container::-webkit-scrollbar-track,
        .top-scrollbar-wrapper::-webkit-scrollbar-track {
            background: #f1f5f9;
            border-radius: 4px;
        }
        .table-container::-webkit-scrollbar-thumb,
        .top-scrollbar-wrapper::-webkit-scrollbar-thumb {
            background: #cbd5e1;
            border-radius: 4px;
        }
        .table-container::-webkit-scrollbar-thumb:hover,
        .top-scrollbar-wrapper::-webkit-scrollbar-thumb:hover {
            background: #94a3b8;
        }
        
        @media (max-width: 1024px) {
            .main-content {
                padding: max(20px, calc(16px + env(safe-area-inset-top, 0px))) 10px calc(90px + env(safe-area-inset-bottom, 0px)) 10px !important;
                height: auto !important;
                overflow-y: visible !important;
                overflow-x: hidden !important;
                width: 100% !important;
                max-width: 100vw !important;
                box-sizing: border-box !important;
            }

            .header {
                margin-bottom: 12px !important;
            }

            .header h1 {
                font-size: 20px !important;
            }

            .filters {
                padding: 12px 10px !important;
                margin-bottom: 12px !important;
                border-radius: 8px !important;
            }

            .filters form {
                gap: 12px !important;
            }

            /* Hide PC dual top scrollbar on mobile */
            .top-scrollbar-wrapper,
            #topScrollWrapper {
                display: none !important;
            }

            /* Enable smooth, unhindered touch scrolling on mobile */
            .table-container {
                max-width: 100% !important;
                width: 100% !important;
                overflow-x: auto !important;
                overflow-y: auto !important;
                -webkit-overflow-scrolling: touch !important;
                touch-action: pan-x pan-y !important;
                contain: unset !important;
                transform: none !important;
                -webkit-transform: none !important;
                will-change: auto !important;
                border-radius: 8px !important;
            }

            table {
                font-size: 11px !important;
            }

            th, td {
                padding: 8px 6px !important;
                font-size: 11px !important;
            }

            /* Reset hardware transforms that glitch mobile WebKit sticky positioning */
            .sticky-col-1, .sticky-col-2, .sticky-col-3, .sticky-col-4, thead th {
                transform: none !important;
                -webkit-transform: none !important;
                will-change: auto !important;
            }

            /* Mobile Portrait: ONLY Employee Name (Col 1) is pinned sticky to the left */
            .sticky-col-1 {
                position: sticky !important;
                left: 0 !important;
                min-width: 135px !important;
                max-width: 145px !important;
                width: 140px !important;
                z-index: 8 !important;
                background: #ffffff !important;
                box-shadow: 3px 0 6px -2px rgba(0, 0, 0, 0.15) !important;
                padding: 8px 6px !important;
                font-size: 11px !important;
                white-space: nowrap !important;
                overflow: hidden !important;
                text-overflow: ellipsis !important;
            }

            /* Columns 2, 3, 4 are regular scrolling columns on mobile */
            .sticky-col-2,
            .sticky-col-3,
            .sticky-col-4 {
                position: static !important;
                left: auto !important;
                box-shadow: none !important;
                z-index: 1 !important;
                min-width: 85px !important;
                width: auto !important;
                max-width: none !important;
                padding: 8px 6px !important;
                font-size: 11px !important;
            }

            /* Table Header Sticky Behavior on Mobile */
            thead th.sticky-col-1 {
                position: sticky !important;
                top: 0 !important;
                left: 0 !important;
                z-index: 25 !important;
                background: #e2e8f0 !important;
                box-shadow: 3px 0 6px -2px rgba(0, 0, 0, 0.15) !important;
            }

            thead th.sticky-col-2,
            thead th.sticky-col-3,
            thead th.sticky-col-4 {
                position: sticky !important;
                top: 0 !important;
                left: auto !important;
                z-index: 5 !important;
                background: #f1f5f9 !important;
                box-shadow: none !important;
            }

            .date-col {
                min-width: 36px !important;
                max-width: 36px !important;
                width: 36px !important;
                padding: 6px 2px !important;
            }

            body.dark-mode .sticky-col-1 {
                background: #1e293b !important;
                color: #f8fafc !important;
            }

            body.dark-mode thead th.sticky-col-1 {
                background: #0f172a !important;
                color: #f8fafc !important;
            }
        }
        
    </style>
    <link rel="stylesheet" href="assets/css/global_fixes.css?v=<?php echo time(); ?>">
</head>
<body>

    <?php include 'sidebar.php'; ?>

    <div class="main-content">
        <div class="header">
            <h1>Attendance Grid</h1>
        </div>
        
        <div class="filters" style="display: block;">
            <form method="GET" style="display: flex; gap: 20px; align-items: flex-start; flex-wrap: wrap;">
                <div>
                    <label style="display:block; font-weight: 600; margin-bottom: 8px; font-size: 13px;">Month</label>
                    <select name="month" class="form-select" style="padding: 10px; border-radius: 8px; border: 1px solid #e2e8f0; font-family: inherit; font-size: 14px; min-width: 150px;">
                        <?php for($m=1; $m<=12; ++$m): ?>
                            <option value="<?=$m?>" <?= $m == $selected_month ? 'selected' : '' ?>><?= date('F', mktime(0, 0, 0, $m, 1)) ?></option>
                        <?php endfor; ?>
                    </select>
                </div>
                <div>
                    <label style="display:block; font-weight: 600; margin-bottom: 8px; font-size: 13px;">Year</label>
                    <select name="year" class="form-select" style="padding: 10px; border-radius: 8px; border: 1px solid #e2e8f0; font-family: inherit; font-size: 14px; min-width: 100px;">
                        <?php for($y=date('Y')-2; $y<=date('Y')+1; ++$y): ?>
                            <option value="<?=$y?>" <?= $y == $selected_year ? 'selected' : '' ?>><?= $y ?></option>
                        <?php endfor; ?>
                    </select>
                </div>
                <div>
                    <label style="display:block; font-weight: 600; margin-bottom: 8px; font-size: 13px;">Team Lead</label>
                    <select name="team_lead" class="form-select" style="padding: 10px; border-radius: 8px; border: 1px solid #e2e8f0; font-family: inherit; font-size: 14px; min-width: 180px;">
                        <option value="">All Team Leads</option>
                        <?php foreach($all_leaders as $gl_id => $gl_name): ?>
                            <option value="<?= htmlspecialchars($gl_id) ?>" <?= (isset($_GET['team_lead']) && $_GET['team_lead'] == $gl_id) ? 'selected' : '' ?>><?= htmlspecialchars($gl_name) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div style="padding-top: 25px; display: flex; gap: 10px;">
                    <button type="submit" class="bg-blue-600 text-white" style="  border: none; padding: 10px 20px; border-radius: 8px; font-weight: 600; cursor: pointer; transition: 0.2s; font-size: 14px; box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);">Apply Filter</button>
                    <?php if ($role_slug !== 'employee'): ?>
                    <a href="export_attendance_grid.php?month=<?=$selected_month?>&year=<?=$selected_year?><?= isset($_GET['team_lead']) ? '&team_lead='.urlencode($_GET['team_lead']) : '' ?>" style="background: #10b981; color: white; border: none; padding: 10px 20px; border-radius: 8px; font-weight: 600; cursor: pointer; transition: 0.2s; font-size: 14px; text-decoration: none; box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1); display: inline-block; box-sizing: border-box;">Download CSV</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <!-- Synchronized Top Horizontal Scrollbar for PC -->
        <div class="top-scrollbar-wrapper" id="topScrollWrapper" style="overflow-x: auto; overflow-y: hidden; height: 10px; margin-bottom: 6px; border-radius: 6px; background: #f8fafc; display: none;">
            <div id="topScrollTrack" style="height: 10px;"></div>
        </div>

        <div class="table-container" id="mainTableContainer">
            <table>
                <thead>
                    <tr>
                        <th class="sticky-col-1 sortable" rowspan="2" onclick="sortTable(0)" title="Click to sort">Employee Name &#9662;</th>
                        <th class="sticky-col-2 sortable" rowspan="2" onclick="sortTable(1)" title="Click to sort">Onboarding Date &#9662;</th>
                        <th class="sticky-col-3 sortable" rowspan="2" onclick="sortTable(2)" title="Click to sort">Employment Type &#9662;</th>
                        <th class="sticky-col-4 sortable" rowspan="2" onclick="sortTable(3)" title="Click to sort">Team Lead &#9662;</th>
                        
                        <th colspan="12" class="summary-header">SUMMARY OF THE MONTH</th>
                        
                        <?php for($d=1; $d<=$days_in_month; $d++): 
                            $day_name = date('D', mktime(0,0,0, $selected_month, $d, $selected_year));
                        ?>
                            <th><?= strtoupper($day_name) ?></th>
                        <?php endfor; ?>
                    </tr>
                    <tr>
                        <th class="summary-header">Calendar Days</th>
                        <th class="summary-header">Working Days</th>
                        <th class="summary-header">Pay Days</th>
                        <th class="summary-header">Public Holiday</th>
                        <th class="summary-header">Weekend</th>
                        <th class="summary-header">Before Onboarding</th>
                        <th class="summary-header">Present</th>
                        <th class="summary-header">Absent</th>
                        <th class="summary-header">Sick Leave</th>
                        <th class="summary-header">Annual Leave</th>
                        <th class="summary-header">Emergency Leave</th>
                        <th class="summary-header">Unpaid Leave</th>
                        
                        <?php for($d=1; $d<=$days_in_month; $d++): ?>
                            <th class="date-col"><?= sprintf("%02d", $d) ?></th>
                        <?php endfor; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    $filter_team_lead = isset($_GET['team_lead']) ? $_GET['team_lead'] : '';
                    foreach ($employees as $emp_id => $emp): 
                        if ($filter_team_lead && $emp['group_leader_id'] !== $filter_team_lead) continue;
                        $tl_name = isset($emp_names[$emp['group_leader_id']]) ? $emp_names[$emp['group_leader_id']] : '-';
                    
                        // Calculate summary values for this employee
                        $weekend_count = 0;
                        $public_holiday_count = 0;
                        $before_onboarding_count = 0;
                        $present_count = 0;
                        $absent_count = 0;
                        $sick_leave_count = 0;
                        $annual_leave_count = 0;
                        $emergency_leave_count = 0;
                        $unpaid_leave_count = 0;
                        
                        $onboarding_time = $emp['onboarding_date'] ? strtotime($emp['onboarding_date']) : 0;
                        
                        $daily_status = [];
                        
                        for ($d=1; $d<=$days_in_month; $d++) {
                            $current_date_time = mktime(0,0,0, $selected_month, $d, $selected_year);
                            $is_weekend = (date('N', $current_date_time) >= 6);
                            $is_before_onboarding = ($onboarding_time > 0 && $current_date_time < $onboarding_time);
                            
                            $status = '';
                            
                            // 1. Check manual overrides / existing logs
                            if (isset($attendance[$emp_id][$d])) {
                                $att_status = strtoupper(trim($attendance[$emp_id][$d]));
                                // Ensure approved half-day leaves from leave_requests are never hidden behind a clock-in 'P'/'LATE'
                                if (in_array($att_status, ['P', 'PRESENT', 'LATE']) && isset($leaves[$emp_id][$d]) && (strpos($leaves[$emp_id][$d], '0.5') !== false || $leaves[$emp_id][$d] === 'HD')) {
                                    $att_status = strtoupper(trim($leaves[$emp_id][$d]));
                                }
                                if (in_array($att_status, ['P', 'PRESENT', 'LATE'])) {
                                    $status = ($att_status == 'LATE') ? 'LATE' : 'P';
                                    $present_count++;
                                } elseif (in_array($att_status, ['A', 'ABSENT'])) {
                                    $status = 'A';
                                    $absent_count++;
                                } elseif ($att_status == 'PH') {
                                    $status = 'PH';
                                    $public_holiday_count++;
                                } elseif ($att_status == 'WO') {
                                    $status = 'WO';
                                    $weekend_count++;
                                } elseif ($att_status == 'AL') {
                                    $status = 'AL';
                                    $annual_leave_count++;
                                } elseif ($att_status == 'SL') {
                                    $status = 'SL';
                                    $sick_leave_count++;
                                } elseif (in_array($att_status, ['0.5 AL', '0.5AL'])) {
                                    $status = '0.5 AL';
                                    $present_count += 0.5;
                                    $annual_leave_count += 0.5;
                                } elseif (in_array($att_status, ['0.5 SL', '0.5SL'])) {
                                    $status = '0.5 SL';
                                    $present_count += 0.5;
                                    $sick_leave_count += 0.5;
                                } elseif (in_array($att_status, ['0.5UPL', '0.5 UPL'])) {
                                    $status = '0.5UPL';
                                    $present_count += 0.5;
                                    $unpaid_leave_count += 0.5;
                                } elseif ($att_status == 'UPL') {
                                    $status = 'UPL';
                                    $unpaid_leave_count++;
                                } elseif (in_array($att_status, ['HD', '0.5'])) {
                                    $status = $att_status;
                                    $present_count += 0.5;
                                } elseif ($att_status == 'EMERGENCY') {
                                    $status = 'EMERGENCY';
                                    $emergency_leave_count++;
                                } else {
                                    $status = $att_status; // Combined leaves (e.g. 0.5 AL / 0.5 SL), HL, etc.
                                    if (strpos($status, '/') !== false) {
                                        $leave_sum = 0.0;
                                        foreach (explode('/', $status) as $part) {
                                            $part = trim($part);
                                            if (in_array($part, ['0.5 AL', '0.5AL'])) { $annual_leave_count += 0.5; $leave_sum += 0.5; }
                                            elseif (in_array($part, ['0.5 SL', '0.5SL'])) { $sick_leave_count += 0.5; $leave_sum += 0.5; }
                                            elseif (in_array($part, ['0.5UPL', '0.5 UPL'])) { $unpaid_leave_count += 0.5; $leave_sum += 0.5; }
                                            elseif ($part === 'AL') { $annual_leave_count += 1; $leave_sum += 1; }
                                            elseif ($part === 'SL') { $sick_leave_count += 1; $leave_sum += 1; }
                                            elseif ($part === 'UPL') { $unpaid_leave_count += 1; $leave_sum += 1; }
                                        }
                                        if ($leave_sum < 1.0) {
                                            $present_count += (1.0 - $leave_sum);
                                        }
                                    } elseif (strpos($status, '0.5UPL') !== false || strpos($status, '0.5 UPL') !== false) {
                                        $unpaid_leave_count += 0.5;
                                        $present_count += 0.5;
                                    } elseif (strpos($status, 'UPL') !== false) {
                                        $unpaid_leave_count += 1;
                                    }
                                }
                            } 
                            // 2. Check Public Holidays from DB
                            elseif (isset($public_holidays_db[$d])) {
                                $status = 'PH';
                                $public_holiday_count++;
                            }
                            // 3. Check weekends
                            elseif ($is_weekend) {
                                $status = 'WO';
                                $weekend_count++;
                            } 
                            // 4. Check before onboarding (weekdays before onboarding date)
                            elseif ($is_before_onboarding) {
                                $status = 'BO';
                                $before_onboarding_count++;
                            } 
                            // 5. Check leaves
                            elseif (isset($leaves[$emp_id][$d])) {
                                $status = $leaves[$emp_id][$d];
                                if ($status == 'AL') {
                                    $annual_leave_count++;
                                } elseif ($status == 'SL') {
                                    $sick_leave_count++;
                                } elseif ($status == 'UPL') {
                                    $unpaid_leave_count++;
                                } elseif (in_array($status, ['0.5 AL', '0.5AL'])) {
                                    $present_count += 0.5;
                                    $annual_leave_count += 0.5;
                                } elseif (in_array($status, ['0.5 SL', '0.5SL'])) {
                                    $present_count += 0.5;
                                    $sick_leave_count += 0.5;
                                } elseif (in_array($status, ['0.5UPL', '0.5 UPL'])) {
                                    $present_count += 0.5;
                                    $unpaid_leave_count += 0.5;
                                } elseif (in_array($status, ['HD', '0.5'])) {
                                    $present_count += 0.5;
                                } elseif ($status == 'EMERGENCY') {
                                    $emergency_leave_count++;
                                } elseif (strpos($status, '/') !== false) {
                                    $leave_sum = 0.0;
                                    foreach (explode('/', $status) as $part) {
                                        $part = trim($part);
                                        if (in_array($part, ['0.5 AL', '0.5AL'])) { $annual_leave_count += 0.5; $leave_sum += 0.5; }
                                        elseif (in_array($part, ['0.5 SL', '0.5SL'])) { $sick_leave_count += 0.5; $leave_sum += 0.5; }
                                        elseif (in_array($part, ['0.5UPL', '0.5 UPL'])) { $unpaid_leave_count += 0.5; $leave_sum += 0.5; }
                                    }
                                    if ($leave_sum < 1.0) {
                                        $present_count += (1.0 - $leave_sum);
                                    }
                                }
                            } 
                            // 6. Default to Absent if it's a weekday in the past without records
                            else {
                                if ($current_date_time <= strtotime("today")) {
                                    $status = 'A'; // Absent
                                    $absent_count++;
                                } else {
                                    $status = ''; // Future day, leave blank
                                }
                            }
                            
                            $daily_status[$d] = $status;
                        }
                        
                        // Calendar Days is strictly the total days in the month
                        $calendar_days = $days_in_month;
                        $working_days = $present_count + $annual_leave_count + $sick_leave_count + $emergency_leave_count;
                        $pay_days = $calendar_days - $public_holiday_count - $weekend_count; 
                        
                    ?>
                    <tr>
                        <td class="sticky-col-1" title="<?= htmlspecialchars($emp['name']) ?>" style="font-weight: 600;"><?= htmlspecialchars($emp['name']) ?></td>
                        <td class="sticky-col-2"><?= $emp['onboarding_date'] ? date('d M y', strtotime($emp['onboarding_date'])) : '-' ?></td>
                        <td class="sticky-col-3"><?= htmlspecialchars($emp['employment_type']) ?></td>
                        <td class="sticky-col-4"><?= htmlspecialchars($tl_name) ?></td>
                        
                        <td><?= $calendar_days ?></td>
                        <td><?= $working_days ?></td>
                        <td><?= $pay_days ?></td>
                        <td><?= $public_holiday_count ?></td>
                        <td><?= $weekend_count ?></td>
                        <td><?= $before_onboarding_count ?></td>
                        <td><?= $present_count ?></td>
                        <td><?= $absent_count ?></td>
                        <td><?= $sick_leave_count ?></td>
                        <td><?= $annual_leave_count ?></td>
                        <td><?= $emergency_leave_count ?></td>
                        <td><?= $unpaid_leave_count ?></td>
                        
                        <?php for($d=1; $d<=$days_in_month; $d++): 
                            $st = $daily_status[$d];
                            $color_key = $st;
                            if (!isset($color_map[$color_key]) && strpos($st, '/') !== false) {
                                $first_part = trim(explode('/', $st)[0]);
                                $color_key = $first_part;
                            }
                            $bg = isset($color_map[$color_key]) ? $color_map[$color_key] : '#ffffff';
                            $tc = isset($text_color_map[$color_key]) ? $text_color_map[$color_key] : '#333333';
                            $text = $st;
                            $cell_date = sprintf("%04d-%02d-%02d", $selected_year, $selected_month, $d);
                            $editable_class = $can_edit_calendar ? 'editable-cell' : '';
                        ?>
                            <td class="<?= $editable_class ?> date-col" data-emp="<?= htmlspecialchars($emp_id) ?>" data-date="<?= $cell_date ?>" data-val="<?= $text ?>" data-status="<?= $st ?>" style="background-color: <?= $bg ?>; color: <?= $tc ?>; font-weight: 600; <?= $can_edit_calendar ? 'cursor: pointer;' : '' ?>">
                                <?= $text ?>
                            </td>
                        <?php endfor; ?>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

<script>
    document.addEventListener('DOMContentLoaded', () => {
        const colorMap = <?= json_encode($color_map) ?>;
        const textColorMap = <?= json_encode($text_color_map) ?>;
        
        document.querySelectorAll('.editable-cell').forEach(cell => {
            cell.addEventListener('click', function() {
                // If it's the BO pre-onboarding cell, don't allow edit
                if (this.dataset.status === 'BO') return;
                
                // If already editing, ignore
                if (this.querySelector('select')) return;
                
                this.style.position = 'relative';
                
                const currentVal = this.dataset.val || '';
                const empId = this.dataset.emp;
                const date = this.dataset.date;
                
                const select = document.createElement('select');
                select.style.width = '100%';
                select.style.height = '100%';
                select.style.border = '2px solid #3b82f6';
                select.style.borderRadius = '4px';
                select.style.padding = '2px 0px';
                select.style.background = 'white';
                select.style.color = 'black';
                select.style.fontWeight = 'bold';
                select.style.textAlign = 'center';
                select.style.appearance = 'none'; // hide native arrow
                select.style.cursor = 'pointer';
                select.style.position = 'absolute';
                select.style.top = '0';
                select.style.left = '0';
                select.style.boxSizing = 'border-box';
                
                const options = ['', 'P', '0.5 AL', '0.5 SL', '0.5UPL', 'A', 'WO', 'PH', 'AL', 'SL', 'UPL', 'HL'];
                options.forEach(opt => {
                    const option = document.createElement('option');
                    option.value = opt;
                    option.text = opt === '' ? '(Clear)' : opt;
                    if (opt === currentVal) option.selected = true;
                    
                    if (opt === '') {
                        option.style.backgroundColor = '#ffffff';
                        option.style.color = '#000000';
                    } else if (colorMap[opt]) {
                        option.style.backgroundColor = colorMap[opt];
                        option.style.color = textColorMap[opt] || '#000000';
                    }
                    
                    select.appendChild(option);
                });
                
                this.innerHTML = '';
                this.appendChild(select);
                select.focus();
                
                const saveEdit = () => {
                    const newVal = select.value;
                    this.innerHTML = 'Saving...';
                    this.style.position = '';
                    
                    fetch(window.location.pathname, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                        body: new URLSearchParams({
                            'action': 'inline_edit',
                            'emp_id': empId,
                            'date': date,
                            'status': newVal
                        })
                    })
                    .then(r => r.json())
                    .then(data => {
                        this.style.position = '';
                        if (data.success) {
                            this.dataset.val = newVal;
                            this.innerHTML = newVal;
                            // Note: To see math updates, user will need to refresh. 
                            // But background color can be updated locally.
                            let newBg = colorMap[newVal] || '#ffffff';
                            let newTc = textColorMap[newVal] || '#333333';
                            this.style.backgroundColor = newBg;
                            this.style.color = newTc;
                        } else {
                            this.innerHTML = currentVal;
                            alert("Failed to save: " + (data.error || "Unknown error"));
                        }
                    })
                    .catch((err) => {
                        this.style.position = '';
                        this.innerHTML = currentVal;
                        alert("Error communicating with server: " + err.message);
                    });
                };
                
                select.addEventListener('blur', saveEdit);
                select.addEventListener('change', saveEdit);
            });
        });
    });
    </script>
    
    <script>
    // Dynamic Pixel-Perfect Sticky Column Alignment and Top Scrollbar Sync
    function alignStickyColumns() {
        if (window.innerWidth <= 1024) {
            // Mobile portrait & landscape: ONLY Employee Name (Col 1) is sticky!
            document.querySelectorAll('.sticky-col-2, .sticky-col-3, .sticky-col-4').forEach(el => {
                el.style.left = '';
            });
            return;
        }
        const table = document.querySelector('.table-container table');
        if (!table) return;
        const ths = table.querySelectorAll('thead tr:first-child th');
        if (ths.length >= 4) {
            const w1 = ths[0].getBoundingClientRect().width;
            const w2 = ths[1].getBoundingClientRect().width;
            const w3 = ths[2].getBoundingClientRect().width;
            
            const left2 = Math.round(w1);
            const left3 = Math.round(w1 + w2);
            const left4 = Math.round(w1 + w2 + w3);
            
            document.querySelectorAll('.sticky-col-2').forEach(el => el.style.left = left2 + 'px');
            document.querySelectorAll('.sticky-col-3').forEach(el => el.style.left = left3 + 'px');
            document.querySelectorAll('.sticky-col-4').forEach(el => el.style.left = left4 + 'px');
        }
    }

    function initDualScrollbar() {
        const topScroll = document.getElementById('topScrollWrapper');
        const mainScroll = document.getElementById('mainTableContainer');
        const topTrack = document.getElementById('topScrollTrack');
        
        if (!topScroll || !mainScroll || !topTrack) return;
        
        const updateTrack = () => {
            if (window.innerWidth <= 1024) {
                topScroll.style.display = 'none';
                return;
            }
            const scrollW = mainScroll.scrollWidth;
            const clientW = mainScroll.clientWidth;
            if (scrollW > clientW + 2) {
                topScroll.style.display = 'block';
                topTrack.style.width = scrollW + 'px';
            } else {
                topScroll.style.display = 'none';
            }
        };
        
        updateTrack();
        window.addEventListener('resize', () => {
            alignStickyColumns();
            updateTrack();
        });
        
        let syncingTop = false;
        let syncingMain = false;
        
        topScroll.addEventListener('scroll', () => {
            if (!syncingTop) {
                syncingMain = true;
                mainScroll.scrollLeft = topScroll.scrollLeft;
            }
            syncingTop = false;
        }, { passive: true });
        
        mainScroll.addEventListener('scroll', () => {
            if (!syncingMain) {
                syncingTop = true;
                topScroll.scrollLeft = mainScroll.scrollLeft;
            }
            syncingMain = false;
        }, { passive: true });
    }

    window.addEventListener('DOMContentLoaded', () => {
        alignStickyColumns();
        initDualScrollbar();
    });
    window.addEventListener('load', () => {
        alignStickyColumns();
        initDualScrollbar();
    });

    function sortTable(n) {
        var table, rows, switching, i, x, y, shouldSwitch, dir, switchcount = 0;
        table = document.querySelector(".table-container table");
        switching = true;
        dir = "asc"; 
        
        while (switching) {
            switching = false;
            rows = table.querySelectorAll("tbody tr");
            for (i = 0; i < (rows.length - 1); i++) {
                shouldSwitch = false;
                x = rows[i].getElementsByTagName("TD")[n];
                y = rows[i + 1].getElementsByTagName("TD")[n];
                
                let valX = x.innerText.toLowerCase();
                let valY = y.innerText.toLowerCase();
                
                if (n === 1) { // Date column
                    let dateX = valX === '-' ? 0 : new Date(valX).getTime();
                    let dateY = valY === '-' ? 0 : new Date(valY).getTime();
                    valX = dateX;
                    valY = dateY;
                }

                if (dir == "asc") {
                    if (valX > valY) {
                        shouldSwitch = true;
                        break;
                    }
                } else if (dir == "desc") {
                    if (valX < valY) {
                        shouldSwitch = true;
                        break;
                    }
                }
            }
            if (shouldSwitch) {
                rows[i].parentNode.insertBefore(rows[i + 1], rows[i]);
                switching = true;
                switchcount++; 
            } else {
                if (switchcount == 0 && dir == "asc") {
                    dir = "desc";
                    switching = true;
                }
            }
        }
        alignStickyColumns();
    }
    </script>

</body>
</html>
