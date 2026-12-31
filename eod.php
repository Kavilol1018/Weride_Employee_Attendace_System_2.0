<?php
// End of Day productivity: the form (staff) or the Productivity Report (admin), in the normal WeRide layout with the sidebar.
// Who can use it is set in eod_config.php. The page itself is eod_form.php, shown here in a frame so its styles stay separate.
require_once 'db_connect.php';
require_once 'eod_config.php';
if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit();
}
$eod_access = eod_access($_SESSION['emp_id'] ?? '', $_SESSION['role'] ?? '');
if (!$eod_access) {
    header("Location: " . ($_SESSION['role'] ?? 'employee') . "_dashboard.php");
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title><?php echo $eod_access === 'admin' ? 'Productivity Report' : 'End of Day Productivity'; ?> - WeRide</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover">
<link rel="icon" type="image/png" href="pic/logo_only.png">
<?php $pwa_head_included = true; include 'pwa_head.php'; ?>
<style>
/* Same page layout as the other WeRide pages: sidebar on the left, this area on the right. */
.mobile-bottom-nav,.mobile-bottom-nav *,.sidebar,.sidebar *{box-sizing:border-box}
body{margin:0;display:flex;height:100vh;font-family:'Segoe UI',Tahoma,sans-serif;background:#0b1120;color:#0f172a}
body.dark-mode{color:#f8fafc}
body .sidebar, body .sidebar *{font-family:'Segoe UI',Tahoma,sans-serif}
.eodapp.main-content{flex:1;min-width:0;height:100vh;padding:0;margin:0;background:#0b1120;overflow:hidden}
.eodapp iframe{display:block;width:100%;height:100%;border:0;background:#0b1120}
@media(max-width:1024px){.eodapp.main-content{height:calc(100dvh - 70px)!important;min-height:0!important;padding:0!important;margin:0!important;overflow:hidden!important}.eodapp iframe{height:calc(100dvh - 70px)!important}}
body:not(.dark-mode),body:not(.dark-mode) .eodapp.main-content,body:not(.dark-mode) .eodapp iframe{background:#f1f5f9!important}
</style>
<link rel="stylesheet" href="assets/css/dark_mode.css?v=<?php echo time(); ?>">
<script src="assets/js/theme_toggle.js"></script>
<link rel="stylesheet" href="assets/css/global_fixes.css?v=<?php echo time(); ?>">
</head>
<body class="<?php echo isset($_COOKIE['theme']) && $_COOKIE['theme'] === 'dark' ? 'dark-mode' : ''; ?>">
<?php include 'sidebar.php'; ?>
<div class="main-content eodapp">
<iframe src="eod_form.php" title="<?php echo $eod_access === 'admin' ? 'Productivity Report' : 'End of Day Productivity form'; ?>"></iframe>
</div>
</body>
</html>
