<?php
session_start();
require_once __DIR__ . '/../includes/connection.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$uid = (int)$_SESSION['user_id'];
$input = json_decode(file_get_contents('php://input'), true) ?: [];
$markAll = !empty($input['all']);
$ids = $input['ids'] ?? [];
if (!is_array($ids)) $ids = [$ids];

if ($markAll) {
    $stmtAll = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0");
    if (!$stmtAll) {
        echo json_encode(['success' => false, 'message' => 'prepare failed']);
        exit;
    }
    $stmtAll->bind_param('i', $uid);
    $ok = $stmtAll->execute();
    $affected = $ok ? (int)$stmtAll->affected_rows : 0;
    $stmtAll->close();
    echo json_encode(['success' => (bool)$ok, 'affected' => $affected]);
    exit;
}

if (empty($ids)) { echo json_encode(['success' => false, 'message' => 'no ids']); exit; }

$affected = 0;
// simple safe loop; avoids complex dynamic bind issues
$stmt = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ? AND id = ?");
if (!$stmt) {
    echo json_encode(['success' => false, 'message' => 'prepare failed']);
    exit;
}
foreach ($ids as $id) {
    $nid = (int)$id;
    $stmt->bind_param('ii', $uid, $nid);
    if ($stmt->execute()) $affected += $stmt->affected_rows;
}
if ($stmt) $stmt->close();

echo json_encode(['success' => true, 'affected' => $affected]);

?>
