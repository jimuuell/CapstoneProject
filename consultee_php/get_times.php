<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../includes/connection.php';

$consultant_id = isset($_GET['consultant_id']) ? (int)$_GET['consultant_id'] : 0;
$date = isset($_GET['date']) ? trim($_GET['date']) : '';

if (!$consultant_id || !$date) {
    echo json_encode([]);
    exit;
}

// --- PINALITAN NA QUERY GAMIT ANG SUBQUERY ---
$sql = "
SELECT
    a.availability_id,
    a.time_start,
    a.time_end,
    a.mode,
    a.location,
    a.max_capacity,
    COALESCE(b.booked_count, 0) AS booked
FROM
    availability a
LEFT JOIN (
    -- Subquery to count non-cancelled appointments for each timeslot
    SELECT
        availability_id,
        COUNT(appointment_id) AS booked_count
    FROM appointments
    WHERE status != 'cancelled'
    GROUP BY availability_id
) AS b ON a.availability_id = b.availability_id
WHERE
    a.consultant_id = ?
    AND a.available_date = ?
    AND a.is_active = 1
HAVING
    -- Check if there is still space
    booked < a.max_capacity
ORDER BY
    a.time_start ASC;
";

$stmt = $conn->prepare($sql);
if (!$stmt) {
    error_log('get_times prepare failed: ' . $conn->error);
    echo json_encode([]);
    exit;
}

$stmt->bind_param("is", $consultant_id, $date);
$stmt->execute();
$res = $stmt->get_result();
$times = [];
while ($r = $res->fetch_assoc()) {
    $times[] = $r;
}
$stmt->close();

echo json_encode($times);
?>
