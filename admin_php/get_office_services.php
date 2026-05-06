<?php
session_start();
include('../includes/connection.php');

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    http_response_code(403);
    header('Content-Type: application/json');
    echo json_encode([]);
    exit;
}

$office_id = isset($_GET['office_id']) ? (int) $_GET['office_id'] : 0;
$exclude_consultant_id = isset($_GET['exclude_consultant_id']) ? (int) $_GET['exclude_consultant_id'] : 0;
if ($office_id <= 0) {
    header('Content-Type: application/json');
    echo json_encode([]);
    exit;
}

$services = [];

// Derive available services from consultants already assigned to this office.
$stmt = $conn->prepare(
    "SELECT DISTINCT s.offer_id, s.offer_name
     FROM consultants c
     JOIN consultant_services cs ON cs.consultant_id = c.consultant_id
     JOIN services s ON s.offer_id = cs.offer_id
     WHERE c.office_id = ?
       AND (? = 0 OR c.consultant_id <> ?)
     ORDER BY s.offer_name"
);
if ($stmt) {
    $stmt->bind_param('iii', $office_id, $exclude_consultant_id, $exclude_consultant_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $services[] = [
                'offer_id' => (int) $row['offer_id'],
                'offer_name' => $row['offer_name'],
            ];
        }
    }
    $stmt->close();
}

header('Content-Type: application/json');
echo json_encode($services);
