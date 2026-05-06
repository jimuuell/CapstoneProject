<?php
session_start();
require_once __DIR__ . '/../includes/connection.php';

header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Not authenticated']);
    exit;
}
$user_id = (int)$_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid method']);
    exit;
}

$appointment_id = (int)($_POST['appointment_id'] ?? 0);
$reason = trim($_POST['reason'] ?? '');

if (!$appointment_id) {
    echo json_encode(['success' => false, 'message' => 'Missing appointment id']);
    exit;
}

// Verify appointment belongs to this consultee and fetch scheduled datetime
$stmt = $conn->prepare("SELECT a.appointment_id, av.available_date, av.time_start FROM appointments a JOIN availability av ON a.availability_id = av.availability_id WHERE a.appointment_id = ? AND a.consultee_id = ? LIMIT 1");
if (!$stmt) {
    echo json_encode(['success' => false, 'message' => 'Server error (prepare)']);
    exit;
}
$stmt->bind_param('ii', $appointment_id, $user_id);
$stmt->execute();
$res = $stmt->get_result();
if (!$res || $res->num_rows === 0) {
    echo json_encode(['success' => false, 'message' => 'Appointment not found']);
    exit;
}
$row = $res->fetch_assoc();
$stmt->close();

$scheduled_date = $row['available_date'] ?? null; // YYYY-MM-DD
$time_start = $row['time_start'] ?? null; // HH:MM[:SS]

if (empty($scheduled_date) || empty($time_start)) {
    echo json_encode(['success' => false, 'message' => 'Appointment schedule not found']);
    exit;
}

// Build DateTime for appointment start
$dt = false;
// Try with seconds first
$dt = DateTime::createFromFormat('Y-m-d H:i:s', $scheduled_date . ' ' . $time_start);
if ($dt === false) {
    $dt = DateTime::createFromFormat('Y-m-d H:i', $scheduled_date . ' ' . $time_start);
}
if ($dt === false) {
    echo json_encode(['success' => false, 'message' => 'Failed to parse appointment date/time']);
    exit;
}

$now = new DateTime('now');
$diffSeconds = $dt->getTimestamp() - $now->getTimestamp();
$minSeconds = 24 * 3600; // 24 hours
if ($diffSeconds < $minSeconds) {
    echo json_encode(['success' => false, 'message' => 'Cancellations are only allowed at least 24 hours before the appointment start.']);
    exit;
}

// Instead of immediate cancel, create a cancellation request and notify the consultant
// Ensure table exists
$conn->query("CREATE TABLE IF NOT EXISTS cancellation_requests (
    id INT AUTO_INCREMENT PRIMARY KEY,
    appointment_id INT NOT NULL,
    requester_id INT NOT NULL,
    consultant_id INT NOT NULL,
    reason TEXT DEFAULT NULL,
    status ENUM('pending','accepted','rejected') DEFAULT 'pending',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// find consultant for this appointment
$q = $conn->prepare("SELECT av.consultant_id FROM appointments a JOIN availability av ON a.availability_id = av.availability_id WHERE a.appointment_id = ? LIMIT 1");
if (!$q) { echo json_encode(['success' => false, 'message' => 'Server error']); exit; }
$q->bind_param('i', $appointment_id);
$q->execute();
$tmp = $q->get_result()->fetch_assoc();
$q->close();
$consultant_id = $tmp['consultant_id'] ?? null;
if (!$consultant_id) { echo json_encode(['success' => false, 'message' => 'Consultant not found']); exit; }

$ins = $conn->prepare("INSERT INTO cancellation_requests (appointment_id, requester_id, consultant_id, reason) VALUES (?,?,?,?)");
if (!$ins) { echo json_encode(['success' => false, 'message' => 'Server error insert']); exit; }
$ins->bind_param('iiis', $appointment_id, $user_id, $consultant_id, $reason);
$ok = (bool)$ins->execute();
$reqId = $ins->insert_id;
$ins->close();

if ($ok) {
        require_once __DIR__ . '/../includes/notifications.php';
        $title = 'Cancellation request from consultee';
        $body = 'A consultee requested to cancel an appointment. Click to review.';
        $url = '../consultant_php/cancellation_requests.php';
        // use a type containing 'cancel' so it is easy to filter
        notify_user($conn, (int)$consultant_id, $user_id, 'cancellation_requested', $title, $body, $url, ['request_id' => $reqId, 'appointment_id' => $appointment_id]);
}

echo json_encode(['success' => $ok, 'request_id' => $reqId]);
exit;

?>
