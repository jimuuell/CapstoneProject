<?php
// Helper functions to create notifications for users or roles
require_once __DIR__ . '/connection.php';

/**
 * Insert a notification for a single user.
 */
function notify_user(mysqli $conn, int $user_id, int $actor_id, string $type, string $title, string $body = null, string $url = null, $data = null, int $priority = 0, ?string $expires_at = null): bool {
    $json = $data !== null ? json_encode($data) : null;
    $stmt = $conn->prepare("INSERT INTO notifications (user_id, actor_id, type, title, body, url, data, priority, expires_at) VALUES (?,?,?,?,?,?,?,?,?)");
    if (!$stmt) return false;
    $stmt->bind_param('iisssssis', $user_id, $actor_id, $type, $title, $body, $url, $json, $priority, $expires_at);
    $ok = $stmt->execute();
    $stmt->close();
    return (bool)$ok;
}

/**
 * Insert notifications for multiple user IDs.
 * Uses a prepared statement in a loop (safe, simple).
 */
function notify_users(mysqli $conn, array $user_ids, int $actor_id, string $type, string $title, string $body = null, string $url = null, $data = null, int $priority = 0, ?string $expires_at = null): int {
    $count = 0;
    $json = $data !== null ? json_encode($data) : null;
    $stmt = $conn->prepare("INSERT INTO notifications (user_id, actor_id, type, title, body, url, data, priority, expires_at) VALUES (?,?,?,?,?,?,?,?,?)");
    if (!$stmt) return 0;
    foreach ($user_ids as $uid) {
        $uid = (int)$uid;
        $stmt->bind_param('iisssssis', $uid, $actor_id, $type, $title, $body, $url, $json, $priority, $expires_at);
        if ($stmt->execute()) $count += ($stmt->affected_rows > 0) ? 1 : 0;
    }
    $stmt->close();
    return $count;
}

/**
 * Notify all users who have a given role (e.g., 'consultee' or 'consultant').
 * Returns number of notifications inserted.
 */
function notify_role(mysqli $conn, string $role, int $actor_id, string $type, string $title, string $body = null, string $url = null, $data = null, int $priority = 0, ?string $expires_at = null): int {
    $role = trim($role);
    if ($role === '') return 0;
    $uids = [];
    $q = $conn->prepare("SELECT user_id FROM users WHERE role = ?");
    if (!$q) return 0;
    $q->bind_param('s', $role);
    $q->execute();
    $res = $q->get_result();
    while ($r = $res->fetch_assoc()) $uids[] = (int)$r['user_id'];
    $q->close();
    if (empty($uids)) return 0;
    return notify_users($conn, $uids, $actor_id, $type, $title, $body, $url, $data, $priority, $expires_at);
}

?>
