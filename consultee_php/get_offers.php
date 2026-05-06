<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../includes/connection.php';

$consultant_id = isset($_GET['consultant_id']) ? (int)$_GET['consultant_id'] : 0;
if (!$consultant_id) { echo json_encode([]); exit; }

$stmt = $conn->prepare("
  SELECT s.offer_id, s.offer_name
  FROM consultant_services cs
  JOIN services s ON cs.offer_id = s.offer_id
  WHERE cs.consultant_id = ?
  ORDER BY s.offer_name
");
if (!$stmt) { error_log('get_offers prepare failed: '.$conn->error); echo json_encode([]); exit; }
$stmt->bind_param("i", $consultant_id);
$stmt->execute();
$res = $stmt->get_result();
$out = [];
while ($r = $res->fetch_assoc()) $out[] = $r;
$stmt->close();
echo json_encode($out);
?>
