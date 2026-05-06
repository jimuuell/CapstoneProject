<?php
// Send "It's your turn" emails to consultees when their slot starts or when the queue advances.
require_once __DIR__ . '/../includes/connection.php';
require_once __DIR__ . '/../includes/queue_email_helper.php';

try {
    $tz = new DateTimeZone('Asia/Manila');
    $now = new DateTime('now', $tz);
} catch (Exception $e) {
    $now = new DateTime('now');
    $tz = $now->getTimezone();
}

$today = $now->format('Y-m-d');
$currentTime = $now->format('H:i:s');
$sent = 0;

// Get all availabilities that have started (time_start <= current time)
$sqlAvail = "SELECT availability_id, currently_serving_queue_number FROM availability WHERE available_date = ? AND time_start <= ? AND is_active = 1";
$availStmt = $conn->prepare($sqlAvail);
if ($availStmt) {
    $availStmt->bind_param('ss', $today, $currentTime);
    $availStmt->execute();
    $availRes = $availStmt->get_result();
    while ($avail = $availRes->fetch_assoc()) {
        $availabilityId = (int)$avail['availability_id'];
        $currentServing = (int)($avail['currently_serving_queue_number'] ?? 0);

        // Determine which queue number to email next
        // If currentServing = 0 (none served yet), start with queue #1
        // Otherwise, email the next one after current
        $nextQueue = ($currentServing === 0) ? 1 : $currentServing + 1;

        $apptStmt = $conn->prepare("SELECT appointment_id FROM appointments WHERE availability_id = ? AND status NOT IN ('cancelled','done') AND queue_number = ? LIMIT 1");
        if ($apptStmt) {
            $apptStmt->bind_param('ii', $availabilityId, $nextQueue);
            $apptStmt->execute();
            $apptRes = $apptStmt->get_result();
            if ($apptRes && ($row = $apptRes->fetch_assoc())) {
                if (send_queue_turn_email($conn, (int)$row['appointment_id'])) {
                    $sent++;
                }
            }
            $apptStmt->close();
        }
    }
    $availStmt->close();
}

echo "Queue turn emails sent: {$sent}\n";
return 0;
