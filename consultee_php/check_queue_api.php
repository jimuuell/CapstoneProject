<?php
session_start();
require_once __DIR__ . '/../includes/connection.php';
header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);
$appointments = $data['appointments'] ?? [];

if (empty($appointments)) {
    echo json_encode([]);
    exit;
}

$updates = [];
foreach ($appointments as $appt) {
    $availability_id = (int)$appt['availability_id'];
    $my_queue_number = (int)$appt['my_queue_number'];

    $stmt = $conn->prepare("SELECT currently_serving_queue_number FROM availability WHERE availability_id = ?");
    $stmt->bind_param("i", $availability_id);
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc();

    if ($result) {
        $serving_now = (int)$result['currently_serving_queue_number'];
        // Check if it's my turn or the person before me
        if ($serving_now > 0 && ($serving_now == $my_queue_number || $serving_now == $my_queue_number - 1)) {
            $updates[] = [
                'availability_id' => $availability_id,
                'serving_now' => $serving_now,
                'my_queue_number' => $my_queue_number
            ];
        }
    }
}

echo json_encode(['updates' => $updates]);
?>
