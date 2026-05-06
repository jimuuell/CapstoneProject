<?php
session_start();
require_once __DIR__ . '/../includes/connection.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$uid = (int)$_SESSION['user_id'];

// unread count
$count = 0;
$cstmt = $conn->prepare("SELECT COUNT(*) AS c FROM notifications WHERE user_id = ? AND is_read = 0");
if ($cstmt) {
    $cstmt->bind_param('i', $uid);
    $cstmt->execute();
    $cres = $cstmt->get_result()->fetch_assoc();
    $count = (int)($cres['c'] ?? 0);
    $cstmt->close();
}

$notes = [];
$stmt = $conn->prepare("SELECT id, type, title, body, url, data, is_read, created_at FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 10");
if ($stmt) {
    $stmt->bind_param('i', $uid);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) {
        $r['data'] = $r['data'] ? json_decode($r['data'], true) : null;
        $notes[] = $r;
    }
    $stmt->close();
}

echo json_encode(['unread' => $count, 'notifications' => $notes]);

?>
