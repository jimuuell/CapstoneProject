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
if (!$request_id || ($action !== 'accept' && $action !== 'reject')) {
    echo json_encode(['success'=>false,'message'=>'Missing input']); exit;
}

// Fetch request
$stmt = $conn->prepare("SELECT rr.*, a.consultee_id, a.appointment_id, av.consultant_id, av.mode, av.location, av.meeting_link FROM reschedule_requests rr JOIN appointments a ON rr.appointment_id = a.appointment_id JOIN availability av ON a.availability_id = av.availability_id WHERE rr.id = ? LIMIT 1");
if (!$stmt) { echo json_encode(['success'=>false,'message'=>'Server error']); exit; }
$stmt->bind_param('i', $request_id);
$stmt->execute();
$info = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$info) { echo json_encode(['success'=>false,'message'=>'Request not found']); exit; }

if ((int)$info['consultee_id'] !== $user_id) { echo json_encode(['success'=>false,'message'=>'Not authorized']); exit; }
if ($info['status'] !== 'pending') { echo json_encode(['success'=>false,'message'=>'Request already handled']); exit; }

$appointment_id = (int)$info['appointment_id'];
$consultant_id = (int)$info['consultant_id'];
$proposed_date = $info['proposed_date'];
$proposed_time_start = $info['proposed_time_start'];
$proposed_time_end = $info['proposed_time_end'];
$newMode = (string)($info['mode'] ?? 'face-to-face');
$newLocation = ($newMode === 'online') ? null : ($info['location'] ?? null);
$newMeetingLink = null;

if ($action === 'reject') {
    $u = $conn->prepare("UPDATE reschedule_requests SET status = 'rejected' WHERE id = ?");
    $u->bind_param('i', $request_id);
    $ok = $u->execute();
    $u->close();
    if ($ok) {
        notify_user($conn, $consultant_id, $user_id, 'info', 'Reschedule rejected', 'The consultee rejected your reschedule proposal.', '../consultant_php/appointment.php');
    }
    echo json_encode(['success'=>$ok]); exit;
}

// ACCEPT: Create a new availability for the proposed slot (copy mode/location from original availability)
$conn->begin_transaction();
try {
    $ins = $conn->prepare("INSERT INTO availability (consultant_id, available_date, time_start, time_end, mode, location, meeting_link, max_capacity, currently_serving_queue_number, is_active) VALUES (?,?,?,?,?,?,?,?,?,1)");
    if (!$ins) throw new Exception('prepare availability');
    $max_capacity = 1;
    $current_serving = 0;
    $ins->bind_param('isssssiis', $consultant_id, $proposed_date, $proposed_time_start, $proposed_time_end, $newMode, $newLocation, $newMeetingLink, $max_capacity, $current_serving);
    if (!$ins->execute()) throw new Exception('execute availability');
    $new_avail_id = $ins->insert_id;
    $ins->close();

    // compute next queue number for new availability (should be 1, but compute safely)
    $stmtQ = $conn->prepare("SELECT COALESCE(MAX(queue_number),0) AS maxq FROM appointments WHERE availability_id = ? FOR UPDATE");
    if (!$stmtQ) throw new Exception('prepare q');
    $stmtQ->bind_param('i', $new_avail_id);
    $stmtQ->execute();
    $maxq = (int)$stmtQ->get_result()->fetch_assoc()['maxq'];
    $stmtQ->close();
    $new_queue = $maxq + 1;

    // Update appointment to point to new availability and set queue_number and status=approved
    $upd = $conn->prepare("UPDATE appointments SET availability_id = ?, queue_number = ?, status = 'approved' WHERE appointment_id = ?");
    if (!$upd) throw new Exception('prepare upd');
    $upd->bind_param('iii', $new_avail_id, $new_queue, $appointment_id);
    if (!$upd->execute()) throw new Exception('execute upd');
    $upd->close();

    // mark request accepted
    $u2 = $conn->prepare("UPDATE reschedule_requests SET status = 'accepted' WHERE id = ?");
    if (!$u2) throw new Exception('prepare u2');
    $u2->bind_param('i', $request_id);
    if (!$u2->execute()) throw new Exception('execute u2');
    $u2->close();

    $conn->commit();

    notify_user($conn, $consultant_id, $user_id, 'info', 'Reschedule accepted', 'The consultee accepted your reschedule proposal. The appointment was moved to the new slot.', '../consultant_php/appointment.php');

    echo json_encode(['success'=>true]);
    exit;

} catch (Exception $e) {
    $conn->rollback();
    echo json_encode(['success'=>false,'message'=>$e->getMessage()]);
    exit;
}

?>
