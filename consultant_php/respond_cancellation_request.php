<?php
session_start();
require_once __DIR__ . '/../includes/connection.php';
require_once __DIR__ . '/../includes/notifications.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['user_id'])) { echo json_encode(['success'=>false,'message'=>'Not authenticated']); exit; }
$user_id = (int)$_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { echo json_encode(['success'=>false,'message'=>'Invalid method']); exit; }

$action = trim($_POST['action'] ?? '');
$request_id = (int)($_POST['request_id'] ?? 0);
if (!$request_id || ($action !== 'accept' && $action !== 'reject')) { echo json_encode(['success'=>false,'message'=>'Missing input']); exit; }

// fetch request
$stmt = $conn->prepare("SELECT cr.*, a.consultee_id, a.appointment_id, av.consultant_id FROM cancellation_requests cr JOIN appointments a ON cr.appointment_id = a.appointment_id JOIN availability av ON a.availability_id = av.availability_id WHERE cr.id = ? LIMIT 1");
if (!$stmt) { echo json_encode(['success'=>false,'message'=>'Server error']); exit; }
$stmt->bind_param('i', $request_id);
$stmt->execute();
$info = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$info) { echo json_encode(['success'=>false,'message'=>'Request not found']); exit; }

if ((int)$info['consultant_id'] !== $user_id) { echo json_encode(['success'=>false,'message'=>'Not authorized']); exit; }
if ($info['status'] !== 'pending') { echo json_encode(['success'=>false,'message'=>'Request already handled']); exit; }

$appointment_id = (int)$info['appointment_id'];
$consultee_id = (int)$info['consultee_id'];

if ($action === 'reject') {
    $u = $conn->prepare("UPDATE cancellation_requests SET status = 'rejected' WHERE id = ?");
    $u->bind_param('i', $request_id);
    $ok = $u->execute();
    $u->close();
    if ($ok) {
        notify_user($conn, $consultee_id, $user_id, 'cancellation_rejected', 'Cancellation denied', 'Your cancellation request was denied by the consultant.', '../consultee_php/my_appointments.php', ['request_id'=>$request_id]);
    }
    echo json_encode(['success'=>$ok]); exit;
}

// accept: mark appointment cancelled, update request
$conn->begin_transaction();
try {
    $upd = $conn->prepare("UPDATE appointments SET status = 'cancelled', reason_for_cancellation = ? WHERE appointment_id = ?");
    if (!$upd) throw new Exception('prepare upd');
    $reason = $info['reason'] ?? 'Cancelled by consultee';
    $upd->bind_param('si', $reason, $appointment_id);
    if (!$upd->execute()) throw new Exception('execute upd');
    $upd->close();

    $u2 = $conn->prepare("UPDATE cancellation_requests SET status = 'accepted' WHERE id = ?");
    if (!$u2) throw new Exception('prepare u2');
    $u2->bind_param('i', $request_id);
    if (!$u2->execute()) throw new Exception('execute u2');
    $u2->close();

    $conn->commit();

    notify_user($conn, $consultee_id, $user_id, 'appointment_cancelled', 'Your appointment was cancelled', 'Your appointment was cancelled by the consultant as requested.', '../consultee_php/my_appointments.php', ['appointment_id'=>$appointment_id]);

    echo json_encode(['success'=>true]); exit;
} catch (Exception $e) {
    $conn->rollback();
    echo json_encode(['success'=>false,'message'=>$e->getMessage()]); exit;
}

?>
