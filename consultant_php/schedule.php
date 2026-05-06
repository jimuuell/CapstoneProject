<?php
session_start();
date_default_timezone_set('Asia/Manila');
require_once __DIR__ . '/../includes/connection.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/notifications.php';
require_once __DIR__ . '/../mailer.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../auth/login.php');
    exit;
}
$user_id = (int)$_SESSION['user_id'];

/* --- POST actions: add / update / delete (soft-delete) --- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    if ($action === 'add') {

        $date = $_POST['available_date'] ?? '';

        // --- NEW: Validation for date ---
        $today = date('Y-m-d');
        if ($date <= $today) {
            $_SESSION['schedule_error'] = 'Cannot add a schedule for today or past dates. Please select a future date.';
            header('Location: schedule.php');
            exit;
        }

    // --- NEW: Prevent adding schedule on Sundays ---
    $dow = (int)date('w', strtotime($date)); // 0 = Sunday
    if ($dow === 0) {
      $_SESSION['schedule_error'] = 'Cannot create schedules on Sundays. Please choose another day.';
      header('Location: schedule.php');
      exit;
    }

        // --- NEW: Check if a schedule for this date already exists ---
        $checkStmt = $conn->prepare("SELECT 1 FROM availability WHERE consultant_id = ? AND available_date = ? AND is_active = 1 LIMIT 1");
        if ($checkStmt) {
            $checkStmt->bind_param("is", $user_id, $date);
            $checkStmt->execute();
            $result = $checkStmt->get_result();
            if ($result->num_rows > 0) {
                $_SESSION['schedule_error'] = "A schedule for " . htmlspecialchars($date) . " already exists. Please edit the existing schedule to add more time slots.";
                header('Location: schedule.php');
                exit;
            }
            $checkStmt->close();
        }
        // --- END of new validation ---

        $time_starts = $_POST['time_start'] ?? [];
        $time_ends   = $_POST['time_end'] ?? [];
        $capacities  = $_POST['max_capacity_slot'] ?? [];
        $slot_modes  = $_POST['slot_mode'] ?? [];
        $slot_locations = $_POST['slot_location'] ?? [];
        $slot_links = $_POST['slot_meeting_link'] ?? [];

        // normalize to arrays
        if (!is_array($time_starts)) {
            $time_starts = [$time_starts];
            $time_ends   = [$time_ends];
            $capacities  = [$capacities];
            $slot_modes  = is_array($slot_modes) ? $slot_modes : [$slot_modes];
            $slot_locations = is_array($slot_locations) ? $slot_locations : [$slot_locations];
            $slot_links = is_array($slot_links) ? $slot_links : [$slot_links];
        }

        // basic validation
        if (count($time_starts) !== count($time_ends)) {
            $_SESSION['schedule_error'] = 'Mismatched time inputs.';
            header('Location: schedule.php'); exit;
        }

        $current_timestamp = date('Y-m-d H:i:s');
        $stmt = $conn->prepare("INSERT INTO availability (consultant_id, available_date, time_start, time_end, mode, location, meeting_link, max_capacity, is_active, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, ?)");
        if (!$stmt) {
            error_log('schedule add prepare failed: ' . $conn->error);
            $_SESSION['schedule_error'] = 'Database prepare failed.';
            header('Location: schedule.php'); exit;
        }

        // use transaction so partial inserts won't remain
        $conn->begin_transaction();
        $inserted = 0;
        $error = null;

        foreach ($time_starts as $i => $ts) {
            $te = $time_ends[$i] ?? '';
            $cap = (int)($capacities[$i] ?? ($_POST['max_capacity'] ?? 1));
            $mode_slot = isset($slot_modes[$i]) ? strtolower(trim($slot_modes[$i])) : 'face-to-face';
            if ($mode_slot !== 'online') { $mode_slot = 'face-to-face'; }
            $slot_location = trim($slot_locations[$i] ?? '');
            $slot_meeting_link = trim($slot_links[$i] ?? '');
            // enforce correct field per mode: online -> meeting_link, face-to-face -> location
            if ($mode_slot === 'online') {
                $slot_location = null;
              $slot_meeting_link = null;
            } else {
                $slot_meeting_link = null;
                $slot_location = $slot_location !== '' ? $slot_location : null;
            }
            $ts = trim($ts); $te = trim($te);
            if ($ts === '' || $te === '') continue;

            // bind and execute (mode = per-slot)
            if (!$stmt->bind_param("issssssss", $user_id, $date, $ts, $te, $mode_slot, $slot_location, $slot_meeting_link, $cap, $current_timestamp)) {
                $error = 'Bind failed: ' . $stmt->error;
                break;
            }
            if (!$stmt->execute()) {
                $error = 'Execute failed: ' . $stmt->error;
                break;
            }
            $inserted++;
        }

        if ($error) {
            $conn->rollback();
            error_log('schedule add error: ' . $error);
            $_SESSION['schedule_error'] = 'Failed to save schedules: ' . $error;
        } else {
            $conn->commit();
            $_SESSION['schedule_success'] = ($inserted > 0) ? "{$inserted} schedule(s) saved." : 'No valid slots to save.';
        }

        $stmt->close();
        header('Location: schedule.php');
        exit;
    }

    if ($action === 'update') {
        $date = $_POST['available_date'] ?? '';

    // Server-side: do not allow updating/creating schedules on Sundays
    $dow_update = ($date !== '') ? (int)date('w', strtotime($date)) : -1;
    if ($dow_update === 0) {
      $_SESSION['schedule_error'] = 'Cannot create or update schedules on Sundays. Please choose another day.';
      header('Location: schedule.php');
      exit;
    }

        $a_ids = $_POST['availability_id'] ?? []; // may be array of existing ids or empty strings for new
        $time_starts = $_POST['time_start'] ?? [];
        $time_ends = $_POST['time_end'] ?? [];
        $capacities = $_POST['max_capacity_slot'] ?? [];
        $slot_modes = $_POST['slot_mode'] ?? []; // per-slot mode
        $slot_locations = $_POST['slot_location'] ?? [];
        $slot_links = $_POST['slot_meeting_link'] ?? [];

        // normalize single values to arrays
        if (!is_array($a_ids)) {
            $a_ids = [$a_ids];
            $time_starts = is_array($time_starts) ? $time_starts : [$time_starts];
            $time_ends = is_array($time_ends) ? $time_ends : [$time_ends];
            $capacities = is_array($capacities) ? $capacities : [$capacities];
            $slot_modes = is_array($slot_modes) ? $slot_modes : [$slot_modes];
            $slot_locations = is_array($slot_locations) ? $slot_locations : [$slot_locations];
            $slot_links = is_array($slot_links) ? $slot_links : [$slot_links];
        }

        // fetch existing active availability ids for this consultant+date
        $existing_ids = [];
        $stmtExist = $conn->prepare("SELECT availability_id FROM availability WHERE consultant_id = ? AND available_date = ? AND is_active = 1");
        if ($stmtExist) {
            $stmtExist->bind_param("is", $user_id, $date);
            $stmtExist->execute();
            $resExist = $stmtExist->get_result();
            while ($row = $resExist->fetch_assoc()) {
                $existing_ids[] = (int)$row['availability_id'];
            }
            $stmtExist->close();
        }

        // Begin transaction and process updates/inserts
        $conn->begin_transaction();
        $error = null;
        $submitted_ids = [];

        $current_timestamp = date('Y-m-d H:i:s');
        $stmtUpdate = $conn->prepare("UPDATE availability SET available_date = ?, time_start = ?, time_end = ?, mode = ?, location = ?, meeting_link = ?, max_capacity = ? WHERE availability_id = ? AND consultant_id = ?");
        $stmtInsert = $conn->prepare("INSERT INTO availability (consultant_id, available_date, time_start, time_end, mode, location, meeting_link, max_capacity, is_active, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, ?)");

        if (!$stmtUpdate || !$stmtInsert) {
            $error = 'DB prepare failed: ' . $conn->error;
        } else {
            foreach ($time_starts as $i => $ts) {
                $te = $time_ends[$i] ?? '';
                $cap = (int)($capacities[$i] ?? 1);
                $mode_slot = isset($slot_modes[$i]) ? strtolower(trim($slot_modes[$i])) : 'face-to-face';
                if ($mode_slot !== 'online') { $mode_slot = 'face-to-face'; }
                $slot_location = trim($slot_locations[$i] ?? '');
                $slot_meeting_link = trim($slot_links[$i] ?? '');

                // enforce correct field per mode
                if ($mode_slot === 'online') {
                    $slot_location = null;
                  $slot_meeting_link = null;
                } else {
                    $slot_meeting_link = null;
                    $slot_location = $slot_location !== '' ? $slot_location : null;
                }

                $aid = (int)($a_ids[$i] ?? 0);
                $ts = trim($ts); $te = trim($te);
                if ($ts === '' || $te === '') {
                    continue; // skip removed/empty row
                }

                if ($aid > 0) {
                    // record that this existing id was submitted (should not be deleted)
                    $submitted_ids[] = $aid;

                    if (!$stmtUpdate->bind_param("ssssssiii", $date, $ts, $te, $mode_slot, $slot_location, $slot_meeting_link, $cap, $aid, $user_id)) {
                        $error = 'Bind update failed: ' . $stmtUpdate->error; break;
                    }
                    if (!$stmtUpdate->execute()) { $error = 'Update failed: ' . $stmtUpdate->error; break; }
                } else {
                    // new slot, insert
                    if (!$stmtInsert->bind_param("issssssss", $user_id, $date, $ts, $te, $mode_slot, $slot_location, $slot_meeting_link, $cap, $current_timestamp)) {
                        $error = 'Bind insert failed: ' . $stmtInsert->error; break;
                    }
                    if (!$stmtInsert->execute()) { $error = 'Insert failed: ' . $stmtInsert->error; break; }
                    // if insert succeeded you may capture inserted id if needed
                }
            }

            // If no error, soft-delete any existing ids that were NOT submitted
            if (!$error) {
                $to_delete = array_diff($existing_ids, $submitted_ids);
                if (!empty($to_delete)) {
                    $stmtDel = $conn->prepare("UPDATE availability SET is_active = 0 WHERE availability_id = ? AND consultant_id = ?");
                    if ($stmtDel) {
                        foreach ($to_delete as $del_id) {
                            $did = (int)$del_id;
                            $stmtDel->bind_param("ii", $did, $user_id);
                            if (!$stmtDel->execute()) { $error = 'Delete failed: ' . $stmtDel->error; break; }
                        }
                        $stmtDel->close();
                    } else {
                        $error = 'Delete prepare failed: ' . $conn->error;
                    }
                }
            }
        }

        if ($error) {
            $conn->rollback();
            error_log('schedule update error: ' . $error);
            $_SESSION['schedule_error'] = 'Failed to save changes: ' . $error;
        } else {
            $conn->commit();
            $_SESSION['schedule_success'] = 'Schedules updated.';
        }

        if ($stmtUpdate) $stmtUpdate->close();
        if ($stmtInsert) $stmtInsert->close();

        header('Location: schedule.php');
        exit;
    }

    if ($action === 'delete') {
        // Soft-delete: set is_active = 0 to avoid FK issues with appointments
        $id = (int)($_POST['availability_id'] ?? 0);
        $stmt = $conn->prepare("UPDATE availability SET is_active = 0 WHERE availability_id = ? AND consultant_id = ?");
        if ($stmt) {
            $stmt->bind_param("ii", $id, $user_id);
            $stmt->execute();
            $stmt->close();
        }

        header('Location: schedule.php');
        exit;
    }

    if ($action === 'cancel_with_reason') {
        $cancellation_date = trim($_POST['cancellation_date'] ?? '');
        $cancellation_reason = trim($_POST['cancellation_reason'] ?? '');

        if (empty($cancellation_date) || empty($cancellation_reason)) {
            $_SESSION['schedule_error'] = 'Invalid cancellation request.';
            header('Location: schedule.php');
            exit;
        }

        // Prevent cancellation of schedules happening tomorrow
        $tomorrow = date('Y-m-d', strtotime('+1 day'));
        if ($cancellation_date <= $tomorrow) {
            $_SESSION['schedule_error'] = 'Cannot cancel schedules that are happening tomorrow or earlier. Please cancel at least 2 days in advance.';
            header('Location: schedule.php');
            exit;
        }

        // Get all availability slots for this date
        $stmt = $conn->prepare("
            SELECT availability_id, available_date, time_start, time_end
            FROM availability
            WHERE consultant_id = ? AND available_date = ? AND is_active = 1
        ");
        if (!$stmt) {
            $_SESSION['schedule_error'] = 'Database error.';
            header('Location: schedule.php');
            exit;
        }
        $stmt->bind_param("is", $user_id, $cancellation_date);
        $stmt->execute();
        $availResult = $stmt->get_result();
        $availSlots = [];
        while ($row = $availResult->fetch_assoc()) {
            $availSlots[] = $row;
        }
        $stmt->close();

        if (empty($availSlots)) {
            $_SESSION['schedule_error'] = 'No active schedules found for this date.';
            header('Location: schedule.php');
            exit;
        }

        // Get all availability IDs for this date
        $availabilityIds = array_map(function($slot) { return (int)$slot['availability_id']; }, $availSlots);

        // Get all consultees with appointments on ANY of these availability slots for this date
        $placeholders = implode(',', array_fill(0, count($availabilityIds), '?'));
        $appointmentStmt = $conn->prepare("
            SELECT DISTINCT u.user_id, u.email, u.first_name, u.last_name, av.time_start, av.time_end
            FROM appointments a
            JOIN availability av ON a.availability_id = av.availability_id
            JOIN users u ON a.consultee_id = u.user_id
            WHERE a.availability_id IN ($placeholders) AND a.status = 'approved'
        ");

        if (!$appointmentStmt) {
            $_SESSION['schedule_error'] = 'Database error.';
            header('Location: schedule.php');
            exit;
        }

        // Bind parameters dynamically
        $types = str_repeat('i', count($availabilityIds));
        $appointmentStmt->bind_param($types, ...$availabilityIds);
        $appointmentStmt->execute();
        $appointmentResult = $appointmentStmt->get_result();
        $affectedConsultees = [];
        while ($row = $appointmentResult->fetch_assoc()) {
            $affectedConsultees[] = $row;
        }
        $appointmentStmt->close();

        // Start transaction
        $conn->begin_transaction();

        // Cancel ALL appointments for this date with the provided reason
        $cancelAppointmentsStmt = $conn->prepare("
            UPDATE appointments a
            JOIN availability av ON a.availability_id = av.availability_id
            SET a.status = 'cancelled', a.reason_for_cancellation = ?
            WHERE av.consultant_id = ? AND av.available_date = ? AND a.status = 'approved'
        ");
        if (!$cancelAppointmentsStmt) {
            $conn->rollback();
            $_SESSION['schedule_error'] = 'Database error during appointment cancellation.';
            header('Location: schedule.php');
            exit;
        }
        $cancelAppointmentsStmt->bind_param("sis", $cancellation_reason, $user_id, $cancellation_date);
        if (!$cancelAppointmentsStmt->execute()) {
            $conn->rollback();
            $_SESSION['schedule_error'] = 'Failed to cancel appointments.';
            header('Location: schedule.php');
            exit;
        }
        $cancelAppointmentsStmt->close();

        // Soft-delete ALL availability slots for this date
        $delStmt = $conn->prepare("UPDATE availability SET is_active = 0 WHERE consultant_id = ? AND available_date = ? AND is_active = 1");
        if (!$delStmt) {
            $conn->rollback();
            $_SESSION['schedule_error'] = 'Database error during cancellation.';
            header('Location: schedule.php');
            exit;
        }
        $delStmt->bind_param("is", $user_id, $cancellation_date);
        if (!$delStmt->execute()) {
            $conn->rollback();
            $_SESSION['schedule_error'] = 'Failed to cancel schedule.';
            header('Location: schedule.php');
            exit;
        }
        $delStmt->close();

        // Get consultant info
        $consultantStmt = $conn->prepare("SELECT first_name, last_name FROM users WHERE user_id = ?");
        if (!$consultantStmt) {
            $conn->rollback();
            $_SESSION['schedule_error'] = 'Database error.';
            header('Location: schedule.php');
            exit;
        }
        $consultantStmt->bind_param("i", $user_id);
        $consultantStmt->execute();
        $consultantResult = $consultantStmt->get_result();
        $consultantData = $consultantResult->fetch_assoc() ?: ['first_name' => 'Consultant', 'last_name' => ''];
        $consultantStmt->close();
        $consultantName = trim($consultantData['first_name'] . ' ' . $consultantData['last_name']) ?: 'Consultant';

        // Send notifications to affected consultees
        if (!empty($affectedConsultees)) {
            $consulteeIds = array_map(function($c) { return (int)$c['user_id']; }, $affectedConsultees);
            $appointmentDate = date('F j, Y', strtotime($cancellation_date));

            // Get time range from the first slot
            $firstSlot = $availSlots[0];
            $appointmentTime = date('g:i A', strtotime($firstSlot['time_start'])) . ' - ' . date('g:i A', strtotime($firstSlot['time_end']));
            if (count($availSlots) > 1) {
                $appointmentTime .= ' (and ' . (count($availSlots) - 1) . ' more time slot' . (count($availSlots) - 1 > 1 ? 's' : '') . ')';
            }

            $notificationTitle = 'Appointment Cancelled';
            $notificationBody = "Your appointment with {$consultantName} on {$appointmentDate} ({$appointmentTime}) has been cancelled due to: {$cancellation_reason}";
            $rescheduleUrl = '../consultee_php/setappointment.php';

            // Send in-app notifications
            notify_users($conn, $consulteeIds, $user_id, 'appointment_cancelled', $notificationTitle, $notificationBody, $rescheduleUrl, ['reason' => $cancellation_reason, 'date' => $cancellation_date]);

            // Send email notifications
            foreach ($affectedConsultees as $consultee) {
                $consulteeEmail = $consultee['email'];
                $consulteeName = trim($consultee['first_name'] . ' ' . $consultee['last_name']) ?: 'User';

                $emailSubject = 'Appointment Cancellation Notice';
                $emailBody = "
                    <h2>Appointment Cancellation</h2>
                    <p>Dear {$consulteeName},</p>
                    <p>We regret to inform you that your appointment with <strong>{$consultantName}</strong> on <strong>{$appointmentDate}</strong> from <strong>{$appointmentTime}</strong> has been cancelled.</p>
                    <p><strong>Reason for cancellation:</strong> {$cancellation_reason}</p>
                    <p>If you would like to reschedule your appointment, please click the link below to schedule a new appointment:</p>
                    <p><a href='" . ((isset($_SERVER['HTTPS']) ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . '/CapstoneProject/consultee_php/setappointment.php') . "' style='background-color: #007bff; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px; display: inline-block;'>Schedule New Appointment</a></p>
                    <p>If you have any questions, please contact us directly.</p>
                    <p>Best regards,<br>BPC Link Team</p>
                ";
                $emailText = strip_tags($emailBody);

                sendVerificationEmail($consulteeEmail, $emailSubject, $emailBody, $emailText);
            }
        }

        $conn->commit();
        $_SESSION['schedule_success'] = 'Schedule cancelled. ' . count($affectedConsultees) . ' consultee(s) have been notified.';
        header('Location: schedule.php');
        exit;
    }

    // Delete all slots for a date (soft-delete)
    if ($action === 'delete_date') {
        $date = trim($_POST['available_date'] ?? '');
        if ($date !== '') {
            $stmt = $conn->prepare("UPDATE availability SET is_active = 0 WHERE consultant_id = ? AND available_date = ?");
            if ($stmt) {
                $stmt->bind_param("is", $user_id, $date);
                $stmt->execute();
                $stmt->close();
            } else {
                error_log('schedule delete_date prepare failed: ' . $conn->error);
            }
        }
        header('Location: schedule.php');
        exit;
    }

    if ($action === 'check_pending_schedule_request') {
        header('Content-Type: application/json; charset=utf-8');
        $schedule_date = trim($_POST['schedule_date'] ?? '');

        if (!$schedule_date) {
            echo json_encode(['success' => false, 'has_pending' => false]);
            exit;
        }

        $checkStmt = $conn->prepare("SELECT id FROM schedule_cancellation_requests WHERE consultant_id = ? AND schedule_date = ? AND status = 'pending' LIMIT 1");
        if ($checkStmt) {
            $checkStmt->bind_param('is', $user_id, $schedule_date);
            $checkStmt->execute();
            $result = $checkStmt->get_result();
            $hasPending = ($result && $result->num_rows > 0);
            $checkStmt->close();
            echo json_encode(['success' => true, 'has_pending' => $hasPending]);
        } else {
            echo json_encode(['success' => false, 'has_pending' => false]);
        }
        exit;
    }

    if ($action === 'submit_schedule_cancellation_request') {
        header('Content-Type: application/json; charset=utf-8');

        $schedule_date = trim($_POST['schedule_date'] ?? '');
        $brief_reason = trim($_POST['brief_reason'] ?? '');
        $detailed_explanation = trim($_POST['detailed_explanation'] ?? '');

        if (!$schedule_date || !$brief_reason || !$detailed_explanation) {
            echo json_encode(['success' => false, 'message' => 'All fields are required.']);
            exit;
        }

        // Check if there's already a pending request for this schedule date
        $dupCheck = $conn->prepare("SELECT id FROM schedule_cancellation_requests WHERE consultant_id = ? AND schedule_date = ? AND status = 'pending' LIMIT 1");
        if ($dupCheck) {
            $dupCheck->bind_param('is', $user_id, $schedule_date);
            $dupCheck->execute();
            $dupResult = $dupCheck->get_result();
            if ($dupResult && $dupResult->num_rows > 0) {
                $dupCheck->close();
                echo json_encode(['success' => false, 'message' => 'You already have a pending cancellation request for this schedule.']);
                exit;
            }
            $dupCheck->close();
        }

        // Create table if not exists
        $conn->query("CREATE TABLE IF NOT EXISTS schedule_cancellation_requests (
          id INT AUTO_INCREMENT PRIMARY KEY,
          consultant_id INT NOT NULL,
          schedule_date DATE NOT NULL,
          brief_reason VARCHAR(255) NOT NULL,
          detailed_explanation TEXT NOT NULL,
          status ENUM('pending','approved','rejected') DEFAULT 'pending',
          created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          KEY idx_consultant (consultant_id),
          KEY idx_status (status),
          KEY idx_date (schedule_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $stmt = $conn->prepare("INSERT INTO schedule_cancellation_requests (consultant_id, schedule_date, brief_reason, detailed_explanation) VALUES (?, ?, ?, ?)");
        if (!$stmt) {
            echo json_encode(['success' => false, 'message' => 'Database error.']);
            exit;
        }

        $stmt->bind_param('isss', $user_id, $schedule_date, $brief_reason, $detailed_explanation);
        $ok = $stmt->execute();
        $stmt->close();

        if ($ok) {
            echo json_encode(['success' => true, 'message' => 'Request submitted successfully.']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to submit request.']);
        }
        exit;
    }
}

/* --- Load consultant schedules (active and upcoming) --- */
$schedules = [];
$stmt = $conn->prepare("
  SELECT a.*, c.office_id, o.office_name
  FROM availability a
  JOIN consultants c ON a.consultant_id = c.consultant_id
  LEFT JOIN offices o ON c.office_id = o.office_id
  WHERE a.consultant_id = ? AND a.is_active = 1 AND a.available_date >= CURDATE()
  ORDER BY a.available_date ASC, a.time_start ASC
");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$res = $stmt->get_result();
while ($r = $res->fetch_assoc()) $schedules[] = $r;
$stmt->close();

// Group upcoming schedules by date
$totalSlots = count($schedules);
$grouped = [];
foreach ($schedules as $s) {
    $date = $s['available_date'] ?? '';
    if (!isset($grouped[$date])) $grouped[$date] = [];
    $grouped[$date][] = $s;
}

/* --- NEW: Load schedule history (past or inactive) --- */
$history_schedules = [];
$stmt_history = $conn->prepare("
  SELECT a.*, c.office_id, o.office_name
  FROM availability a
  JOIN consultants c ON a.consultant_id = c.consultant_id
  LEFT JOIN offices o ON c.office_id = o.office_id
  WHERE a.consultant_id = ? AND (a.is_active = 0 OR a.available_date < CURDATE())
  ORDER BY a.available_date DESC, a.time_start ASC
");
$stmt_history->bind_param("i", $user_id);
$stmt_history->execute();
$res_history = $stmt_history->get_result();
while ($r = $res_history->fetch_assoc()) $history_schedules[] = $r;
$stmt_history->close();

// Group history schedules by date
$grouped_history = [];
foreach ($history_schedules as $s) {
    $date = $s['available_date'] ?? '';
    if (!isset($grouped_history[$date])) $grouped_history[$date] = [];
    $grouped_history[$date][] = $s;
}

// fetch consultant's office for sidebar display
$office_name = null;
$stmt = $conn->prepare("SELECT c.office_id, o.office_name FROM consultants c LEFT JOIN offices o ON c.office_id = o.office_id WHERE c.consultant_id = ? LIMIT 1");
if ($stmt) {
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc() ?: [];
    $office_name = $row['office_name'] ?? null;
    $stmt->close();
}

// fetch consultant full name (use session if available)
$fullName = $_SESSION['full_name'] ?? null;
if (empty($fullName)) {
    $stmt = $conn->prepare("SELECT first_name, last_name, profile_picture FROM users WHERE user_id = ? LIMIT 1");
    if ($stmt) {
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $u = $stmt->get_result()->fetch_assoc() ?: [];
        $firstN = $u['first_name'] ?? '';
        $lastN = $u['last_name'] ?? '';
        $fullName = trim($firstN . ' ' . $lastN) ?: ($u['first_name'] ?? ($u['email'] ?? 'User'));
        if (!empty($u['profile_picture'])) {
            $_SESSION['profile_picture'] = resolve_profile_url($u['profile_picture']);
        }
        $_SESSION['first_name'] = $u['first_name'] ?? $_SESSION['first_name'] ?? null;
        $_SESSION['full_name'] = $fullName;
        $stmt->close();
    }
}

$profilePicture = $_SESSION['profile_picture'] ?? (function_exists('resolve_profile_url') ? resolve_profile_url(null) : '../assets/profiles/profile_pic.png');
$first = $_SESSION['first_name'] ?? ($_SESSION['email'] ?? 'User');
?>
<!DOCTYPE html>
<html lang="en">
  <head>
  <link rel="icon" href="../assets/icon.png" />
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Schedule Management</title>
  <link rel="stylesheet" href="../style/navbar.css" />
  <link rel="stylesheet" href="../style/footer.css" />
  <link rel="stylesheet" href="../style/pop-up.css" />
  <link rel="stylesheet" href="../style/my_appointments.css" />
  <link rel="stylesheet" href="../style/schedule.css" />
  <link rel="stylesheet" href="../style/loader.css" />

</head>
<body>
  <?php require_once __DIR__ . '/../includes/loader.php'; ?>
  <header style="height:70px;">
    <div class="logo">
      <img src="../assets/logo.png" alt="BPC Logo">
      <h1><a href="cnt_dash.php" class="home-link">BPC LINK</a></h1>
    </div>
    <nav>
      <ul>
        <li><a href="cnt_dash.php">Home</a></li>
        <li><a href="appointment.php">Appointments</a></li>
        <li><a href="schedule.php" class="active">Schedule</a></li>
        <li><a href="history.php">History</a></li>
        <li>
          <a href="account.php">
            <img src="<?= htmlspecialchars($profilePicture) ?>" alt="Profile" class="nav-avatar">
            Hi, <?= htmlspecialchars($first ?: ($_SESSION['email'] ?? 'User')) ?>

          </a>
        </li>
  <li><?php require_once __DIR__ . '/../includes/notification_bell.php'; ?></li>
      </ul>
    </nav>
  </header>

  <main class="settings-container">
    <aside class="settings-sidebar">
      <div class="sidebar-profile">
        <img src="<?= htmlspecialchars($profilePicture) ?>" alt="Profile" class="sidebar-pic" style="width: 140px; height: 140px;" onerror="this.src='<?= htmlspecialchars(resolve_profile_url(null)) ?>'">
        <h3><?= htmlspecialchars($fullName) ?></h3>
        <p class="muted"><?= htmlspecialchars($office_name ?? 'Not set') ?></p>
        <p class="muted"><?= htmlspecialchars($_SESSION['email'] ?? '') ?></p>

        <a href="#" id="btnAddSchedule" class="btn btn-primary sidebar-schedule-btn">Add Schedule +</a>
      </div>


    </aside>

    <section class="settings-content">

      <!-- NEW: Session Message Notification -->
      <?php
        $notification_message = '';
        $notification_type = '';
        if (isset($_SESSION['schedule_error'])) {
            $notification_message = $_SESSION['schedule_error'];
            $notification_type = 'error';
            unset($_SESSION['schedule_error']);
        } elseif (isset($_SESSION['schedule_success'])) {
            $notification_message = $_SESSION['schedule_success'];
            $notification_type = 'success';
            unset($_SESSION['schedule_success']);
        }
      ?>
      <?php if ($notification_message): ?>
        <div id="pageNotification" class="page-notification <?= $notification_type ?>">
          <p><?= htmlspecialchars($notification_message) ?></p>
          <button class="close-notification" onclick="this.parentElement.style.display='none';">&times;</button>
        </div>
      <?php endif; ?>
      <!-- END: Session Message Notification -->

      <!-- NEW: Tab Navigation -->
      <div class="schedule-tabs">
        <button class="tab-btn active" data-tab="upcoming">Current Schedules</button>
        <button class="tab-btn" data-tab="history">Schedule History</button>
      </div>

      <!-- Tab Panel for Upcoming Schedules -->
      <div id="upcoming-panel" class="tab-panel active">
        <div class="schedules-header">
          <h2>My Available Schedules</h2>
          <div class="muted"><?= $totalSlots ?> slot(s) across <?= count($grouped) ?> date(s)</div>
        </div>

        <!-- NEW: Filter and Search Controls -->
        <div class="table-controls">
          <input type="search" id="searchUpcoming" class="table-search" placeholder="Search schedules...">
          <select id="sortUpcoming" class="table-sort">
            <option value="asc">Date (Oldest First)</option>
            <option value="desc">Date (Newest First)</option>
          </select>
        </div>
        <!-- END: Controls -->

        <?php if (empty($schedules)): ?>
          <div class="no-schedules">You have no available schedules. Click "Add Schedule" to create one.</div>
        <?php else: ?>
          <table class="schedules-table" aria-describedby="schedules">
            <thead>
              <tr>
                <th>Date</th>
                <th>Time Slot</th>
                <th style="width:190px">Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($grouped as $date => $items): ?>
                <tr class="date-row" data-date="<?= htmlspecialchars($date, ENT_QUOTES) ?>">
                  <td>
                    <?php $dt = new DateTime($date); echo htmlspecialchars($dt->format('F j, Y')); ?>
                  </td>

                  <!-- Times (mode) column -->
                  <td>
                    <?php if (count($items) <= 1): ?>
                      <?php $it = $items[0]; ?>
                      <div class="time-item">
                        <strong><?= htmlspecialchars(date('g:i A', strtotime($it['time_start']))) ?> - <?= htmlspecialchars(date('g:i A', strtotime($it['time_end']))) ?></strong>
                        <span class="muted"> (<?= htmlspecialchars(ucfirst($it['mode'] ?? '')) ?>)</span>
                      </div>
                    <?php else: ?>
                      <?php $first = $items[0]; $restCount = count($items) - 1; ?>
                      <div class="slots-collapsed" aria-expanded="false">
                        <div class="slots-summary">
                          <strong><?= htmlspecialchars(date('g:i A', strtotime($first['time_start']))) ?> - <?= htmlspecialchars(date('g:i A', strtotime($first['time_end']))) ?></strong>
                          <span class="muted"> (<?= htmlspecialchars(ucfirst($first['mode'] ?? '')) ?>)</span>
                          <span class="muted summary-more">+<?= $restCount ?> more</span>
                        </div>
                        <div class="slots-expanded" hidden>
                          <?php foreach ($items as $it): ?>
                            <div class="time-item">
                              <strong><?= htmlspecialchars(date('g:i A', strtotime($it['time_start']))) ?> - <?= htmlspecialchars(date('g:i A', strtotime($it['time_end']))) ?></strong>
                              <span class="muted"> (<?= htmlspecialchars(ucfirst($it['mode'] ?? '')) ?>)</span>
                            </div>
                          <?php endforeach; ?>
                        </div>
                      </div>
                    <?php endif; ?>
                  </td>

                  <!-- Actions column (moved to be the 3rd column) -->
                  <td>
                    <?php
                      $json = htmlspecialchars(json_encode(array_values($items)), ENT_QUOTES, 'UTF-8');
                      $dateLabel = htmlspecialchars((new DateTime($date))->format('F j, Y'), ENT_QUOTES);
                      $tomorrow = date('Y-m-d', strtotime('+1 day'));
                      $canCancel = ($date > $tomorrow);
                    ?>
                    <div class="actions-row">
                      <div class="action-buttons">
                        <button type="button" class="btn btn-outline action-small btnEdit" data-s='<?= $json ?>' data-editable='0'>Add Slots</button>
                        <?php if ($canCancel): ?>
                          <button type="button" class="btn btn-outline action-small btn-cancel btnCancel" data-availability-id="<?= $items[0]['availability_id'] ?>" data-date="<?= htmlspecialchars($date, ENT_QUOTES) ?>">Cancel</button>
                        <?php else: ?>
                          <button type="button" class="btn btn-outline action-small btn-cancel btnCancelDisabled" data-date="<?= htmlspecialchars($date, ENT_QUOTES) ?>" title="Cannot cancel schedules happening tomorrow or earlier">Cancel</button>
                        <?php endif; ?>
                      </div>
                      <?php if (count($items) > 1): ?>
                        <button type="button" class="row-toggle" aria-expanded="false" title="Show slots" aria-label="Toggle slots"></button>
                      <?php endif; ?>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        <?php endif; ?>
      </div>

      <!-- NEW: Tab Panel for Schedule History -->
      <div id="history-panel" class="tab-panel">
        <div class="schedules-header">
          <h2>Schedule History</h2>
          <div class="muted"><?= count($history_schedules) ?> past or inactive slot(s)</div>
        </div>

        <!-- NEW: Filter and Search Controls -->
        <div class="table-controls">
          <input type="search" id="searchHistory" class="table-search" placeholder="Search history...">
          <select id="sortHistory" class="table-sort">
            <option value="desc">Date (Newest First)</option>
            <option value="asc">Date (Oldest First)</option>
          </select>
        </div>
        <!-- END: Controls -->

        <?php if (empty($history_schedules)): ?>
          <div class="no-schedules">You have no past or inactive schedules.</div>
        <?php else: ?>
          <table class="schedules-table" aria-describedby="schedules-history">
            <thead>
              <tr>
                <th>Date</th>
                <th>Time Slot</th>
                <th style="width:120px">Status</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($grouped_history as $date => $items): ?>
                <tr class="date-row" data-date="<?= htmlspecialchars($date, ENT_QUOTES) ?>">
                  <td>
                    <?php $dt = new DateTime($date); echo htmlspecialchars($dt->format('F j, Y')); ?>
                  </td>
                  <td>
                    <!-- Logic for single vs multiple slots (same as above) -->
                    <?php if (count($items) <= 1): ?>
                      <?php $it = $items[0]; ?>
                      <div class="time-item">
                        <strong><?= htmlspecialchars(date('g:i A', strtotime($it['time_start']))) ?> - <?= htmlspecialchars(date('g:i A', strtotime($it['time_end']))) ?></strong>
                        <span class="muted"> (<?= htmlspecialchars(ucfirst($it['mode'] ?? '')) ?>)</span>
                      </div>
                    <?php else: ?>
                      <?php $first = $items[0]; $restCount = count($items) - 1; ?>
                      <div class="slots-collapsed-info" aria-expanded="false">
                        <div class="slots-summary-info">
                          <strong><?= htmlspecialchars(date('g:i A', strtotime($first['time_start']))) ?> - <?= htmlspecialchars(date('g:i A', strtotime($first['time_end']))) ?></strong>
                          <span class="muted"> (<?= htmlspecialchars(ucfirst($first['mode'] ?? '')) ?>)</span>
                          <span class="muted summary-more">+<?= $restCount ?> more</span>
                        </div>
                        <div class="slots-expanded-info" hidden>
                          <?php foreach ($items as $it): ?>
                            <div class="time-item">
                              <strong><?= htmlspecialchars(date('g:i A', strtotime($it['time_start']))) ?> - <?= htmlspecialchars(date('g:i A', strtotime($it['time_end']))) ?></strong>
                              <span class="muted"> (<?= htmlspecialchars(ucfirst($it['mode'] ?? '')) ?>)</span>
                            </div>
                          <?php endforeach; ?>
                        </div>
                      </div>
                    <?php endif; ?>
                  </td>
                  <td>
                    <?php
                      $first_item = $items[0];
                      $is_past = (new DateTime($first_item['available_date']) < new DateTime('today'));
                      $is_inactive = $first_item['is_active'] == 0;
                      if ($is_inactive) {
                          echo '<span class="status-inactive">Inactive</span>';
                      } elseif ($is_past) {
                          echo '<span class="status-inactive">Finished</span>';
                      }
                    ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        <?php endif; ?>
      </div>
    </section>
  </main>

  <!-- Modal: Add / Edit -->
  <div id="scheduleModal" class="modal" aria-hidden="true">
    <div class="modal-box modal-form" role="dialog" aria-modal="true" aria-labelledby="modalTitle">
      <div class="modal-header">
        <strong id="modalTitle">Add Schedule</strong>
        <button class="modal-close" id="modalClose">✕</button>
      </div>

      <form id="scheduleForm" method="post">
        <input type="hidden" name="action" value="add" id="formAction">
        <!-- availability_id[] will be injected per-slot when editing; keep single hidden for legacy -->
        <input type="hidden" name="availability_id" id="availability_id" value="">
        <div class="field">
          <?php $tomorrowDate = date('Y-m-d', strtotime('+1 day')); ?>
          <label>Available Date <input type="date" id="available_date" name="available_date" min="<?= $tomorrowDate ?>" required></label>
        </div>

        <div id="slotsContainer">
          <!-- slot row template (first slot) -->
          <div class="slot-row">
            <div class="row-inner">
              <input type="hidden" name="availability_id[]" value="">
              <label class="flex-1">Start <input type="time" name="time_start[]" class="time-start" required></label>
              <label class="flex-1">End <input type="time" name="time_end[]" class="time-end" required></label>
              <label class="width-120">Capacity <input type="number" name="max_capacity_slot[]" min="1" value="1" class="slot-capacity"></label>
              <label class="width-120">Mode
                <select name="slot_mode[]" class="slot-mode" required>
                  <option value="" selected disabled>Select mode</option>
                  <option value="face-to-face">Face-to-face</option>
                  <option value="online">Online</option>
                </select>
              </label>
              <label class="width-160 slot-location-wrap" style="display:none">Location <input type="text" name="slot_location[]" class="slot-location" placeholder="Room / Office location"></label>
              <input type="hidden" name="slot_meeting_link[]" class="slot-link" value="">
            </div>
          </div>
        </div>

        <div id="slotOverlapAlert" class="page-notification error slot-overlap-alert" style="display:none;" role="alert" aria-live="polite">
          <p id="slotOverlapText"></p>
        </div>

        <div style="margin-top:8px;">
           <button type="button" id="addSlotBtn" class="btn btn-outline add-slot-btn">+ Add time slot</button>
         </div>

        <!-- per-slot location / integrated online call note are above in slot rows -->

        <div class="modal-actions">
          <button type="button" class="btn btn-outline" id="modalCancel">Cancel</button>
          <button type="submit" class="btn btn-primary" id="modalSave">Save</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Modal: Cancellation Reason -->
  <div id="cancellationReasonModal" class="modal" aria-hidden="true">
    <div class="modal-box" role="dialog" aria-modal="true" aria-labelledby="cancellationTitle">
      <div class="modal-header">
        <strong id="cancellationTitle">Cancel Schedule</strong>
        <button class="modal-close" id="cancellationClose">✕</button>
      </div>

      <div class="modal-content">
        <p>Please select a reason for cancelling this schedule:</p>
        <label>Category / Reason:
          <select id="cancellationReasonSelect" required>
            <option value=""><strong>-- Select a category --</strong></option>
            <option value="health">Health & Medical Reasons</option>
            <option value="personal">Family & Personal Emergencies</option>
            <option value="academic">Academic & Institutional Duties</option>
            <option value="technical">Technical & Facility Issues</option>
            <option value="external">External Factors</option>
          </select>
        </label>
      </div>

      <div class="modal-actions">
        <button type="button" class="btn btn-outline" id="cancellationCancel">Go Back</button>
        <button type="button" class="btn btn-primary" id="cancellationProceed">Proceed</button>
      </div>
    </div>
  </div>

  <!-- Confirm modal (Yes / No) -->
  <div id="confirmModal" class="confirm-modal" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="confirmTitle">
    <div class="confirm-box">
      <strong id="confirmTitle">Are you sure?</strong>
      <p id="confirmMessage">Do you want to proceed?</p>
      <div class="confirm-actions">
        <button type="button" id="confirmYes" class="confirm-yes">Yes</button>
        <button type="button" id="confirmNo" class="confirm-no">No</button>
      </div>
    </div>
  </div>

  <!-- Info/Error Modal -->
  <div id="infoModal" class="modal" aria-hidden="true" role="dialog" aria-modal="true">
    <div class="modal-box" style="max-width: 480px;">
      <div class="modal-header">
        <strong id="infoModalTitle">Notice</strong>
        <button class="modal-close" id="infoModalClose">✕</button>
      </div>
      <div class="modal-content">
        <p id="infoModalMessage" style="white-space: pre-line; line-height: 1.6;"></p>
      </div>
      <div class="modal-actions">
        <button type="button" class="btn btn-outline" id="infoModalRequest" style="display:none;">Request Cancellation</button>
        <button type="button" class="btn btn-primary" id="infoModalOk">OK</button>

      </div>
    </div>
  </div>


  <div id="requestCancellationModal" class="modal" aria-hidden="true" role="dialog" aria-modal="true">
    <div class="modal-box" style="max-width: 500px;">
      <div class="modal-header">
        <strong id="requestCancelTitle" style="font-size: 23px;">Request Schedule Cancellation</strong>
        <button class="modal-close" id="requestCancelClose">✕</button>
      </div>
      <div class="modal-content">
        <p style="margin-bottom: 1.5rem; line-height: 1.6;">Please provide your reason for requesting the cancellation of this schedule. Your request will be reviewed by the administrator.</p>
        <form id="requestCancellationForm">
          <div class="form-group">
            <label for="briefReason">Brief Reason <span style="color: red;">*</span></label>
            <input type="text" id="briefReason" name="brief_reason" placeholder="e.g., Personal emergency" required maxlength="100">
          </div>
          <div class="form-group">
            <label for="detailedExplanation">Detailed Explanation <span style="color: red;">*</span></label>
            <textarea id="detailedExplanation" name="detailed_explanation" placeholder="Please explain in detail..." required rows="5"></textarea>
        </div>
        <input type="hidden" id="requestScheduleDate" name="schedule_date">
        </form>
    </div>
    <div class="modal-actions">
        <button type="button" class="btn btn-primary" id="requestCancelSubmit">Submit Cancellation Request</button>
        <button type="button" class="btn btn-outline" id="requestCancelGoBack">Go Back</button>
    </div>
    </div>
</div>


<script>
(function(){
  const modal = document.getElementById('scheduleModal');
  const modalTitle = document.getElementById('modalTitle');
  const form = document.getElementById('scheduleForm');
  const formAction = document.getElementById('formAction');
  const availId = document.getElementById('availability_id');
  const btnAdd = document.getElementById('btnAddSchedule');
  const addSlotBtn = document.getElementById('addSlotBtn');
  const slotsContainer = document.getElementById('slotsContainer');
  const slotOverlapAlert = document.getElementById('slotOverlapAlert');
  const slotOverlapText = document.getElementById('slotOverlapText');
  const modalClose = document.getElementById('modalClose');
  const modalCancel = document.getElementById('modalCancel');

  // Info Modal elements
  const infoModal = document.getElementById('infoModal');
  const infoModalTitle = document.getElementById('infoModalTitle');
  const infoModalMessage = document.getElementById('infoModalMessage');
  const infoModalClose = document.getElementById('infoModalClose');
  const infoModalOk = document.getElementById('infoModalOk');
  const infoModalRequest = document.getElementById('infoModalRequest');

  // Request Cancellation Modal elements
  const requestCancellationModal = document.getElementById('requestCancellationModal');
  const requestCancelTitle = document.getElementById('requestCancelTitle');
  const requestCancelClose = document.getElementById('requestCancelClose');
  const requestCancellationForm = document.getElementById('requestCancellationForm');
  const briefReasonInput = document.getElementById('briefReason');
  const detailedExplanationInput = document.getElementById('detailedExplanation');
  const requestScheduleDateInput = document.getElementById('requestScheduleDate');
  const requestCancelGoBack = document.getElementById('requestCancelGoBack');
  const requestCancelSubmit = document.getElementById('requestCancelSubmit');

  let pendingRequestDate = null;

  function showSlotOverlapAlert(message) {
    if (!slotOverlapAlert || !slotOverlapText) return;
    slotOverlapText.textContent = message;
    slotOverlapAlert.style.display = 'flex';
  }

  function hideSlotOverlapAlert() {
    if (!slotOverlapAlert || !slotOverlapText) return;
    slotOverlapText.textContent = '';
    slotOverlapAlert.style.display = 'none';
  }

  function clearSlotConflictHighlights() {
    const rows = slotsContainer.querySelectorAll('.slot-row');
    rows.forEach(row => {
      row.classList.remove('slot-conflict');
      const startInput = row.querySelector('input[name="time_start[]"]');
      const endInput = row.querySelector('input[name="time_end[]"]');
      if (startInput) startInput.classList.remove('slot-conflict-input');
      if (endInput) endInput.classList.remove('slot-conflict-input');
    });
  }

  function applySlotConflictHighlights(indexes) {
    clearSlotConflictHighlights();
    if (!Array.isArray(indexes) || indexes.length === 0) return;

    const rows = slotsContainer.querySelectorAll('.slot-row');
    indexes.forEach(idx => {
      const row = rows[idx];
      if (!row) return;
      row.classList.add('slot-conflict');
      const startInput = row.querySelector('input[name="time_start[]"]');
      const endInput = row.querySelector('input[name="time_end[]"]');
      if (startInput) startInput.classList.add('slot-conflict-input');
      if (endInput) endInput.classList.add('slot-conflict-input');
    });
  }

  function showInfoModal(title, message, allowRequest = false) {
    infoModalTitle.textContent = title;
    infoModalMessage.textContent = message;
    infoModalRequest.style.display = allowRequest ? 'block' : 'none';
    infoModal.classList.add('open');
    infoModal.setAttribute('aria-hidden', 'false');
    document.body.classList.add('modal-open');
    infoModalOk.focus();
  }

  function closeInfoModal() {
    infoModal.classList.remove('open');
    infoModal.setAttribute('aria-hidden', 'true');
    document.body.classList.remove('modal-open');
  }

  function openRequestCancellationModal(date) {
    // First check if there's already a pending request
    const formData = new FormData();
    formData.append('action', 'check_pending_schedule_request');
    formData.append('schedule_date', date);

    fetch('schedule.php', { method: 'POST', body: formData })
      .then(r => r.json())
      .then(j => {
        if (j && j.success && j.has_pending) {
          showInfoModal('Request Already Pending', 'You already have a pending cancellation request for this schedule.');
          return;
        }
        // No pending request, open the form
        pendingRequestDate = date;
        requestScheduleDateInput.value = date;
        requestCancellationForm.reset();
        requestCancellationModal.classList.add('open');
        requestCancellationModal.setAttribute('aria-hidden', 'false');
        document.body.classList.add('modal-open');
        briefReasonInput.focus();
      })
      .catch(() => {
        showInfoModal('Error', 'Failed to check request status. Please try again.');
      });
  }

  function closeRequestCancellationModal() {
    requestCancellationModal.classList.remove('open');
    requestCancellationModal.setAttribute('aria-hidden', 'true');
    document.body.classList.remove('modal-open');
    pendingRequestDate = null;
  }

  infoModalClose.addEventListener('click', closeInfoModal);
  infoModalOk.addEventListener('click', closeInfoModal);
  infoModal.addEventListener('click', function(e) { if (e.target === infoModal) closeInfoModal(); });

  infoModalRequest.addEventListener('click', function() {
    closeInfoModal();
    if (pendingRequestDate) {
      openRequestCancellationModal(pendingRequestDate);
    }
  });

  requestCancelClose.addEventListener('click', closeRequestCancellationModal);
  requestCancelGoBack.addEventListener('click', closeRequestCancellationModal);
  requestCancellationModal.addEventListener('click', function(e) { if (e.target === requestCancellationModal) closeRequestCancellationModal(); });

  requestCancelSubmit.addEventListener('click', function() {
    if (!requestCancellationForm.checkValidity()) {
      requestCancellationForm.reportValidity();
      return;
    }

    const formData = new FormData(requestCancellationForm);
    formData.append('action', 'submit_schedule_cancellation_request');

    fetch('schedule.php', { method: 'POST', body: formData })
      .then(r => r.json())
      .then(j => {
        if (j && j.success) {
          showInfoModal('Success', 'Your cancellation request has been submitted to the administrator for review.');
          closeRequestCancellationModal();
          setTimeout(() => location.reload(), 2000);
        } else {
          showInfoModal('Error', j.message || 'Failed to submit request.');
        }
      })
      .catch(() => {
        showInfoModal('Error', 'Network error. Please try again.');
      });
  });

  document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
      if (infoModal.classList.contains('open')) closeInfoModal();
      if (requestCancellationModal.classList.contains('open')) closeRequestCancellationModal();
    }
  });
  const confirmModal = document.getElementById('confirmModal');
  const confirmMessage = document.getElementById('confirmMessage');
  const confirmYes = document.getElementById('confirmYes');
  const confirmNo = document.getElementById('confirmNo');

  // Cancellation modal elements
  const cancellationReasonModal = document.getElementById('cancellationReasonModal');
  const cancellationReasonSelect = document.getElementById('cancellationReasonSelect');
  const cancellationClose = document.getElementById('cancellationClose');
  const cancellationCancel = document.getElementById('cancellationCancel');
  const cancellationProceed = document.getElementById('cancellationProceed');

  let pendingCancellationData = null;
  let reasonMode = 'category';

  const categoryOptions = [
    { value: 'health', label: 'Health & Medical Reasons' },
    { value: 'personal', label: 'Family & Personal Emergencies' },
    { value: 'academic', label: 'Academic & Institutional Duties' },
    { value: 'technical', label: 'Technical & Facility Issues' },
    { value: 'external', label: 'External Factors' }
  ];

  const reasonOptionsByCategory = {
   health: [
        'Sudden illness',
        'Medical emergency',
        'Hospitalization',
        'Severe flu or fever',
        'Contagious health condition',
        'Mental health emergency'
        ],
        personal: [
        'Death of an immediate family member',
        'Family medical emergency',
        'Urgent caregiving responsibility',
        'Serious personal emergency'
        ],
        academic: [
        'Thesis panelist duty',
        'Urgent academic meeting',
        'Mandatory faculty meeting',
        'Administrative evaluation duty',
        'University-mandated responsibility',
        'Examination supervision'
        ],
        technical: [
        'Power outage',
        'Internet service failure',
        'System malfunction',
        'Scheduling platform issue',
        'Office or classroom unavailability'
        ],
        external: [
        'Severe weather condition',
        'Government-declared suspension',
        'University-declared class suspension'
        ]
  };

  function openReasonDropdown() {
    requestAnimationFrame(() => {
      cancellationReasonSelect.focus();
      if (typeof cancellationReasonSelect.showPicker === 'function') {
        try { cancellationReasonSelect.showPicker(); return; } catch (e) { /* ignore */ }
      }
      try {
        const evt = new MouseEvent('mousedown', { bubbles: true });
        cancellationReasonSelect.dispatchEvent(evt);
      } catch (e) { /* ignore */ }
    });
  }

  function setCategoryOptions() {
    reasonMode = 'category';
    const opts = ['<option value="">-- 𝐒𝐞𝐥𝐞𝐜𝐭 𝐚 𝐜𝐚𝐭𝐞𝐠𝐨𝐫𝐲 --</option>'];
    categoryOptions.forEach(o => opts.push(`<option value="${o.value}">${o.label}</option>`));
    cancellationReasonSelect.innerHTML = opts.join('');
  }

  function setReasonOptions(categoryKey) {
    const reasons = reasonOptionsByCategory[categoryKey];
    if (!reasons || reasons.length === 0) return;
    reasonMode = 'reason';
    let html = '<option value="">-- 𝐒𝐞𝐥𝐞𝐜𝐭 𝐚 𝐫𝐞𝐚𝐬𝐨𝐧 --</option>';
    html += '<option value="__back__">↩ 𝐁𝐚𝐜𝐤 𝐭𝐨 𝐜𝐚𝐭𝐞𝐠𝐨𝐫𝐢𝐞𝐬</option>';
    html += reasons.map(r => `<option value="${r}">${r}</option>`).join('');
    cancellationReasonSelect.innerHTML = html;
    openReasonDropdown();
  }

  function openModal() { modal.classList.add('open'); document.body.style.overflow = 'hidden'; }
  function closeModal() { modal.classList.remove('open'); document.body.style.overflow = ''; }
  function openConfirm(msg) {
    confirmMessage.textContent = msg || 'Are you sure you want to continue?';
    confirmModal.classList.add('open');
    confirmModal.setAttribute('aria-hidden', 'false');
    confirmYes.focus();
  }
  function closeConfirm() {
    confirmModal.classList.remove('open');
    confirmModal.setAttribute('aria-hidden', 'true');
    // Clear pending cancellation data when closing confirm modal
    pendingCancellationData = null;
  }

  function openCancellationReason(availabilityId, date) {
    setCategoryOptions();
    pendingCancellationData = { availabilityId, date };
    cancellationReasonModal.classList.add('open');
    cancellationReasonModal.setAttribute('aria-hidden', 'false');
    cancellationReasonSelect.focus();
  }

  function closeCancellationReason() {
    cancellationReasonModal.classList.remove('open');
    cancellationReasonModal.setAttribute('aria-hidden', 'true');
    // Don't reset pendingCancellationData here - let confirmYes handler manage it
  }

  btnAdd.addEventListener('click', function(e){
    e.preventDefault();
    modalTitle.textContent = 'Add Schedule';
    formAction.value = 'add';
    availId.value = '';
    form.reset();
    // ensure date picker is blank for new schedules and still enforces min
    if (dateEl) {
      dateEl.value = '';
      dateEl.min = tomorrowStr;
      dateEl.readOnly = false; // Enable date field for new schedules
    }
    hideSlotOverlapAlert();
    clearSlotConflictHighlights();
    slotsContainer.innerHTML = ''; addSlotRow({}, false, false);
    openModal();
  });

  function addSlotRow(data = {}, isReadOnly = false, isNewlyAdded = false) {
    const wrapper = document.createElement('div');
    wrapper.className = 'slot-row' + (isReadOnly ? ' slot-readonly' : '');
    const readonlyAttr = isReadOnly ? 'readonly' : '';
    const disabledAttr = isReadOnly ? 'disabled' : '';
    const modeValue = (data.slot_mode || data.mode || '');
    const hiddenMode = isReadOnly ? `<input type="hidden" name="slot_mode[]" value="${modeValue}">` : '';
    const removeBtn = (!isReadOnly && isNewlyAdded) ? '<button type="button" class="btn btn-outline remove-slot-btn" aria-label="Remove time slot" title="Remove time slot">−</button>' : '';
    wrapper.innerHTML = `
      <div class="row-inner">
        ${ data.availability_id ? `<input type="hidden" name="availability_id[]" value="${data.availability_id}">` : `<input type="hidden" name="availability_id[]" value="">` }
        ${ hiddenMode }
        <label class="flex-1">Start <input type="time" name="time_start[]" class="time-start" required value="${data.time_start ?? ''}" ${readonlyAttr}></label>
        <label class="flex-1">End <input type="time" name="time_end[]" class="time-end" required value="${data.time_end ?? ''}" ${readonlyAttr}></label>
        <label class="width-120">Capacity <input type="number" name="max_capacity_slot[]" min="1" value="${data.max_capacity ?? 1}" class="slot-capacity" ${readonlyAttr}></label>
        <label class="width-120">Mode
          <select name="slot_mode[]" class="slot-mode" ${disabledAttr} required>
            <option value="" ${ modeValue === '' ? 'selected' : '' } ${isReadOnly ? '' : 'disabled'}>Select mode</option>
            <option value="face-to-face" ${ modeValue === 'face-to-face' ? 'selected' : '' }>Face-to-face</option>
            <option value="online" ${ modeValue === 'online' ? 'selected' : '' }>Online</option>
          </select>
        </label>
        <label class="width-160 slot-location-wrap">Location <input type="text" name="slot_location[]" class="slot-location" value="${data.slot_location ?? (data.location ?? '')}" ${readonlyAttr}></label>
        <input type="hidden" name="slot_meeting_link[]" class="slot-link" value="${data.slot_meeting_link ?? ''}">
        ${removeBtn}
      </div>
     `;
    slotsContainer.appendChild(wrapper);

    // toggle per-slot fields when mode changes
    const modeSelect = wrapper.querySelector('.slot-mode');
    const locWrap = wrapper.querySelector('.slot-location-wrap');
    const applyModeToggle = () => {
      if (!modeSelect) return;
      const v = (modeSelect.value || '').toString().toLowerCase();
      if (v === 'face-to-face') {
        if (locWrap) locWrap.style.display = 'block';
      } else {
        if (locWrap) locWrap.style.display = 'none';
      }
    };
    if (modeSelect) {
      modeSelect.addEventListener('change', applyModeToggle);
      // Ensure initial visibility respects the select's value (important when editing)
      applyModeToggle();
    }

    // real-time overlap check while adding/editing slots
    const startInput = wrapper.querySelector('input[name="time_start[]"]');
    const endInput = wrapper.querySelector('input[name="time_end[]"]');
    const onTimeChange = () => {
      const overlapCheck = checkForOverlappingSlots();
      if (overlapCheck.hasOverlap) {
        showSlotOverlapAlert(overlapCheck.message);
        applySlotConflictHighlights(overlapCheck.conflictIndexes || []);
      } else {
        hideSlotOverlapAlert();
        clearSlotConflictHighlights();
      }
    };
    if (startInput) startInput.addEventListener('change', onTimeChange);
    if (endInput) endInput.addEventListener('change', onTimeChange);

    const removeSlotBtn = wrapper.querySelector('.remove-slot-btn');
    if (removeSlotBtn) {
      removeSlotBtn.addEventListener('click', function () {
        const totalRows = slotsContainer.querySelectorAll('.slot-row').length;
        if (totalRows <= 1) {
          return;
        }
        wrapper.remove();
        const overlapCheck = checkForOverlappingSlots();
        if (overlapCheck.hasOverlap) {
          showSlotOverlapAlert(overlapCheck.message);
          applySlotConflictHighlights(overlapCheck.conflictIndexes || []);
        } else {
          hideSlotOverlapAlert();
          clearSlotConflictHighlights();
        }
      });
    }

  }

  if (slotsContainer.children.length === 0) addSlotRow({}, false, false);
  addSlotBtn.addEventListener('click', function(e){ addSlotRow({}, false, true); });

  // Function to check for overlapping time slots
  function checkForOverlappingSlots() {
    const rows = slotsContainer.querySelectorAll('.slot-row');
    const slots = [];

    rows.forEach((row, index) => {
      const startInput = row.querySelector('input[name="time_start[]"]');
      const endInput = row.querySelector('input[name="time_end[]"]');

      if (startInput && endInput && startInput.value && endInput.value) {
        slots.push({
          start: startInput.value,
          end: endInput.value,
          index: index,
          row: row
        });
      }
    });

    // Check for overlaps
    for (let i = 0; i < slots.length; i++) {
      for (let j = i + 1; j < slots.length; j++) {
        const slot1 = slots[i];
        const slot2 = slots[j];

        // Check if times overlap: start1 < end2 AND start2 < end1
        if (slot1.start < slot2.end && slot2.start < slot1.end) {
          return {
            hasOverlap: true,
            message: `This time slot overlaps with an existing slot (${slot1.start} - ${slot1.end}). Please select a different time range.`,
            conflictIndexes: [slot1.index, slot2.index]
          };
        }

        // Check if slots are identical
        if (slot1.start === slot2.start && slot1.end === slot2.end) {
          return {
            hasOverlap: true,
            message: `This time slot duplicates an existing slot (${slot1.start} - ${slot1.end}). Please select a different time range.`,
            conflictIndexes: [slot1.index, slot2.index]
          };
        }
      }
    }

    return { hasOverlap: false };
  }

  document.querySelectorAll('.btnEdit').forEach(btn => btn.addEventListener('click', function(){
    // data-s contains JSON array of slot objects for the selected date
    const slots = JSON.parse(this.getAttribute('data-s'));
    if (!Array.isArray(slots)) return;

    modalTitle.textContent = 'Add Time Slots';
    formAction.value = 'update';

    // Set date (all slots share same date) and lock the field without disabling submission
    const existing = slots[0].available_date || '';
    if (dateEl) {
      dateEl.value = existing || '';
      dateEl.readOnly = true; // Keep value submitted while preventing edits
    }

    // Clear slots and add one row per slot (pre-populated as read-only)
    slotsContainer.innerHTML = '';
    slots.forEach(s => {
      addSlotRow({
        availability_id: s.availability_id || '',
        time_start: s.time_start || '',
        time_end: s.time_end || '',
        max_capacity: s.max_capacity || 1,
        slot_mode: s.mode || '',
        slot_location: s.location || '',
        slot_meeting_link: s.meeting_link || ''
      }, true); // true = read-only for existing slots
    });
    hideSlotOverlapAlert();
    clearSlotConflictHighlights();
    // hide/show location/link according to each slot's mode (ensure edit rows render correctly)
    slotsContainer.querySelectorAll('.slot-row').forEach(function(w){
      const ms = w.querySelector('.slot-mode');
      const lw = w.querySelector('.slot-location-wrap');
      if (!ms) return;
      if ((ms.value || '').toString().toLowerCase() === 'online') {
        if (lw) lw.style.display = 'none';
      } else {
        if (lw) lw.style.display = 'block';
      }
    });
    openModal();
  }));

  // Cancel schedule button handlers
  document.addEventListener('click', function(e) {
    const btn = e.target.closest('.btnCancel');
    if (!btn) return;
    e.preventDefault();
    const availabilityId = btn.getAttribute('data-availability-id');
    const date = btn.getAttribute('data-date');

    // Client-side validation: prevent cancellation of schedules happening tomorrow or earlier
    const scheduleDate = new Date(date + 'T00:00:00');
    const tomorrow = new Date();
    tomorrow.setDate(tomorrow.getDate() + 1);
    tomorrow.setHours(0, 0, 0, 0);

    if (scheduleDate <= tomorrow) {
      alert('Cannot cancel schedules that are happening tomorrow or earlier. Please cancel at least 2 days in advance.');
      return;
    }

    openCancellationReason(availabilityId, date);
  });

  // Handler for disabled cancel buttons (tomorrow or earlier schedules)
  document.addEventListener('click', function(e) {
    const btn = e.target.closest('.btnCancelDisabled');
    if (!btn) return;
    e.preventDefault();
    e.stopPropagation();

    const date = btn.getAttribute('data-date');
    pendingRequestDate = date;
    const scheduleDate = new Date(date + 'T00:00:00');
    const dateStr = scheduleDate.toLocaleDateString('en-US', { year: 'numeric', month: 'long', day: 'numeric' });

    const message = 'The schedule on ' + dateStr + ' is happening tomorrow or earlier.\n\nSchedules must be cancelled at least 2 days in advance to give consultees enough time to adjust their plans.';
    showInfoModal('Cannot Cancel Schedule', message, true);
  });

  cancellationClose.addEventListener('click', closeCancellationReason);
  cancellationCancel.addEventListener('click', closeCancellationReason);
  cancellationReasonModal.addEventListener('click', function(e){ if (e.target === cancellationReasonModal) closeCancellationReason(); });

  cancellationReasonSelect.addEventListener('change', function(){
    const val = cancellationReasonSelect.value;
    if (reasonMode === 'category') {
      if (!val) return;
      setReasonOptions(val);
    } else if (reasonMode === 'reason' && val === '__back__') {
      setCategoryOptions();
      openReasonDropdown();
    }
  });

  if (cancellationProceed) {
    cancellationProceed.addEventListener('click', function(e) {
      e.preventDefault();
      e.stopPropagation();
      const reason = cancellationReasonSelect.value;
      if (reasonMode !== 'reason' || !reason || reason === '__back__') {
        alert('Please select a cancellation reason.');
        openReasonDropdown();
        return;
      }
      if (!pendingCancellationData) return;

      closeCancellationReason();
      const dateLabel = new Date(pendingCancellationData.date + 'T00:00:00').toLocaleDateString('en-US', { year: 'numeric', month: 'long', day: 'numeric' });
      const confirmMsg = `Are you sure you want to cancel the schedule on ${dateLabel}? All affected consultees will be notified via email and in-app notification.`;

      openConfirm(confirmMsg);
    });
  }

  document.addEventListener('keydown', function(e){ if (e.key === 'Escape') { if (cancellationReasonModal.classList.contains('open')) closeCancellationReason(); } });

  modalClose.addEventListener('click', closeModal);
  modalCancel.addEventListener('click', closeModal);
  modal.addEventListener('click', function(e){ if (e.target === modal) closeModal(); });
  document.addEventListener('keydown', function(e){ if (e.key === 'Escape') closeModal(); });

  form.addEventListener('submit', function (e) {
    // if already confirmed, allow submit
    if (form.dataset.confirmed === '1') {
      form.dataset.confirmed = '0';
      // ensure date field remains editable for new schedules
      if (dateEl) dateEl.readOnly = false;
      return;
    }
    e.preventDefault();
    // Client-side: prevent selecting Sunday
    const dateEl = document.getElementById('available_date');
    if (dateEl && dateEl.value) {
      const d = new Date(dateEl.value + 'T00:00:00');
      if (!isNaN(d.getTime()) && d.getDay() === 0) {
        showInfoModal('Invalid Date', 'Schedules cannot be created on Sundays. Please choose another date.');
        return;
      }
    }

    // Check for overlapping time slots
    const overlapCheck = checkForOverlappingSlots();
    if (overlapCheck.hasOverlap) {
      showSlotOverlapAlert(overlapCheck.message);
      applySlotConflictHighlights(overlapCheck.conflictIndexes || []);
      return;
    }

    hideSlotOverlapAlert();
    clearSlotConflictHighlights();

    const isUpdate = (formAction.value === 'update');
    const msg = isUpdate
      ? 'Save changes to these schedule(s)?'
      : 'Add these schedule(s)?';
    openConfirm(msg);
  });

  confirmYes.addEventListener('click', function(){
    // Check if this is a cancellation confirmation
    if (pendingCancellationData && pendingCancellationData.date) {
      const reason = cancellationReasonSelect.value;
      const cancelForm = document.createElement('form');
      cancelForm.method = 'POST';
      cancelForm.style.display = 'none';

      const actionInput = document.createElement('input');
      actionInput.type = 'hidden';
      actionInput.name = 'action';
      actionInput.value = 'cancel_with_reason';

      const dateInput = document.createElement('input');
      dateInput.type = 'hidden';
      dateInput.name = 'cancellation_date';
      dateInput.value = pendingCancellationData.date;

      const reasonInput = document.createElement('input');
      reasonInput.type = 'hidden';
      reasonInput.name = 'cancellation_reason';
      reasonInput.value = reason;

      cancelForm.appendChild(actionInput);
      cancelForm.appendChild(dateInput);
      cancelForm.appendChild(reasonInput);
      document.body.appendChild(cancelForm);

      closeConfirm();
      cancelForm.submit();
    } else {
      // mark confirmed and submit schedule form
      form.dataset.confirmed = '1';
      closeConfirm();
      // small timeout to allow modal to close visually before submit
      setTimeout(()=> form.submit(), 100);
    }
  });
  confirmNo.addEventListener('click', function(){
    closeConfirm();
  });
  // close confirm on Esc or click outside
  confirmModal.addEventListener('click', function(e){ if (e.target === confirmModal) closeConfirm(); });
  document.addEventListener('keydown', function(e){ if (e.key === 'Escape') { if (confirmModal.classList.contains('open')) closeConfirm(); } });

  // delegated click handler for row toggle (works even if rows are re-rendered)
  document.addEventListener('click', function(e) {
    const btn = e.target.closest('.row-toggle');
    if (!btn) return;
    e.preventDefault();
    const row = btn.closest('.date-row');
    if (!row) return;
    const expanded = row.querySelector('.slots-expanded, .slots-expanded-info');
    const collapsed = row.querySelector('.slots-collapsed, .slots-collapsed-info');
    if (!expanded || !collapsed) return;
    const isHidden = expanded.hasAttribute('hidden');
    if (isHidden) {
      expanded.removeAttribute('hidden');
      collapsed.setAttribute('aria-expanded', 'true');
      btn.setAttribute('aria-expanded', 'true');
      btn.title = 'Hide slots';
    } else {
      expanded.setAttribute('hidden', '');
      collapsed.setAttribute('aria-expanded', 'false');
      btn.setAttribute('aria-expanded', 'false');
      btn.title = 'Show slots';
    }
  });

  // keyboard support for toggle (Enter / Space)
  document.addEventListener('keydown', function(e) {
    if ((e.key === 'Enter' || e.key === ' ') && document.activeElement && document.activeElement.classList.contains('row-toggle')) {
      e.preventDefault();
      document.activeElement.click();
    }
  });

  // allow clicking the whole row to toggle expand/collapse (ignore interactive elements)
  document.addEventListener('click', function(e) {
    const row = e.target.closest('.date-row');
    if (!row) return;
    // if the click was on an interactive control, do nothing (buttons, links, inputs, forms)
    if (e.target.closest('button, a, input, select, textarea, form')) return;
    const toggle = row.querySelector('.row-toggle');
    if (!toggle) return;
    // simulate toggle click
    toggle.click();
  });

  /* --- NEW: Tab Switching Logic --- */
  const tabButtons = document.querySelectorAll('.tab-btn');
  const tabPanels = document.querySelectorAll('.tab-panel');

  tabButtons.forEach(button => {
    button.addEventListener('click', () => {
      const tabName = button.dataset.tab;

      // Deactivate all buttons and panels
      tabButtons.forEach(btn => btn.classList.remove('active'));
      tabPanels.forEach(panel => panel.classList.remove('active'));

      // Activate the clicked button and corresponding panel
      button.classList.add('active');
      document.getElementById(tabName + '-panel').classList.add('active');
    });
  });
  /* --- END: Tab Switching Logic --- */

  /* --- NEW: Table Search and Sort Logic --- */
  function initializeTableControls(panelId, defaultSort = 'asc') {
    const panel = document.getElementById(panelId);
    if (!panel) return;

    const searchInput = panel.querySelector('.table-search');
    const sortSelect = panel.querySelector('.table-sort');
    const tableBody = panel.querySelector('.schedules-table tbody');

    if (!searchInput || !sortSelect || !tableBody) return;

    // --- Sort Function ---
    const sortRows = () => {
      const direction = sortSelect.value;
      const rows = Array.from(tableBody.querySelectorAll('tr.date-row'));

      rows.sort((a, b) => {
        const dateA = new Date(a.dataset.date);
        const dateB = new Date(b.dataset.date);
        if (direction === 'asc') {
          return dateA - dateB;
        } else {
          return dateB - dateA;
        }
      });

      // Re-append sorted rows
      rows.forEach(row => tableBody.appendChild(row));
    };

    // --- Search Function ---
    const filterRows = () => {
      const searchTerm = searchInput.value.toLowerCase();
      const rows = tableBody.querySelectorAll('tr.date-row');

      rows.forEach(row => {
        const rowText = row.textContent.toLowerCase();
        const matches = rowText.includes(searchTerm);
        row.style.display = matches ? '' : 'none';
      });
    };

    // --- Event Listeners ---
    searchInput.addEventListener('input', filterRows);
    sortSelect.addEventListener('change', sortRows);

    // Set initial sort order from default
    sortSelect.value = defaultSort;
  }

  // Initialize controls for both tables
  initializeTableControls('upcoming-panel', 'asc'); // Upcoming defaults to oldest first
  initializeTableControls('history-panel', 'desc'); // History defaults to newest first
  /* --- END: Table Search and Sort Logic --- */

  // date input and tomorrow's min (disable past dates and today)
  const dateEl = document.getElementById('available_date');
  const tomorrow = new Date();
  tomorrow.setDate(tomorrow.getDate() + 1);
  const tomorrowStr = tomorrow.toISOString().slice(0,10); // YYYY-MM-DD
  if (dateEl) {
    // set min to tomorrow so same-day scheduling is not allowed
    dateEl.min = tomorrowStr;
  }

})();
</script>

</body>
</html>
