<?php
session_start();
require_once __DIR__ . '/../includes/connection.php';

header('X-Content-Type-Options: nosniff');

if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

$consultant_id = (int)($_POST['consultant_id'] ?? 0);
$user_id = (int)$_SESSION['user_id'];
if ($consultant_id !== $user_id) {
    // Prevent creating for other consultant IDs
    header('Location: cnt_dash.php?error=unauthorized');
    exit;
}

// Collect and validate inputs
$consultee_id = isset($_POST['consultee_id']) ? (int)$_POST['consultee_id'] : 0;
$offer_id = isset($_POST['offer_id']) ? (int)$_POST['offer_id'] : 0;
$available_date = trim($_POST['available_date'] ?? '');
$time_start = trim($_POST['time_start'] ?? '');
$time_end = trim($_POST['time_end'] ?? '');
$mode = trim($_POST['mode'] ?? 'face-to-face');
$location = trim($_POST['location'] ?? '');
$meeting_link = trim($_POST['meeting_link'] ?? '');

function valid_time($t) {
    return (bool)preg_match('/^(?:2[0-3]|[01]?\d):[0-5]\d$/', $t);
}

$errors = [];
if ($consultee_id <= 0) $errors[] = 'consultee';
if ($offer_id <= 0) $errors[] = 'offer';
if (!$available_date || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $available_date)) $errors[] = 'date';
if (!valid_time($time_start)) $errors[] = 'time_start';
if (!valid_time($time_end)) $errors[] = 'time_end';
if (!in_array($mode, ['face-to-face','online'], true)) $errors[] = 'mode';
if ($time_end <= $time_start) $errors[] = 'time_order';
if ($mode === 'face-to-face' && $location === '') $errors[] = 'location';

if ($mode === 'online') {
    $location = '';
    $meeting_link = '';
} else {
    $meeting_link = '';
}

if ($errors) {
    header('Location: cnt_dash.php?error=invalid&fields=' . urlencode(join(',', $errors)));
    exit;
}

// Verify consultee exists
$stmt = $conn->prepare("SELECT 1 FROM consultees WHERE consultee_id = ? LIMIT 1");
if (!$stmt) {
    header('Location: cnt_dash.php?error=server');
    exit;
}
$stmt->bind_param('i', $consultee_id);
$stmt->execute();
$res = $stmt->get_result();
if ($res->num_rows === 0) {
    $stmt->close();
    header('Location: cnt_dash.php?error=consultee');
    exit;
}
$stmt->close();

// Verify service belongs to the consultant
$stmt = $conn->prepare("SELECT 1 FROM consultant_services WHERE consultant_id = ? AND offer_id = ? LIMIT 1");
$stmt->bind_param('ii', $consultant_id, $offer_id);
$stmt->execute();
$res = $stmt->get_result();
if ($res->num_rows === 0) {
    $stmt->close();
    header('Location: cnt_dash.php?error=service');
    exit;
}
$stmt->close();

$conn->begin_transaction();
try {
    // Find or create availability slot
    $availability_id = null;
    $stmt = $conn->prepare("SELECT availability_id, max_capacity FROM availability WHERE consultant_id = ? AND available_date = ? AND time_start = ? AND time_end = ? AND mode = ? AND is_active = 1 LIMIT 1");
    $stmt->bind_param('issss', $consultant_id, $available_date, $time_start, $time_end, $mode);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($row = $res->fetch_assoc()) {
        $availability_id = (int)$row['availability_id'];
        $max_capacity = (int)$row['max_capacity'];
        $stmt->close();

        // Check capacity
        $stmt = $conn->prepare("SELECT COUNT(*) AS c FROM appointments WHERE availability_id = ? AND status <> 'cancelled'");
        $stmt->bind_param('i', $availability_id);
        $stmt->execute();
        $countRes = $stmt->get_result();
        $c = ($countRes && ($r=$countRes->fetch_assoc())) ? (int)$r['c'] : 0;
        $stmt->close();
        if ($c >= $max_capacity) {
            throw new Exception('full');
        }
    } else {
        $stmt->close();
        // Create availability
        $stmt = $conn->prepare("INSERT INTO availability (consultant_id, available_date, time_start, time_end, mode, location, meeting_link, max_capacity, is_active) VALUES (?,?,?,?,?,?,?,?,1)");
        $max_capacity = 1; // default single appointment
        $stmt->bind_param('issssssi', $consultant_id, $available_date, $time_start, $time_end, $mode, $location ?: null, $meeting_link ?: null, $max_capacity);
        $stmt->execute();
        $availability_id = $stmt->insert_id;
        $stmt->close();
    }

    // Create appointment
    $stmt = $conn->prepare("INSERT INTO appointments (availability_id, consultee_id, offer_id, status) VALUES (?,?,?,'approved')");
    $stmt->bind_param('iii', $availability_id, $consultee_id, $offer_id);
    $stmt->execute();
    $stmt->close();

    $conn->commit();
    header('Location: cnt_dash.php?created=1');
    exit;
} catch (Exception $e) {
    $conn->rollback();
    $code = $e->getMessage();
    if ($code === 'full') {
        header('Location: cnt_dash.php?error=full');
    } else {
        header('Location: cnt_dash.php?error=server');
    }
    exit;
}

?>
