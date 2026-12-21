<?php
// db_setup.php - Auto schema migration for Attendance System
if (!isset($conn) || !$conn) {
    return;
}

// 1. Create attendance_logs table if missing
$sql_att = "CREATE TABLE IF NOT EXISTS `attendance_logs` (
    `id` INT(11) NOT NULL AUTO_INCREMENT,
    `emp_id` VARCHAR(50) NOT NULL,
    `date` DATE NOT NULL,
    `clock_in` DATETIME DEFAULT NULL,
    `clock_out` DATETIME DEFAULT NULL,
    `work_hours` DECIMAL(5,2) DEFAULT 0.00,
    `status` VARCHAR(20) DEFAULT 'P',
    `notes` TEXT DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `unique_emp_date` (`emp_id`, `date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;";
mysqli_query($conn, $sql_att);

// 2. Create leave_requests table if missing
$sql_leave = "CREATE TABLE IF NOT EXISTS `leave_requests` (
    `id` INT(11) NOT NULL AUTO_INCREMENT,
    `emp_id` VARCHAR(50) NOT NULL,
    `leave_type` VARCHAR(50) NOT NULL,
    `start_date` DATE NOT NULL,
    `end_date` DATE NOT NULL,
    `half_day_type` VARCHAR(10) DEFAULT 'N/A',
    `reason` TEXT DEFAULT NULL,
    `status` ENUM('pending', 'pending_hr', 'approved', 'rejected', 'cancelled') DEFAULT 'pending',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;";
mysqli_query($conn, $sql_leave);

// 3. Create public_holidays table if missing
$sql_ph = "CREATE TABLE IF NOT EXISTS `public_holidays` (
    `id` INT(11) NOT NULL AUTO_INCREMENT,
    `holiday_date` DATE NOT NULL,
    `holiday_name` VARCHAR(255) NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `unique_holiday_date` (`holiday_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;";
mysqli_query($conn, $sql_ph);

// 3.5 Create shift_change_requests table if missing
$sql_scr = "CREATE TABLE IF NOT EXISTS `shift_change_requests` (
    `id` INT(11) NOT NULL AUTO_INCREMENT,
    `emp_id` VARCHAR(50) NOT NULL,
    `current_shift` VARCHAR(20) NOT NULL,
    `requested_shift` VARCHAR(20) NOT NULL,
    `week_only` TINYINT(1) NOT NULL DEFAULT 0,
    `status` ENUM('pending', 'approved', 'rejected') DEFAULT 'pending',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;";
mysqli_query($conn, $sql_scr);
$scr_cols_res = @mysqli_query($conn, "SHOW COLUMNS FROM shift_change_requests LIKE 'week_only'");
if ($scr_cols_res && mysqli_num_rows($scr_cols_res) === 0) {
    @mysqli_query($conn, "ALTER TABLE shift_change_requests ADD COLUMN week_only TINYINT(1) NOT NULL DEFAULT 0 AFTER requested_shift");
}

// 3.55 Create employee_shift_history table for per-week shift tracking
$sql_esh = "CREATE TABLE IF NOT EXISTS `employee_shift_history` (
    `id` INT(11) NOT NULL AUTO_INCREMENT,
    `emp_id` VARCHAR(50) NOT NULL,
    `shift_hour` VARCHAR(20) NOT NULL DEFAULT '09:00-18:00',
    `effective_from` DATE NOT NULL,
    `effective_to` DATE DEFAULT NULL,
    `source` VARCHAR(50) DEFAULT 'migration',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    INDEX `idx_emp_dates` (`emp_id`, `effective_from`, `effective_to`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;";
mysqli_query($conn, $sql_esh);

// 3.6 Create access_logs table if missing
$sql_access = "CREATE TABLE IF NOT EXISTS `access_logs` (
    `id` INT(11) NOT NULL AUTO_INCREMENT,
    `emp_id` VARCHAR(50) NOT NULL,
    `login_time` DATETIME NOT NULL,
    `ip_address` VARCHAR(45) NOT NULL,
    `status` VARCHAR(20) NOT NULL DEFAULT 'Success',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;";
mysqli_query($conn, $sql_access);

// 3.65 Create push_subscriptions table for mobile push notifications
$sql_push = "CREATE TABLE IF NOT EXISTS `push_subscriptions` (
    `id` INT(11) NOT NULL AUTO_INCREMENT,
    `emp_id` VARCHAR(50) NOT NULL,
    `endpoint` TEXT NOT NULL,
    `p256dh` VARCHAR(255) NOT NULL,
    `auth` VARCHAR(255) NOT NULL,
    `user_agent` TEXT DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `unique_endpoint` (`endpoint`(190)),
    INDEX `idx_emp` (`emp_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;";
mysqli_query($conn, $sql_push);

// 3.66 Create remember_tokens table for persistent mobile/desktop login
$sql_tokens = "CREATE TABLE IF NOT EXISTS `remember_tokens` (
    `id` INT(11) NOT NULL AUTO_INCREMENT,
    `emp_id` VARCHAR(50) NOT NULL,
    `selector` VARCHAR(32) NOT NULL,
    `token_hash` VARCHAR(64) NOT NULL,
    `expires_at` DATETIME NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `unique_selector` (`selector`),
    INDEX `idx_emp` (`emp_id`),
    INDEX `idx_expires` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;";
mysqli_query($conn, $sql_tokens);

// 3.67 Ensure index on employee_notifications for fast queries
$idx_res = @mysqli_query($conn, "SHOW INDEX FROM `employee_notifications` WHERE Key_name = 'idx_emp_read'");
if ($idx_res && mysqli_num_rows($idx_res) === 0) {
    @mysqli_query($conn, "ALTER TABLE `employee_notifications` ADD INDEX `idx_emp_read` (`emp_id`, `is_read`, `created_at`)");
}

// 3.7 Create WeRide Insides (Community Feed) tables if missing
$sql_c_posts = "CREATE TABLE IF NOT EXISTS `community_posts` (
    `id` INT(11) NOT NULL AUTO_INCREMENT,
    `emp_id` VARCHAR(50) NOT NULL,
    `content` TEXT DEFAULT NULL,
    `media_type` ENUM('none', 'photo', 'video') NOT NULL DEFAULT 'none',
    `media_url` VARCHAR(255) DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_emp_id` (`emp_id`),
    KEY `idx_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;";
mysqli_query($conn, $sql_c_posts);

$sql_c_comments = "CREATE TABLE IF NOT EXISTS `community_comments` (
    `id` INT(11) NOT NULL AUTO_INCREMENT,
    `post_id` INT(11) NOT NULL,
    `emp_id` VARCHAR(50) NOT NULL,
    `content` TEXT NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_post_id` (`post_id`),
    KEY `idx_emp_id` (`emp_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;";
mysqli_query($conn, $sql_c_comments);

$sql_c_likes = "CREATE TABLE IF NOT EXISTS `community_likes` (
    `id` INT(11) NOT NULL AUTO_INCREMENT,
    `post_id` INT(11) NOT NULL,
    `emp_id` VARCHAR(50) NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `unique_post_user` (`post_id`, `emp_id`),
    KEY `idx_post_id` (`post_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;";
mysqli_query($conn, $sql_c_likes);

// 4. Ensure missing columns on employees table
$emp_columns = [
    'onboarding_date' => "ALTER TABLE employees ADD COLUMN onboarding_date DATE DEFAULT NULL",
    'department' => "ALTER TABLE employees ADD COLUMN department VARCHAR(100) DEFAULT 'General'",
    'annual_leave_balance' => "ALTER TABLE employees ADD COLUMN annual_leave_balance DECIMAL(5,1) DEFAULT 8.0",
    'sick_leave_balance' => "ALTER TABLE employees ADD COLUMN sick_leave_balance DECIMAL(5,1) DEFAULT 14.0",
    'shift_hour' => "ALTER TABLE employees ADD COLUMN shift_hour VARCHAR(20) DEFAULT '09:00-18:00'",
    'welabel_id' => "ALTER TABLE employees ADD COLUMN welabel_id VARCHAR(100) DEFAULT NULL",
    'group_leader_id' => "ALTER TABLE employees ADD COLUMN group_leader_id VARCHAR(50) DEFAULT NULL",
    'unpaid_leave_balance' => "ALTER TABLE employees ADD COLUMN unpaid_leave_balance DECIMAL(5,1) DEFAULT 0.0",
    'hospitalization_leave_balance' => "ALTER TABLE employees ADD COLUMN hospitalization_leave_balance DECIMAL(5,1) DEFAULT 60.0",
    'last_activity' => "ALTER TABLE employees ADD COLUMN last_activity DATETIME NULL DEFAULT NULL"
];

$cols_res = mysqli_query($conn, "SHOW COLUMNS FROM employees");
$existing_cols = [];
if ($cols_res) {
    while ($r = mysqli_fetch_assoc($cols_res)) {
        $existing_cols[] = $r['Field'];
    }
}

foreach ($emp_columns as $col => $alter_sql) {
    if (!in_array($col, $existing_cols)) {
        @mysqli_query($conn, $alter_sql);
    }
}

// 5. Ensure missing columns on attendance_logs table
$att_columns = [
    'work_hours' => "ALTER TABLE attendance_logs ADD COLUMN work_hours DECIMAL(5,2) DEFAULT 0.00",
    'notes' => "ALTER TABLE attendance_logs ADD COLUMN notes TEXT DEFAULT NULL",
    'flag' => "ALTER TABLE attendance_logs ADD COLUMN flag ENUM('None', 'Late', 'Early', 'Both') DEFAULT 'None'",
    'source' => "ALTER TABLE attendance_logs ADD COLUMN source ENUM('manual','leave_form') NOT NULL DEFAULT 'manual'",
    'shift_hour' => "ALTER TABLE attendance_logs ADD COLUMN shift_hour VARCHAR(20) DEFAULT NULL AFTER status",
    'late_reason' => "ALTER TABLE attendance_logs ADD COLUMN late_reason TEXT DEFAULT NULL AFTER flag"
];

$att_cols_res = mysqli_query($conn, "SHOW COLUMNS FROM attendance_logs");
$att_existing_cols = [];
if ($att_cols_res) {
    while ($r = mysqli_fetch_assoc($att_cols_res)) {
        $att_existing_cols[] = $r['Field'];
    }
}

foreach ($att_columns as $col => $alter_sql) {
    if (!in_array($col, $att_existing_cols)) {
        @mysqli_query($conn, $alter_sql);
    }
}

// 6. Ensure missing columns on leave_requests table
$leave_columns = [
    'duration' => "ALTER TABLE leave_requests ADD COLUMN duration VARCHAR(50) DEFAULT NULL",
    'application_date' => "ALTER TABLE leave_requests ADD COLUMN application_date DATE DEFAULT NULL",
    'mc_attachment' => "ALTER TABLE leave_requests ADD COLUMN mc_attachment VARCHAR(255) DEFAULT NULL",
    'rejection_topic' => "ALTER TABLE leave_requests ADD COLUMN rejection_topic VARCHAR(255) DEFAULT NULL",
    'rejection_reason' => "ALTER TABLE leave_requests ADD COLUMN rejection_reason TEXT DEFAULT NULL",
    'start_time' => "ALTER TABLE leave_requests ADD COLUMN start_time TIME DEFAULT NULL",
    'end_time' => "ALTER TABLE leave_requests ADD COLUMN end_time TIME DEFAULT NULL",
    'created_at' => "ALTER TABLE leave_requests ADD COLUMN created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP"
];

$leave_cols_res = mysqli_query($conn, "SHOW COLUMNS FROM leave_requests");
$leave_existing_cols = [];
if ($leave_cols_res) {
    while ($r = mysqli_fetch_assoc($leave_cols_res)) {
        $leave_existing_cols[] = $r['Field'];
    }
}

foreach ($leave_columns as $col => $alter_sql) {
    if (!in_array($col, $leave_existing_cols)) {
        @mysqli_query($conn, $alter_sql);
    }
}
@mysqli_query($conn, "ALTER TABLE leave_requests MODIFY COLUMN status ENUM('pending', 'pending_hr', 'approved', 'rejected', 'cancelled') DEFAULT 'pending'");

// Settings table (also stores the admin's notification on/off switches)
mysqli_query($conn, "CREATE TABLE IF NOT EXISTS `system_settings` (
    `setting_key` VARCHAR(50) NOT NULL,
    `setting_value` VARCHAR(50) DEFAULT NULL,
    PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;");

// Remembers that a long lunch was already announced (short_breaks has the same column)
$lb_col_res = @mysqli_query($conn, "SHOW COLUMNS FROM lunch_breaks LIKE 'overtime_notified'");
if ($lb_col_res && mysqli_num_rows($lb_col_res) === 0) {
    @mysqli_query($conn, "ALTER TABLE lunch_breaks ADD COLUMN overtime_notified TINYINT(1) NOT NULL DEFAULT 0");
}
