<?php
session_start();
require_once __DIR__ . '/../includes/connection.php';

header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Not authenticated']);
    exit;
}
$user_id = (int)$_SESSION['user_id'];
$today = date('Y-m-d');

$stmt = $conn->prepare("SELECT a.appointment_id, a.status, av.availability_id, av.available_date, av.time_start, av.time_end,
    COALESCE(a.queue_number, (
        SELECT COUNT(*) FROM appointments a2
        JOIN availability av2 ON a2.availability_id = av2.availability_id
        WHERE av2.available_date = av.available_date
            AND av2.time_start = av.time_start
            AND av2.time_end = av.time_end
            AND av2.consultant_id = av.consultant_id
            AND a2.status != 'cancelled'
            AND a2.appointment_id <= a.appointment_id
    )) AS queue_number,
  av.currently_serving_queue_number
  FROM appointments a
  JOIN availability av ON a.availability_id = av.availability_id
  WHERE a.consultee_id = ? AND av.available_date = ? AND a.status != 'cancelled' LIMIT 1");

if (!$stmt) {
    echo json_encode(['success' => false, 'message' => 'Query prepare failed']);
    exit;
}
$stmt->bind_param('is', $user_id, $today);
$stmt->execute();
$res = $stmt->get_result();
$row = $res && $res->num_rows ? $res->fetch_assoc() : null;
$stmt->close();

if (!$row) {
    echo json_encode(['success' => true, 'appointment' => null]);
    exit;
}

// compute ended based on availability date + time_end/time_start
$end_dt = ($row['available_date'] ?? '') . ' ' . (($row['time_end'] ?: $row['time_start']) ?? '');
$ended = false;
if ($end_dt && strtotime($end_dt) !== false) {
    $ended = (strtotime($end_dt) <= time());
}

echo json_encode([
    'success' => true,
    'appointment' => [
        'appointment_id' => (int)$row['appointment_id'],
        'queue_number' => (int)($row['queue_number'] ?? 0),
        'currently_serving_queue_number' => (int)($row['currently_serving_queue_number'] ?? 0),
        'status' => $row['status'] ?? null,
        'ended' => $ended
    ]
]);

$conn->close();
