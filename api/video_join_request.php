<?php
session_start();
require_once __DIR__ . '/../includes/connection.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$userId = (int)$_SESSION['user_id'];
$rawInput = json_decode(file_get_contents('php://input'), true);
$input = is_array($rawInput) ? $rawInput : [];

$action = strtolower(trim((string)($input['action'] ?? $_GET['action'] ?? '')));
$appointmentId = (int)($input['appointment_id'] ?? $_GET['appointment_id'] ?? 0);

function parse_notification_data($json): ?array {
    if (!is_string($json) || $json === '') {
        return null;
    }
    $decoded = json_decode($json, true);
    return is_array($decoded) ? $decoded : null;
}

function load_appointment_context(mysqli $conn, int $appointmentId): ?array {
    $sql = "SELECT
        a.appointment_id,
        a.status,
        a.queue_number,
        a.consultee_id,
        av.consultant_id,
        av.available_date,
        av.time_start,
        av.mode,
        av.currently_serving_queue_number,
        cte.first_name AS consultee_first,
        cte.last_name AS consultee_last
    FROM appointments a
    JOIN availability av ON av.availability_id = a.availability_id
    JOIN users cte ON cte.user_id = a.consultee_id
    WHERE a.appointment_id = ?
    LIMIT 1";

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return null;
    }

    $stmt->bind_param('i', $appointmentId);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();

    return $row ?: null;
}

function is_consultee_turn(array $appointment): bool {
    $status = strtolower((string)($appointment['status'] ?? ''));
    $mode = strtolower((string)($appointment['mode'] ?? ''));
    if ($status !== 'approved' || $mode !== 'online') {
        return false;
    }

    $queueNumber = (int)($appointment['queue_number'] ?? 0);
    $currentlyServing = (int)($appointment['currently_serving_queue_number'] ?? 0);
    $nextQueue = $currentlyServing + 1;
    $isTurnNow = ($queueNumber > 0 && $queueNumber === $nextQueue);
    if (!$isTurnNow) {
        return false;
    }

    $slotDate = (string)($appointment['available_date'] ?? '');
    $slotStartTime = (string)($appointment['time_start'] ?? '');
    if ($slotDate === '' || $slotStartTime === '') {
        return true;
    }

    try {
        $tz = new DateTimeZone('Asia/Manila');
    } catch (Exception $e) {
        $tz = new DateTimeZone(date_default_timezone_get());
    }

    $now = new DateTime('now', $tz);
    try {
        $slotStart = new DateTime($slotDate . ' ' . $slotStartTime, $tz);
    } catch (Exception $e) {
        return true;
    }

    return $now >= $slotStart;
}

function create_notification_row(
    mysqli $conn,
    int $userId,
    int $actorId,
    string $type,
    string $title,
    string $body,
    ?array $data = null
): int {
    $jsonData = $data !== null ? json_encode($data) : null;
    $stmt = $conn->prepare("INSERT INTO notifications (user_id, actor_id, type, title, body, data) VALUES (?,?,?,?,?,?)");
    if (!$stmt) {
        return 0;
    }

    $stmt->bind_param('iissss', $userId, $actorId, $type, $title, $body, $jsonData);
    $ok = $stmt->execute();
    $newId = $ok ? (int)$stmt->insert_id : 0;
    $stmt->close();

    return $newId;
}

function find_pending_join_request(mysqli $conn, int $consultantId, int $appointmentId, int $consulteeId): ?array {
    $stmt = $conn->prepare("SELECT id, data, created_at
        FROM notifications
        WHERE user_id = ?
          AND type = 'video_join_request'
          AND is_read = 0
        ORDER BY created_at DESC
        LIMIT 50");
    if (!$stmt) {
        return null;
    }

    $stmt->bind_param('i', $consultantId);
    $stmt->execute();
    $res = $stmt->get_result();

    $match = null;
    while ($res && ($row = $res->fetch_assoc())) {
        $data = parse_notification_data($row['data'] ?? null);
        $sameAppointment = (int)($data['appointment_id'] ?? 0) === $appointmentId;
        $sameConsultee = (int)($data['consultee_id'] ?? 0) === $consulteeId;
        if ($sameAppointment && $sameConsultee) {
            $match = [
                'id' => (int)$row['id'],
                'created_at' => (string)($row['created_at'] ?? ''),
            ];
            break;
        }
    }

    $stmt->close();
    return $match;
}

function find_admission_event(mysqli $conn, int $consulteeId, int $appointmentId, int $sinceRequestId = 0): ?array {
    $stmt = $conn->prepare("SELECT id, data, created_at
        FROM notifications
        WHERE user_id = ?
          AND type = 'video_join_admitted'
        ORDER BY created_at DESC
        LIMIT 50");
    if (!$stmt) {
        return null;
    }

    $stmt->bind_param('i', $consulteeId);
    $stmt->execute();
    $res = $stmt->get_result();

    $match = null;
    while ($res && ($row = $res->fetch_assoc())) {
        $id = (int)($row['id'] ?? 0);
        if ($sinceRequestId > 0 && $id <= $sinceRequestId) {
            continue;
        }

        $data = parse_notification_data($row['data'] ?? null);
        $sameAppointment = (int)($data['appointment_id'] ?? 0) === $appointmentId;
        if (!$sameAppointment) {
            continue;
        }

        $sameConsultee = (int)($data['consultee_id'] ?? 0) === $consulteeId;
        if (!$sameConsultee && isset($data['consultee_id'])) {
            continue;
        }

        $match = [
            'id' => $id,
            'created_at' => (string)($row['created_at'] ?? ''),
        ];
        break;
    }

    $stmt->close();
    return $match;
}

function find_consultation_finished_event(mysqli $conn, int $consulteeId, int $appointmentId): ?array {
    $stmt = $conn->prepare("SELECT id, data, created_at
        FROM notifications
        WHERE user_id = ?
          AND type = 'video_consultation_finished'
        ORDER BY created_at DESC
        LIMIT 80");
    if (!$stmt) {
        return null;
    }

    $stmt->bind_param('i', $consulteeId);
    $stmt->execute();
    $res = $stmt->get_result();

    $match = null;
    while ($res && ($row = $res->fetch_assoc())) {
        $data = parse_notification_data($row['data'] ?? null);
        if ((int)($data['appointment_id'] ?? 0) !== $appointmentId) {
            continue;
        }

        $match = [
            'id' => (int)($row['id'] ?? 0),
            'created_at' => (string)($row['created_at'] ?? ''),
        ];
        break;
    }

    $stmt->close();
    return $match;
}

if ($appointmentId <= 0 || $action === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Missing action or appointment_id']);
    exit;
}

$appointment = load_appointment_context($conn, $appointmentId);
if (!$appointment) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Appointment not found']);
    exit;
}

$consultantId = (int)$appointment['consultant_id'];
$consulteeId = (int)$appointment['consultee_id'];

if ($action === 'request_join') {
    if ($userId !== $consulteeId) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Only the assigned consultee can request to join.']);
        exit;
    }

    if (!is_consultee_turn($appointment)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'You can ask to join only when it is your turn.']);
        exit;
    }

    $finishedEvent = find_consultation_finished_event($conn, $consulteeId, $appointmentId);
    if ($finishedEvent) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Consultation has ended.']);
        exit;
    }

    $pending = find_pending_join_request($conn, $consultantId, $appointmentId, $consulteeId);
    if ($pending) {
        echo json_encode([
            'success' => true,
            'requested' => true,
            'already_requested' => true,
            'already_admitted' => false,
            'request_notification_id' => $pending['id'],
        ]);
        exit;
    }

    $consulteeName = trim((string)($_SESSION['first_name'] ?? '') . ' ' . (string)($_SESSION['last_name'] ?? ''));
    if ($consulteeName === '') {
        $consulteeName = trim((string)($appointment['consultee_first'] ?? '') . ' ' . (string)($appointment['consultee_last'] ?? ''));
    }
    if ($consulteeName === '') {
        $consulteeName = 'A consultee';
    }

    $title = $consulteeName . ' is asking to join this appointment.';
    $body = 'Please review and admit this consultee to the video consultation.';
    $data = [
        'event' => 'video_join_request',
        'appointment_id' => $appointmentId,
        'consultee_id' => $consulteeId,
        'consultee_name' => $consulteeName,
        'state' => 'pending',
    ];

    $requestNotificationId = create_notification_row(
        $conn,
        $consultantId,
        $consulteeId,
        'video_join_request',
        $title,
        $body,
        $data
    );

    if ($requestNotificationId <= 0) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Failed to send join request.']);
        exit;
    }

    echo json_encode([
        'success' => true,
        'requested' => true,
        'already_requested' => false,
        'already_admitted' => false,
        'request_notification_id' => $requestNotificationId,
    ]);
    exit;
}

if ($action === 'list_pending_requests') {
    if ($userId !== $consultantId) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Only the assigned consultant can view join requests.']);
        exit;
    }

    $stmt = $conn->prepare("SELECT id, title, data, created_at
        FROM notifications
        WHERE user_id = ?
          AND type = 'video_join_request'
          AND is_read = 0
        ORDER BY created_at DESC
        LIMIT 50");
    if (!$stmt) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Failed to load requests.']);
        exit;
    }

    $stmt->bind_param('i', $consultantId);
    $stmt->execute();
    $res = $stmt->get_result();

    $requests = [];
    while ($res && ($row = $res->fetch_assoc())) {
        $data = parse_notification_data($row['data'] ?? null);
        if ((int)($data['appointment_id'] ?? 0) !== $appointmentId) {
            continue;
        }

        $requests[] = [
            'notification_id' => (int)($row['id'] ?? 0),
            'title' => (string)($row['title'] ?? 'A consultee is asking to join this appointment.'),
            'consultee_id' => (int)($data['consultee_id'] ?? 0),
            'consultee_name' => (string)($data['consultee_name'] ?? 'Consultee'),
            'created_at' => (string)($row['created_at'] ?? ''),
        ];
    }

    $stmt->close();

    echo json_encode([
        'success' => true,
        'requests' => $requests,
    ]);
    exit;
}

if ($action === 'admit_join') {
    if ($userId !== $consultantId) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Only the assigned consultant can admit join requests.']);
        exit;
    }

    $requestNotificationId = (int)($input['request_notification_id'] ?? 0);
    if ($requestNotificationId <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Missing request_notification_id']);
        exit;
    }

    $stmt = $conn->prepare("SELECT id, is_read, data
        FROM notifications
        WHERE id = ?
          AND user_id = ?
          AND type = 'video_join_request'
        LIMIT 1");
    if (!$stmt) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Failed to validate join request.']);
        exit;
    }

    $stmt->bind_param('ii', $requestNotificationId, $consultantId);
    $stmt->execute();
    $res = $stmt->get_result();
    $requestRow = $res ? $res->fetch_assoc() : null;
    $stmt->close();

    if (!$requestRow) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Join request not found.']);
        exit;
    }

    $data = parse_notification_data($requestRow['data'] ?? null);
    $requestAppointmentId = (int)($data['appointment_id'] ?? 0);
    $requestConsulteeId = (int)($data['consultee_id'] ?? 0);

    if ($requestAppointmentId !== $appointmentId || $requestConsulteeId !== $consulteeId) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Join request does not match this appointment.']);
        exit;
    }

    $existingAdmission = find_admission_event($conn, $consulteeId, $appointmentId, $requestNotificationId);

    $markReadStmt = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?");
    if ($markReadStmt) {
        $markReadStmt->bind_param('ii', $requestNotificationId, $consultantId);
        $markReadStmt->execute();
        $markReadStmt->close();
    }

    if ($existingAdmission) {
        echo json_encode([
            'success' => true,
            'admitted' => true,
            'already_admitted' => true,
            'admission_notification_id' => $existingAdmission['id'],
        ]);
        exit;
    }

    $admitData = [
        'event' => 'video_join_admitted',
        'appointment_id' => $appointmentId,
        'consultee_id' => $consulteeId,
        'request_notification_id' => $requestNotificationId,
    ];

    $admissionNotificationId = create_notification_row(
        $conn,
        $consulteeId,
        $consultantId,
        'video_join_admitted',
        'Your consultant admitted your join request.',
        'You can now enter the video consultation room.',
        $admitData
    );

    if ($admissionNotificationId <= 0) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Failed to admit join request.']);
        exit;
    }

    echo json_encode([
        'success' => true,
        'admitted' => true,
        'already_admitted' => false,
        'admission_notification_id' => $admissionNotificationId,
    ]);
    exit;
}

if ($action === 'check_admission') {
    if ($userId !== $consulteeId) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Only the assigned consultee can check admission status.']);
        exit;
    }

    $sinceRequestId = (int)($input['since_request_id'] ?? $_GET['since_request_id'] ?? 0);
    $admission = find_admission_event($conn, $consulteeId, $appointmentId, $sinceRequestId);

    echo json_encode([
        'success' => true,
        'admitted' => (bool)$admission,
        'admission_notification_id' => $admission ? (int)$admission['id'] : 0,
        'admission_created_at' => $admission ? (string)$admission['created_at'] : '',
    ]);
    exit;
}

http_response_code(400);
echo json_encode(['success' => false, 'message' => 'Invalid action']);
