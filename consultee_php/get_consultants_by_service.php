<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../includes/connection.php';

$office_id = (int)($_GET['office_id'] ?? 0);
$offer_id = (int)($_GET['offer_id'] ?? 0);
if (!$office_id || !$offer_id) { echo json_encode([]); exit; }

$consultants = [];
$sql = "SELECT DISTINCT u.user_id AS consultant_id, u.first_name, u.last_name, c.contact_info
        FROM users u
        JOIN consultants c ON u.user_id = c.consultant_id
        JOIN consultant_services cs ON c.consultant_id = cs.consultant_id
        WHERE c.office_id = ? AND cs.offer_id = ? AND c.is_available = 1
        ORDER BY u.last_name, u.first_name";

if ($stmt = $conn->prepare($sql)) {
    $stmt->bind_param("ii", $office_id, $offer_id);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) $consultants[] = $row;
    $stmt->close();
}
$conn->close();
echo json_encode($consultants);
?>
