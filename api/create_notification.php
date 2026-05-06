<?php
session_start();
require_once __DIR__ . '/../includes/connection.php';
require_once __DIR__ . '/../includes/notifications.php';
header('Content-Type: application/json; charset=utf-8');

// This endpoint is intended for server-side use when an event occurs. It requires a logged-in user (actor).
if (!isset($_SESSION['user_id'])) {
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$actor = (int)$_SESSION['user_id'];
$payload = json_decode(file_get_contents('php://input'), true) ?: [];


$type = trim($payload['type'] ?? 'info');
$title = trim($payload['title'] ?? '');
$body = trim($payload['body'] ?? '');
$url = isset($payload['url']) ? trim($payload['url']) : null;
$data = $payload['data'] ?? null;
$priority = isset($payload['priority']) ? (int)$payload['priority'] : 0;
$expires_at = isset($payload['expires_at']) ? trim($payload['expires_at']) : null;

// support targets: user_id (single), user_ids (array), role (string)
if ($title === '') {
    echo json_encode(['success' => false, 'message' => 'missing title']);
    exit;
}

$created = 0;
if (isset($payload['user_id']) && (int)$payload['user_id'] > 0) {
    $to = (int)$payload['user_id'];
    $ok = notify_user($conn, $to, $actor, $type, $title, $body, $url, $data, $priority, $expires_at);
    $created = $ok ? 1 : 0;
    echo json_encode(['success' => (bool)$ok, 'created' => $created]);
    exit;
}

if (isset($payload['user_ids']) && is_array($payload['user_ids'])) {
    $uids = array_map('intval', $payload['user_ids']);
    $created = notify_users($conn, $uids, $actor, $type, $title, $body, $url, $data, $priority, $expires_at);
    echo json_encode(['success' => true, 'created' => $created]);
    exit;
}

if (isset($payload['role']) && is_string($payload['role']) && trim($payload['role']) !== '') {
    $role = trim($payload['role']);
    $created = notify_role($conn, $role, $actor, $type, $title, $body, $url, $data, $priority, $expires_at);
    echo json_encode(['success' => true, 'created' => $created]);
    exit;
}

echo json_encode(['success' => false, 'message' => 'no target specified']);

?>
