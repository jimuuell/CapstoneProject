<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../includes/connection.php';

$consultant_id = isset($_GET['consultant_id']) ? (int)$_GET['consultant_id'] : 0;
if (!$consultant_id) { echo json_encode([]); exit; }

$stmt = $conn->prepare("
  SELECT DISTINCT available_date AS date
  FROM availability
  WHERE consultant_id = ?
    AND is_active = 1
    AND available_date >= CURDATE()
  ORDER BY available_date ASC
");
if (!$stmt) { error_log('get_dates prepare failed: '.$conn->error); echo json_encode([]); exit; }
$stmt->bind_param("i", $consultant_id);
$stmt->execute();
$res = $stmt->get_result();
$dates = [];
while ($r = $res->fetch_assoc()) $dates[] = $r;
$stmt->close();
echo json_encode($dates);
?>
