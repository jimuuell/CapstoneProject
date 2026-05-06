<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../includes/connection.php';

$office_id = isset($_GET['office_id']) ? (int)$_GET['office_id'] : 0;
if (!$office_id) { echo json_encode([]); exit; }

$stmt = $conn->prepare("
  SELECT c.consultant_id, u.first_name, u.last_name,
         COALESCE(c.contact_info,'') AS contact_info,
         COALESCE(c.is_available,1) AS is_available
  FROM consultants c
  JOIN users u ON c.consultant_id = u.user_id
  WHERE c.office_id = ?
  ORDER BY u.first_name, u.last_name
");
if (!$stmt) { error_log('get_consultants prepare failed: '.$conn->error); echo json_encode([]); exit; }
$stmt->bind_param("i", $office_id);
$stmt->execute();
$res = $stmt->get_result();
$out = [];
while ($r = $res->fetch_assoc()) $out[] = $r;
$stmt->close();
echo json_encode($out);
?>
