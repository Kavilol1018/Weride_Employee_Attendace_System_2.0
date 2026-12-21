<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: index.php");
    exit();
}
require_once __DIR__ . '/db_connect.php';

$role_slug = $_SESSION['role'];
$current_page = 'admin_notifications.php';
$types = get_notification_types();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        die("CSRF validation failed.");
    }
    $enabled = is_array($_POST['notify'] ?? null) ? $_POST['notify'] : [];
    $saved = true;
    foreach ($types as $key => $type) {
        $value = isset($enabled[$key]) ? '1' : '0';
        $saved = mysqli_query($conn, "INSERT INTO system_settings (setting_key, setting_value) VALUES ('notify_$key', '$value') ON DUPLICATE KEY UPDATE setting_value = '$value'") && $saved;
    }
    header("Location: admin_notifications.php?" . ($saved ? "saved=1" : "failed=1"));
    exit();
}

$settings = get_notification_settings($conn);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Notification Settings - WeRide</title>
    <link rel="icon" type="image/png" href="pic/logo_only.png">
    <style>
        body { margin: 0; font-family: 'Segoe UI', Tahoma, sans-serif; background: var(--bg-color, #f8fafc); color: var(--text-color, #1e293b); min-height: 100vh; }
        .main-content { flex: 1; padding: 30px; overflow-y: auto; box-sizing: border-box; }
        @media (min-width: 1025px) { .main-content { height: 100vh; } }
        @media (max-width: 1024px) {
            body { height: auto !important; overflow-y: auto !important; }
            .main-content { height: auto !important; overflow-y: visible !important; padding: max(20px, calc(16px + env(safe-area-inset-top, 0px))) 16px calc(100px + env(safe-area-inset-bottom, 0px)) 16px !important; }
        }
        h1 { margin: 0 0 6px; font-size: 24px; }
        .intro { margin: 0 0 20px; color: var(--p-color, #64748b); font-size: 14px; }
        .card { background: var(--card-bg, #ffffff); border-radius: 12px; padding: 8px 25px 25px; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.1); max-width: 720px; }
        .notify-row { display: flex; align-items: center; justify-content: space-between; gap: 20px; padding: 16px 0; border-bottom: 1px solid var(--border-color, #e2e8f0); cursor: pointer; }
        .notify-row strong { display: block; font-size: 15px; }
        .notify-row small { display: block; margin-top: 3px; font-size: 13px; color: var(--p-color, #64748b); }
        .switch { position: relative; flex: 0 0 46px; height: 26px; }
        .switch input { position: absolute; inset: 0; width: 100%; height: 100%; margin: 0; opacity: 0; cursor: pointer; }
        .switch span { position: absolute; inset: 0; border-radius: 26px; background: #94a3b8; transition: background 0.2s; pointer-events: none; }
        .switch span::before { content: ''; position: absolute; width: 20px; height: 20px; left: 3px; top: 3px; border-radius: 50%; background: #ffffff; transition: transform 0.2s; }
        .switch input:checked + span { background: #10b981; }
        .switch input:checked + span::before { transform: translateX(20px); }
        .switch input:focus-visible + span { outline: 3px solid #93c5fd; outline-offset: 2px; }
        .btn-save { margin-top: 20px; padding: 10px 22px; border: none; border-radius: 8px; background: #2563eb; color: #ffffff; font-size: 14px; font-weight: 600; cursor: pointer; }
        .alert { max-width: 720px; box-sizing: border-box; padding: 12px; border-radius: 8px; margin-bottom: 20px; font-weight: 500; font-size: 14px; }
        .alert-success { background: #dcfce7; color: #166534; }
        .alert-error { background: #fee2e2; color: #991b1b; }
        body.dark-mode { --bg-color: #0f172a; --text-color: #f8fafc; --card-bg: #1e293b; --p-color: #94a3b8; --border-color: #334155; }
    </style>
    <link rel="stylesheet" href="assets/css/global_fixes.css?v=<?= time() ?>">
</head>
<body>
    <?php include 'sidebar.php'; ?>
    <div class="main-content">
        <h1>Notification Settings</h1>
        <p class="intro">Choose which pop-ups admin, HR, TL and GL see. Turning one off only hides the pop-up. The record is still kept.</p>

        <?php if (isset($_GET['saved'])): ?>
            <div class="alert alert-success">Saved. The change applies to everyone within a few seconds.</div>
        <?php elseif (isset($_GET['failed'])): ?>
            <div class="alert alert-error">Some settings could not be saved. Please try again.</div>
        <?php endif; ?>

        <form method="POST" action="admin_notifications.php" class="card">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
            <?php foreach ($types as $key => $type): ?>
                <label class="notify-row">
                    <span><strong><?= htmlspecialchars($type['label']) ?></strong><small><?= htmlspecialchars($type['help']) ?></small></span>
                    <span class="switch"><input type="checkbox" name="notify[<?= $key ?>]" value="1" <?= $settings[$key] ? 'checked' : '' ?>><span></span></span>
                </label>
            <?php endforeach; ?>
            <button type="submit" class="btn-save">Save</button>
        </form>
    </div>
</body>
</html>
