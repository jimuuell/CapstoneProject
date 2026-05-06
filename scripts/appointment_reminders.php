<?php
// Script to create appointment reminders (run daily via cron/Task Scheduler)
// Produces 1-day-before and day-of reminders for consultees whose appointments are approved.

require_once __DIR__ . '/../includes/connection.php';
require_once __DIR__ . '/../includes/notifications.php';

$now = new DateTimeImmutable('now', new DateTimeZone('Asia/Manila'));
$today = $now->format('Y-m-d');
$tomorrow = $now->modify('+1 day')->format('Y-m-d');

$created = 0;

// Helper to create reminder
// Helper: check if a notification for this user, type and appointment already exists
function notification_exists($conn, $user_id, $type, $appointment_id) {
    $like = '%"appointment_id":' . (int)$appointment_id . '%';
    $stmt = $conn->prepare("SELECT 1 FROM notifications WHERE user_id = ? AND type = ? AND data LIKE ? LIMIT 1");
    if (!$stmt) return false;
    $stmt->bind_param('iss', $user_id, $type, $like);
    $stmt->execute();
    $stmt->store_result();
    $exists = $stmt->num_rows > 0;
    $stmt->close();
    return $exists;
}

// Helper: send a notification (uses notify_user if available)
function send_notification($conn, $to_user, $actor_id, $type, $title, $body, $url, $data) {
    $payload = $data !== null ? $data : null;
    if (function_exists('notify_user')) {
        return notify_user($conn, (int)$to_user, (int)$actor_id, $type, $title, $body, $url, $payload, 0, null) ? 1 : 0;
    }
    $stmt = $conn->prepare("INSERT INTO notifications (user_id, actor_id, type, title, body, url, data) VALUES (?,?,?,?,?,?,?)");
    if (!$stmt) return 0;
    $json = $payload !== null ? json_encode($payload) : null;
    $stmt->bind_param('iisssss', $to_user, $actor_id, $type, $title, $body, $url, $json);
    $ok = $stmt->execute();
    $stmt->close();
    return $ok ? 1 : 0;
}

// 1) Generate 1-day-before reminders (appointments scheduled for tomorrow)
$sql = "SELECT a.appointment_id, a.consultee_id, av.available_date, av.time_start, av.time_end, av.consultant_id, COALESCE(a.custom_service_name, s.offer_name) AS service_name, cu.first_name AS consultee_first, cu.last_name AS consultee_last, u.first_name AS consultant_first, u.last_name AS consultant_last
        FROM appointments a
        JOIN availability av ON a.availability_id = av.availability_id
        LEFT JOIN services s ON a.offer_id = s.offer_id
        LEFT JOIN users u ON av.consultant_id = u.user_id
        LEFT JOIN users cu ON a.consultee_id = cu.user_id
        WHERE a.status = 'approved' AND av.available_date = ?";

$stmt = $conn->prepare($sql);
if ($stmt) {
    $stmt->bind_param('s', $tomorrow);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $svc = $row['service_name'] ?? 'Service';
        // format date and times
        $rawDate = $row['available_date'];
        $dObj = $rawDate ? date_create($rawDate) : null;
        $dt = $dObj ? date_format($dObj, 'F, j, Y') : $rawDate;
        $ta = !empty($row['time_start']) ? date('g:i A', strtotime($row['time_start'])) : '';
        $tb = !empty($row['time_end']) ? date('g:i A', strtotime($row['time_end'])) : '';
        $consultantName = trim(($row['consultant_first'] ?? '') . ' ' . ($row['consultant_last'] ?? '')) ?: 'Consultant';
        $consulteeName = trim(($row['consultee_first'] ?? '') . ' ' . ($row['consultee_last'] ?? '')) ?: 'User';

        $title = 'Appointment reminder: Tomorrow';
        $body = "Reminder: Your appointment for {$svc} with {$consultantName} is scheduled tomorrow ({$dt}) from {$ta} to {$tb}.";

        $appointment_id = (int)$row['appointment_id'];
        $to_user = (int)$row['consultee_id'];
        // avoid duplicate
        if (!notification_exists($conn, $to_user, 'appointment_reminder_1day', $appointment_id)) {
            $created += send_notification($conn, $to_user, (int)$row['consultant_id'], 'appointment_reminder_1day', $title, $body, '/consultee_php/my_appointments.php', ['appointment_id' => $appointment_id]);
        }
    }
    $stmt->close();
}

// 2) Generate day-of reminders (appointments scheduled for today)
$stmt2 = $conn->prepare($sql);
if ($stmt2) {
    $stmt2->bind_param('s', $today);
    $stmt2->execute();
    $res2 = $stmt2->get_result();
    while ($row = $res2->fetch_assoc()) {
        $svc = $row['service_name'] ?? 'Service';
        // format date and times
        $rawDate = $row['available_date'];
        $dObj = $rawDate ? date_create($rawDate) : null;
        $dt = $dObj ? date_format($dObj, 'F, j, Y') : $rawDate;
        $ta = !empty($row['time_start']) ? date('g:i A', strtotime($row['time_start'])) : '';
        $tb = !empty($row['time_end']) ? date('g:i A', strtotime($row['time_end'])) : '';
        $consultantName = trim(($row['consultant_first'] ?? '') . ' ' . ($row['consultant_last'] ?? '')) ?: 'Consultant';
        $consulteeName = trim(($row['consultee_first'] ?? '') . ' ' . ($row['consultee_last'] ?? '')) ?: 'User';

        $appointment_id = (int)$row['appointment_id'];

        // 2a) Notify consultee (day-of)
        $title_c = 'Appointment reminder: Today';
        $body_c = "Reminder: Your appointment for {$svc} with {$consultantName} is scheduled today ({$dt}) from {$ta} to {$tb}.";
        $to_consultee = (int)$row['consultee_id'];
        if (!notification_exists($conn, $to_consultee, 'appointment_reminder_dayof', $appointment_id)) {
            $created += send_notification($conn, $to_consultee, (int)$row['consultant_id'], 'appointment_reminder_dayof', $title_c, $body_c, '/consultee_php/my_appointments.php', ['appointment_id' => $appointment_id]);
        }

        // 2b) Notify consultant (day-of)
        $title_s = 'Appointment reminder: Today';
        $body_s = "Reminder: You have an appointment with {$consulteeName} for {$svc} today ({$dt}) from {$ta} to {$tb}.";
        $to_consultant = (int)$row['consultant_id'];
        if ($to_consultant && !notification_exists($conn, $to_consultant, 'appointment_reminder_dayof_consultant', $appointment_id)) {
            $created += send_notification($conn, $to_consultant, $to_consultee, 'appointment_reminder_dayof_consultant', $title_s, $body_s, '/consultant_php/appointment.php', ['appointment_id' => $appointment_id]);
        }
    }
    $stmt2->close();
}

// optional: log output
fwrite(STDOUT, "Created {$created} reminder(s)\n");

return 0;
