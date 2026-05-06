<?php
session_start();
require_once __DIR__ . '/../includes/connection.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['error' => 'Not authenticated']);
    exit;
}

$user_id = (int)$_SESSION['user_id'];

// Compute today in local timezone (Asia/Manila)
try {
    $tz = new DateTimeZone('Asia/Manila');
    $todayDt = new DateTime('now', $tz);
} catch (Exception $e) {
    $todayDt = new DateTime('now');
    $tz = $todayDt->getTimezone();
}
$today = $todayDt->format('Y-m-d');

// Fetch today's appointment queue status
$stmt = $conn->prepare("
    SELECT
        a.appointment_id,
        av.available_date,
        av.time_start,
        av.time_end,
        (
            SELECT COUNT(*) FROM appointments a2
            JOIN availability av2 ON a2.availability_id = av2.availability_id
            WHERE av2.available_date = av.available_date
              AND av2.time_start = av.time_start
              AND av2.time_end = av.time_end
              AND av2.consultant_id = av.consultant_id
              AND a2.status != 'cancelled'
              AND a2.appointment_id <= a.appointment_id
        ) AS queue_number,
        av.currently_serving_queue_number
    FROM appointments a
    JOIN availability av ON a.availability_id = av.availability_id
    WHERE a.consultee_id = ?
      AND av.available_date = ?
      AND a.status NOT IN ('cancelled','done')
    ORDER BY av.time_start
    LIMIT 1
");

if (!$stmt) {
    echo json_encode(['error' => 'Database error']);
    exit;
}

$stmt->bind_param('is', $user_id, $today);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    echo json_encode(['hasAppointment' => false]);
    $stmt->close();
    $conn->close();
    exit;
}

$data = $result->fetch_assoc();
$stmt->close();

$queue_number = (int)($data['queue_number'] ?? 0);
$current_serving = isset($data['currently_serving_queue_number']) ? (int)$data['currently_serving_queue_number'] : 0;
$next = $current_serving + 1;

// Check if current time is before the scheduled start time
$now = new DateTime('now', $tz);
$schedStart = null;
if (!empty($data['time_start'])) {
    try {
        $schedStart = new DateTime($data['available_date'] . ' ' . $data['time_start'], $tz);
    } catch (Exception $e) {
        $schedStart = null;
    }
}
$beforeStartTime = $schedStart && $now < $schedStart;

// Determine status message
$statusMessage = '—';
if ($queue_number > 0) {
    if ($beforeStartTime) {
        $statusMessage = "#" . $queue_number . " — Waiting for timeslot to begin";
    } else if ($queue_number == $next) {
        $statusMessage = "It's your turn — #" . $queue_number;
    } else if ($queue_number > $next) {
        $ahead = $queue_number - $next;
        $statusMessage = "#" . $queue_number . " — " . $ahead . " person" . ($ahead > 1 ? 's' : '') . " ahead";
    } else {
        $statusMessage = "#" . $queue_number . " (already called)";
    }
}

echo json_encode([
    'hasAppointment' => true,
    'queueNumber' => $queue_number,
    'currentServing' => $current_serving,
    'statusMessage' => $statusMessage,
    'isYourTurn' => ($queue_number > 0 && $queue_number == $next && !$beforeStartTime)
]);

$conn->close();
