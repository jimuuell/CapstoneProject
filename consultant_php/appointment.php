<?php
session_start();
require_once __DIR__ . '/../includes/connection.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../mailer.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}
$user_id = (int)$_SESSION['user_id'];
$filterConsultee = (int)($_GET['consultee_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json; charset=utf-8');
    $action = $_POST['action'];

    if ($action === 'check_pending_appointment_request') {
      $appointment_id = (int)($_POST['appointment_id'] ?? 0);
      if (!$appointment_id) {
        echo json_encode(['success' => false, 'has_pending' => false]);
        exit;
      }

      $checkStmt = $conn->prepare("SELECT id FROM appointment_cancellation_requests WHERE appointment_id = ? AND status = 'pending' LIMIT 1");
      if ($checkStmt) {
        $checkStmt->bind_param('i', $appointment_id);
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

    if ($action === 'check_booking_conflict') {
      $availability_id = (int)($_POST['availability_id'] ?? 0);
      if ($availability_id <= 0) {
        echo json_encode(['success' => false, 'conflict' => false, 'message' => 'Invalid time slot selected.']);
        exit;
      }

      $slotStmt = $conn->prepare("SELECT availability_id, available_date, time_start, time_end FROM availability WHERE availability_id = ? AND is_active = 1 LIMIT 1");
      if (!$slotStmt) {
        echo json_encode(['success' => false, 'conflict' => false, 'message' => 'Unable to validate selected slot.']);
        exit;
      }
      $slotStmt->bind_param('i', $availability_id);
      $slotStmt->execute();
      $slot = $slotStmt->get_result()->fetch_assoc();
      $slotStmt->close();

      if (!$slot) {
        echo json_encode(['success' => false, 'conflict' => false, 'message' => 'Selected time slot is no longer available.']);
        exit;
      }

      $slotDate = (string)($slot['available_date'] ?? '');
      $slotStart = (string)($slot['time_start'] ?? '');
      $slotEnd = (string)($slot['time_end'] ?? '');
      if ($slotEnd === '') $slotEnd = $slotStart;

      $ownScheduleConflict = $conn->prepare("SELECT 1
                                            FROM availability own_av
                                            WHERE own_av.consultant_id = ?
                                              AND own_av.is_active = 1
                                              AND own_av.available_date = ?
                                              AND own_av.availability_id != ?
                                              AND own_av.time_start < ?
                                              AND COALESCE(own_av.time_end, own_av.time_start) > ?
                                            LIMIT 1");
      if (!$ownScheduleConflict) {
        echo json_encode(['success' => false, 'conflict' => false, 'message' => 'Unable to check your own schedule.']);
        exit;
      }
      $ownScheduleConflict->bind_param('isiss', $user_id, $slotDate, $availability_id, $slotEnd, $slotStart);
      $ownScheduleConflict->execute();
      $ownScheduleConflict->store_result();
      $hasOwnScheduleConflict = $ownScheduleConflict->num_rows > 0;
      $ownScheduleConflict->close();

      if ($hasOwnScheduleConflict) {
        echo json_encode([
          'success' => true,
          'conflict' => true,
          'message' => 'You cannot book this appointment because it conflicts with your own schedule at that date/time.'
        ]);
        exit;
      }

      $ownAppointmentConflict = $conn->prepare("SELECT 1
                                               FROM appointments a2
                                               JOIN availability av2 ON av2.availability_id = a2.availability_id
                                               WHERE a2.consultee_id = ?
                                                 AND a2.status != 'cancelled'
                                                 AND av2.available_date = ?
                                                 AND a2.availability_id != ?
                                                 AND av2.time_start < ?
                                                 AND COALESCE(av2.time_end, av2.time_start) > ?
                                               LIMIT 1");
      if (!$ownAppointmentConflict) {
        echo json_encode(['success' => false, 'conflict' => false, 'message' => 'Unable to check your existing appointments.']);
        exit;
      }
      $ownAppointmentConflict->bind_param('isiss', $user_id, $slotDate, $availability_id, $slotEnd, $slotStart);
      $ownAppointmentConflict->execute();
      $ownAppointmentConflict->store_result();
      $hasOwnAppointmentConflict = $ownAppointmentConflict->num_rows > 0;
      $ownAppointmentConflict->close();

      if ($hasOwnAppointmentConflict) {
        echo json_encode([
          'success' => true,
          'conflict' => true,
          'message' => 'You already have another appointment that overlaps with this date/time.'
        ]);
        exit;
      }

      echo json_encode(['success' => true, 'conflict' => false]);
      exit;
    }

    if ($action === 'submit_feedback') {
      $appointment_id = (int)($_POST['appointment_id'] ?? 0);
      $feedback = trim((string)($_POST['feedback'] ?? ''));

      if ($appointment_id <= 0 || $feedback === '') {
        echo json_encode(['success' => false, 'message' => 'Invalid input.']);
        exit;
      }

      $stmt = $conn->prepare("SELECT a.appointment_id
                              FROM appointments a
                              JOIN availability av ON a.availability_id = av.availability_id
                              WHERE a.appointment_id = ?
                                AND a.consultee_id = ?
                                AND (
                                  a.status = 'done'
                                  OR CAST(CONCAT(av.available_date, ' ', COALESCE(av.time_end, av.time_start)) AS DATETIME) <= NOW()
                                )
                              LIMIT 1");
      if (!$stmt) {
        echo json_encode(['success' => false, 'message' => 'Server error.']);
        exit;
      }

      $stmt->bind_param('ii', $appointment_id, $user_id);
      $stmt->execute();
      $res = $stmt->get_result();
      if (!$res || $res->num_rows === 0) {
        $stmt->close();
        echo json_encode(['success' => false, 'message' => 'Appointment not found or not eligible for feedback.']);
        exit;
      }
      $stmt->close();

      $upd = $conn->prepare("UPDATE appointments SET feedback = ? WHERE appointment_id = ?");
      if (!$upd) {
        echo json_encode(['success' => false, 'message' => 'Server error.']);
        exit;
      }
      $upd->bind_param('si', $feedback, $appointment_id);
      $ok = $upd->execute();
      $upd->close();

      echo json_encode(['success' => (bool)$ok, 'message' => $ok ? 'Feedback submitted' : 'Failed to save feedback.']);
      exit;
    }

    if ($action === 'submit_appointment_cancellation_request') {
      $appointment_id = (int)($_POST['appointment_id'] ?? 0);
      $appointment_date = trim($_POST['appointment_date'] ?? '');
      $brief_reason = trim($_POST['brief_reason'] ?? '');
      $detailed_explanation = trim($_POST['detailed_explanation'] ?? '');

      if (!$appointment_id || !$brief_reason || !$detailed_explanation) {
        echo json_encode(['success' => false, 'message' => 'Missing required fields.']);
        exit;
      }

      $checkStmt = $conn->prepare("SELECT av.available_date FROM appointments a JOIN availability av ON a.availability_id = av.availability_id WHERE a.appointment_id = ? AND av.consultant_id = ? LIMIT 1");
      if (!$checkStmt) {
        echo json_encode(['success' => false, 'message' => 'Server error.']);
        exit;
      }
      $checkStmt->bind_param('ii', $appointment_id, $user_id);
      $checkStmt->execute();
      $checkRes = $checkStmt->get_result();
      $checkRow = $checkRes ? $checkRes->fetch_assoc() : null;
      $checkStmt->close();
      if (!$checkRow) {
        echo json_encode(['success' => false, 'message' => 'Appointment not found.']);
        exit;
      }

      $appointment_date = $checkRow['available_date'] ?? $appointment_date;
      if (!$appointment_date) {
        echo json_encode(['success' => false, 'message' => 'Invalid appointment date.']);
        exit;
      }

      // Check if there's already a pending request for this appointment
      $dupCheck = $conn->prepare("SELECT id FROM appointment_cancellation_requests WHERE appointment_id = ? AND status = 'pending' LIMIT 1");
      if ($dupCheck) {
        $dupCheck->bind_param('i', $appointment_id);
        $dupCheck->execute();
        $dupResult = $dupCheck->get_result();
        if ($dupResult && $dupResult->num_rows > 0) {
          $dupCheck->close();
          echo json_encode(['success' => false, 'message' => 'You already have a pending cancellation request for this appointment.']);
          exit;
        }
        $dupCheck->close();
      }

      // Create table if not exists
      $conn->query("CREATE TABLE IF NOT EXISTS appointment_cancellation_requests (
        id INT AUTO_INCREMENT PRIMARY KEY,
        consultant_id INT NOT NULL,
        appointment_id INT NOT NULL,
        appointment_date DATE NOT NULL,
        brief_reason VARCHAR(255) NOT NULL,
        detailed_explanation TEXT,
        status ENUM('pending','approved','rejected') DEFAULT 'pending',
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        KEY idx_consultant (consultant_id),
        KEY idx_appointment (appointment_id),
        KEY idx_date (appointment_date)
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

      $colCheck = $conn->query("SHOW COLUMNS FROM appointment_cancellation_requests LIKE 'appointment_id'");
      if ($colCheck && $colCheck->num_rows === 0) {
        $conn->query("ALTER TABLE appointment_cancellation_requests ADD COLUMN appointment_id INT NOT NULL AFTER consultant_id, ADD KEY idx_appointment (appointment_id)");
      }

      $stmt = $conn->prepare("INSERT INTO appointment_cancellation_requests (consultant_id, appointment_id, appointment_date, brief_reason, detailed_explanation) VALUES (?, ?, ?, ?, ?)");
        if (!$stmt) {
            echo json_encode(['success' => false, 'message' => 'Server error.']);
            exit;
        }

      $stmt->bind_param('iisss', $user_id, $appointment_id, $appointment_date, $brief_reason, $detailed_explanation);
        $ok = $stmt->execute();
        $stmt->close();

        if ($ok) {
            echo json_encode(['success' => true, 'message' => 'Request submitted successfully.']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to submit request.']);
        }
        exit;
    }
    if ($action === 'cancel_appointment') {
        $appointment_id = (int)($_POST['appointment_id'] ?? 0);
        $reason = trim($_POST['reason'] ?? '');
        if (!$appointment_id || $reason === '') {
            echo json_encode(['success' => false, 'message' => 'Invalid input.']);
            exit;
        }
        // Verify this appointment belongs to the logged-in consultant
        $stmt = $conn->prepare("SELECT a.appointment_id FROM appointments a JOIN availability av ON a.availability_id = av.availability_id WHERE a.appointment_id = ? AND av.consultant_id = ? LIMIT 1");
        $stmt->bind_param('ii', $appointment_id, $user_id);
        $stmt->execute();
        $res = $stmt->get_result();
        if (!$res || $res->num_rows === 0) {
            echo json_encode(['success' => false, 'message' => 'Appointment not found.']);
            exit;
        }
        $stmt->close();

        // ENFORCE 2-DAY RULE: consult cancellations must be at least 2 days (48 hours) before appointment
        $stmt2 = $conn->prepare("SELECT av.available_date, av.time_start FROM appointments a JOIN availability av ON a.availability_id = av.availability_id WHERE a.appointment_id = ? LIMIT 1");
        if ($stmt2) {
          $stmt2->bind_param('i', $appointment_id);
          $stmt2->execute();
          $info = $stmt2->get_result()->fetch_assoc();
          $stmt2->close();
          $scheduled_date = $info['available_date'] ?? null;
          $time_start = $info['time_start'] ?? null;
          if (!empty($scheduled_date) && !empty($time_start)) {
            $dt = DateTime::createFromFormat('Y-m-d H:i:s', $scheduled_date . ' ' . $time_start);
            if ($dt === false) $dt = DateTime::createFromFormat('Y-m-d H:i', $scheduled_date . ' ' . $time_start);
            if ($dt !== false) {
              $today = new DateTime('now');
              $tomorrow = new DateTime('tomorrow');
              // If appointment is tomorrow or earlier, prevent cancellation
              if ($dt < $tomorrow) {
                echo json_encode(['success' => false, 'message' => 'Appointment is too close. Cancellations must be made at least 2 days in advance.', 'is_too_close' => true]);
                exit;
              }
            }
          }
        }

        // Update status to cancelled with reason
        $stmt = $conn->prepare("UPDATE appointments SET status = 'cancelled', reason_for_cancellation = ? WHERE appointment_id = ?");
        $stmt->bind_param('si', $reason, $appointment_id);
        $ok = $stmt->execute();
        $stmt->close();
        // Try to email the consultee about the cancellation (best-effort)
        if ($ok) {
            // Log action
            $conn->query("CREATE TABLE IF NOT EXISTS consultant_actions (
              id INT AUTO_INCREMENT PRIMARY KEY,
              consultant_id INT NOT NULL,
              action_type VARCHAR(64) NOT NULL,
              appointment_id INT NULL,
              details TEXT NULL,
              created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
              KEY idx_consultant (consultant_id),
              KEY idx_type (action_type)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            $logStmt = $conn->prepare("INSERT INTO consultant_actions (consultant_id, action_type, appointment_id, details) VALUES (?, 'cancel_appointment', ?, ?)");
            if ($logStmt) { $logStmt->bind_param('iis', $user_id, $appointment_id, $reason); $logStmt->execute(); $logStmt->close(); }

            $email = null; $name = null; $svc = null; $dt = null; $t1 = null; $t2 = null;
            $stmt = $conn->prepare("SELECT u.email, CONCAT(u.first_name,' ',u.last_name) AS name,
                                            s.offer_name,
                                            av.available_date, av.time_start, av.time_end
                                     FROM appointments a
                                     JOIN users u ON u.user_id = a.consultee_id
                                     LEFT JOIN services s ON s.offer_id = a.offer_id
                                     JOIN availability av ON av.availability_id = a.availability_id
                                     WHERE a.appointment_id = ? LIMIT 1");
            if ($stmt) {
                $stmt->bind_param('i', $appointment_id);
                $stmt->execute();
                $info = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if ($info) {
                    $email = $info['email'] ?? null;
                    $name = $info['name'] ?? 'Consultee';
                    $svc = $info['offer_name'] ?? 'Service';
                    $dt = $info['available_date'] ?? '';
                    $t1 = $info['time_start'] ?? '';
                    $t2 = $info['time_end'] ?? '';
                }
            }
            if (!empty($email)) {
                $time12a = $t1 ? (DateTime::createFromFormat('H:i:s', $t1) ?: DateTime::createFromFormat('H:i', $t1)) : null;
                $time12b = $t2 ? (DateTime::createFromFormat('H:i:s', $t2) ?: DateTime::createFromFormat('H:i', $t2)) : null;
                $ta = $time12a ? $time12a->format('g:i A') : $t1;
                $tb = $time12b ? $time12b->format('g:i A') : $t2;

                // Get consultant name
                $consultantName = 'Your Consultant';
                $consultantStmt = $conn->prepare("SELECT first_name, last_name FROM users WHERE user_id = ?");
                if ($consultantStmt) {
                    $consultantStmt->bind_param("i", $user_id);
                    $consultantStmt->execute();
                    $consultantResult = $consultantStmt->get_result();
                    $consultantData = $consultantResult->fetch_assoc() ?: ['first_name' => 'Your', 'last_name' => 'Consultant'];
                    $consultantStmt->close();
                    $consultantName = trim($consultantData['first_name'] . ' ' . $consultantData['last_name']) ?: 'Your Consultant';
                }

                $appointmentDate = date('F j, Y', strtotime($dt));
                $appointmentTime = $ta . ' - ' . $tb;

                $subject = 'Appointment Cancellation Notice';
                $body = "
                    <h2>Appointment Cancellation</h2>
                    <p>Dear {$name},</p>
                    <p>We regret to inform you that your appointment with <strong>{$consultantName}</strong> has been cancelled.</p>
                    <p>
                        <strong>Appointment Details:</strong><br>
                        Date: {$appointmentDate}<br>
                        Time: {$appointmentTime}
                    </p>
                    <p>
                        <strong>Reason for cancellation:</strong><br>
                        {$reason}
                    </p>
                    <p>If you would like to reschedule your appointment, please click the link below:</p>
                    <p>
                        <a href='" . ((isset($_SERVER['HTTPS']) ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . '/CapstoneProject/consultee_php/setappointment.php') . "'
                           style='background-color: #007bff; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px; display: inline-block;'>
                            Schedule New Appointment
                        </a>
                    </p>
                    <p>Best regards,<br>BPC Link Team</p>
                ";
                @sendVerificationEmail($email, $subject, $body);
        // Notify consultee via in-app notification as well
        require_once __DIR__ . '/../includes/notifications.php';
        // fetch consultee id safely
        $consulteeId = null;
        $q = $conn->prepare("SELECT consultee_id FROM appointments WHERE appointment_id = ? LIMIT 1");
        if ($q) { $q->bind_param('i', $appointment_id); $q->execute(); $tmp = $q->get_result()->fetch_assoc(); if ($tmp) $consulteeId = (int)$tmp['consultee_id']; $q->close(); }
        if ($consulteeId) {
          $notifBody = 'Your appointment for ' . ($svc ?? '') . ' on ' . ($dt ?? '') . ' was cancelled. Reason: ' . $reason;
          // use a type that contains 'cancel' so the notification bell's Cancelled tab will include it
          notify_user($conn, $consulteeId, $user_id, 'appointment_cancelled', 'Your appointment was cancelled', $notifBody, '../consultee_php/my_appointments.php', ['appointment_id' => $appointment_id]);
        }
            }
        }
        echo json_encode(['success' => (bool)$ok]);
        exit;
    }
  if ($action === 'propose_reschedule') {
    $appointment_id = (int)($_POST['appointment_id'] ?? 0);
    $new_availability_id = (int)($_POST['new_availability_id'] ?? 0);
    $reason = trim($_POST['reason'] ?? '');

    if (!$appointment_id || !$new_availability_id) {
      echo json_encode(['success' => false, 'message' => 'Missing input']);
      exit;
    }

    $stmt = $conn->prepare("SELECT a.appointment_id, a.consultee_id, av.consultant_id FROM appointments a JOIN availability av ON a.availability_id = av.availability_id WHERE a.appointment_id = ? AND av.consultant_id = ? LIMIT 1");
    if (!$stmt) { echo json_encode(['success' => false, 'message' => 'Server error']); exit; }
    $stmt->bind_param('ii', $appointment_id, $user_id);
    $stmt->execute();
    $info = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$info) { echo json_encode(['success' => false, 'message' => 'Appointment not found']); exit; }

    $consultee_id = (int)$info['consultee_id'];

    $stmt2 = $conn->prepare("SELECT available_date, time_start, time_end FROM availability WHERE availability_id = ? AND consultant_id = ? LIMIT 1");
    if (!$stmt2) { echo json_encode(['success' => false, 'message' => 'Server error']); exit; }
    $stmt2->bind_param('ii', $new_availability_id, $user_id);
    $stmt2->execute();
    $newSlot = $stmt2->get_result()->fetch_assoc();
    $stmt2->close();
    if (!$newSlot) { echo json_encode(['success' => false, 'message' => 'Invalid schedule selected']); exit; }

    $conn->query("CREATE TABLE IF NOT EXISTS reschedule_requests (
      id INT AUTO_INCREMENT PRIMARY KEY,
      appointment_id INT NOT NULL,
      proposer_id INT NOT NULL,
      proposed_date DATE NOT NULL,
      proposed_time_start TIME NOT NULL,
      proposed_time_end TIME DEFAULT NULL,
      reason TEXT DEFAULT NULL,
      status ENUM('pending','accepted','rejected') DEFAULT 'pending',
      created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
      updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $ins = $conn->prepare("INSERT INTO reschedule_requests (appointment_id, proposer_id, proposed_date, proposed_time_start, proposed_time_end, reason) VALUES (?,?,?,?,?,?)");
    if (!$ins) { echo json_encode(['success' => false, 'message' => 'Server error insert']); exit; }
    $ins->bind_param('isssss', $appointment_id, $user_id, $newSlot['available_date'], $newSlot['time_start'], $newSlot['time_end'], $reason);
    $ok = $ins->execute();
    $reqId = $ins->insert_id;
    $ins->close();

    if ($ok) {
      require_once __DIR__ . '/../includes/notifications.php';
      $title = 'Reschedule proposal from your consultant';
      $body = 'Your consultant proposed a new date/time for your appointment. Click to review.';
      $url = '../consultee_php/reschedule_requests.php';
      notify_user($conn, $consultee_id, $user_id, 'reschedule_proposed', $title, $body, $url, ['request_id' => $reqId]);
    }

    echo json_encode(['success' => (bool)$ok, 'request_id' => $reqId]);
    exit;
  }
  if ($action === 'get_available_schedules') {
    $appointment_id = (int)($_POST['appointment_id'] ?? 0);
    $stmt = $conn->prepare("SELECT a.availability_id AS current_availability_id FROM appointments a WHERE a.appointment_id = ? LIMIT 1");
    if (!$stmt) { echo json_encode(['success' => false, 'schedules' => []]); exit; }
    $stmt->bind_param('i', $appointment_id);
    $stmt->execute();
    $currentAppt = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    $currentAvailId = $currentAppt ? (int)$currentAppt['current_availability_id'] : 0;

    $schedules = [];
    $stmt = $conn->prepare("SELECT av.availability_id, av.available_date, av.time_start, av.time_end, av.mode, av.location, av.meeting_link FROM availability av WHERE av.consultant_id = ? AND av.available_date >= CURDATE() AND av.availability_id != ? ORDER BY av.available_date ASC, av.time_start ASC");
    if ($stmt) {
      $stmt->bind_param('ii', $user_id, $currentAvailId);
      $stmt->execute();
      $res = $stmt->get_result();
      while ($row = $res->fetch_assoc()) {
        $schedules[] = $row;
      }
      $stmt->close();
    }
    echo json_encode(['success' => true, 'schedules' => $schedules]);
    exit;
  }
  if ($action === 'book_my_appointment') {
    $consultee_id = $user_id;
    $availability_id = (int)($_POST['availability_id'] ?? 0);
    $selected_consultant_id = (int)($_POST['consultant_id'] ?? 0);
    $service_choice = trim((string)($_POST['service_choice'] ?? ''));

    $offer_id = null;
    $custom_service = null;
    if ($service_choice === 'other') {
      $custom_service = trim((string)($_POST['custom_service_text'] ?? ''));
    } elseif (ctype_digit($service_choice)) {
      $offer_id = (int)$service_choice;
    }

    $errors = [];

    // Hosted databases may enforce appointments.consultee_id -> consultees.consultee_id
    // while consultant accounts do not always have a consultees row yet.
    $hasConsulteeRow = false;
    $consulteeCheck = $conn->prepare("SELECT 1 FROM consultees WHERE consultee_id = ? LIMIT 1");
    if (!$consulteeCheck) {
      $errors[] = 'Database error while validating your account profile.';
    } else {
      $consulteeCheck->bind_param('i', $consultee_id);
      $consulteeCheck->execute();
      $consulteeCheck->store_result();
      $hasConsulteeRow = ($consulteeCheck->num_rows > 0);
      $consulteeCheck->close();

      if (!$hasConsulteeRow) {
        $defaultPosition = 'Consultant';
        $ensureConsultee = $conn->prepare("INSERT INTO consultees (consultee_id, position) VALUES (?, ?)");
        if (!$ensureConsultee) {
          $errors[] = 'Database error while preparing your account profile.';
        } else {
          $ensureConsultee->bind_param('is', $consultee_id, $defaultPosition);
          if (!$ensureConsultee->execute()) {
            $errors[] = 'Unable to complete your profile for booking. Please contact support.';
          }
          $ensureConsultee->close();
        }
      }
    }

    if ($availability_id <= 0) {
      $errors[] = 'Please select a time slot.';
    }
    if (is_null($offer_id) && ($custom_service === null || $custom_service === '')) {
      $errors[] = 'Please select a service or specify a custom one.';
    }

    $availability = null;
    if (empty($errors)) {
      $checkAvailability = $conn->prepare("SELECT availability_id, consultant_id, available_date, time_start, time_end, max_capacity FROM availability WHERE availability_id = ? AND is_active = 1 LIMIT 1");
      if (!$checkAvailability) {
        $errors[] = 'Database error while validating schedule.';
      } else {
        $checkAvailability->bind_param('i', $availability_id);
        $checkAvailability->execute();
        $availability = $checkAvailability->get_result()->fetch_assoc();
        $checkAvailability->close();
        if (!$availability) {
          $errors[] = 'Selected time slot is no longer available.';
        }
      }
    }

    if (empty($errors) && $availability) {
      $slotConsultantId = (int)($availability['consultant_id'] ?? 0);
      if ($selected_consultant_id > 0 && $slotConsultantId !== $selected_consultant_id) {
        $errors[] = 'Selected time slot does not match the chosen consultant.';
      }
      if ($slotConsultantId === $consultee_id) {
        $errors[] = 'You cannot book an appointment with yourself.';
      }
    }

    if (empty($errors) && $availability) {
      $slotDate = (string)($availability['available_date'] ?? '');
      if ($slotDate !== '' && (int)date('w', strtotime($slotDate)) === 0) {
        $errors[] = 'Bookings are not allowed on Sundays. Please choose another date.';
      }
    }

    if (empty($errors) && $availability) {
      $slotDate = (string)($availability['available_date'] ?? '');
      $slotStart = (string)($availability['time_start'] ?? '');
      $slotEnd = (string)($availability['time_end'] ?? '');
      if ($slotEnd === '') $slotEnd = $slotStart;

      // Restrict booking when it overlaps with the user's own active consultant schedule.
      $ownScheduleConflict = $conn->prepare("SELECT 1
                                            FROM availability own_av
                                            WHERE own_av.consultant_id = ?
                                              AND own_av.is_active = 1
                                              AND own_av.available_date = ?
                                              AND own_av.availability_id != ?
                                              AND own_av.time_start < ?
                                              AND COALESCE(own_av.time_end, own_av.time_start) > ?
                                            LIMIT 1");
      if (!$ownScheduleConflict) {
        $errors[] = 'Database error while checking your own schedule.';
      } else {
        $ownScheduleConflict->bind_param('isiss', $consultee_id, $slotDate, $availability_id, $slotEnd, $slotStart);
        $ownScheduleConflict->execute();
        $ownScheduleConflict->store_result();
        if ($ownScheduleConflict->num_rows > 0) {
          $errors[] = 'You cannot book this appointment because it conflicts with your own schedule at that date/time.';
        }
        $ownScheduleConflict->close();
      }
    }

    if (empty($errors) && $availability) {
      $slotDate = (string)($availability['available_date'] ?? '');
      $slotStart = (string)($availability['time_start'] ?? '');
      $slotEnd = (string)($availability['time_end'] ?? '');
      if ($slotEnd === '') $slotEnd = $slotStart;

      // Also block overlaps with the user's other active appointments.
      $ownAppointmentConflict = $conn->prepare("SELECT 1
                                               FROM appointments a2
                                               JOIN availability av2 ON av2.availability_id = a2.availability_id
                                               WHERE a2.consultee_id = ?
                                                 AND a2.status != 'cancelled'
                                                 AND av2.available_date = ?
                                                 AND a2.availability_id != ?
                                                 AND av2.time_start < ?
                                                 AND COALESCE(av2.time_end, av2.time_start) > ?
                                               LIMIT 1");
      if (!$ownAppointmentConflict) {
        $errors[] = 'Database error while checking your existing appointments.';
      } else {
        $ownAppointmentConflict->bind_param('isiss', $consultee_id, $slotDate, $availability_id, $slotEnd, $slotStart);
        $ownAppointmentConflict->execute();
        $ownAppointmentConflict->store_result();
        if ($ownAppointmentConflict->num_rows > 0) {
          $errors[] = 'You already have another appointment that overlaps with this date/time.';
        }
        $ownAppointmentConflict->close();
      }
    }

    if (empty($errors) && $availability && !is_null($offer_id)) {
      $slotConsultantId = (int)$availability['consultant_id'];
      $svcCheck = $conn->prepare("SELECT 1 FROM consultant_services WHERE consultant_id = ? AND offer_id = ? LIMIT 1");
      if (!$svcCheck) {
        $errors[] = 'Database error while validating service.';
      } else {
        $svcCheck->bind_param('ii', $slotConsultantId, $offer_id);
        $svcCheck->execute();
        $svcCheck->store_result();
        if ($svcCheck->num_rows === 0) {
          $errors[] = 'Selected service is not offered by the consultant.';
        }
        $svcCheck->close();
      }
    }

    if (empty($errors)) {
      $double = $conn->prepare("SELECT 1 FROM appointments WHERE availability_id = ? AND consultee_id = ? AND status != 'cancelled' LIMIT 1");
      if (!$double) {
        $errors[] = 'Database error during validation.';
      } else {
        $double->bind_param('ii', $availability_id, $consultee_id);
        $double->execute();
        $double->store_result();
        if ($double->num_rows > 0) {
          $errors[] = 'You already booked this time slot.';
        }
        $double->close();
      }
    }

    if (empty($errors)) {
      $capacity = $conn->prepare("SELECT COUNT(*) AS booked_count FROM appointments WHERE availability_id = ? AND status != 'cancelled'");
      if (!$capacity) {
        $errors[] = 'Database error during capacity check.';
      } else {
        $capacity->bind_param('i', $availability_id);
        $capacity->execute();
        $resCap = $capacity->get_result()->fetch_assoc();
        $capacity->close();
        $booked = (int)($resCap['booked_count'] ?? 0);
        $maxCapacity = (int)($availability['max_capacity'] ?? 0);
        if ($maxCapacity > 0 && $booked >= $maxCapacity) {
          $errors[] = 'Selected time slot is fully booked.';
        }
      }
    }

    if (!empty($errors)) {
      echo json_encode(['success' => false, 'message' => $errors[0]]);
      exit;
    }

    $appointment_id = null;
    $queue_number = 1;
    if ($conn->begin_transaction()) {
      try {
        $stmtMax = $conn->prepare("SELECT COALESCE(MAX(queue_number),0) AS maxq FROM appointments WHERE availability_id = ? AND status != 'cancelled' FOR UPDATE");
        if ($stmtMax) {
          $stmtMax->bind_param('i', $availability_id);
          $stmtMax->execute();
          $stmtMax->bind_result($maxq);
          $stmtMax->fetch();
          $stmtMax->close();
          $queue_number = (int)$maxq + 1;
        }

        $resolvedOfferId = $offer_id;
        $offerIdAllowsNull = true;

        $offerColRes = $conn->query("SHOW COLUMNS FROM appointments LIKE 'offer_id'");
        if ($offerColRes && ($offerCol = $offerColRes->fetch_assoc())) {
          $offerIdAllowsNull = strtoupper((string)($offerCol['Null'] ?? 'YES')) === 'YES';
        }

        if ($resolvedOfferId === null && !$offerIdAllowsNull) {
          $fallbackOtherServiceId = 0;
          $otherSvcStmt = $conn->prepare("SELECT offer_id FROM services WHERE LOWER(offer_name) = 'other' OR LOWER(offer_name) LIKE 'other%' LIMIT 1");
          if ($otherSvcStmt) {
            $otherSvcStmt->execute();
            $otherSvcRow = $otherSvcStmt->get_result()->fetch_assoc();
            $otherSvcStmt->close();
            if ($otherSvcRow) {
              $fallbackOtherServiceId = (int)($otherSvcRow['offer_id'] ?? 0);
            }
          }

          if ($fallbackOtherServiceId > 0) {
            $resolvedOfferId = $fallbackOtherServiceId;
          } else {
            throw new Exception('Custom service booking is unavailable right now. Please choose a listed service.');
          }
        }

        if ($resolvedOfferId === null) {
          $ins = $conn->prepare("INSERT INTO appointments (availability_id, consultee_id, offer_id, custom_service_name, queue_number, status) VALUES (?, ?, NULL, ?, ?, 'approved')");
          if (!$ins) {
            throw new Exception('Database error while creating appointment: ' . $conn->error);
          }

          $ins->bind_param('iisi', $availability_id, $consultee_id, $custom_service, $queue_number);
        } else {
          $ins = $conn->prepare("INSERT INTO appointments (availability_id, consultee_id, offer_id, custom_service_name, queue_number, status) VALUES (?, ?, ?, ?, ?, 'approved')");
          if (!$ins) {
            throw new Exception('Database error while creating appointment: ' . $conn->error);
          }

          $ins->bind_param('iiisi', $availability_id, $consultee_id, $resolvedOfferId, $custom_service, $queue_number);
        }

        $executed = $ins->execute();
        $insertErr = $ins->error;
        $insertErrNo = (int)$ins->errno;
        $appointment_id = (int)$ins->insert_id;
        $ins->close();

        if (!$executed) {
          $needsManualAppointmentId = ($insertErrNo === 1364 && stripos($insertErr, 'appointment_id') !== false);

          if ($needsManualAppointmentId) {
            $nextId = 1;
            $nextIdRes = $conn->query("SELECT COALESCE(MAX(appointment_id), 0) + 1 AS next_id FROM appointments FOR UPDATE");
            if ($nextIdRes) {
              $nextIdRow = $nextIdRes->fetch_assoc();
              $nextId = (int)($nextIdRow['next_id'] ?? 1);
            }

            if ($resolvedOfferId === null) {
              $retry = $conn->prepare("INSERT INTO appointments (appointment_id, availability_id, consultee_id, offer_id, custom_service_name, queue_number, status) VALUES (?, ?, ?, NULL, ?, ?, 'approved')");
              if (!$retry) {
                throw new Exception('Database retry failed: ' . $conn->error);
              }
              $retry->bind_param('iiisi', $nextId, $availability_id, $consultee_id, $custom_service, $queue_number);
            } else {
              $retry = $conn->prepare("INSERT INTO appointments (appointment_id, availability_id, consultee_id, offer_id, custom_service_name, queue_number, status) VALUES (?, ?, ?, ?, ?, ?, 'approved')");
              if (!$retry) {
                throw new Exception('Database retry failed: ' . $conn->error);
              }
              $retry->bind_param('iiiisi', $nextId, $availability_id, $consultee_id, $resolvedOfferId, $custom_service, $queue_number);
            }

            $retryOk = $retry->execute();
            $retryErr = $retry->error;
            $retryErrNo = (int)$retry->errno;
            $retryInsertId = (int)$retry->insert_id;
            $retry->close();

            if (!$retryOk) {
              error_log('book_my_appointment retry insert failed [' . $retryErrNo . ']: ' . $retryErr);
              throw new Exception('Failed to create appointment [' . $retryErrNo . ']: ' . $retryErr);
            }

            $appointment_id = $retryInsertId > 0 ? $retryInsertId : $nextId;
          } else {
            error_log('book_my_appointment insert failed [' . $insertErrNo . ']: ' . $insertErr);
            throw new Exception('Failed to create appointment [' . $insertErrNo . ']: ' . $insertErr);
          }
        }

        $conn->commit();
      } catch (Exception $e) {
        $conn->rollback();
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        exit;
      }
    } else {
      echo json_encode(['success' => false, 'message' => 'Failed to start database transaction.']);
      exit;
    }

    if ($appointment_id > 0) {
      $infoStmt = $conn->prepare("SELECT a.appointment_id, av.available_date, av.time_start, av.time_end, av.consultant_id, COALESCE(a.custom_service_name, s.offer_name) AS service_name, u.first_name AS consultant_first, u.last_name AS consultant_last FROM appointments a JOIN availability av ON a.availability_id = av.availability_id LEFT JOIN services s ON a.offer_id = s.offer_id LEFT JOIN users u ON av.consultant_id = u.user_id WHERE a.appointment_id = ? LIMIT 1");
      if ($infoStmt) {
        $infoStmt->bind_param('i', $appointment_id);
        $infoStmt->execute();
        $resInfo = $infoStmt->get_result();
        $info = $resInfo ? $resInfo->fetch_assoc() : null;
        $infoStmt->close();

        if ($info) {
          $consultantId = (int)($info['consultant_id'] ?? 0);
          $consultantName = trim((string)($info['consultant_first'] ?? '') . ' ' . (string)($info['consultant_last'] ?? '')) ?: 'Consultant';
          $serviceName = (string)($info['service_name'] ?? 'Service');
          $dateText = fmt_date_readable($info['available_date'] ?? '');
          $startText = fmt_time_12h($info['time_start'] ?? '');
          $endText = fmt_time_12h($info['time_end'] ?? '');
          $title = 'Appointment confirmed';
          $body = "Your appointment for {$serviceName} with {$consultantName} on {$dateText} ({$startText} - {$endText}) has been confirmed.";

          if (file_exists(__DIR__ . '/../includes/notifications.php')) {
            require_once __DIR__ . '/../includes/notifications.php';
          }

          if (function_exists('notify_user')) {
            notify_user($conn, $consultee_id, $consultantId, 'appointment_confirmed', $title, $body, '/consultant_php/appointment.php?tab=my', ['appointment_id' => $appointment_id], 0, null);
            if ($consultantId > 0 && $consultantId !== $consultee_id) {
              $bookerName = trim((string)($_SESSION['first_name'] ?? '') . ' ' . (string)($_SESSION['last_name'] ?? '')) ?: 'A user';
              $cTitle = 'New appointment';
              $cBody = "{$bookerName} has booked an appointment for {$serviceName} on {$dateText} ({$startText} - {$endText}).";
              notify_user($conn, $consultantId, $consultee_id, 'appointment_booked', $cTitle, $cBody, '/consultant_php/appointment.php', ['appointment_id' => $appointment_id], 0, null);
            }
          }
        }
      }
    }

    echo json_encode(['success' => true, 'message' => 'Appointment successfully booked.']);
    exit;
  }
    echo json_encode(['success' => false, 'message' => 'Unsupported action.']);
    exit;
}

// --- BAGONG LOGIC: Kunin ang appointments para sa araw na ito ---
$todays_appointments_grouped = [];
$todaySql = "
  SELECT
    av.availability_id,
    av.time_start,
    av.time_end,
    av.mode,
    av.meeting_link,
    av.currently_serving_queue_number,
    a.appointment_id,
    a.consultee_id,
    u.first_name,
    u.last_name,
    u.profile_picture,
    a.queue_number AS queue_number,
    COALESCE(a.custom_service_name, s.offer_name) AS service_name
  FROM appointments a
  JOIN availability av ON a.availability_id = av.availability_id
  JOIN users u ON a.consultee_id = u.user_id
  LEFT JOIN services s ON a.offer_id = s.offer_id
  WHERE av.consultant_id = ?
    AND av.available_date = ?
    AND av.time_end >= ?
    AND a.status = 'approved'";

if ($filterConsultee > 0) {
  $todaySql .= " AND a.consultee_id = ?";
}

$todaySql .= "\n    ORDER BY av.time_start ASC, a.queue_number ASC\n";

$stmt_today = $conn->prepare($todaySql);

try {
  $todayTimezone = new DateTimeZone('Asia/Manila');
} catch (Exception $e) {
  $todayTimezone = new DateTimeZone(date_default_timezone_get());
}
$todayDt = new DateTime('now', $todayTimezone);
$todayDate = $todayDt->format('Y-m-d');
$currentTime = $todayDt->format('H:i:s');
if ($stmt_today) {
  if ($filterConsultee > 0) {

    $stmt_today->bind_param('issi', $user_id, $todayDate, $currentTime, $filterConsultee);
  } else {
    $stmt_today->bind_param('iss', $user_id, $todayDate, $currentTime);
  }
  $stmt_today->execute();
  $res_today = $stmt_today->get_result();
} else {
  $res_today = false;
}
while ($row = $res_today->fetch_assoc()) {
    $key = $row['time_start'] . '-' . $row['time_end'];
    if (!isset($todays_appointments_grouped[$key])) {
        $todays_appointments_grouped[$key] = [
        'details' => [
        'availability_id' => $row['availability_id'],
        'time_start' => $row['time_start'],
        'time_end' => $row['time_end'],
        'mode' => $row['mode'],
        'meeting_link' => $row['meeting_link'] ?? '',
        'currently_serving_queue_number' => $row['currently_serving_queue_number']
      ],
            'consultees' => []
        ];
    }
    $todays_appointments_grouped[$key]['consultees'][] = $row;
}
$stmt_today->close();
// --- END BAGONG LOGIC ---


function fmt_time_12h(?string $t): string {
    if (!$t) return '';
    $d = DateTime::createFromFormat('H:i:s', $t) ?: DateTime::createFromFormat('H:i', $t);
    return $d ? $d->format('g:i A') : $t;
}

function fmt_date_readable(?string $d): string {
  if (!$d) return '';
  $ts = strtotime($d);
  return $ts ? date('F j, Y', $ts) : $d;
}

function get_appointment_start_timestamp(?string $date, ?string $timeStart): ?int {
  if (!$date || !$timeStart) return null;

  try {
    $tz = new DateTimeZone('Asia/Manila');
  } catch (Exception $e) {
    $tz = new DateTimeZone(date_default_timezone_get());
  }

  $start = DateTime::createFromFormat('Y-m-d H:i:s', $date . ' ' . $timeStart, $tz)
    ?: DateTime::createFromFormat('Y-m-d H:i', $date . ' ' . $timeStart, $tz);
  if (!$start) return null;

  return $start->getTimestamp();
}

function get_ask_to_join_open_timestamp(?string $date, ?string $timeStart): ?int {
  $startTs = get_appointment_start_timestamp($date, $timeStart);
  if ($startTs === null) return null;
  return $startTs - (12 * 60 * 60);
}

function can_show_ask_to_join(?string $date, ?string $timeStart): bool {
  $startTs = get_appointment_start_timestamp($date, $timeStart);
  if ($startTs === null) return false;

  $nowTs = time();
  return $nowTs >= ($startTs - (12 * 60 * 60));
}

// --- KASALUKUYANG LOGIC para sa "All Appointments" table ---
$q = trim($_GET['q'] ?? '');
$purposeId = (int)($_GET['purpose'] ?? 0); // 0 => all purposes

// Optional date filter (YYYY-MM-DD) from calendar click
$dateFilter = trim($_GET['date'] ?? '');
if ($dateFilter !== '') {
  // validate simple YYYY-MM-DD format
  if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFilter) || !DateTime::createFromFormat('Y-m-d', $dateFilter)) {
    $dateFilter = '';
  }
}

// Decide which tab to show initially: when a date filter is present, open 'all' tab
$requestedTab = trim((string)($_GET['tab'] ?? ''));
$allowedTabs = ['today', 'all', 'my'];
if (in_array($requestedTab, $allowedTabs, true)) {
  $initialTab = $requestedTab;
} else {
  $initialTab = ($dateFilter || $q !== '' || $purposeId > 0) ? 'all' : 'today';
}

// Load purposes (services)
$purposes = [];
$rs = $conn->query("SELECT offer_id, offer_name FROM services ORDER BY offer_name");
if ($rs) while ($row = $rs->fetch_assoc()) $purposes[] = $row;

$params = [];
$types = '';
$where = [];
// Always scope to the logged-in consultant so only their appointments show
$where[] = "c.consultant_id = ?"; $types .= 'i'; $params[] = $user_id;
if ($purposeId > 0) { $where[] = "a.offer_id = ?"; $types .= 'i'; $params[] = $purposeId; }
if ($q !== '') {
  $like = '%' . $q . '%';
  // search consultant name, consultee name, predefined service name, and custom service name
  $where[] = "(CONCAT(cons.first_name,' ',cons.last_name) LIKE ? OR CONCAT(consultee.first_name,' ',consultee.last_name) LIKE ? OR s.offer_name LIKE ? OR a.custom_service_name LIKE ?)";
  $types .= 'ssss';
  $params[] = $like; $params[] = $like; $params[] = $like; $params[] = $like;
}
// filter by date when requested from calendar
if (!empty($dateFilter)) {
  $where[] = "av.available_date = ?";
  $types .= 's';
  $params[] = $dateFilter;
}
// Only show approved appointments in the All Appointments table
$where[] = "a.status = 'approved'";
// Optional consultee filter (when navigated from dashboard)
if ($filterConsultee > 0) {
    $where[] = "a.consultee_id = ?";
    $types .= 'i';
    $params[] = $filterConsultee;
}
$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$sql = "
  SELECT a.appointment_id,
    a.queue_number,
    CONCAT(consultee.first_name,' ',consultee.last_name) AS consultee_name,
    consultee.profile_picture AS consultee_profile,
    CASE
      WHEN consultee_consultant.consultant_id IS NOT NULL THEN COALESCE(consultee_office.office_name, ctee.position)
      ELSE ctee.position
    END AS consultee_position,
    (consultee_consultant.consultant_id IS NOT NULL) AS consultee_is_consultant,
    CONCAT(cons.first_name,' ',cons.last_name) AS consultant_name,
    COALESCE(a.custom_service_name, s.offer_name) AS purpose,
    av.available_date AS appt_date,
    av.time_start, av.time_end,
    av.mode, av.location, av.meeting_link
  FROM appointments a
  JOIN availability av ON av.availability_id = a.availability_id
  JOIN consultants c ON c.consultant_id = av.consultant_id
  JOIN users cons ON cons.user_id = c.consultant_id
  JOIN users consultee ON consultee.user_id = a.consultee_id
  LEFT JOIN consultees ctee ON ctee.consultee_id = a.consultee_id
  LEFT JOIN consultants consultee_consultant ON consultee_consultant.consultant_id = a.consultee_id
  LEFT JOIN offices consultee_office ON consultee_office.office_id = consultee_consultant.office_id
  LEFT JOIN services s ON s.offer_id = a.offer_id
  $whereSql
  ORDER BY av.available_date DESC, av.time_start DESC
";

$stmt = $conn->prepare($sql);
if ($types !== '') { $stmt->bind_param($types, ...$params); }
$stmt->execute();
$result = $stmt->get_result();
$rows = [];
while ($r = $result->fetch_assoc()) $rows[] = $r;
$stmt->close();

$offices = [];
$officeRes = $conn->query("SELECT office_id, office_name FROM offices ORDER BY office_name");
if ($officeRes) {
  while ($orow = $officeRes->fetch_assoc()) {
    $offices[] = $orow;
  }
}

$myAppointments = [];
$myStmt = $conn->prepare("SELECT a.appointment_id, a.status, a.reason_for_cancellation, a.feedback, a.queue_number AS appointment_queue_number, COALESCE(a.custom_service_name, s.offer_name) AS service_name, av.available_date, av.time_start, av.time_end, av.mode, av.meeting_link, av.currently_serving_queue_number, u.first_name AS consultant_first, u.last_name AS consultant_last, u.profile_picture AS consultant_profile, o.office_name, (SELECT COUNT(*) FROM appointments a2 JOIN availability av2 ON a2.availability_id = av2.availability_id WHERE av2.available_date = av.available_date AND av2.time_start = av.time_start AND av2.time_end = av.time_end AND av2.consultant_id = av.consultant_id AND a2.status != 'cancelled' AND a2.queue_number <= a.queue_number) AS queue_number FROM appointments a JOIN availability av ON a.availability_id = av.availability_id JOIN users u ON av.consultant_id = u.user_id LEFT JOIN consultants c ON av.consultant_id = c.consultant_id LEFT JOIN offices o ON c.office_id = o.office_id LEFT JOIN services s ON a.offer_id = s.offer_id WHERE a.consultee_id = ? ORDER BY av.available_date DESC, av.time_start DESC");
if ($myStmt) {
  $myStmt->bind_param('i', $user_id);
  $myStmt->execute();
  $myRes = $myStmt->get_result();
  while ($myRes && ($mr = $myRes->fetch_assoc())) {
    $myAppointments[] = $mr;
  }
  $myStmt->close();
}

$finishedConsultationAppointmentIds = [];
$finishedStmt = $conn->prepare("SELECT data FROM notifications WHERE user_id = ? AND type = 'video_consultation_finished' ORDER BY created_at DESC LIMIT 300");
if ($finishedStmt) {
  $finishedStmt->bind_param('i', $user_id);
  $finishedStmt->execute();
  $finishedRes = $finishedStmt->get_result();
  while ($finishedRes && ($frow = $finishedRes->fetch_assoc())) {
    $data = null;
    if (!empty($frow['data'])) {
      $tmp = json_decode((string)$frow['data'], true);
      if (is_array($tmp)) $data = $tmp;
    }
    $appointmentId = (int)($data['appointment_id'] ?? 0);
    if ($appointmentId > 0) {
      $finishedConsultationAppointmentIds[$appointmentId] = true;
    }
  }
  $finishedStmt->close();
}

$myCurrentAppointments = [];
$myDoneAppointments = [];
$myCancelledAppointments = [];
$myExpiredAppointments = [];
foreach ($myAppointments as $appt) {
  $status = strtolower(trim((string)($appt['status'] ?? '')));
  if ($status === 'done') {
    $myDoneAppointments[] = $appt;
  } elseif ($status === 'cancelled') {
    $myCancelledAppointments[] = $appt;
  } elseif ($status === 'expired') {
    $myExpiredAppointments[] = $appt;
  } elseif ($status === 'approved') {
    $myCurrentAppointments[] = $appt;
  }
}

$profilePicture = $_SESSION['profile_picture'] ?? (function_exists('resolve_profile_url') ? resolve_profile_url(null) : '../assets/profiles/profile_pic.png');
$first = $_SESSION['first_name'] ?? ($_SESSION['email'] ?? 'User');
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <link rel="icon" href="../assets/icon.png" />
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Appointments</title>
  <link rel="stylesheet" href="../style/navbar.css" />
  <link rel="stylesheet" href="../style/footer.css" />
  <link rel="stylesheet" href="../style/pop-up.css" />
  <link rel="stylesheet" href="../style/appointment.css" />
  <link rel="stylesheet" href="../style/loader.css">
  <style>
    .ask-join-countdown {
      font-size: 12px;
      font-weight: 700;
      color: #8a5700;
      background: #fff7e6;
      border: 1px solid #ffd999;
      border-radius: 999px;
      padding: 6px 10px;
      line-height: 1.2;
      display: inline-block;
    }
  </style>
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
        <li><a href="appointment.php" class="active">Appointments</a></li>
        <li><a href="schedule.php">Schedule</a></li>
        <li><a href="history.php">History</a></li>
        <li>
          <a href="account.php">
            <img src="<?= htmlspecialchars($profilePicture) ?>" alt="Profile" class="nav-avatar">
            Hi, <?= htmlspecialchars($first) ?>
          </a>
        </li>
  <li><?php require_once __DIR__ . '/../includes/notification_bell.php'; ?></li>
      </ul>
    </nav>
  </header>

  <main class="appts-container">

    <!-- BAGONG TAB NAVIGATION -->
    <div class="appts-tabs">
      <button class="tab-btn <?= ($initialTab === 'today') ? 'active' : '' ?>" data-tab="today">Today's Appointments</button>
      <button class="tab-btn <?= ($initialTab === 'all') ? 'active' : '' ?>" data-tab="all">All Appointments</button>
      <button class="tab-btn <?= ($initialTab === 'my') ? 'active' : '' ?>" data-tab="my">My Appointments</button>
    </div>

  <!-- TAB PANEL: TODAY'S QUEUE -->
  <div id="today-panel" class="tab-panel <?= ($initialTab === 'today') ? 'active' : '' ?>">
      <div class="today-queue-section">
<h2><img src="../assets/icons/time.png" alt="Queue" style="height: 25px; margin-right: 8px; margin-bottom: 5px;vertical-align: middle;" />Queue for Today (<?= htmlspecialchars($todayDt->format('F j, Y')) ?>)</h2>
        <?php if (empty($todays_appointments_grouped)): ?>
          <div class="empty-queue">No appointments scheduled for today.</div>
        <?php else: ?>
          <div class="timeslot-grid">
            <?php
              foreach ($todays_appointments_grouped as $group):
                $details = $group['details'];
                $hasStartedTimeSlot = ($currentTime >= $details['time_start']);
                $isCurrentTimeSlot = ($currentTime >= $details['time_start'] && $currentTime <= $details['time_end']);
            ?>
        <?php
        // Hanapin kung sino ang susunod sa pila: use availability.currently_serving_queue_number + 1
        $next_in_queue_id = null;
        $next_queue_number = ((int)($details['currently_serving_queue_number'] ?? 0)) + 1;
        if (!empty($group['consultees'])) {

          foreach ($group['consultees'] as $c) {
            if (((int)($c['queue_number'] ?? 0)) === $next_queue_number) {
              $next_in_queue_id = $c['appointment_id'];
              break;
            }
          }
          // fallback: if none matched (e.g., data mismatch), pick the lowest queue_number (first in array)
          if ($next_in_queue_id === null) {
            $next_in_queue_id = $group['consultees'][0]['appointment_id'];
          }
        }
        ?>
              <div class="timeslot-card <?= $isCurrentTimeSlot ? 'active-timeslot' : '' ?> <?= $next_in_queue_id ? 'clickable-card' : '' ?>" <?= $next_in_queue_id ? 'data-next-appt="' . (int)$next_in_queue_id . '"' : '' ?>>
                <?php $count_in_slot = count($group['consultees']); ?>
                <?php
                  $timeSlotStartTimestampMs = 0;
                  if (($details['mode'] ?? '') === 'online') {
                    $slotStart = DateTime::createFromFormat('Y-m-d H:i:s', $todayDate . ' ' . $details['time_start'], $todayTimezone)
                      ?: DateTime::createFromFormat('Y-m-d H:i', $todayDate . ' ' . $details['time_start'], $todayTimezone);
                    if ($slotStart instanceof DateTime) {
                      $timeSlotStartTimestampMs = ((int)$slotStart->format('U')) * 1000;
                    }
                  }
                ?>
                <div class="timeslot-header">
                  <h3><?= fmt_time_12h($details['time_start']) ?> - <?= fmt_time_12h($details['time_end']) ?></h3>
                  <div style="display:flex;align-items:center;gap:10px;">
                    <span class="queue-count"><?= (int)$count_in_slot ?> in queue</span>
                    <span class="mode-tag"><?= htmlspecialchars(ucfirst($details['mode'])) ?></span>
                  </div>
                </div>
                <ul class="consultee-list">
          <?php foreach ($group['consultees'] as $consultee):
            // Ang "serving now" ay ang taong may pinakamababang queue number sa active na timeslot
            $isServingNow = ($isCurrentTimeSlot && $consultee['appointment_id'] === $next_in_queue_id);
          ?>
                    <li class="<?= $isServingNow ? 'serving-now' : '' ?>">
                      <div style="display:flex;align-items:center;gap:12px;width:100%;">
                        <span class="queue-number" style="flex-shrink:0;">#<?= $consultee['queue_number'] ?></span>
                        <a class="queue-link" href="record_session.php?appointment_id=<?= $consultee['appointment_id'] ?>" title="Open record session for <?= htmlspecialchars($consultee['first_name'] . ' ' . $consultee['last_name']) ?>" style="flex:1;display:flex;align-items:center;gap:12px;">
                          <img src="<?= htmlspecialchars(resolve_profile_url($consultee['profile_picture'] ?? null)) ?>" alt="Profile" class="avatar-sm" style="flex-shrink:0;width:40px;height:40px;border-radius:50%;object-fit:cover;" />
                          <div style="display:flex;flex-direction:column;flex:1;">
                            <span class="consultee-name"><?= htmlspecialchars($consultee['first_name'] . ' ' . $consultee['last_name']) ?></span>
                            <span class="consultee-service" style="color:#666;font-size:0.9em;margin-top:4px;"><?= htmlspecialchars($consultee['service_name'] ?? '—') ?></span>
                          </div>
                          <?php if ($isServingNow && (($details['mode'] ?? '') !== 'online')): ?>
                            <span class="btn-record">Record Session</span>
                          <?php endif; ?>
                        </a>
                        <?php if (($details['mode'] ?? '') === 'online'): ?>
                          <?php
                            $canJoinOnlineCall = ($hasStartedTimeSlot && $isServingNow);
                            $joinDisabledMessage = $hasStartedTimeSlot
                              ? 'Only the current consultee at the front of the queue can join the call right now.'
                              : ('This online session will be available once the timeslot starts at ' . fmt_time_12h($details['time_start']) . '.');
                          ?>
                          <?php if ($canJoinOnlineCall): ?>
                            <a class="btn btn-record joinmeeting" href="<?= htmlspecialchars(build_video_call_url((int)$consultee['appointment_id'], 'consultant')) ?>" style="white-space:nowrap;text-decoration:none;">Join Call</a>
                          <?php else: ?>
                            <button
                              type="button"
                              class="btn btn-record joinmeeting-disabled"
                              aria-disabled="true"
                              data-slot-start-ts="<?= $hasStartedTimeSlot ? 0 : (int)$timeSlotStartTimestampMs ?>"
                              data-join-message="<?= htmlspecialchars($joinDisabledMessage) ?>"
                              style="white-space:nowrap;opacity:0.65;cursor:not-allowed;"
                            >
                              In Queue
                            </button>
                          <?php endif; ?>
                        <?php endif; ?>
                      </div>
                    </li>
                  <?php endforeach; ?>
                </ul>
                <!-- Serving badge removed as requested -->
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <!-- TAB PANEL: ALL APPOINTMENTS -->
    <div id="all-panel" class="tab-panel <?= ($initialTab === 'all') ? 'active' : '' ?>">
      <div class="all-appointments-section">
        <?php if (!empty($dateFilter)): ?>
          <h1>Appointments for <?= htmlspecialchars(date('F j, Y', strtotime($dateFilter))) ?></h1>
        <?php else: ?>
          <h1>All Appointments</h1>
        <?php endif; ?>
        <form class="toolbar" method="get" id="toolbarForm">
          <div class="search-wrap" style="min-width:200px;">
            <img src="../assets/icons/calendar.png" alt="" />
            <input style="color: #878787; font-weight: 600; font-size: 0.85rem;" type="date" name="date" value="<?= htmlspecialchars($dateFilter) ?>" />
          </div>
          <?php if (!empty($dateFilter)): ?>
            <button type="button" class="btn" id="clearDateBtn" style="border:1px solid #e6e6e6;background:#fff;  color: #878787;font-weight:600;">Clear</button>
          <?php else: ?>
            <button type="button" class="btn" id="clearDateBtn" style="display:none;border:1px solid #e6e6e6;background:#fff;color: #878787;font-weight:600;">Clear</button>
          <?php endif; ?>

          <div class="select-wrap small-select-wrap">
              <select id="sortAll" class="table-sort">
                <option value="desc">Date (Newest First)</option>
                <option value="asc">Date (Oldest First)</option>
              </select>
              <img src="../assets/icons/arrow-down-sign-to-navigate.png" alt="" class="select-caret" />
            </div>

          <!-- Client-side search (styled like schedule) placed beside the Service filter -->
          <div style="display:flex;align-items:center;gap:8px;">
            <div class="search-wrap" style="min-width:200px;">
              <img src="../assets/icons/search-interface-symbol.png" alt="" />
              <input type="search" id="searchAll" class="table-search" placeholder="Search appointments..." />
            </div>

          </div>

          <!-- Apply button removed: filters auto-submit -->
        </form>
        <!-- Removed duplicate client-side controls; toolbar contains search + sort now -->
        <div class="table-wrap">
          <table class="appts-table">
            <thead>
              <tr>
                <th>Name</th>
                <th>Service</th>
                <th>Mode</th>
                <th>Date</th>
                <th>Time</th>
                <th>Action</th>
              </tr>
            </thead>
            <tbody>
            <?php if (empty($rows)): ?>
              <tr><td colspan="6" class="empty">No appointments found.</td></tr>
            <?php else: foreach ($rows as $r): ?>
              <tr class="appt-row" data-date="<?= htmlspecialchars($r['appt_date']) ?>">
                <td>
                  <div class="consultee-cell">
                    <img src="<?= htmlspecialchars(resolve_profile_url($r['consultee_profile'] ?? null)) ?>" alt="Avatar" class="avatar-sm" />
                    <div class="consultee-meta">
                      <?php $consulteePosition = trim((string)($r['consultee_position'] ?? '')); ?>
                      <?php $consulteeIsConsultant = !empty($r['consultee_is_consultant']); ?>
                      <?php
                        if ($consulteePosition !== '') {
                          $consulteeHoverText = ($consulteeIsConsultant ? 'Office: ' : 'Position: ') . $consulteePosition;
                        } else {
                          $consulteeHoverText = $consulteeIsConsultant ? 'Office not specified' : 'Position not specified';
                        }
                      ?>
                      <div class="consultee-name" title="<?= htmlspecialchars($consulteeHoverText) ?>">
                        <?= htmlspecialchars($r['consultee_name']) ?>
                        <?php if ($consulteePosition !== ''): ?>
                          <span style="font-size:0.85em;color:#666;font-weight:600;">(<?= htmlspecialchars($consulteePosition) ?>)</span>
                        <?php endif; ?>
                      </div>
                    </div>
                  </div>
                </td>
                <td><?= htmlspecialchars($r['purpose'] ?? '—') ?></td>
                <td><?= htmlspecialchars(ucfirst($r['mode'] ?? '')) ?></td>
                <td>
                  <?php
                    $apptDateText = '';
                    if (!empty($r['appt_date'])) {
                      $ts = strtotime($r['appt_date']);
                      if ($ts !== false) $apptDateText = date('F j, Y', $ts);
                    }
                  ?>
                  <?= htmlspecialchars($apptDateText) ?>
                </td>
                <td>
                  <?php
                    $tstart = fmt_time_12h($r['time_start'] ?? '');
                    $tend = fmt_time_12h($r['time_end'] ?? '');
                    $timeRange = $tstart;
                    if (!empty($tend)) $timeRange = trim($tstart . ' - ' . $tend);
                  ?>
                  <?= htmlspecialchars($timeRange) ?>
                </td>
                <td class="actions">
                  <button class="icon-btn action-menu-btn" data-appt="<?= (int)$r['appointment_id'] ?>" data-appt-date="<?= htmlspecialchars($r['appt_date']) ?>" data-status="approved" title="More">⋯</button>
                </td>
              </tr>
            <?php endforeach; endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <div id="my-panel" class="tab-panel <?= ($initialTab === 'my') ? 'active' : '' ?>">
      <div class="all-appointments-section">
        <div class="my-appt-header">
          <h1>My Appointments</h1>
          <button type="button" class="btn btn-primary" id="openMyBookingModal">Schedule an Appointment +</button>
        </div>

        <div class="my-layout">
          <aside class="my-sidebar-card">
            <nav class="my-nav" id="myStatusNav">
              <button type="button" class="my-nav-item active" data-my-tab="current">
                Current Appointments <span class="my-nav-count"><?= (int)count($myCurrentAppointments) ?></span>
              </button>
              <button type="button" class="my-nav-item" data-my-tab="done">
                Done Appointments <span class="my-nav-count"><?= (int)count($myDoneAppointments) ?></span>
              </button>
              <button type="button" class="my-nav-item" data-my-tab="cancelled">
                Cancelled Appointments <span class="my-nav-count"><?= (int)count($myCancelledAppointments) ?></span>
              </button>
              <button type="button" class="my-nav-item" data-my-tab="expired">
                Expired Appointments <span class="my-nav-count"><?= (int)count($myExpiredAppointments) ?></span>
              </button>
            </nav>
          </aside>

          <div class="my-content-card">
            <div class="my-filter-bar">
              <div class="search-wrap my-filter-search">
                <img src="../assets/icons/search-interface-symbol.png" alt="" />
                <input type="search" id="mySearchInput" placeholder="Search appointments..." />
              </div>
              <div class="search-wrap my-filter-date">
                <img src="../assets/icons/calendar.png" alt="" />
                <input type="date" id="myDateInput" />
              </div>
              <div class="select-wrap small-select-wrap my-filter-sort">
                <select id="mySortSelect" class="table-sort">
                  <option value="newest">Date (Newest First)</option>
                  <option value="oldest">Date (Oldest First)</option>
                  <option value="soonest">Soonest Upcoming</option>
                  <option value="latest">Latest Upcoming</option>
                </select>
                <img src="../assets/icons/arrow-down-sign-to-navigate.png" alt="" class="select-caret" />
              </div>
              <button type="button" class="btn my-filter-clear" id="myFilterClearBtn">Clear</button>
            </div>

            <section class="my-status-panel active" id="my-current-panel">
              <div class="my-status-title-wrap">
                <h2 class="my-status-title">Current Appointments</h2>
              </div>
              <div class="my-cards-list">
                <?php if (empty($myCurrentAppointments)): ?>
                  <div class="empty-state">No current appointments.</div>
                <?php else: foreach ($myCurrentAppointments as $m): ?>
                  <?php
                    $consName = trim((string)($m['consultant_first'] ?? '') . ' ' . (string)($m['consultant_last'] ?? '')) ?: 'Consultant';
                    $consOffice = trim((string)($m['office_name'] ?? ''));
                    $isOnlineMode = strtolower((string)($m['mode'] ?? '')) === 'online';
                    $meetingLink = trim((string)($m['meeting_link'] ?? ''));
                    $joinUrl = build_video_call_url((int)($m['appointment_id'] ?? 0), 'consultee');
                    $appointmentId = (int)($m['appointment_id'] ?? 0);
                    $consultationEnded = !empty($finishedConsultationAppointmentIds[$appointmentId]);
                    $appointmentStartTs = get_appointment_start_timestamp((string)($m['available_date'] ?? ''), (string)($m['time_start'] ?? ''));
                    $askJoinOpenTs = get_ask_to_join_open_timestamp((string)($m['available_date'] ?? ''), (string)($m['time_start'] ?? ''));
                    $appointmentQueueNumber = (int)($m['appointment_queue_number'] ?? 0);
                    $currentlyServingQueueNumber = (int)($m['currently_serving_queue_number'] ?? 0);
                    $isTurnNow = ($appointmentQueueNumber > 0) && ($appointmentQueueNumber === ($currentlyServingQueueNumber + 1));
                    $nowTs = time();
                    $hasStarted = !is_null($appointmentStartTs) && (time() >= $appointmentStartTs);
                    $canAskJoinNow = $isOnlineMode
                      && !$consultationEnded
                      && can_show_ask_to_join((string)($m['available_date'] ?? ''), (string)($m['time_start'] ?? ''))
                      && $hasStarted
                      && $isTurnNow;
                    $showAskJoinCountdown = $isOnlineMode
                      && !$canAskJoinNow
                      && !$consultationEnded
                      && !is_null($appointmentStartTs)
                      && !is_null($askJoinOpenTs)
                      && $nowTs >= $askJoinOpenTs
                      && $nowTs < $appointmentStartTs;
                    $showAskJoinWaiting = $isOnlineMode
                      && !$canAskJoinNow
                      && !$showAskJoinCountdown
                      && ($consultationEnded || $hasStarted)
                      && can_show_ask_to_join((string)($m['available_date'] ?? ''), (string)($m['time_start'] ?? ''));
                    $askJoinWaitText = $consultationEnded ? 'Consultation has ended' : 'Waiting for your turn';
                    $dateLabel = fmt_date_readable($m['available_date'] ?? null);
                    $timeLabel = trim(fmt_time_12h($m['time_start'] ?? '') . ' - ' . fmt_time_12h($m['time_end'] ?? ''));
                    $modeLabel = ucfirst((string)($m['mode'] ?? ''));
                    $serviceLabel = (string)($m['service_name'] ?? '—');
                    $sortTs = strtotime((string)($m['available_date'] ?? '') . ' ' . (string)($m['time_start'] ?? ''));
                    if ($sortTs === false) $sortTs = 0;
                    $reminderText = '';
                    $reminderClass = 'future';
                    try {
                      if (!empty($m['available_date'])) {
                        $apptDate = new DateTime((string)$m['available_date']);
                        $todayOnly = new DateTime('today');
                        $dayDiff = (int)$todayOnly->diff($apptDate)->format('%r%a');
                        if ($dayDiff === 0) {
                          $reminderText = 'Today';
                          $reminderClass = 'today';
                        } elseif ($dayDiff === 1) {
                          $reminderText = 'Tomorrow';
                          $reminderClass = 'tomorrow';
                        } elseif ($dayDiff > 1) {
                          $reminderText = 'In ' . $dayDiff . ' days';
                          $reminderClass = 'future';
                        } elseif ($dayDiff === -1) {
                          $reminderText = 'Yesterday';
                          $reminderClass = 'past';
                        } else {
                          $reminderText = abs($dayDiff) . ' days ago';
                          $reminderClass = 'past';
                        }
                      }
                    } catch (Exception $e) {
                      $reminderText = '';
                    }
                  ?>
                  <article
                    class="my-appt-card"
                    data-date="<?= htmlspecialchars((string)($m['available_date'] ?? '')) ?>"
                    data-sort-ts="<?= (int)$sortTs ?>"
                    data-appointment-id="<?= (int)$m['appointment_id'] ?>"
                    data-status="approved"
                    data-consultant="<?= htmlspecialchars($consName) ?>"
                    data-service="<?= htmlspecialchars($serviceLabel) ?>"
                    data-mode="<?= htmlspecialchars($modeLabel) ?>"
                    data-date-label="<?= htmlspecialchars($dateLabel) ?>"
                    data-time-label="<?= htmlspecialchars($timeLabel) ?>"
                    data-office="<?= htmlspecialchars($consOffice) ?>"
                    data-queue-number="<?= htmlspecialchars((string)($m['queue_number'] ?? '')) ?>"
                    data-meeting-link="<?= htmlspecialchars($meetingLink) ?>"
                    data-join-url="<?= htmlspecialchars($joinUrl) ?>"
                    data-ask-open-ts="<?= (int)($askJoinOpenTs ?? 0) ?>"
                    data-start-ts="<?= (int)($appointmentStartTs ?? 0) ?>"
                    data-consultation-ended="<?= $consultationEnded ? '1' : '0' ?>"
                    data-ask-wait-text="<?= htmlspecialchars($askJoinWaitText) ?>"
                    data-can-ask-join="<?= $canAskJoinNow ? '1' : '0' ?>"
                    data-reason=""
                  >
                    <div class="my-appt-main">
                      <img src="<?= htmlspecialchars(resolve_profile_url($m['consultant_profile'] ?? null)) ?>" alt="Consultant" class="my-appt-avatar" />
                      <div class="my-appt-meta">
                        <div class="my-appt-service"><?= htmlspecialchars($serviceLabel) ?></div>
                        <div class="my-appt-sub">With: <?= htmlspecialchars($consName) ?></div>
                        <div class="my-appt-sub"><?= htmlspecialchars($dateLabel) ?> · <?= htmlspecialchars($timeLabel) ?></div>
                        <?php if ($reminderText !== ''): ?>
                          <div class="my-appt-chip-wrap"><span class="my-reminder-chip my-reminder-<?= htmlspecialchars($reminderClass) ?>"><?= htmlspecialchars($reminderText) ?></span></div>
                        <?php endif; ?>
                      </div>
                    </div>
                    <div class="my-appt-actions">
                      <?php if ($canAskJoinNow || $showAskJoinCountdown || $showAskJoinWaiting): ?>
                        <button
                          type="button"
                          class="btn btn-primary my-btn-join-call"
                          data-appointment-id="<?= (int)$m['appointment_id'] ?>"
                          data-join-url="<?= htmlspecialchars($joinUrl) ?>"
                          data-ask-open-ts="<?= (int)($askJoinOpenTs ?? 0) ?>"
                          data-start-ts="<?= (int)($appointmentStartTs ?? 0) ?>"
                          data-post-open-label="<?= htmlspecialchars($askJoinWaitText) ?>"
                          style="<?= $showAskJoinCountdown ? 'display:none;' : '' ?>"
                          <?= ($showAskJoinCountdown || $showAskJoinWaiting) ? 'data-ask-locked="1" disabled' : '' ?>
                        ><?= $showAskJoinWaiting ? htmlspecialchars($askJoinWaitText) : 'Ask to Join' ?></button>
                        <span class="ask-join-countdown" style="<?= $showAskJoinCountdown ? '' : 'display:none;' ?>">--h --m left before start</span>
                      <?php endif; ?>
                      <button type="button" class="btn btn-outline my-btn-view">View</button>
                      <button type="button" class="btn btn-outline my-btn-cancel">Cancel</button>
                    </div>
                  </article>
                <?php endforeach; ?>
                  <div class="empty-state my-no-match-row" style="display:none;">No appointments found for the selected filters.</div>
                <?php endif; ?>
              </div>
              <?php if (!empty($myCurrentAppointments)): ?>
                <div class="my-pagination-row">
                  <button type="button" class="btn btn-outline my-load-more-btn" data-panel-id="my-current-panel">Load more</button>
                </div>
              <?php endif; ?>
            </section>

            <section class="my-status-panel" id="my-done-panel">
              <div class="my-status-title-wrap">
                <h2 class="my-status-title">Done Appointments</h2>
              </div>
              <div class="my-cards-list">
                <?php if (empty($myDoneAppointments)): ?>
                  <div class="empty-state">No done appointments.</div>
                <?php else: foreach ($myDoneAppointments as $m): ?>
                  <?php
                    $consName = trim((string)($m['consultant_first'] ?? '') . ' ' . (string)($m['consultant_last'] ?? '')) ?: 'Consultant';
                    $consOffice = trim((string)($m['office_name'] ?? ''));
                    $dateLabel = fmt_date_readable($m['available_date'] ?? null);
                    $timeLabel = trim(fmt_time_12h($m['time_start'] ?? '') . ' - ' . fmt_time_12h($m['time_end'] ?? ''));
                    $modeLabel = ucfirst((string)($m['mode'] ?? ''));
                    $serviceLabel = (string)($m['service_name'] ?? '—');
                    $sortTs = strtotime((string)($m['available_date'] ?? '') . ' ' . (string)($m['time_start'] ?? ''));
                    if ($sortTs === false) $sortTs = 0;
                    $reminderText = '';
                    $reminderClass = 'future';
                    try {
                      if (!empty($m['available_date'])) {
                        $apptDate = new DateTime((string)$m['available_date']);
                        $todayOnly = new DateTime('today');
                        $dayDiff = (int)$todayOnly->diff($apptDate)->format('%r%a');
                        if ($dayDiff === 0) {
                          $reminderText = 'Today';
                          $reminderClass = 'today';
                        } elseif ($dayDiff === 1) {
                          $reminderText = 'Tomorrow';
                          $reminderClass = 'tomorrow';
                        } elseif ($dayDiff > 1) {
                          $reminderText = 'In ' . $dayDiff . ' days';
                          $reminderClass = 'future';
                        } elseif ($dayDiff === -1) {
                          $reminderText = 'Yesterday';
                          $reminderClass = 'past';
                        } else {
                          $reminderText = abs($dayDiff) . ' days ago';
                          $reminderClass = 'past';
                        }
                      }
                    } catch (Exception $e) {
                      $reminderText = '';
                    }
                  ?>
                  <article
                    class="my-appt-card"
                    data-date="<?= htmlspecialchars((string)($m['available_date'] ?? '')) ?>"
                    data-sort-ts="<?= (int)$sortTs ?>"
                    data-appointment-id="<?= (int)$m['appointment_id'] ?>"
                    data-status="done"
                    data-consultant="<?= htmlspecialchars($consName) ?>"
                    data-service="<?= htmlspecialchars($serviceLabel) ?>"
                    data-mode="<?= htmlspecialchars($modeLabel) ?>"
                    data-date-label="<?= htmlspecialchars($dateLabel) ?>"
                    data-time-label="<?= htmlspecialchars($timeLabel) ?>"
                    data-office="<?= htmlspecialchars($consOffice) ?>"
                    data-queue-number="<?= htmlspecialchars((string)($m['queue_number'] ?? '')) ?>"
                    data-meeting-link="<?= htmlspecialchars((string)($m['meeting_link'] ?? '')) ?>"
                    data-feedback="<?= htmlspecialchars((string)($m['feedback'] ?? '')) ?>"
                    data-reason=""
                  >
                    <div class="my-appt-main">
                      <img src="<?= htmlspecialchars(resolve_profile_url($m['consultant_profile'] ?? null)) ?>" alt="Consultant" class="my-appt-avatar" />
                      <div class="my-appt-meta">
                        <div class="my-appt-service"><?= htmlspecialchars($serviceLabel) ?></div>
                        <div class="my-appt-sub">With: <?= htmlspecialchars($consName) ?></div>
                        <div class="my-appt-sub"><?= htmlspecialchars($dateLabel) ?> · <?= htmlspecialchars($timeLabel) ?></div>
                        <?php if ($reminderText !== ''): ?>
                          <div class="my-appt-chip-wrap"><span class="my-reminder-chip my-reminder-<?= htmlspecialchars($reminderClass) ?>"><?= htmlspecialchars($reminderText) ?></span></div>
                        <?php endif; ?>
                      </div>
                    </div>
                    <div class="my-appt-actions">
                      <button type="button" class="btn btn-outline my-btn-view">View</button>
                      <button type="button" class="btn btn-primary my-btn-feedback">Feedback</button>
                    </div>
                  </article>
                <?php endforeach; ?>
                  <div class="empty-state my-no-match-row" style="display:none;">No appointments found for the selected filters.</div>
                <?php endif; ?>
              </div>
              <?php if (!empty($myDoneAppointments)): ?>
                <div class="my-pagination-row">
                  <button type="button" class="btn btn-outline my-load-more-btn" data-panel-id="my-done-panel">Load more</button>
                </div>
              <?php endif; ?>
            </section>

            <section class="my-status-panel" id="my-cancelled-panel">
              <div class="my-status-title-wrap">
                <h2 class="my-status-title">Cancelled Appointments</h2>
              </div>
              <div class="my-cards-list">
                <?php if (empty($myCancelledAppointments)): ?>
                  <div class="empty-state">No cancelled appointments.</div>
                <?php else: foreach ($myCancelledAppointments as $m): ?>
                  <?php
                    $consName = trim((string)($m['consultant_first'] ?? '') . ' ' . (string)($m['consultant_last'] ?? '')) ?: 'Consultant';
                    $consOffice = trim((string)($m['office_name'] ?? ''));
                    $dateLabel = fmt_date_readable($m['available_date'] ?? null);
                    $timeLabel = trim(fmt_time_12h($m['time_start'] ?? '') . ' - ' . fmt_time_12h($m['time_end'] ?? ''));
                    $modeLabel = ucfirst((string)($m['mode'] ?? ''));
                    $serviceLabel = (string)($m['service_name'] ?? '—');
                    $reasonLabel = trim((string)($m['reason_for_cancellation'] ?? ''));
                    $sortTs = strtotime((string)($m['available_date'] ?? '') . ' ' . (string)($m['time_start'] ?? ''));
                    if ($sortTs === false) $sortTs = 0;
                    $reminderText = '';
                    $reminderClass = 'future';
                    try {
                      if (!empty($m['available_date'])) {
                        $apptDate = new DateTime((string)$m['available_date']);
                        $todayOnly = new DateTime('today');
                        $dayDiff = (int)$todayOnly->diff($apptDate)->format('%r%a');
                        if ($dayDiff === 0) {
                          $reminderText = 'Today';
                          $reminderClass = 'today';
                        } elseif ($dayDiff === 1) {
                          $reminderText = 'Tomorrow';
                          $reminderClass = 'tomorrow';
                        } elseif ($dayDiff > 1) {
                          $reminderText = 'In ' . $dayDiff . ' days';
                          $reminderClass = 'future';
                        } elseif ($dayDiff === -1) {
                          $reminderText = 'Yesterday';
                          $reminderClass = 'past';
                        } else {
                          $reminderText = abs($dayDiff) . ' days ago';
                          $reminderClass = 'past';
                        }
                      }
                    } catch (Exception $e) {
                      $reminderText = '';
                    }
                  ?>
                  <article
                    class="my-appt-card"
                    data-date="<?= htmlspecialchars((string)($m['available_date'] ?? '')) ?>"
                    data-sort-ts="<?= (int)$sortTs ?>"
                    data-appointment-id="<?= (int)$m['appointment_id'] ?>"
                    data-status="cancelled"
                    data-consultant="<?= htmlspecialchars($consName) ?>"
                    data-service="<?= htmlspecialchars($serviceLabel) ?>"
                    data-mode="<?= htmlspecialchars($modeLabel) ?>"
                    data-date-label="<?= htmlspecialchars($dateLabel) ?>"
                    data-time-label="<?= htmlspecialchars($timeLabel) ?>"
                    data-office="<?= htmlspecialchars($consOffice) ?>"
                    data-queue-number="<?= htmlspecialchars((string)($m['queue_number'] ?? '')) ?>"
                    data-meeting-link="<?= htmlspecialchars((string)($m['meeting_link'] ?? '')) ?>"
                    data-reason="<?= htmlspecialchars($reasonLabel) ?>"
                  >
                    <div class="my-appt-main">
                      <img src="<?= htmlspecialchars(resolve_profile_url($m['consultant_profile'] ?? null)) ?>" alt="Consultant" class="my-appt-avatar" />
                      <div class="my-appt-meta">
                        <div class="my-appt-service"><?= htmlspecialchars($serviceLabel) ?></div>
                        <div class="my-appt-sub">With: <?= htmlspecialchars($consName) ?></div>
                        <div class="my-appt-sub"><?= htmlspecialchars($dateLabel) ?> · <?= htmlspecialchars($timeLabel) ?></div>
                        <?php if ($reminderText !== ''): ?>
                          <div class="my-appt-chip-wrap"><span class="my-reminder-chip my-reminder-<?= htmlspecialchars($reminderClass) ?>"><?= htmlspecialchars($reminderText) ?></span></div>
                        <?php endif; ?>
                      </div>
                    </div>
                    <div class="my-appt-actions">
                      <button type="button" class="btn btn-outline my-btn-view">View</button>
                      <button type="button" class="btn btn-outline my-btn-reason">Reason</button>
                    </div>
                  </article>
                <?php endforeach; ?>
                  <div class="empty-state my-no-match-row" style="display:none;">No appointments found for the selected filters.</div>
                <?php endif; ?>
              </div>
              <?php if (!empty($myCancelledAppointments)): ?>
                <div class="my-pagination-row">
                  <button type="button" class="btn btn-outline my-load-more-btn" data-panel-id="my-cancelled-panel">Load more</button>
                </div>
              <?php endif; ?>
            </section>

            <section class="my-status-panel" id="my-expired-panel">
              <div class="my-status-title-wrap">
                <h2 class="my-status-title">Expired Appointments</h2>
              </div>
              <div class="my-cards-list">
                <?php if (empty($myExpiredAppointments)): ?>
                  <div class="empty-state">No expired appointments.</div>
                <?php else: foreach ($myExpiredAppointments as $m): ?>
                  <?php
                    $consName = trim((string)($m['consultant_first'] ?? '') . ' ' . (string)($m['consultant_last'] ?? '')) ?: 'Consultant';
                    $consOffice = trim((string)($m['office_name'] ?? ''));
                    $dateLabel = fmt_date_readable($m['available_date'] ?? null);
                    $timeLabel = trim(fmt_time_12h($m['time_start'] ?? '') . ' - ' . fmt_time_12h($m['time_end'] ?? ''));
                    $modeLabel = ucfirst((string)($m['mode'] ?? ''));
                    $serviceLabel = (string)($m['service_name'] ?? '—');
                    $sortTs = strtotime((string)($m['available_date'] ?? '') . ' ' . (string)($m['time_start'] ?? ''));
                    if ($sortTs === false) $sortTs = 0;
                    $reminderText = '';
                    $reminderClass = 'future';
                    try {
                      if (!empty($m['available_date'])) {
                        $apptDate = new DateTime((string)$m['available_date']);
                        $todayOnly = new DateTime('today');
                        $dayDiff = (int)$todayOnly->diff($apptDate)->format('%r%a');
                        if ($dayDiff === 0) {
                          $reminderText = 'Today';
                          $reminderClass = 'today';
                        } elseif ($dayDiff === 1) {
                          $reminderText = 'Tomorrow';
                          $reminderClass = 'tomorrow';
                        } elseif ($dayDiff > 1) {
                          $reminderText = 'In ' . $dayDiff . ' days';
                          $reminderClass = 'future';
                        } elseif ($dayDiff === -1) {
                          $reminderText = 'Yesterday';
                          $reminderClass = 'past';
                        } else {
                          $reminderText = abs($dayDiff) . ' days ago';
                          $reminderClass = 'past';
                        }
                      }
                    } catch (Exception $e) {
                      $reminderText = '';
                    }
                  ?>
                  <article
                    class="my-appt-card"
                    data-date="<?= htmlspecialchars((string)($m['available_date'] ?? '')) ?>"
                    data-sort-ts="<?= (int)$sortTs ?>"
                    data-appointment-id="<?= (int)$m['appointment_id'] ?>"
                    data-status="expired"
                    data-consultant="<?= htmlspecialchars($consName) ?>"
                    data-service="<?= htmlspecialchars($serviceLabel) ?>"
                    data-mode="<?= htmlspecialchars($modeLabel) ?>"
                    data-date-label="<?= htmlspecialchars($dateLabel) ?>"
                    data-time-label="<?= htmlspecialchars($timeLabel) ?>"
                    data-office="<?= htmlspecialchars($consOffice) ?>"
                    data-queue-number="<?= htmlspecialchars((string)($m['queue_number'] ?? '')) ?>"
                    data-meeting-link="<?= htmlspecialchars((string)($m['meeting_link'] ?? '')) ?>"
                    data-reason=""
                  >
                    <div class="my-appt-main">
                      <img src="<?= htmlspecialchars(resolve_profile_url($m['consultant_profile'] ?? null)) ?>" alt="Consultant" class="my-appt-avatar" />
                      <div class="my-appt-meta">
                        <div class="my-appt-service"><?= htmlspecialchars($serviceLabel) ?></div>
                        <div class="my-appt-sub">With: <?= htmlspecialchars($consName) ?></div>
                        <div class="my-appt-sub"><?= htmlspecialchars($dateLabel) ?> · <?= htmlspecialchars($timeLabel) ?></div>
                        <?php if ($reminderText !== ''): ?>
                          <div class="my-appt-chip-wrap"><span class="my-reminder-chip my-reminder-<?= htmlspecialchars($reminderClass) ?>"><?= htmlspecialchars($reminderText) ?></span></div>
                        <?php endif; ?>
                      </div>
                    </div>
                    <div class="my-appt-actions">
                      <button type="button" class="btn btn-outline my-btn-view">View</button>
                    </div>
                  </article>
                <?php endforeach; ?>
                  <div class="empty-state my-no-match-row" style="display:none;">No appointments found for the selected filters.</div>
                <?php endif; ?>
              </div>
              <?php if (!empty($myExpiredAppointments)): ?>
                <div class="my-pagination-row">
                  <button type="button" class="btn btn-outline my-load-more-btn" data-panel-id="my-expired-panel">Load more</button>
                </div>
              <?php endif; ?>
            </section>
          </div>
        </div>

        <?php if (empty($myAppointments)): ?>
          <p class="my-status-hint">Only current, done, cancelled, and expired appointments are shown in this tab.</p>
        <?php endif; ?>
      </div>
    </div>

  </main>

  <div id="myBookingModal" class="modal" aria-hidden="true" role="dialog" aria-modal="true">
    <div class="modal-box" style="max-width: 780px;">
      <div class="modal-header">
        <strong>Book an Appointment</strong>
        <button class="modal-close" id="myBookingClose">✕</button>
      </div>

      <form id="myBookingForm">
        <input type="hidden" name="action" value="book_my_appointment" />
        <input type="hidden" name="availability_id" id="myAvailabilityInput" />

        <div class="my-booking-grid">
          <div>
            <label class="my-booking-label" for="myOfficeSelect">1. Select an Office</label>
            <select id="myOfficeSelect" class="my-booking-control" required>
              <option value="">Select Office</option>
              <?php foreach ($offices as $office): ?>
                <option value="<?= (int)$office['office_id'] ?>"><?= htmlspecialchars($office['office_name']) ?></option>
              <?php endforeach; ?>
            </select>

            <label class="my-booking-label" style="margin-top:12px;">2. Select a Service</label>
            <div id="myServiceWrap" class="my-service-wrap">
              <div class="my-booking-muted">Select an office first.</div>
            </div>
          </div>

          <div>
            <label class="my-booking-label" for="myConsultantSelect" id="myConsultantStepLabel">3. Select Staff</label>
            <select id="myConsultantSelect" name="consultant_id" class="my-booking-control" required>
              <option value="">Select a service first</option>
            </select>

            <label class="my-booking-label" for="myDateSelect" style="margin-top:12px;">4. Select Date</label>
            <select id="myDateSelect" class="my-booking-control" required>
              <option value="">Select staff first</option>
            </select>

            <div class="my-booking-label-row" style="margin-top:12px;">
              <label class="my-booking-label" for="myTimeSelect" style="margin-top:0;">5. Select Time</label>
              <span id="myTimeConflictText" class="my-booking-conflict-text" aria-live="polite"></span>
            </div>
            <select id="myTimeSelect" class="my-booking-control" required>
              <option value="">Select date first</option>
            </select>
          </div>
        </div>
      </form>

      <div class="modal-actions">
        <button type="button" class="btn btn-outline" id="myBookingCancel">Cancel</button>
        <button type="button" class="btn btn-primary" id="myBookingSubmit">Book Appointment</button>
      </div>
    </div>
  </div>

  <div id="myDetailModal" class="modal" role="dialog" aria-hidden="true">
    <div class="modal-box my-action-modal-box" role="document">
      <div class="modal-header">
        <strong>Appointment Details</strong>
        <button class="modal-close" id="myDetailClose" aria-label="Close">✕</button>
      </div>
      <div id="myDetailBody"></div>
    </div>
  </div>

  <div id="myCancelModal" class="modal" role="dialog" aria-hidden="true">
    <div class="modal-box my-action-modal-box" role="document">
      <div class="modal-header">
        <strong>Request Cancellation</strong>
        <button class="modal-close" id="myCancelClose" aria-label="Close">✕</button>
      </div>
      <form id="myCancelForm">
        <input type="hidden" id="myCancelAppointmentId" value="" />
        <div class="my-detail-row">
          <span class="my-detail-label">Reason for cancellation (visible to consultant)</span>
        </div>
        <div class="my-detail-row">
          <textarea id="myCancelReason" class="my-cancel-textarea" placeholder="Write an optional reason..."></textarea>
        </div>
        <div class="modal-actions">
          <button type="button" class="btn btn-outline" id="myCancelDismiss">Cancel</button>
          <button type="submit" class="btn btn-primary">Send Request</button>
        </div>
      </form>
    </div>
  </div>

  <div id="myFeedbackModal" class="modal" role="dialog" aria-hidden="true">
    <div class="modal-box my-action-modal-box" role="document">
      <div class="modal-header">
        <strong>Submit Feedback</strong>
        <button class="modal-close" id="myFeedbackClose" aria-label="Close">✕</button>
      </div>
      <form id="myFeedbackForm">
        <input type="hidden" name="action" value="submit_feedback" />
        <input type="hidden" id="myFeedbackAppointmentId" name="appointment_id" value="" />
        <div class="my-detail-row">
          <label for="myFeedbackText" class="my-detail-label" style="display:block;margin-bottom:8px;">Your feedback</label>
          <textarea id="myFeedbackText" name="feedback" class="feedback" style="width:100%;min-height:120px;padding:10px;border:1px solid #e6e6e6;border-radius:8px;resize:vertical;font-family:inherit;" required></textarea>
        </div>
        <div class="modal-actions">
          <button type="button" class="btn btn-outline" id="myFeedbackDismiss">Cancel</button>
          <button type="submit" class="btn btn-primary">Send Feedback</button>
        </div>
      </form>
    </div>
  </div>

  <footer>
    <div class="footer-content">
      <p>© 2025 BPC LINK | Online Appointment Management System</p>
      <p>Developed by BS Information Systems Students - Bulacan Polytechnic College</p>
    </div>
  </footer>
  <script>
  // Global modal management
  window.modalManager = {
    showInfoModal: function(title, message, allowRequest = false) {
      const infoModal = document.getElementById('infoModal');
      const infoModalTitle = document.getElementById('infoModalTitle');
      const infoModalMessage = document.getElementById('infoModalMessage');
      const infoModalOk = document.getElementById('infoModalOk');
      const requestBtn = document.getElementById('infoModalRequest');

      if (!infoModal) return;
      infoModalTitle.textContent = title;
      infoModalMessage.textContent = message;
      if (requestBtn) requestBtn.style.display = allowRequest ? 'block' : 'none';
      infoModal.classList.add('open');
      infoModal.setAttribute('aria-hidden', 'false');
      document.body.classList.add('modal-open');
      infoModalOk.focus();
    },
    closeInfoModal: function() {
      const infoModal = document.getElementById('infoModal');
      if (!infoModal) return;
      infoModal.classList.remove('open');
      infoModal.setAttribute('aria-hidden', 'true');
      document.body.classList.remove('modal-open');
    }
  };
  </script>
  <script>
  (function(){
    let menu;
    function getMenu(){
      if (menu) return menu;
      menu = document.createElement('div');
      menu.className = 'action-popup';
      menu.innerHTML = `
        <button class="popup-item" data-act="record">Record session</button>
        <button class="popup-item" data-act="reschedule">Reschedule</button>
        <button class="popup-item danger" data-act="cancel">Cancel</button>
      `;
      document.body.appendChild(menu);
      return menu;
    }
    function openMenu(btn){
      const m = getMenu();
      const r = btn.getBoundingClientRect();
      m.style.display = 'block';
      m.style.left = (window.scrollX + r.right - m.offsetWidth) + 'px';
      m.style.top = (window.scrollY + r.bottom + 6) + 'px';
      m.setAttribute('data-appt', btn.getAttribute('data-appt'));
      // propagate appointment date so modal logic can validate reschedule dates
      try { m.setAttribute('data-appt-date', btn.getAttribute('data-appt-date') || ''); } catch (e) {}
      // Change primary action label depending on status
      const status = (btn.getAttribute('data-status') || '').toLowerCase();
      const recBtn = m.querySelector('[data-act="record"]');
      if (recBtn) {
        recBtn.textContent = status === 'done' ? 'View minutes' : 'Record session';
        recBtn.style.display = (status === 'cancelled') ? 'none' : 'block';
        // If the action menu was opened from the All Appointments table, hide the Record option
        try {
          const isInAllPanel = Boolean(btn.closest('#all-panel'));
          if (isInAllPanel) recBtn.style.display = 'none';
        } catch (e) { /* ignore */ }
      }
      const cancelBtn = m.querySelector('[data-act="cancel"]');
      if (cancelBtn) cancelBtn.style.display = (status === 'done' || status === 'cancelled') ? 'none' : 'block';
    }
    function closeMenu(){ if (menu) menu.style.display = 'none'; }

    document.addEventListener('click', function(e){
      const btn = e.target.closest('.action-menu-btn');
      if (btn) { e.preventDefault(); openMenu(btn); return; }
      if (menu && menu.style.display === 'block' && !e.target.closest('.action-popup')) closeMenu();
    });

    document.addEventListener('click', function(e){
      const item = e.target.closest('.action-popup .popup-item');
      if (!item) return;
      const apptId = parseInt(item.closest('.action-popup').getAttribute('data-appt'));
      const menu = item.closest('.action-popup');
      closeMenu();
      if (item.getAttribute('data-act') === 'record') {
        window.location.href = 'record_session.php?appointment_id=' + encodeURIComponent(apptId);
        return;
      }
        if (item.getAttribute('data-act') === 'reschedule') {

          const apptDateStr = menu.getAttribute('data-appt-date');
          if (apptDateStr) {
            const apptDate = new Date(apptDateStr + 'T00:00:00');
            const tomorrow = new Date();
            tomorrow.setDate(tomorrow.getDate() + 1);
            tomorrow.setHours(0, 0, 0, 0);
            if (apptDate <= tomorrow) {
              window.modalManager.showInfoModal(
                'Cannot Reschedule',
                'Rescheduling is not available for appointments scheduled for tomorrow or earlier. Reschedule requests must be made at least 2 days in advance.'
              );
              return;
            }
          }
          openRescheduleModal(apptId);
          return;
        }
        if (item.getAttribute('data-act') === 'cancel') {
          // Get appointment date from menu's data-appt-date
          const apptDateStr = menu.getAttribute('data-appt-date');
          if (apptDateStr) {
            const apptDate = new Date(apptDateStr + 'T00:00:00');
            const tomorrow = new Date();
            tomorrow.setDate(tomorrow.getDate() + 1);
            tomorrow.setHours(0, 0, 0, 0);
            // If appointment is tomorrow or earlier, show info modal with request option
            if (apptDate <= tomorrow) {
              const dateStr = apptDate.toLocaleDateString('en-US', { year: 'numeric', month: 'long', day: 'numeric' });
              const message = 'The appointment on ' + dateStr + ' is happening tomorrow or earlier.\n\nAppointments must be cancelled at least 2 days in advance to give consultees enough time to adjust their plans.';
              window.pendingApptDateForRequest = apptDateStr;
              window.pendingApptIdForRequest = apptId;
              window.modalManager.showInfoModal('Cannot Cancel Appointment', message, true);
              return;
            }
          }
          openCancelModal(apptId);
        }
    });

    // BAGONG SCRIPT PARA SA TABS
    const tabButtons = document.querySelectorAll('.tab-btn');
    const tabPanels = document.querySelectorAll('.tab-panel');

    tabButtons.forEach(button => {
      button.addEventListener('click', () => {
        const tabName = button.dataset.tab;

        tabButtons.forEach(btn => btn.classList.remove('active'));
        tabPanels.forEach(panel => panel.classList.remove('active'));

        button.classList.add('active');
        document.getElementById(tabName + '-panel').classList.add('active');
      });
    });

    // Make timeslot cards clickable when they have a next appointment
    document.querySelectorAll('.timeslot-card.clickable-card').forEach(card => {
      card.addEventListener('click', (e) => {
        // Ignore clicks on internal links/buttons (so consultee links still work)
        if (e.target.closest('a') || e.target.closest('button')) return;
        const apptId = card.getAttribute('data-next-appt');
        if (apptId) {
          window.location.href = 'record_session.php?appointment_id=' + encodeURIComponent(apptId);
        }
      });
      // Also make Enter key activate when focused
      card.setAttribute('tabindex', '0');
      card.addEventListener('keypress', (e) => {
        if (e.key === 'Enter') {
          const apptId = card.getAttribute('data-next-appt');
          if (apptId) window.location.href = 'record_session.php?appointment_id=' + encodeURIComponent(apptId);
        }
      });
    });

    document.querySelectorAll('.joinmeeting-disabled').forEach(button => {
      button.addEventListener('click', (e) => {
        e.preventDefault();
        const message = button.getAttribute('data-join-message') || 'This online session is not available yet.';
        window.modalManager.showInfoModal('Join Not Available Yet', message);
      });
    });

    (function scheduleJoinAvailabilityRefresh(){
      const refreshTimes = Array.from(document.querySelectorAll('.joinmeeting-disabled'))
        .map(button => Number(button.getAttribute('data-slot-start-ts') || '0'))
        .filter(timestamp => Number.isFinite(timestamp) && timestamp > Date.now());

      if (!refreshTimes.length) return;

      const nextRefreshAt = Math.min(...refreshTimes);
      const refreshDelay = Math.max(nextRefreshAt - Date.now() + 1000, 1000);

      window.setTimeout(() => {
        window.location.reload();
      }, refreshDelay);
    })();

    // Date filter clear behavior
    const toolbarForm = document.getElementById('toolbarForm');
    const clearDateBtn = document.getElementById('clearDateBtn');
    if (toolbarForm) {
      const dateInput = toolbarForm.querySelector('input[name="date"]');
      if (dateInput) {
        dateInput.addEventListener('input', () => {
          if (clearDateBtn) clearDateBtn.style.display = dateInput.value ? 'inline-block' : 'none';
        });
      }
      if (clearDateBtn) {
        clearDateBtn.addEventListener('click', () => {
          if (dateInput) dateInput.value = '';
          // submit the form to refresh results without the date filter
          toolbarForm.submit();
        });
      }
    }

    // Auto-submit toolbar filters (debounced)
    (function(){
      if (!toolbarForm) return;
      const purposeSelect = toolbarForm.querySelector('select[name="purpose"]');
      const searchInput = toolbarForm.querySelector('input[name="q"]');
      const dateInputEl = toolbarForm.querySelector('input[name="date"]');
      let timer = null;
      const debounce = (fn, wait=450) => {
        return function(...args){
          clearTimeout(timer); timer = setTimeout(()=> fn.apply(this,args), wait);
        };
      };

      const submitForm = () => { toolbarForm.submit(); };
      const debouncedSubmit = debounce(submitForm, 450);

      if (purposeSelect) purposeSelect.addEventListener('change', () => debouncedSubmit());
      if (searchInput) searchInput.addEventListener('input', () => debouncedSubmit());
      if (dateInputEl) dateInputEl.addEventListener('change', () => debouncedSubmit());
    })();
    /* --- NEW: Client-side Table Search and Sort (copied from schedule.php) --- */
    function initializeTableControls(panelId, defaultSort = 'desc') {
      const panel = document.getElementById(panelId);
      if (!panel) return;

      const searchInput = panel.querySelector('.table-search');
      const sortSelect = panel.querySelector('.table-sort');
      const tableBody = panel.querySelector('.appts-table tbody');

      if (!searchInput || !sortSelect || !tableBody) return;

      const sortRows = () => {
        const direction = sortSelect.value;
        const rows = Array.from(tableBody.querySelectorAll('tr.appt-row'));
        rows.sort((a, b) => {
          const dateA = new Date(a.dataset.date);
          const dateB = new Date(b.dataset.date);
          if (direction === 'asc') return dateA - dateB;
          return dateB - dateA;
        });
        rows.forEach(row => tableBody.appendChild(row));
      };

      const filterRows = () => {
        const searchTerm = searchInput.value.toLowerCase();
        const rows = tableBody.querySelectorAll('tr.appt-row');
        rows.forEach(row => {
          const rowText = row.textContent.toLowerCase();
          const matches = rowText.includes(searchTerm);
          row.style.display = matches ? '' : 'none';
        });
      };

      searchInput.addEventListener('input', filterRows);
      sortSelect.addEventListener('change', sortRows);

      // set initial sort value and apply
      sortSelect.value = defaultSort;
      sortRows();
    }

    // Initialize client-side controls for All Appointments
    initializeTableControls('all-panel', 'desc');

    // Inner tabs for My Appointments (left card nav -> right panel content)
    const myNav = document.getElementById('myStatusNav');
    if (myNav) {
      const myNavItems = myNav.querySelectorAll('.my-nav-item[data-my-tab]');
      const myPanels = {
        current: document.getElementById('my-current-panel'),
        done: document.getElementById('my-done-panel'),
        cancelled: document.getElementById('my-cancelled-panel'),
        expired: document.getElementById('my-expired-panel')
      };

      const mySearchInput = document.getElementById('mySearchInput');
      const myDateInput = document.getElementById('myDateInput');
      const mySortSelect = document.getElementById('mySortSelect');
      const myFilterClearBtn = document.getElementById('myFilterClearBtn');
      const myLoadMoreButtons = document.querySelectorAll('.my-load-more-btn');
      const MY_PAGE_SIZE = 6;
      const panelVisibleCounts = new Map();

      Object.values(myPanels).forEach(panel => {
        if (panel && panel.id) panelVisibleCounts.set(panel.id, MY_PAGE_SIZE);
      });

      const resetMyPagination = () => {
        Object.values(myPanels).forEach(panel => {
          if (panel && panel.id) panelVisibleCounts.set(panel.id, MY_PAGE_SIZE);
        });
      };

      const applyMyFilters = () => {
        const q = (mySearchInput ? mySearchInput.value : '').trim().toLowerCase();
        const selectedDate = (myDateInput ? myDateInput.value : '').trim();
        const sortBy = (mySortSelect ? mySortSelect.value : 'newest').trim();

        Object.values(myPanels).forEach(panel => {
          if (!panel) return;
          const cardsList = panel.querySelector('.my-cards-list');
          const cards = panel.querySelectorAll('.my-appt-card');
          const noMatchRow = panel.querySelector('.my-no-match-row');
          const loadMoreBtn = panel.querySelector('.my-load-more-btn');
          let visibleCount = 0;
          const matchedCards = [];

          cards.forEach(card => {
            const rowDate = (card.getAttribute('data-date') || '').trim();
            const text = (card.textContent || '').toLowerCase();
            const dateOk = !selectedDate || rowDate === selectedDate;
            const searchOk = !q || text.includes(q);
            if (dateOk && searchOk) {
              matchedCards.push(card);
            } else {
              card.style.display = 'none';
            }
          });

          matchedCards.sort((a, b) => {
            const aTs = Number(a.getAttribute('data-sort-ts') || '0');
            const bTs = Number(b.getAttribute('data-sort-ts') || '0');
            if (sortBy === 'oldest' || sortBy === 'soonest') return aTs - bTs;
            return bTs - aTs;
          });

          // Reorder cards in the DOM based on current sort.
          if (cardsList) {
            matchedCards.forEach(card => cardsList.appendChild(card));
            if (noMatchRow) cardsList.appendChild(noMatchRow);
          }

          const visibleLimit = panelVisibleCounts.get(panel.id) || MY_PAGE_SIZE;
          matchedCards.forEach((card, index) => {
            const show = index < visibleLimit;
            card.style.display = show ? '' : 'none';
            if (show) visibleCount++;
          });

          if (loadMoreBtn) {
            loadMoreBtn.style.display = matchedCards.length > visibleLimit ? '' : 'none';
          }

          if (noMatchRow) {
            noMatchRow.style.display = matchedCards.length === 0 ? '' : 'none';
          }
        });
      };

      if (mySearchInput) {
        mySearchInput.addEventListener('input', () => {
          resetMyPagination();
          applyMyFilters();
        });
      }
      if (myDateInput) {
        myDateInput.addEventListener('change', () => {
          resetMyPagination();
          applyMyFilters();
        });
      }
      if (mySortSelect) {
        mySortSelect.addEventListener('change', () => {
          resetMyPagination();
          applyMyFilters();
        });
      }
      if (myFilterClearBtn) {
        myFilterClearBtn.addEventListener('click', () => {
          if (mySearchInput) mySearchInput.value = '';
          if (myDateInput) myDateInput.value = '';
          if (mySortSelect) mySortSelect.value = 'newest';
          resetMyPagination();
          applyMyFilters();
        });
      }

      myLoadMoreButtons.forEach(btn => {
        btn.addEventListener('click', () => {
          const panelId = btn.getAttribute('data-panel-id') || '';
          if (!panelId) return;
          const currentLimit = panelVisibleCounts.get(panelId) || MY_PAGE_SIZE;
          panelVisibleCounts.set(panelId, currentLimit + MY_PAGE_SIZE);
          applyMyFilters();
        });
      });

      myNavItems.forEach(item => {
        item.addEventListener('click', () => {
          const tab = item.getAttribute('data-my-tab');
          myNavItems.forEach(btn => btn.classList.remove('active'));
          Object.values(myPanels).forEach(panel => panel && panel.classList.remove('active'));
          item.classList.add('active');
          if (myPanels[tab]) myPanels[tab].classList.add('active');
        });
      });

      applyMyFilters();

      // Join polling state management
      const joinPollers = new Map();

      function stopJoinPoller(apptId) {
        const poller = joinPollers.get(apptId);
        if (poller && poller.timer) {
          clearInterval(poller.timer);
          joinPollers.delete(apptId);
        }
      }

      function setAskJoinButtonState(button, text, disabled) {
        if (!button) return;
        button.textContent = text;
        const isDisabled = !!disabled;
        button.disabled = isDisabled;
        if (isDisabled) {
          button.classList.add('is-blocked');
          button.setAttribute('aria-disabled', 'true');
        } else {
          button.classList.remove('is-blocked');
          button.removeAttribute('aria-disabled');
        }
      }

      function formatAskJoinCountdown(remainingMs) {
        const totalMinutes = Math.max(0, Math.ceil(remainingMs / 60000));
        const hours = Math.floor(totalMinutes / 60);
        const minutes = totalMinutes % 60;
        return hours + 'h ' + minutes + 'm left before start';
      }

      function refreshAskJoinButtons(root) {
        const scope = root || document;
        const nowMs = Date.now();

        scope.querySelectorAll('.my-btn-join-call[data-start-ts]').forEach(button => {
          const startTs = Number(button.getAttribute('data-start-ts') || '0');
          if (!startTs) return;

          const startMs = startTs * 1000;
          const remainingMs = startMs - nowMs;
          const countdownEl = button.parentElement ? button.parentElement.querySelector('.ask-join-countdown') : null;

          if (remainingMs > 0) {
            button.disabled = true;
            button.setAttribute('data-ask-locked', '1');
            if (countdownEl) {
              countdownEl.textContent = formatAskJoinCountdown(remainingMs);
              countdownEl.style.display = 'inline-block';
              button.style.display = 'none';
            } else {
              button.style.display = '';
              button.textContent = formatAskJoinCountdown(remainingMs);
            }
            return;
          }

          if (countdownEl) countdownEl.style.display = 'none';
          button.style.display = '';

          const card = button.closest('.my-appt-card');
          const canAskNow = card
            ? (card.getAttribute('data-can-ask-join') === '1')
            : (button.getAttribute('data-can-ask-join') === '1');

          if (canAskNow) {
            button.disabled = false;
            button.removeAttribute('data-ask-locked');
            button.textContent = 'Ask to Join';
            return;
          }

          const waitLabel = button.getAttribute('data-post-open-label') || 'Waiting for your turn';
          button.disabled = true;
          button.setAttribute('data-ask-locked', '1');
          button.textContent = waitLabel;
        });
      }

      refreshAskJoinButtons();
      setInterval(() => refreshAskJoinButtons(), 15000);

      async function checkJoinAdmission(apptId, joinUrl, requestNotificationId, button) {
        if (!apptId) {
          stopJoinPoller(apptId);
          return;
        }

        const query = 'action=check_admission'
          + '&appointment_id=' + encodeURIComponent(String(apptId))
          + '&since_request_id=' + encodeURIComponent(String(requestNotificationId || 0));

        try {
          const response = await fetch('../api/video_join_request.php?' + query, { cache: 'no-store' });
          if (!response.ok) return;

          const payload = await response.json();
          if (!payload || payload.success !== true) return;

          if (payload.admitted) {
            stopJoinPoller(apptId);
            setAskJoinButtonState(button, 'Joining...', true);
            window.modalManager.showInfoModal('Approved', 'Redirecting to video call...');
            setTimeout(function() {
              window.location.href = joinUrl;
            }, 500);
          }
        } catch (error) {
          console.error('Failed to check join admission:', error);
        }
      }

      function startJoinAdmissionPolling(appointmentId, joinUrl, requestNotificationId, button) {
        const apptId = Number(appointmentId || 0);
        if (!apptId) return;

        stopJoinPoller(apptId);
        const tick = function() {
          checkJoinAdmission(apptId, joinUrl, requestNotificationId, button);
        };

        tick();
        const timer = setInterval(tick, 2500);
        joinPollers.set(apptId, {
          timer: timer,
          button: button
        });
      }

      const myDetailModal = document.getElementById('myDetailModal');
      const myDetailBody = document.getElementById('myDetailBody');
      const myDetailClose = document.getElementById('myDetailClose');
      const myCancelModal = document.getElementById('myCancelModal');
      const myCancelClose = document.getElementById('myCancelClose');
      const myCancelDismiss = document.getElementById('myCancelDismiss');
      const myCancelForm = document.getElementById('myCancelForm');
      const myCancelAppointmentId = document.getElementById('myCancelAppointmentId');
      const myCancelReason = document.getElementById('myCancelReason');
      const myFeedbackModal = document.getElementById('myFeedbackModal');
      const myFeedbackClose = document.getElementById('myFeedbackClose');
      const myFeedbackDismiss = document.getElementById('myFeedbackDismiss');
      const myFeedbackForm = document.getElementById('myFeedbackForm');
      const myFeedbackAppointmentId = document.getElementById('myFeedbackAppointmentId');
      const myFeedbackText = document.getElementById('myFeedbackText');

      function openMyDetailModal(html) {
        if (!myDetailModal || !myDetailBody) return;
        myDetailBody.innerHTML = html;
        myDetailModal.classList.add('open');
        myDetailModal.setAttribute('aria-hidden', 'false');
      }

      function closeMyDetailModal() {
        if (!myDetailModal) return;
        myDetailModal.classList.remove('open');
        myDetailModal.setAttribute('aria-hidden', 'true');
      }

      function openMyCancelModal(appointmentId) {
        if (!myCancelModal || !myCancelAppointmentId || !myCancelReason) return;
        myCancelAppointmentId.value = String(appointmentId || '');
        myCancelReason.value = '';
        myCancelModal.classList.add('open');
        myCancelModal.setAttribute('aria-hidden', 'false');
        myCancelReason.focus();
      }

      function closeMyCancelModal() {
        if (!myCancelModal) return;
        myCancelModal.classList.remove('open');
        myCancelModal.setAttribute('aria-hidden', 'true');
      }

      function openMyFeedbackModal(appointmentId, existingFeedback) {
        if (!myFeedbackModal || !myFeedbackAppointmentId || !myFeedbackText) return;
        myFeedbackAppointmentId.value = String(appointmentId || '');
        myFeedbackText.value = String(existingFeedback || '');
        myFeedbackModal.classList.add('open');
        myFeedbackModal.setAttribute('aria-hidden', 'false');
        myFeedbackText.focus();
      }

      function closeMyFeedbackModal() {
        if (!myFeedbackModal) return;
        myFeedbackModal.classList.remove('open');
        myFeedbackModal.setAttribute('aria-hidden', 'true');
      }

      function esc(s) {
        return String(s || '')
          .replace(/&/g, '&amp;')
          .replace(/</g, '&lt;')
          .replace(/>/g, '&gt;')
          .replace(/"/g, '&quot;')
          .replace(/'/g, '&#039;');
      }

      if (myDetailClose) myDetailClose.addEventListener('click', closeMyDetailModal);
      if (myDetailModal) {
        myDetailModal.addEventListener('click', function(e) {
          if (e.target === myDetailModal) closeMyDetailModal();
        });
      }
      if (myCancelClose) myCancelClose.addEventListener('click', closeMyCancelModal);
      if (myCancelDismiss) myCancelDismiss.addEventListener('click', closeMyCancelModal);
      if (myCancelModal) {
        myCancelModal.addEventListener('click', function(e) {
          if (e.target === myCancelModal) closeMyCancelModal();
        });
      }
      if (myFeedbackClose) myFeedbackClose.addEventListener('click', closeMyFeedbackModal);
      if (myFeedbackDismiss) myFeedbackDismiss.addEventListener('click', closeMyFeedbackModal);
      if (myFeedbackModal) {
        myFeedbackModal.addEventListener('click', function(e) {
          if (e.target === myFeedbackModal) closeMyFeedbackModal();
        });
      }

      if (myCancelForm) {
        myCancelForm.addEventListener('submit', function(ev) {
          ev.preventDefault();
          const appointmentId = Number((myCancelAppointmentId && myCancelAppointmentId.value) || '0');
          if (!appointmentId) {
            window.modalManager.showInfoModal('Unable to Cancel', 'Appointment id is missing.');
            return;
          }

          const fd = new FormData();
          fd.append('appointment_id', String(appointmentId));
          fd.append('reason', String((myCancelReason && myCancelReason.value) || ''));

          if (typeof showLoader === 'function') showLoader();
          fetch('../consultee_php/cancel_appointment.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(j => {
              if (typeof hideLoader === 'function') hideLoader();
              if (j && j.success) {
                closeMyCancelModal();
                window.modalManager.showInfoModal('Request Sent', 'Your cancellation request was submitted successfully.');
                window.setTimeout(() => window.location.reload(), 700);
              } else {
                window.modalManager.showInfoModal('Unable to Cancel', (j && j.message) ? j.message : 'Failed to submit cancellation request.');
              }
            })
            .catch(() => {
              if (typeof hideLoader === 'function') hideLoader();
              window.modalManager.showInfoModal('Network Error', 'Failed to send cancellation request. Please try again.');
            });
        });
      }

      if (myFeedbackForm) {
        myFeedbackForm.addEventListener('submit', function(ev) {
          ev.preventDefault();
          const appointmentId = Number((myFeedbackAppointmentId && myFeedbackAppointmentId.value) || '0');
          const feedbackText = String((myFeedbackText && myFeedbackText.value) || '').trim();
          if (!appointmentId || feedbackText === '') {
            window.modalManager.showInfoModal('Unable to Submit', 'Please enter your feedback first.');
            return;
          }

          const fd = new FormData(myFeedbackForm);
          if (typeof showLoader === 'function') showLoader();
          fetch('appointment.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(j => {
              if (typeof hideLoader === 'function') hideLoader();
              if (j && j.success) {
                closeMyFeedbackModal();
                window.modalManager.showInfoModal('Feedback Submitted', j.message || 'Feedback submitted successfully.');
                try {
                  const card = document.querySelector('.my-appt-card[data-appointment-id="' + String(appointmentId) + '"]');
                  if (card) card.setAttribute('data-feedback', feedbackText);
                } catch (e) { /* ignore */ }
              } else {
                window.modalManager.showInfoModal('Unable to Submit', (j && j.message) ? j.message : 'Failed to save feedback.');
              }
            })
            .catch(() => {
              if (typeof hideLoader === 'function') hideLoader();
              window.modalManager.showInfoModal('Network Error', 'Failed to submit feedback. Please try again.');
            });
        });
      }

      document.addEventListener('click', function(e) {
        // Handle inline Join Call button (on card, not in modal)
        const inlineJoinBtn = e.target.closest('.my-appt-card .my-btn-join-call');
        if (inlineJoinBtn) {
          if (inlineJoinBtn.disabled || inlineJoinBtn.getAttribute('data-ask-locked') === '1') return;

          const card = inlineJoinBtn.closest('.my-appt-card');
          const appointmentId = Number(inlineJoinBtn.getAttribute('data-appointment-id') || '0');

          if (!appointmentId || !card) {
            window.modalManager.showInfoModal('Error', 'Appointment data is missing.');
            return;
          }

          setAskJoinButtonState(inlineJoinBtn, 'Sending request...', true);

          const joinUrl = '../includes/video_call.php?appointment_id=' + encodeURIComponent(String(appointmentId));

          fetch('../api/video_join_request.php', {
            method: 'POST',
            headers: {
              'Content-Type': 'application/json'
            },
            body: JSON.stringify({
              action: 'request_join',
              appointment_id: appointmentId
            })
          })
          .then(r => r.json().then(j => ({ ok: r.ok, json: j })).catch(() => ({ ok: r.ok, json: null })))
          .then(result => {
            const payload = result.json;
            if (!result.ok || !payload || payload.success !== true) {
              const message = (payload && payload.message) ? payload.message : 'Unable to send join request.';
              throw new Error(message);
            }

            if (payload.already_admitted) {
              setAskJoinButtonState(inlineJoinBtn, 'Joining...', true);
              window.modalManager.showInfoModal('Approved', 'Redirecting to video call...');
              setTimeout(function() {
                window.location.href = joinUrl;
              }, 500);
              return;
            }

            const requestNotificationId = Number(payload.request_notification_id || 0);
            setAskJoinButtonState(inlineJoinBtn, 'Waiting for approval...', true);
            window.modalManager.showInfoModal('Request Sent', 'Waiting for admission. Please wait while the consultant approves your request...');
            startJoinAdmissionPolling(appointmentId, joinUrl, requestNotificationId, inlineJoinBtn);
          })
          .catch(error => {
            const msg = error.message || 'Unable to send join request.';
            if (/consultation has ended/i.test(msg)) {
              setAskJoinButtonState(inlineJoinBtn, 'Consultation has ended', true);
              inlineJoinBtn.setAttribute('data-ask-locked', '1');
              if (card) {
                card.setAttribute('data-consultation-ended', '1');
                card.setAttribute('data-can-ask-join', '0');
                card.setAttribute('data-ask-wait-text', 'Consultation has ended');
              }
            } else {
              setAskJoinButtonState(inlineJoinBtn, 'Ask to Join', false);
            }
            window.modalManager.showInfoModal('Error', msg);
          });

          return;
        }

        // Handle Join Call button inside modal
        const joinBtn = e.target.closest('.my-btn-join-call');
        if (joinBtn && !inlineJoinBtn) {
          if (joinBtn.disabled || joinBtn.getAttribute('data-ask-locked') === '1') return;

          const appointmentId = joinBtn.getAttribute('data-appointment-id') || '';

          if (!appointmentId) {
            window.modalManager.showInfoModal('Error', 'Appointment ID is missing.');
            return;
          }

          setAskJoinButtonState(joinBtn, 'Sending request...', true);

          const joinUrl = '../includes/video_call.php?appointment_id=' + encodeURIComponent(String(appointmentId));

          fetch('../api/video_join_request.php', {
            method: 'POST',
            headers: {
              'Content-Type': 'application/json'
            },
            body: JSON.stringify({
              action: 'request_join',
              appointment_id: appointmentId
            })
          })
          .then(r => r.json().then(j => ({ ok: r.ok, json: j })).catch(() => ({ ok: r.ok, json: null })))
          .then(result => {
            const payload = result.json;
            if (!result.ok || !payload || payload.success !== true) {
              const message = (payload && payload.message) ? payload.message : 'Unable to send join request.';
              throw new Error(message);
            }

            if (payload.already_admitted) {
              setAskJoinButtonState(joinBtn, 'Joining...', true);
              closeMyDetailModal();
              window.modalManager.showInfoModal('Approved', 'Redirecting to video call...');
              setTimeout(function() {
                window.location.href = joinUrl;
              }, 500);
              return;
            }

            const requestNotificationId = Number(payload.request_notification_id || 0);
            setAskJoinButtonState(joinBtn, 'Waiting for approval...', true);
            closeMyDetailModal();
            window.modalManager.showInfoModal('Request Sent', 'Waiting for admission. Please wait while the consultant approves your request...');
            startJoinAdmissionPolling(appointmentId, joinUrl, requestNotificationId, joinBtn);
          })
          .catch(error => {
            const msg = error.message || 'Unable to send join request.';
            if (/consultation has ended/i.test(msg)) {
              setAskJoinButtonState(joinBtn, 'Consultation has ended', true);
              joinBtn.setAttribute('data-ask-locked', '1');
              const modalApptId = Number(appointmentId || 0);
              if (modalApptId > 0) {
                const linkedCard = document.querySelector('.my-appt-card[data-appointment-id="' + String(modalApptId) + '"]');
                if (linkedCard) {
                  linkedCard.setAttribute('data-consultation-ended', '1');
                  linkedCard.setAttribute('data-can-ask-join', '0');
                  linkedCard.setAttribute('data-ask-wait-text', 'Consultation has ended');
                }
              }
            } else {
              setAskJoinButtonState(joinBtn, 'Ask to Join', false);
            }
            window.modalManager.showInfoModal('Error', msg);
          });

          return;
        }

        const card = e.target.closest('.my-appt-card');
        if (!card) return;

        const viewBtn = e.target.closest('.my-btn-view');
        if (viewBtn && card) {
          const avatarEl = card.querySelector('.my-appt-avatar');
          const avatar = avatarEl ? avatarEl.getAttribute('src') : '';
          const consultant = card.getAttribute('data-consultant') || 'Consultant';
          const service = card.getAttribute('data-service') || 'Service';
          const mode = card.getAttribute('data-mode') || 'N/A';
          const dateText = card.getAttribute('data-date-label') || '';
          const timeText = card.getAttribute('data-time-label') || '';
          const office = card.getAttribute('data-office') || '';
          const status = card.getAttribute('data-status') || '';
          const queueNumber = card.getAttribute('data-queue-number') || '—';
          const meetingLink = card.getAttribute('data-meeting-link') || '';
          const joinUrlValue = card.getAttribute('data-join-url') || '';
          const appointmentId = card.getAttribute('data-appointment-id') || '';
          const canAskJoin = card.getAttribute('data-can-ask-join') === '1';
          const askOpenTs = Number(card.getAttribute('data-ask-open-ts') || '0');
          const startTs = Number(card.getAttribute('data-start-ts') || '0');
          const consultationEnded = card.getAttribute('data-consultation-ended') === '1';
          const askWaitText = card.getAttribute('data-ask-wait-text') || 'Waiting for your turn';
          const isOnlineMode = String(mode || '').toLowerCase() === 'online';

          let html =
            '<div class="my-detail-top">'
              + '<img class="my-detail-avatar" src="' + esc(avatar) + '" alt="Consultant">'
              + '<div>'
                + '<div class="my-detail-name">' + esc(consultant) + '</div>'
                + '<div class="my-detail-sub">' + esc(office || '') + '</div>'
              + '</div>'
            + '</div>'
            + '<div class="my-detail-row"><span class="my-detail-label">Service:</span> ' + esc(service) + '</div>'
            + '<div class="my-detail-row"><span class="my-detail-label">Status:</span> ' + esc(status.charAt(0).toUpperCase() + status.slice(1)) + '</div>'
            + '<div class="my-detail-row"><span class="my-detail-label">Queue Number:</span> <strong style="margin-left: 8px; color: #1f2c6c;">#' + esc(queueNumber) + '</strong></div>'
            + '<div class="my-detail-row"><span class="my-detail-label">Date:</span> ' + esc(dateText) + '</div>'
            + '<div class="my-detail-row"><span class="my-detail-label">Time:</span> ' + esc(timeText) + '</div>'
            + '<div class="my-detail-row"><span class="my-detail-label">Mode:</span> ' + esc(mode) + '</div>';

          // Add Join Call button for current appointments only
          if (status === 'approved' && isOnlineMode && canAskJoin) {
            html += '<div class="my-detail-row" style="margin-top: 12px;">'
              + '<button type="button" class="btn btn-primary my-btn-join-call" data-appointment-id="' + esc(appointmentId) + '" data-join-url="' + esc(joinUrlValue) + '">Ask to Join</button>'
              + '</div>';
          } else if (status === 'approved' && isOnlineMode && consultationEnded) {
            html += '<div class="my-detail-row" style="margin-top: 12px;">'
              + '<button type="button" class="btn btn-primary my-btn-join-call" data-appointment-id="' + esc(appointmentId) + '" data-join-url="' + esc(joinUrlValue) + '" data-start-ts="' + esc(String(startTs || 0)) + '" data-post-open-label="Consultation has ended" data-can-ask-join="0" data-ask-locked="1" disabled>Consultation has ended</button>'
              + '</div>';
          } else if (status === 'approved' && isOnlineMode && askOpenTs > 0 && startTs > 0 && (Date.now() >= (askOpenTs * 1000)) && (Date.now() < (startTs * 1000))) {
            html += '<div class="my-detail-row" style="margin-top: 12px;">'
              + '<button type="button" class="btn btn-primary my-btn-join-call" data-appointment-id="' + esc(appointmentId) + '" data-join-url="' + esc(joinUrlValue) + '" data-ask-open-ts="' + esc(String(askOpenTs)) + '" data-start-ts="' + esc(String(startTs)) + '" data-post-open-label="' + esc(askWaitText) + '" data-can-ask-join="0" data-ask-locked="1" disabled style="display:none;">Ask to Join</button>'
              + '<span class="ask-join-countdown">--h --m left before start</span>'
              + '</div>';
          } else if (status === 'approved' && isOnlineMode && startTs > 0 && Date.now() >= (startTs * 1000)) {
            html += '<div class="my-detail-row" style="margin-top: 12px;">'
              + '<button type="button" class="btn btn-primary my-btn-join-call" data-appointment-id="' + esc(appointmentId) + '" data-join-url="' + esc(joinUrlValue) + '" data-start-ts="' + esc(String(startTs)) + '" data-post-open-label="' + esc(askWaitText) + '" data-can-ask-join="0" data-ask-locked="1" disabled>' + esc(askWaitText) + '</button>'
              + '</div>';
          }

          openMyDetailModal(html);
          refreshAskJoinButtons(myDetailModal);
          return;
        }

        const reasonBtn = e.target.closest('.my-btn-reason');
        if (reasonBtn && card) {
          const reason = (card.getAttribute('data-reason') || '').trim();
          const service = card.getAttribute('data-service') || 'Service';
          const html =
            '<div class="my-detail-row"><span class="my-detail-label">Service:</span> ' + esc(service) + '</div>'
            + '<div class="my-detail-row"><span class="my-detail-label">Reason:</span> ' + esc(reason || 'No reason was provided for this cancellation.') + '</div>';
          openMyDetailModal(html);
          return;
        }

        const feedbackBtn = e.target.closest('.my-btn-feedback');
        if (feedbackBtn && card) {
          const appointmentId = Number(card.getAttribute('data-appointment-id') || '0');
          if (!appointmentId) return;
          const existingFeedback = card.getAttribute('data-feedback') || '';
          openMyFeedbackModal(appointmentId, existingFeedback);
          return;
        }

        const cancelBtn = e.target.closest('.my-btn-cancel');
        if (cancelBtn && card) {
          const appointmentId = Number(card.getAttribute('data-appointment-id') || '0');
          if (!appointmentId) return;

          openMyCancelModal(appointmentId);
          return;
        }
      });
    }
    /* --- END: Client-side Table Search and Sort --- */
  })();
  </script>
  <script>
  (function(){
    const modal = document.getElementById('myBookingModal');
    const openBtn = document.getElementById('openMyBookingModal');
    const closeBtn = document.getElementById('myBookingClose');
    const cancelBtn = document.getElementById('myBookingCancel');
    const submitBtn = document.getElementById('myBookingSubmit');
    const form = document.getElementById('myBookingForm');

    const officeSelect = document.getElementById('myOfficeSelect');
    const serviceWrap = document.getElementById('myServiceWrap');
    const consultantSelect = document.getElementById('myConsultantSelect');
    const dateSelect = document.getElementById('myDateSelect');
    const timeSelect = document.getElementById('myTimeSelect');
    const availabilityInput = document.getElementById('myAvailabilityInput');
    const timeConflictText = document.getElementById('myTimeConflictText');

    const loggedInUserId = <?= (int)$user_id ?>;

    if (!modal || !openBtn || !form) return;

    function escapeHtml(s) {
      return String(s || '').replace(/[&<>"']/g, function(c){
        return ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'})[c];
      });
    }

    function formatTime(t) {
      if (!t) return '';
      const m = String(t).match(/^(\d{1,2}):(\d{2})/);
      if (!m) return t;
      let h = parseInt(m[1], 10);
      const min = m[2];
      const ap = h < 12 ? 'AM' : 'PM';
      const hh = (h % 12) || 12;
      return hh + ':' + min + ' ' + ap;
    }

    function isFacultyOfficeSelected() {
      if (!officeSelect) return false;
      const selectedOption = officeSelect.options[officeSelect.selectedIndex];
      if (!selectedOption) return false;
      return selectedOption.text.trim().toLowerCase() === 'faculty office';
    }

    function getConsultantNoun(lowercase = false) {
      const noun = isFacultyOfficeSelected() ? 'Teacher' : 'Staff';
      return lowercase ? noun.toLowerCase() : noun;
    }

    function updateConsultantLabels() {
      const stepLabel = document.getElementById('myConsultantStepLabel');
      if (stepLabel) {
        stepLabel.textContent = '3. Select ' + getConsultantNoun();
      }
    }

    function resetFormState() {
      form.reset();
      updateConsultantLabels();
      serviceWrap.innerHTML = '<div class="my-booking-muted">Select an office first.</div>';
      consultantSelect.innerHTML = '<option value="">Select a service first</option>';
      dateSelect.innerHTML = '<option value="">Select ' + getConsultantNoun(true) + ' first</option>';
      timeSelect.innerHTML = '<option value="">Select date first</option>';
      availabilityInput.value = '';
      if (timeConflictText) timeConflictText.textContent = '';
    }

    function openModal() {
      resetFormState();
      modal.classList.add('open');
      modal.setAttribute('aria-hidden', 'false');
      document.body.classList.add('modal-open');
      officeSelect.focus();
    }

    function closeModal() {
      modal.classList.remove('open');
      modal.setAttribute('aria-hidden', 'true');
      document.body.classList.remove('modal-open');
    }

    async function validateSelectedSlotConflict(availabilityId) {
      const slotId = Number(availabilityId || 0);
      if (!slotId) return { success: false, conflict: false, message: 'Invalid time slot selected.' };

      const payload = new FormData();
      payload.set('action', 'check_booking_conflict');
      payload.set('availability_id', String(slotId));

      try {
        const response = await fetch('appointment.php', { method: 'POST', body: payload });
        const result = await response.json();
        if (!response.ok || !result || result.success !== true) {
          return {
            success: false,
            conflict: false,
            message: (result && result.message) ? result.message : 'Unable to validate selected schedule.'
          };
        }

        return {
          success: true,
          conflict: !!result.conflict,
          message: (result && result.message) ? result.message : ''
        };
      } catch (error) {
        return { success: false, conflict: false, message: 'Unable to validate selected schedule.' };
      }
    }

    async function annotateLoadedTimeSlotConflicts() {
      const options = Array.from(timeSelect.options || []);
      const realOptions = options.filter(opt => String(opt.value || '').trim() !== '');

      if (timeConflictText) timeConflictText.textContent = '';

      if (!realOptions.length) return;

      let conflictCount = 0;

      for (const opt of realOptions) {
        const baseText = String(opt.getAttribute('data-base-text') || opt.textContent || '');
        opt.setAttribute('data-base-text', baseText);
        opt.textContent = baseText;
        opt.disabled = false;
        opt.removeAttribute('data-slot-conflict');

        const validation = await validateSelectedSlotConflict(opt.value);
        if (validation.success && validation.conflict) {
          conflictCount++;
          opt.setAttribute('data-slot-conflict', '1');
          opt.disabled = true;
          opt.textContent = baseText + ' - Conflict with your schedule';
        }
      }

      if (conflictCount === realOptions.length && timeConflictText) {
        timeConflictText.textContent = 'No available time (conflict)';
      }
    }

    openBtn.addEventListener('click', openModal);
    if (closeBtn) closeBtn.addEventListener('click', closeModal);
    if (cancelBtn) cancelBtn.addEventListener('click', closeModal);
    modal.addEventListener('click', function(e){ if (e.target === modal) closeModal(); });

    officeSelect.addEventListener('change', function(){
      updateConsultantLabels();
      const officeId = officeSelect.value;
      serviceWrap.innerHTML = '<div class="my-booking-muted">Loading services...</div>';
      consultantSelect.innerHTML = '<option value="">Select a service first</option>';
      dateSelect.innerHTML = '<option value="">Select ' + getConsultantNoun(true) + ' first</option>';
      timeSelect.innerHTML = '<option value="">Select date first</option>';
      availabilityInput.value = '';

      if (!officeId) {
        serviceWrap.innerHTML = '<div class="my-booking-muted">Select an office first.</div>';
        return;
      }

      fetch('../consultee_php/get_services_by_office.php?office_id=' + encodeURIComponent(officeId))
        .then(r => r.json())
        .then(function(list){
          serviceWrap.innerHTML = '';
          if (!Array.isArray(list) || list.length === 0) {
            serviceWrap.innerHTML = '<div class="my-booking-muted">No services found for this office.</div>';
            return;
          }

          list.forEach(function(s){
            const item = document.createElement('label');
            item.className = 'my-service-option';
            item.innerHTML = '<input type="radio" name="service_choice" value="' + escapeHtml(s.offer_id) + '"> <span>' + escapeHtml(s.offer_name) + '</span>';
            serviceWrap.appendChild(item);
          });

          const other = document.createElement('label');
          other.className = 'my-service-option';
          other.innerHTML = '<input type="radio" name="service_choice" value="other"> <span>Other...</span>';
          serviceWrap.appendChild(other);

          const custom = document.createElement('input');
          custom.type = 'text';
          custom.name = 'custom_service_text';
          custom.id = 'myCustomServiceInput';
          custom.className = 'my-booking-control';
          custom.placeholder = 'Please specify service...';
          custom.style.display = 'none';
          custom.style.marginTop = '8px';
          serviceWrap.appendChild(custom);
        })
        .catch(function(){
          serviceWrap.innerHTML = '<div class="my-booking-muted">Failed to load services.</div>';
        });
    });

    serviceWrap.addEventListener('change', function(e){
      if (e.target.name !== 'service_choice') return;

      const officeId = officeSelect.value;
      const selectedValue = e.target.value;
      const customInput = document.getElementById('myCustomServiceInput');
      if (customInput) {
        customInput.style.display = selectedValue === 'other' ? 'block' : 'none';
        if (selectedValue !== 'other') customInput.value = '';
      }

      consultantSelect.innerHTML = '<option value="">Loading ' + getConsultantNoun(true) + 's...</option>';
      dateSelect.innerHTML = '<option value="">Select ' + getConsultantNoun(true) + ' first</option>';
      timeSelect.innerHTML = '<option value="">Select date first</option>';
      availabilityInput.value = '';

      if (!officeId) {
        consultantSelect.innerHTML = '<option value="">Select office first</option>';
        return;
      }

      const endpoint = selectedValue === 'other'
        ? '../consultee_php/get_consultants.php?office_id=' + encodeURIComponent(officeId)
        : '../consultee_php/get_consultants_by_service.php?office_id=' + encodeURIComponent(officeId) + '&offer_id=' + encodeURIComponent(selectedValue);

      fetch(endpoint)
        .then(r => r.json())
        .then(function(list){
          consultantSelect.innerHTML = '<option value="">Select ' + getConsultantNoun() + '</option>';
          if (!Array.isArray(list) || list.length === 0) {
            consultantSelect.innerHTML = '<option value="">No ' + getConsultantNoun(true) + 's available</option>';
            return;
          }

          list.forEach(function(c){
            const consultantId = Number(c.consultant_id || 0);
            if (consultantId === loggedInUserId) return;
            const opt = document.createElement('option');
            opt.value = String(consultantId);
            opt.textContent = (c.first_name || '') + ' ' + (c.last_name || '');
            consultantSelect.appendChild(opt);
          });

          if (consultantSelect.options.length === 1) {
            consultantSelect.innerHTML = '<option value="">No other ' + getConsultantNoun(true) + 's available (self booking is not allowed)</option>';
          }
        })
        .catch(function(){
          consultantSelect.innerHTML = '<option value="">Failed to load ' + getConsultantNoun(true) + 's</option>';
        });
    });

    consultantSelect.addEventListener('change', function(){
      const consultantId = consultantSelect.value;
      dateSelect.innerHTML = '<option value="">Loading dates...</option>';
      timeSelect.innerHTML = '<option value="">Select date first</option>';
      availabilityInput.value = '';
      if (timeConflictText) timeConflictText.textContent = '';

      if (!consultantId) {
        dateSelect.innerHTML = '<option value="">Select ' + getConsultantNoun(true) + ' first</option>';
        return;
      }

      fetch('../consultee_php/get_dates.php?consultant_id=' + encodeURIComponent(consultantId))
        .then(r => r.json())
        .then(function(list){
          dateSelect.innerHTML = '<option value="">Select Available Date</option>';
          if (!Array.isArray(list) || list.length === 0) {
            dateSelect.innerHTML = '<option value="">No available dates</option>';
            return;
          }

          list.forEach(function(item){
            try {
              const d = new Date(item.date + 'T00:00:00');
              if (isNaN(d.getTime()) || d.getDay() === 0) return;
              const opt = document.createElement('option');
              opt.value = item.date;
              opt.textContent = d.toLocaleDateString('en-US', { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' });
              dateSelect.appendChild(opt);
            } catch (err) {}
          });

          if (dateSelect.options.length === 1) {
            dateSelect.innerHTML = '<option value="">No available dates</option>';
          }
        })
        .catch(function(){
          dateSelect.innerHTML = '<option value="">Failed to load dates</option>';
        });
    });

    dateSelect.addEventListener('change', function(){
      const consultantId = consultantSelect.value;
      const date = dateSelect.value;
      availabilityInput.value = '';
      if (timeConflictText) timeConflictText.textContent = '';

      timeSelect.innerHTML = '<option value="">Loading times...</option>';
      if (!consultantId || !date) {
        timeSelect.innerHTML = '<option value="">Select date first</option>';
        return;
      }

      fetch('../consultee_php/get_times.php?consultant_id=' + encodeURIComponent(consultantId) + '&date=' + encodeURIComponent(date))
        .then(r => r.json())
        .then(function(list){
          timeSelect.innerHTML = '<option value="">Select Available Time</option>';
          if (!Array.isArray(list) || list.length === 0) {
            timeSelect.innerHTML = '<option value="">No available times</option>';
            return;
          }

          const now = new Date();
          const todayDate = now.getFullYear() + '-' + String(now.getMonth() + 1).padStart(2, '0') + '-' + String(now.getDate()).padStart(2, '0');
          const currentTime = String(now.getHours()).padStart(2, '0') + ':' + String(now.getMinutes()).padStart(2, '0');
          const isToday = date === todayDate;

          list.forEach(function(slot){
            if (isToday && slot.time_start <= currentTime) return;
            const opt = document.createElement('option');
            opt.value = String(slot.availability_id);
            const modeLabel = slot.mode === 'online' ? 'Online Meeting' : 'Face-to-Face';
            const optionText = formatTime(slot.time_start) + ' - ' + formatTime(slot.time_end) + ' (' + modeLabel + ')';
            opt.textContent = optionText;
            opt.setAttribute('data-base-text', optionText);
            timeSelect.appendChild(opt);
          });

          if (timeSelect.options.length === 1) {
            timeSelect.innerHTML = '<option value="">No available times</option>';
          } else {
            annotateLoadedTimeSlotConflicts();
          }
        })
        .catch(function(){
          timeSelect.innerHTML = '<option value="">Failed to load times</option>';
          if (timeConflictText) timeConflictText.textContent = '';
        });
    });

    timeSelect.addEventListener('change', async function(){
      const selectedAvailabilityId = String(timeSelect.value || '').trim();
      availabilityInput.value = selectedAvailabilityId;
      if (timeConflictText) timeConflictText.textContent = '';

      if (!selectedAvailabilityId) return;

      const selectedOption = timeSelect.options[timeSelect.selectedIndex];
      if (selectedOption && selectedOption.getAttribute('data-slot-conflict') === '1') {
        if (timeConflictText) timeConflictText.textContent = 'Selected schedule conflicts with your own schedule';
        timeSelect.value = '';
        availabilityInput.value = '';
        return;
      }

      submitBtn.disabled = true;
      const validation = await validateSelectedSlotConflict(selectedAvailabilityId);
      submitBtn.disabled = false;

      if (!validation.success) {
        if (timeConflictText) {
          timeConflictText.textContent = validation.message || 'Unable to validate selected schedule. Please try another time slot.';
        }
        timeSelect.value = '';
        availabilityInput.value = '';
        return;
      }

      if (validation.conflict) {
        if (timeConflictText) timeConflictText.textContent = 'Selected schedule conflicts with your own schedule';
        timeSelect.value = '';
        availabilityInput.value = '';
      }
    });

    submitBtn.addEventListener('click', function(){
      const serviceChoice = form.querySelector('input[name="service_choice"]:checked');
      const customInput = document.getElementById('myCustomServiceInput');

      if (!serviceChoice) {
        alert('Please select a service.');
        return;
      }
      if (serviceChoice.value === 'other' && (!customInput || !customInput.value.trim())) {
        alert('Please specify your custom service.');
        return;
      }
      if (!consultantSelect.value) {
        alert('Please select a ' + getConsultantNoun(true) + '.');
        return;
      }
      if (Number(consultantSelect.value) === loggedInUserId) {
        alert('You cannot book an appointment with yourself.');
        return;
      }
      if (!dateSelect.value) {
        alert('Please select a date.');
        return;
      }
      if (!availabilityInput.value) {
        alert('Please select a time slot.');
        return;
      }

      const payload = new FormData(form);
      payload.set('consultant_id', consultantSelect.value);

      if (typeof showLoader === 'function') showLoader();
      fetch('appointment.php', { method: 'POST', body: payload })
        .then(r => r.json())
        .then(function(j){
          if (typeof hideLoader === 'function') hideLoader();
          if (j && j.success) {
            closeModal();
            if (window.modalManager && typeof window.modalManager.showInfoModal === 'function') {
              window.modalManager.showInfoModal('Success', 'Appointment booked successfully.');
            } else {
              alert('Appointment booked successfully.');
            }
            window.location.href = 'appointment.php?tab=my';
          } else {
            alert((j && j.message) ? j.message : 'Failed to book appointment.');
          }
        })
        .catch(function(){
          if (typeof hideLoader === 'function') hideLoader();
          alert('Network error while creating appointment.');
        });
    });
  })();
  </script>
  <!-- Cancel Reason Modal -->
  <div id="cancellationReasonModal" class="modal" aria-hidden="true">
    <div class="modal-box" role="dialog" aria-modal="true" aria-labelledby="cancellationTitle">
      <div class="modal-header">
        <strong id="cancellationTitle">Cancel Appointment</strong>
        <button class="modal-close" id="cancellationClose">✕</button>
      </div>

      <div class="modal-content">
        <p>Please select a reason for cancelling this appointment:</p>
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

  <!-- Confirm Modal (Yes / No) -->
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

  <!-- Info Modal -->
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
        <button type="button" class="btn btn-outline" id="infoModalRequest" style="display: none;">Request Cancellation</button>
        <button type="button" class="btn btn-primary" id="infoModalOk">OK</button>
      </div>
    </div>
  </div>

  <script>
    (function(){
      const cancellationReasonModal = document.getElementById('cancellationReasonModal');
      const cancellationClose = document.getElementById('cancellationClose');
      const cancellationCancel = document.getElementById('cancellationCancel');
      const cancellationReasonSelect = document.getElementById('cancellationReasonSelect');
      const cancellationProceed = document.getElementById('cancellationProceed');

      const confirmModal = document.getElementById('confirmModal');
      const confirmTitle = document.getElementById('confirmTitle');
      const confirmMessage = document.getElementById('confirmMessage');
      const confirmYes = document.getElementById('confirmYes');
      const confirmNo = document.getElementById('confirmNo');

      const infoModal = document.getElementById('infoModal');
      const infoModalTitle = document.getElementById('infoModalTitle');
      const infoModalMessage = document.getElementById('infoModalMessage');
      const infoModalClose = document.getElementById('infoModalClose');
      const infoModalOk = document.getElementById('infoModalOk');

      let pendingCancellationData = null;
      let reasonMode = 'category'; // 'category' then 'reason'

      function showInfoModal(title, message, allowRequest = false) {
        window.modalManager.showInfoModal(title, message, allowRequest);
      }

      function closeInfoModal() {
        window.modalManager.closeInfoModal();
      }

      infoModalClose.addEventListener('click', closeInfoModal);
      infoModalOk.addEventListener('click', closeInfoModal);
      infoModal.addEventListener('click', function(e) { if (e.target === infoModal) closeInfoModal(); });
      document.addEventListener('keydown', function(e) { if (e.key === 'Escape' && infoModal.classList.contains('open')) closeInfoModal(); });

      const infoModalRequest = document.getElementById('infoModalRequest');
      if (infoModalRequest) {
        infoModalRequest.addEventListener('click', function() {
          closeInfoModal();
          if (window.pendingApptIdForRequest && window.pendingApptDateForRequest) {
            window.openRequestCancellationModal(window.pendingApptIdForRequest, window.pendingApptDateForRequest);
          }
        });
      }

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

      function openCancellationReason(apptId) {
        setCategoryOptions();
        pendingCancellationData = { apptId };
        cancellationReasonModal.classList.add('open');
        cancellationReasonModal.setAttribute('aria-hidden', 'false');
        cancellationReasonSelect.focus();
      }

      function closeCancellationReason() {
        cancellationReasonModal.classList.remove('open');
        cancellationReasonModal.setAttribute('aria-hidden', 'true');
      }

      function openConfirm(message) {
        confirmMessage.textContent = message;
        confirmModal.classList.add('open');
        confirmModal.setAttribute('aria-hidden', 'false');
        confirmYes.focus();
      }

      function closeConfirm() {
        confirmModal.classList.remove('open');
        confirmModal.setAttribute('aria-hidden', 'true');
      }

      window.openCancelModal = function(apptId) {
        openCancellationReason(apptId);
      };

      cancellationClose.addEventListener('click', closeCancellationReason);
      cancellationCancel.addEventListener('click', closeCancellationReason);
      cancellationReasonModal.addEventListener('click', function(e) { if (e.target === cancellationReasonModal) closeCancellationReason(); });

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
        const confirmMsg = 'Are you sure you want to cancel this appointment? The consultee will be notified.';
        openConfirm(confirmMsg);
      });

      confirmYes.addEventListener('click', function() {
        if (pendingCancellationData && pendingCancellationData.apptId) {
          const reason = cancellationReasonSelect.value;
          const formData = new FormData();
          formData.append('action', 'cancel_appointment');
          formData.append('appointment_id', pendingCancellationData.apptId);
          formData.append('reason', reason);

          closeConfirm();
          pendingCancellationData = null;

          showLoader();
          fetch('appointment.php', { method: 'POST', body: formData })
            .then(r => r.json())
            .then(j => {
              hideLoader();
              if (j && j.success) {
                location.reload();
              } else {
                alert(j.message || 'Failed to cancel appointment.');
              }
            })
            .catch(() => {
              hideLoader();
              alert('Network error.');
            });
        }
      });

      confirmNo.addEventListener('click', function() {
        closeConfirm();
        if (pendingCancellationData && pendingCancellationData.apptId) {
          pendingCancellationData = null;
        }
      });

      confirmModal.addEventListener('click', function(e) { if (e.target === confirmModal) closeConfirm(); });
      document.addEventListener('keydown', function(e) { if (e.key === 'Escape') { if (cancellationReasonModal.classList.contains('open')) closeCancellationReason(); if (confirmModal.classList.contains('open')) closeConfirm(); } });

      // Request Cancellation Modal - lazy load elements to avoid null references
      function getRequestModalElements() {
        return {
          modal: document.getElementById('requestCancellationModal'),
          closeBtn: document.getElementById('requestCancelClose'),
          goBackBtn: document.getElementById('requestCancelGoBack'),
          form: document.getElementById('requestCancellationForm'),
          apptIdInput: document.getElementById('requestApptId'),
          dateInput: document.getElementById('requestApptDate'),
          briefReasonInput: document.getElementById('requestBriefReason'),
          detailedExplanationInput: document.getElementById('requestDetailedExplanation'),
          submitBtn: document.getElementById('requestCancelSubmit')
        };
      }

      function openRequestCancellationModal(appointmentId, date) {
        const els = getRequestModalElements();
        if (!els.modal) return;
        if (!appointmentId) return;

        // First check if there's already a pending request
        const formData = new FormData();
        formData.append('action', 'check_pending_appointment_request');
        formData.append('appointment_id', appointmentId);

        fetch('appointment.php', { method: 'POST', body: formData })
          .then(r => r.json())
          .then(j => {
            if (j && j.success && j.has_pending) {
              window.modalManager.showInfoModal('Request Already Pending', 'You already have a pending cancellation request for this appointment.');
              return;
            }
            // No pending request, open the form
            if (els.apptIdInput) els.apptIdInput.value = String(appointmentId);
            if (els.dateInput) els.dateInput.value = date;
            if (els.form) els.form.reset();
            els.modal.classList.add('open');
            els.modal.setAttribute('aria-hidden', 'false');
            document.body.classList.add('modal-open');
            if (els.briefReasonInput) els.briefReasonInput.focus();
          })
          .catch(() => {
            window.modalManager.showInfoModal('Error', 'Failed to check request status. Please try again.');
          });
      }

      window.openRequestCancellationModal = openRequestCancellationModal;

      function closeRequestCancellationModal() {
        const els = getRequestModalElements();
        if (!els.modal) return;
        els.modal.classList.remove('open');
        els.modal.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('modal-open');
        window.pendingApptDateForRequest = null;
        window.pendingApptIdForRequest = null;
      }

      // Setup event listeners for request cancellation modal
      document.addEventListener('DOMContentLoaded', function() {
        const els = getRequestModalElements();
        if (els.closeBtn) els.closeBtn.addEventListener('click', closeRequestCancellationModal);
        if (els.goBackBtn) els.goBackBtn.addEventListener('click', closeRequestCancellationModal);
        if (els.modal) els.modal.addEventListener('click', function(e) { if (e.target === els.modal) closeRequestCancellationModal(); });

        if (els.submitBtn) {
          els.submitBtn.addEventListener('click', function() {
            if (!els.form || !els.form.checkValidity()) {
              if (els.form) els.form.reportValidity();
              return;
            }

            const formData = new FormData(els.form);
            formData.append('action', 'submit_appointment_cancellation_request');

            showLoader();
            fetch('appointment.php', { method: 'POST', body: formData })
              .then(r => r.json())
              .then(j => {
                hideLoader();
                if (j && j.success) {
                  closeRequestCancellationModal();
                  showInfoModal('Request Submitted', 'Your appointment cancellation request has been submitted successfully. An admin will review your request.');
                } else {
                  alert(j.message || 'Failed to submit request.');
                }
              })
              .catch(() => {
                hideLoader();
                alert('Network error.');
              });
          });
        }
      });

      document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
          const els = getRequestModalElements();
          if (els.modal && els.modal.classList.contains('open')) closeRequestCancellationModal();
        }
      });
    })();
  </script>
  <!-- Request Cancellation Modal -->
  <div id="requestCancellationModal" class="modal" aria-hidden="true" role="dialog" aria-modal="true">
    <div class="modal-box" style="max-width: 500px;">
      <div class="modal-header">
        <strong id="requestCancelTitle">Request Appointment Cancellation</strong>
        <button class="modal-close" id="requestCancelClose">✕</button>
      </div>
      <form id="requestCancellationForm">
        <input type="hidden" name="appointment_id" id="requestApptId" value="" />
        <input type="hidden" name="appointment_date" id="requestApptDate" value="" />
        <div style="margin-bottom: 12px;">
          <label for="requestBriefReason" style="font-weight: 700; display: block; margin-bottom: 6px;">Brief Reason <span style="color: #d9534f;">*</span></label>
          <input type="text" id="requestBriefReason" name="brief_reason" placeholder="e.g., Medical emergency, Family emergency" required style="width: 100%; padding: 10px; border: 1px solid #e6e6e6; border-radius: 6px; font-size: 0.95rem;" />
        </div>
        <div style="margin-bottom: 12px;">
          <label for="requestDetailedExplanation" style="font-weight: 700; display: block; margin-bottom: 6px;">Detailed Explanation <span style="color: #d9534f;">*</span></label>
          <textarea id="requestDetailedExplanation" name="detailed_explanation" placeholder="Please provide details about your cancellation request..." required style="width: 100%; min-height: 120px; padding: 8px; border: 1px solid #e6e6e6; border-radius: 6px; resize: vertical; font-size: 0.95rem;"></textarea>
        </div>
        <p style="font-size: 0.9rem; color: #666; margin-bottom: 12px;">
          Your request will be reviewed by an administrator. You will be notified once a decision has been made.
        </p>
      </form>
      <div class="modal-actions">
        <button type="button" class="btn btn-outline" id="requestCancelGoBack">Go Back</button>
        <button type="button" class="btn btn-primary" id="requestCancelSubmit">Submit Request</button>
      </div>
    </div>
  </div>

  <!-- Reschedule Modal -->
  <div id="rescheduleModal" class="modal" aria-hidden="true" style="display:none">
    <div class="modal-box" role="dialog" aria-modal="true">
      <div class="modal-header">
        <strong>Propose new schedule</strong>
        <button class="modal-close" id="rescheduleClose">✕</button>
      </div>
      <form id="rescheduleForm">
        <input type="hidden" name="action" value="propose_reschedule" />
        <input type="hidden" name="appointment_id" id="rescheduleAppointmentId" value="" />
        <div style="margin-bottom:12px;">
          <label for="availableScheduleSelect" style="font-weight:700;display:block;margin-bottom:6px;">Select from your available schedules</label>
          <select name="new_availability_id" id="availableScheduleSelect" required style="width:100%;padding:10px;border:1px solid #e6e6e6;border-radius:6px;font-size:0.95rem;">
            <option value="">Loading schedules...</option>
          </select>
        </div>
        <div style="margin-bottom:8px;">
          <label for="rescheduleReason" style="font-weight:700;display:block;margin-bottom:6px;">Message to consultee (optional)</label>
          <textarea id="rescheduleReason" name="reason" style="width:100%;min-height:100px;padding:8px;border:1px solid #e6e6e6;border-radius:6px;resize:vertical;"></textarea>
        </div>
        <div style="display:flex;gap:8px;justify-content:flex-end;">
          <button type="button" class="btn btn-outline" id="rescheduleCancelBtn">Close</button>
          <button type="submit" class="btn btn-primary">Propose reschedule</button>
        </div>
      </form>
    </div>
    <script>
    (function(){
      const modal = document.getElementById('rescheduleModal');
      const closeBtn = document.getElementById('rescheduleClose');
      const cancelBtn = document.getElementById('rescheduleCancelBtn');
      const form = document.getElementById('rescheduleForm');
      const apptInput = document.getElementById('rescheduleAppointmentId');
      const scheduleSelect = document.getElementById('availableScheduleSelect');

      function formatTime12h(time) {
        if (!time) return '';
        const parts = time.split(':');
        let h = parseInt(parts[0], 10);
        const m = parts[1];
        const ampm = h >= 12 ? 'PM' : 'AM';
        h = h % 12 || 12;
        return h + ':' + m + ' ' + ampm;
      }

      function formatDate(date) {
        const d = new Date(date + 'T00:00:00');
        const options = { year: 'numeric', month: 'long', day: 'numeric' };
        return d.toLocaleDateString('en-US', options);
      }

      function loadSchedules(appointmentId) {
        scheduleSelect.innerHTML = '<option value="">Loading schedules...</option>';
        const fd = new FormData();
        fd.append('action', 'get_available_schedules');
        fd.append('appointment_id', appointmentId);

        fetch('appointment.php', { method: 'POST', body: fd })
          .then(r => r.json())
          .then(j => {
            if (j && j.success && j.schedules) {
              if (j.schedules.length === 0) {
                scheduleSelect.innerHTML = '<option value="">No available schedules</option>';
              } else {
                let opts = '<option value="">-- Select a schedule --</option>';
                j.schedules.forEach(s => {
                  const dateStr = formatDate(s.available_date);
                  const timeStr = formatTime12h(s.time_start) + ' - ' + formatTime12h(s.time_end);
                  const mode = s.mode ? ' (' + s.mode.charAt(0).toUpperCase() + s.mode.slice(1) + ')' : '';
                  opts += `<option value="${s.availability_id}">${dateStr} ${timeStr}${mode}</option>`;
                });
                scheduleSelect.innerHTML = opts;
              }
            } else {
              scheduleSelect.innerHTML = '<option value="">Failed to load schedules</option>';
            }
          })
          .catch(() => {
            scheduleSelect.innerHTML = '<option value="">Error loading schedules</option>';
          });
      }

      function open(id){
        apptInput.value = String(id);
        loadSchedules(id);
        modal.style.display = 'flex';
      }
      window.openRescheduleModal = open;

      function close(){ modal.style.display = 'none'; }
      closeBtn.addEventListener('click', close);
      cancelBtn.addEventListener('click', close);
      modal.addEventListener('click', e => { if (e.target === modal) close(); });

      form.addEventListener('submit', function(e){
        e.preventDefault();
        const selectedSchedule = scheduleSelect.value;
        if (!selectedSchedule) {
          alert('Please select an available schedule.');
          return;
        }

        const data = new FormData(form);
        showLoader();
        fetch('appointment.php', { method:'POST', body: data })
          .then(r => r.json())
          .then(j => {
            hideLoader();
            if (j && j.success) { alert('Reschedule proposal sent'); close(); }
            else alert(j.message || 'Failed to send proposal');
          }).catch(()=> {
            hideLoader();
            alert('Network error');
          });
      });
    })();
    </script>
  </div>
</body>
</html>


