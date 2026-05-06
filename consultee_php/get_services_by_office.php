<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../includes/connection.php';

$office_id = (int)($_GET['office_id'] ?? 0);
if (!$office_id) { echo json_encode([]); exit; }

$services = [];
$sql = "SELECT DISTINCT s.offer_id, s.offer_name, s.offer_description
        FROM services s
        JOIN consultant_services cs ON s.offer_id = cs.offer_id
        JOIN consultants c ON cs.consultant_id = c.consultant_id
        WHERE c.office_id = ? AND c.is_available = 1
        ORDER BY s.offer_name";

if ($stmt = $conn->prepare($sql)) {
    $stmt->bind_param("i", $office_id);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) $services[] = $row;
    $stmt->close();
}
$conn->close();
echo json_encode($services);
?>
