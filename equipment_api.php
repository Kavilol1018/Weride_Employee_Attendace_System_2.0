<?php
// Office equipment tracker: stores desk data in MySQL (admins only).
require_once 'db_connect.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function eq_out($code, $arr) { http_response_code($code); echo json_encode($arr); exit(); }

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    eq_out(403, ['ok' => false, 'error' => 'Admins only']);
}

mysqli_query($conn, "CREATE TABLE IF NOT EXISTS equipment_seats (
    seat_id VARCHAR(20) NOT NULL PRIMARY KEY,
    data TEXT NOT NULL,
    updated_by VARCHAR(50) NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
mysqli_query($conn, "CREATE TABLE IF NOT EXISTS equipment_config (
    k VARCHAR(40) NOT NULL PRIMARY KEY,
    data TEXT NOT NULL,
    updated_by VARCHAR(50) NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$TABLES = ['seats' => ['equipment_seats', 'seat_id'], 'config' => ['equipment_config', 'k']];

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $out = ['ok' => true, 'seats' => [], 'config' => []];
    foreach ($TABLES as $name => [$table, $key]) {
        $res = mysqli_query($conn, "SELECT `$key` AS id, data FROM `$table` ORDER BY `$key`");
        if (!$res) eq_out(500, ['ok' => false, 'error' => 'Database error']);
        while ($row = mysqli_fetch_assoc($res)) {
            $out[$name][] = ['id' => $row['id'], 'data' => json_decode($row['data'])]; // objects, so {} stays {}
        }
    }
    echo json_encode($out);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') eq_out(405, ['ok' => false, 'error' => 'Method not allowed']);

$token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (!is_string($token) || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
    eq_out(403, ['ok' => false, 'error' => 'Session expired, reload the page']);
}

$raw = file_get_contents('php://input');
$body = json_decode($raw, true);
$bodyObj = json_decode($raw); // keeps {} as {} when stored
$action = $body['a'] ?? '';
$coll = $body['c'] ?? '';
$id = $body['id'] ?? '';
if (!isset($TABLES[$coll]) || !is_string($id) || !preg_match('/^[A-Za-z0-9_-]{1,20}$/', $id)) {
    eq_out(400, ['ok' => false, 'error' => 'Bad request']);
}
if ($coll === 'config' && $id !== 'lock') eq_out(400, ['ok' => false, 'error' => 'Bad request']);
[$table, $key] = $TABLES[$coll];
$who = $_SESSION['emp_id'] ?? '';

if ($action === 'set') {
    if (!isset($bodyObj->data) || !is_object($bodyObj->data)) eq_out(400, ['ok' => false, 'error' => 'Bad data']);
    $json = json_encode($bodyObj->data, JSON_UNESCAPED_UNICODE);
    if ($json === false || strlen($json) > 20000) eq_out(400, ['ok' => false, 'error' => 'Data too large']);
    $st = mysqli_prepare($conn, "INSERT INTO `$table` (`$key`, data, updated_by) VALUES (?, ?, ?)
        ON DUPLICATE KEY UPDATE data = VALUES(data), updated_by = VALUES(updated_by)");
    mysqli_stmt_bind_param($st, 'sss', $id, $json, $who);
} elseif ($action === 'del') {
    $st = mysqli_prepare($conn, "DELETE FROM `$table` WHERE `$key` = ?");
    mysqli_stmt_bind_param($st, 's', $id);
} else {
    eq_out(400, ['ok' => false, 'error' => 'Bad request']);
}
if (!mysqli_stmt_execute($st)) eq_out(500, ['ok' => false, 'error' => 'Database error']);
echo json_encode(['ok' => true]);
