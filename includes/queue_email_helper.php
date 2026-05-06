<?php
// Email helper for queue turn notifications
require_once __DIR__ . '/../mailer.php';
require_once __DIR__ . '/helpers.php';

function queue_email_already_sent(mysqli $conn, int $appointmentId, int $queueNumber): bool {
    $stmt = $conn->prepare('SELECT 1 FROM queue_email_log WHERE appointment_id = ? AND queue_number = ? LIMIT 1');
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('ii', $appointmentId, $queueNumber);
    $stmt->execute();
    $stmt->store_result();
    $exists = $stmt->num_rows > 0;
    $stmt->close();
    return $exists;
}

function log_queue_email(mysqli $conn, int $appointmentId, int $consulteeId, int $queueNumber, string $status): void {
    $stmt = $conn->prepare('INSERT INTO queue_email_log (appointment_id, consultee_id, queue_number, status) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE status = VALUES(status), sent_at = CURRENT_TIMESTAMP');
    if (!$stmt) {
        return;
    }
    $stmt->bind_param('iiis', $appointmentId, $consulteeId, $queueNumber, $status);
    $stmt->execute();
    $stmt->close();
}

function send_queue_turn_email(mysqli $conn, int $appointmentId): bool {
    $sql = "SELECT a.appointment_id, a.queue_number, a.consultee_id, u.email AS consultee_email, u.first_name AS consultee_first, u.last_name AS consultee_last, av.available_date, av.time_start, av.time_end, av.mode, av.location, av.meeting_link, av.consultant_id, cu.first_name AS consultant_first, cu.last_name AS consultant_last, COALESCE(a.custom_service_name, s.offer_name) AS service_name FROM appointments a JOIN availability av ON a.availability_id = av.availability_id LEFT JOIN services s ON a.offer_id = s.offer_id LEFT JOIN users u ON a.consultee_id = u.user_id LEFT JOIN users cu ON av.consultant_id = cu.user_id WHERE a.appointment_id = ? AND a.status NOT IN ('cancelled','done') LIMIT 1";

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('i', $appointmentId);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();

    if (!$row) {
        return false;
    }

    $queueNumber = (int)($row['queue_number'] ?? 0);
    if ($queueNumber <= 0) {
        return false;
    }

    if (queue_email_already_sent($conn, $appointmentId, $queueNumber)) {
        return true;
    }

    $consulteeId = (int)($row['consultee_id'] ?? 0);
    $email = trim((string)($row['consultee_email'] ?? ''));
    if ($email === '') {
        log_queue_email($conn, $appointmentId, $consulteeId, $queueNumber, 'failed');
        return false;
    }

    $consulteeName = trim(($row['consultee_first'] ?? '') . ' ' . ($row['consultee_last'] ?? ''));
    if ($consulteeName === '') {
        $consulteeName = 'Consultee';
    }
    $consultantName = trim(($row['consultant_first'] ?? '') . ' ' . ($row['consultant_last'] ?? ''));
    if ($consultantName === '') {
        $consultantName = 'your consultant';
    }
    $serviceName = $row['service_name'] ?? 'your appointment';

    $dateStr = (string)($row['available_date'] ?? '');
    $timeStart = (string)($row['time_start'] ?? '');
    $timeEnd = (string)($row['time_end'] ?? '');
    try {
        $tz = new DateTimeZone('Asia/Manila');
        if ($dateStr !== '') {
            $dObj = new DateTime($dateStr, $tz);
            $dateStr = $dObj->format('F j, Y');
        }
    } catch (Exception $e) {
        // keep raw date string
    }
    $range = '';
    if ($timeStart !== '') {
        $range = date('g:i A', strtotime($timeStart));
        if ($timeEnd !== '') {
            $range .= ' - ' . date('g:i A', strtotime($timeEnd));
        }
    }

    $mode = trim((string)($row['mode'] ?? ''));
    $location = trim((string)($row['location'] ?? ''));

    $accessHtml = '';
    $accessText = '';
    if (strtolower($mode) === 'online') {
        $callUrl = build_video_call_url($appointmentId, 'consultee', time() + (4 * 60 * 60), true);
        $safeCallUrl = htmlspecialchars($callUrl, ENT_QUOTES, 'UTF-8');
        $accessHtml = '<p><strong>Video call:</strong> <a href="' . $safeCallUrl . '">Join integrated call page</a></p><p>You can join when it is your queue turn.</p>';
        $accessText = "Video call: {$callUrl}\nYou can join when it is your queue turn.\n";
    } elseif ($location !== '') {
        $accessHtml = '<p><strong>Location:</strong> ' . htmlspecialchars($location, ENT_QUOTES, 'UTF-8') . '</p>';
        $accessText = "Location: {$location}\n";
    }

    $modeLine = $mode !== '' ? "Mode: {$mode}" : '';
    $timeLine = $range !== '' ? "Schedule: {$dateStr} {$range}" : "Schedule: {$dateStr}";

    $subject = "It's your turn for your appointment";
    $bodyHtml = "<p>Hi {$consulteeName},</p>" .
        "<p>It's your turn for your appointment for <strong>" . htmlspecialchars($serviceName, ENT_QUOTES, 'UTF-8') . "</strong> with {$consultantName}. Please meet them now.</p>" .
        "<p>{$timeLine}</p>" .
        ($modeLine !== '' ? "<p>{$modeLine}</p>" : '') .
        $accessHtml .
        "<p>Thank you,<br>BPC Link</p>";

    $bodyText = "Hi {$consulteeName},\n\n" .
        "It's your turn for your appointment for {$serviceName} with {$consultantName}. Please meet them now.\n" .
        $timeLine . "\n" .
        ($modeLine !== '' ? $modeLine . "\n" : '') .
        $accessText .
        "Thank you,\nBPC Link";

    $sent = sendVerificationEmail($email, $subject, $bodyHtml, $bodyText);
    log_queue_email($conn, $appointmentId, $consulteeId, $queueNumber, $sent ? 'sent' : 'failed');

    return $sent;
}
?>
