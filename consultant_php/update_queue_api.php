<?php
session_start();
require_once __DIR__ . '/../includes/connection.php';
require_once __DIR__ . '/../includes/queue_email_helper.php';
header('Content-Type: application/json');

// Security
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'consultant') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);
$availability_id = $data['availability_id'] ?? 0;
$next_queue_number = $data['next_queue_number'] ?? 0;

if (!$availability_id || !$next_queue_number) {
    echo json_encode(['success' => false, 'message' => 'Invalid data.']);
    exit;
}

// Update the currently serving number
$stmt = $conn->prepare("UPDATE availability SET currently_serving_queue_number = ? WHERE availability_id = ? AND consultant_id = ?");
$stmt->bind_param("iii", $next_queue_number, $availability_id, $_SESSION['user_id']);

if ($stmt->execute()) {
    // Notify the consultee at the new position in the queue via email
    $apptStmt = $conn->prepare("SELECT appointment_id FROM appointments WHERE availability_id = ? AND queue_number = ? AND status NOT IN ('cancelled','done') LIMIT 1");
    if ($apptStmt) {
        $apptStmt->bind_param('ii', $availability_id, $next_queue_number);
        $apptStmt->execute();
        $res = $apptStmt->get_result();
        if ($res && ($row = $res->fetch_assoc())) {
            send_queue_turn_email($conn, (int)$row['appointment_id']);
        }
        $apptStmt->close();
    }

    echo json_encode(['success' => true]);
} else {
    echo json_encode(['success' => false, 'message' => 'Failed to update queue.']);
}
?>
