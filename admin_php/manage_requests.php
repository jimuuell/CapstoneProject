<?php
session_start();
require_once __DIR__ . '/../includes/connection.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/notifications.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../auth/login.php');
    exit;
}
$user_id = (int)$_SESSION['user_id'];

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

$conn->query("CREATE TABLE IF NOT EXISTS appointment_cancellation_requests (
  id INT AUTO_INCREMENT PRIMARY KEY,
  consultant_id INT NOT NULL,
  appointment_id INT NOT NULL,
  appointment_date DATE NOT NULL,
  brief_reason VARCHAR(255) NOT NULL,
  detailed_explanation TEXT NOT NULL,
  status ENUM('pending','approved','rejected') DEFAULT 'pending',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_consultant (consultant_id),
  KEY idx_appointment (appointment_id),
  KEY idx_status (status),
  KEY idx_date (appointment_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$colCheck = $conn->query("SHOW COLUMNS FROM appointment_cancellation_requests LIKE 'appointment_id'");
if ($colCheck && $colCheck->num_rows === 0) {
    $conn->query("ALTER TABLE appointment_cancellation_requests ADD COLUMN appointment_id INT NOT NULL AFTER consultant_id, ADD KEY idx_appointment (appointment_id)");
}

$scheduleReasonColCheck = $conn->query("SHOW COLUMNS FROM schedule_cancellation_requests LIKE 'admin_rejection_reason'");
if ($scheduleReasonColCheck && $scheduleReasonColCheck->num_rows === 0) {
  $conn->query("ALTER TABLE schedule_cancellation_requests ADD COLUMN admin_rejection_reason TEXT NULL AFTER detailed_explanation");
}

$appointmentReasonColCheck = $conn->query("SHOW COLUMNS FROM appointment_cancellation_requests LIKE 'admin_rejection_reason'");
if ($appointmentReasonColCheck && $appointmentReasonColCheck->num_rows === 0) {
  $conn->query("ALTER TABLE appointment_cancellation_requests ADD COLUMN admin_rejection_reason TEXT NULL AFTER detailed_explanation");
}

// Handle approve/reject actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json; charset=utf-8');
    $action = $_POST['action'];
    $request_id = (int)($_POST['request_id'] ?? 0);
    $rejection_reason = trim((string)($_POST['rejection_reason'] ?? ''));

    if (!$request_id) {
        echo json_encode(['success' => false, 'message' => 'Invalid request ID.']);
        exit;
    }

    if ($action === 'reject' && $rejection_reason === '') {
      echo json_encode(['success' => false, 'message' => 'Please provide a rejection reason.']);
      exit;
    }

    $request_type = $_POST['request_type'] ?? 'schedule';
    if (!in_array($request_type, ['schedule', 'appointment'], true)) {
      echo json_encode(['success' => false, 'message' => 'Invalid request type.']);
      exit;
    }

    if ($request_type === 'appointment') {
      $stmt = $conn->prepare("SELECT id, consultant_id, appointment_id, appointment_date, brief_reason FROM appointment_cancellation_requests WHERE id = ? LIMIT 1");
      $stmt->bind_param('i', $request_id);
      $stmt->execute();
      $res = $stmt->get_result();
      if (!$res || $res->num_rows === 0) {
        echo json_encode(['success' => false, 'message' => 'Request not found.']);
        $stmt->close();
        exit;
      }
      $req = $res->fetch_assoc();
      $stmt->close();

      $appointment_id = (int)($req['appointment_id'] ?? 0);
      if (!$appointment_id) {
        echo json_encode(['success' => false, 'message' => 'Invalid appointment on request.']);
        exit;
      }

      if ($action === 'approve') {
        $stmt = $conn->prepare("UPDATE appointment_cancellation_requests SET status = 'approved' WHERE id = ?");
        $stmt->bind_param('i', $request_id);
        $ok = $stmt->execute();
        $stmt->close();

        if ($ok) {
          $consultant_id = (int)$req['consultant_id'];
          $appointment_date = $req['appointment_date'];
          $brief_reason = $req['brief_reason'] ?? '';

          $apptStmt = $conn->prepare("SELECT a.appointment_id, a.consultee_id, a.offer_id, u.email, CONCAT(u.first_name,' ',u.last_name) AS name, s.offer_name FROM appointments a JOIN users u ON a.consultee_id = u.user_id LEFT JOIN services s ON s.offer_id = a.offer_id WHERE a.appointment_id = ? LIMIT 1");
          $apptRow = null;
          if ($apptStmt) {
            $apptStmt->bind_param('i', $appointment_id);
            $apptStmt->execute();
            $apptRow = $apptStmt->get_result()->fetch_assoc();
            $apptStmt->close();
          }

          $cancelMsg = 'Appointment cancellation approved by the administrator.';
          if ($brief_reason !== '') {
            $cancelMsg .= ' Reason: ' . $brief_reason;
          }

          $cancelStmt = $conn->prepare("UPDATE appointments SET status = 'cancelled', reason_for_cancellation = ? WHERE appointment_id = ? AND status = 'approved'");
          if ($cancelStmt) {
            $cancelStmt->bind_param('si', $cancelMsg, $appointment_id);
            $cancelStmt->execute();
            $cancelStmt->close();
          }

          if ($apptRow) {
            $consultee_id = (int)($apptRow['consultee_id'] ?? 0);
            $serviceName = $apptRow['offer_name'] ?? 'Service';
            $appointmentDateLabel = $appointment_date ? date('F j, Y', strtotime($appointment_date)) : 'your appointment date';

            if ($consultee_id) {
              $notifTitle = 'Appointment Cancelled';
              $notifBody = 'Your appointment for ' . $serviceName . ' on ' . $appointmentDateLabel . ' has been cancelled due to an administrator-approved request.';
              notify_user($conn, $consultee_id, $consultant_id, 'appointment_cancelled', $notifTitle, $notifBody, '../consultee_php/my_appointments.php', ['appointment_id' => $appointment_id]);
            }

            if (!empty($apptRow['email'])) {
              require_once __DIR__ . '/../mailer.php';
              $emailBody = "Dear " . htmlspecialchars($apptRow['name'] ?? 'Consultee') . ",\n\n";
              $emailBody .= "Your appointment for " . htmlspecialchars($serviceName) . " scheduled on " . $appointmentDateLabel . " has been cancelled.\n\n";
              $emailBody .= "Reason: The cancellation request was approved by the administrator.\n";
              if ($brief_reason !== '') {
                 $emailBody .= "Consultant's Reason: " . htmlspecialchars($req['brief_reason'] ?? '') . "\n\n";
              }
              $emailBody .= "\nBest regards,\nBPC LINK Team";
              @sendVerificationEmail($apptRow['email'], 'Appointment Cancelled', $emailBody);
            }
          }

          $appointmentDateLabel = $appointment_date ? date('F j, Y', strtotime($appointment_date)) : 'the appointment date';
          $title = 'Appointment Cancellation Request Approved';
          $body = 'Your request to cancel the appointment on ' . $appointmentDateLabel . ' has been approved by the administrator.';
          notify_user($conn, $consultant_id, $user_id, 'appointment_cancellation_approved', $title, $body, 'appointment.php', ['appointment_id' => $appointment_id]);

          echo json_encode(['success' => true, 'message' => 'Request approved. Appointment has been cancelled.']);
        } else {
          echo json_encode(['success' => false, 'message' => 'Failed to approve request.']);
        }
        exit;
      }

      if ($action === 'reject') {
        $stmt = $conn->prepare("UPDATE appointment_cancellation_requests SET status = 'rejected', admin_rejection_reason = ? WHERE id = ?");
        $stmt->bind_param('si', $rejection_reason, $request_id);
        $ok = $stmt->execute();
        $stmt->close();

        if ($ok) {
          $consultant_id = (int)$req['consultant_id'];
          $appointment_date = $req['appointment_date'] ?? null;
          $appointmentDateLabel = $appointment_date ? date('F j, Y', strtotime($appointment_date)) : 'the appointment date';
          $title = 'Appointment Cancellation Request Rejected';
          $body = 'Your request to cancel the appointment on ' . $appointmentDateLabel . ' was rejected by the administrator.';
          notify_user(
            $conn,
            $consultant_id,
            $user_id,
            'appointment_cancellation_rejected',
            $title,
            $body,
            'appointment.php',
            ['appointment_id' => $appointment_id, 'rejection_reason' => $rejection_reason]
          );
        }

        echo json_encode(['success' => $ok, 'message' => $ok ? 'Request rejected.' : 'Failed to reject request.']);
        exit;
      }
    }

    // Verify request exists
    $stmt = $conn->prepare("SELECT id, consultant_id, schedule_date, brief_reason FROM schedule_cancellation_requests WHERE id = ? LIMIT 1");
    $stmt->bind_param('i', $request_id);
    $stmt->execute();
    $res = $stmt->get_result();
    if (!$res || $res->num_rows === 0) {
        echo json_encode(['success' => false, 'message' => 'Request not found.']);
        $stmt->close();
        exit;
    }
    $req = $res->fetch_assoc();
    $stmt->close();

    if ($action === 'approve') {
        // Update request status
        $stmt = $conn->prepare("UPDATE schedule_cancellation_requests SET status = 'approved' WHERE id = ?");
        $stmt->bind_param('i', $request_id);
        $ok = $stmt->execute();
        $stmt->close();

        if ($ok) {
            // Soft-delete all availability slots for this date
            $consultant_id = (int)$req['consultant_id'];
            $schedule_date = $req['schedule_date'];

            // Get all availability IDs for this date
            $availStmt = $conn->prepare("SELECT availability_id FROM availability WHERE consultant_id = ? AND available_date = ? AND is_active = 1");
            if ($availStmt) {
                $availStmt->bind_param('is', $consultant_id, $schedule_date);
                $availStmt->execute();
                $availRes = $availStmt->get_result();
                $availIds = [];
                while ($row = $availRes->fetch_assoc()) {
                    $availIds[] = (int)$row['availability_id'];
                }
                $availStmt->close();
            } else {
                $availIds = [];
            }

            // Get all consultees with appointments on this date
            $affectedConsultees = [];
            if (!empty($availIds)) {
                $placeholders = implode(',', array_fill(0, count($availIds), '?'));
                $appointmentStmt = $conn->prepare("
                    SELECT DISTINCT u.user_id, u.email, CONCAT(u.first_name,' ',u.last_name) AS name, a.appointment_id, a.offer_id, s.offer_name
                    FROM appointments a
                    JOIN users u ON a.consultee_id = u.user_id
                    LEFT JOIN services s ON a.offer_id = s.offer_id
                    WHERE a.availability_id IN ($placeholders) AND a.status = 'approved'
                ");
                if ($appointmentStmt) {
                    $types = str_repeat('i', count($availIds));
                    $appointmentStmt->bind_param($types, ...$availIds);
                    $appointmentStmt->execute();
                    $appointmentRes = $appointmentStmt->get_result();
                    while ($row = $appointmentRes->fetch_assoc()) {
                        $affectedConsultees[] = $row;
                    }
                    $appointmentStmt->close();
                }
            }

            // Soft-delete all availability slots for this date
            $delStmt = $conn->prepare("UPDATE availability SET is_active = 0 WHERE consultant_id = ? AND available_date = ? AND is_active = 1");
            if ($delStmt) {
                $delStmt->bind_param('is', $consultant_id, $schedule_date);
                $delStmt->execute();
                $delStmt->close();
            }

            // Cancel all appointments for this date
            if (!empty($availIds)) {
                $cancelMsg = 'Schedule was cancelled due to an administrator-approved cancellation request.';
                $placeholders = implode(',', array_fill(0, count($availIds), '?'));
                $cancelStmt = $conn->prepare("UPDATE appointments SET status = 'cancelled', reason_for_cancellation = ? WHERE availability_id IN ($placeholders) AND status = 'approved'");
                if ($cancelStmt) {
                    $types = 's' . str_repeat('i', count($availIds));
                    $cancelStmt->bind_param($types, $cancelMsg, ...$availIds);
                    $cancelStmt->execute();
                    $cancelStmt->close();
                }
            }

            // Send notifications and emails to affected consultees
            if (!empty($affectedConsultees)) {
                require_once __DIR__ . '/../mailer.php';
                $scheduleDate = date('F j, Y', strtotime($schedule_date));

                foreach ($affectedConsultees as $consultee) {
                    // Send in-app notification
                    $notifTitle = 'Appointment Cancelled';
                    $notifBody = 'Your appointment for ' . ($consultee['offer_name'] ?? 'Service') . ' on ' . $scheduleDate . ' has been cancelled due to a schedule cancellation approved by the administrator.';
                    notify_user($conn, $consultee['user_id'], $consultant_id, 'appointment_cancelled', $notifTitle, $notifBody, '../consultee_php/my_appointments.php', ['appointment_id' => $consultee['appointment_id']]);

                    // Send email notification
                    if (!empty($consultee['email'])) {
                        $emailBody = "Dear " . htmlspecialchars($consultee['name']) . ",\n\n";
                        $emailBody .= "Your appointment for " . htmlspecialchars($consultee['offer_name'] ?? 'Service') . " scheduled on " . $scheduleDate . " has been cancelled.\n\n";
                        $emailBody .= "Reason: The schedule was cancelled due to an administrator-approved cancellation request.\n\n";
                        $emailBody .= "Consultant's Reason: " . htmlspecialchars($req['brief_reason'] ?? '') . "\n\n";
                        $emailBody .= "We apologize for any inconvenience this may cause.\n\n";
                        $emailBody .= "Best regards,\nBPC LINK Team";

                        @sendVerificationEmail($consultee['email'], 'Appointment Cancelled', $emailBody);
                    }
                }
            }

            // Send notification to consultant
            $scheduleDate = date('F j, Y', strtotime($schedule_date));
            $title = 'Schedule Cancellation Request Approved';
            $body = 'Your request to cancel the schedule on ' . $scheduleDate . ' has been approved by the administrator. The schedule and all associated appointments have been cancelled.';
            notify_user($conn, $consultant_id, $user_id, 'schedule_cancellation_approved', $title, $body, 'schedule.php', ['schedule_date' => $schedule_date]);

            echo json_encode(['success' => true, 'message' => 'Request approved. Schedule has been cancelled.']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to approve request.']);
        }
        exit;
    }

    if ($action === 'reject') {
        // Update request status
        $stmt = $conn->prepare("UPDATE schedule_cancellation_requests SET status = 'rejected', admin_rejection_reason = ? WHERE id = ?");
        $stmt->bind_param('si', $rejection_reason, $request_id);
        $ok = $stmt->execute();
        $stmt->close();

      if ($ok) {
        $consultant_id = (int)$req['consultant_id'];
        $schedule_date = $req['schedule_date'] ?? null;
        $scheduleDateLabel = $schedule_date ? date('F j, Y', strtotime($schedule_date)) : 'the schedule date';
        $title = 'Schedule Cancellation Request Rejected';
        $body = 'Your request to cancel the schedule on ' . $scheduleDateLabel . ' was rejected by the administrator.';
        notify_user(
          $conn,
          $consultant_id,
          $user_id,
          'schedule_cancellation_rejected',
          $title,
          $body,
          'schedule.php',
          ['schedule_date' => $schedule_date, 'rejection_reason' => $rejection_reason]
        );
      }

        echo json_encode(['success' => $ok, 'message' => $ok ? 'Request rejected.' : 'Failed to reject request.']);
        exit;
    }
}

$requests = [];
$stmt = $conn->prepare("
  SELECT * FROM (
    SELECT 'schedule' AS req_type,
         scr.id,
         scr.consultant_id,
         scr.schedule_date AS request_date,
         scr.brief_reason,
         scr.detailed_explanation,
         scr.status,
         scr.created_at,
         CONCAT(u.first_name,' ',u.last_name) AS consultant_name,
         u.profile_picture,
         NULL AS appointment_id,
         NULL AS consultee_name,
         NULL AS service_name
    FROM schedule_cancellation_requests scr
    JOIN users u ON scr.consultant_id = u.user_id
    WHERE scr.status = 'pending'

    UNION ALL

    SELECT 'appointment' AS req_type,
         acr.id,
         acr.consultant_id,
         acr.appointment_date AS request_date,
         acr.brief_reason,
         acr.detailed_explanation,
         acr.status,
         acr.created_at,
         CONCAT(u.first_name,' ',u.last_name) AS consultant_name,
         u.profile_picture,
         acr.appointment_id,
         CONCAT(cu.first_name,' ',cu.last_name) AS consultee_name,
         s.offer_name AS service_name
    FROM appointment_cancellation_requests acr
    JOIN users u ON acr.consultant_id = u.user_id
    LEFT JOIN appointments a ON a.appointment_id = acr.appointment_id
    LEFT JOIN users cu ON cu.user_id = a.consultee_id
    LEFT JOIN services s ON s.offer_id = a.offer_id
    WHERE acr.status = 'pending'
  ) reqs
  ORDER BY created_at DESC
");
if ($stmt) {
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) {
        $requests[] = $r;
    }
    $stmt->close();
}

$profilePicture = $_SESSION['profile_picture'] ?? (function_exists('resolve_profile_url') ? resolve_profile_url(null) : '../assets/profiles/profile_pic.png');
$first = $_SESSION['first_name'] ?? ($_SESSION['email'] ?? 'User');
?>
<!doctype html>
<html>
<head>
  <link rel="icon" href="../assets/icon.png" />
  <meta charset="utf-8" />
  <title>Cancellation Requests</title>
  <link rel="stylesheet" href="../style/navbar.css" />
  <link rel="stylesheet" href="../style/request_page.css" />
  <link rel="stylesheet" href="../style/loader.css" />
</head>
<body>
  <?php require_once __DIR__ . '/../includes/loader.php'; ?>
  <?php require_once __DIR__ . '/../includes/admin_nav.php'; ?>
  <main class="container">
    <div class="page-header">
      <h1>Cancellation Requests</h1>
      <div class="header-controls">
        <select id="sortSelect" class="sort-select">
          <option value="newest">Newest First</option>
          <option value="oldest">Oldest First</option>
        </select>
        <div class="search-wrapper">
          <svg class="search-icon" xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <circle cx="11" cy="11" r="8"></circle>
            <path d="m21 21-4.35-4.35"></path>
          </svg>
          <input type="text" id="searchInput" class="search-input" placeholder="Search by consultant name...">
        </div>
      </div>
    </div>
    <?php if (empty($requests)): ?>
      <p class="empty-message">No pending schedule cancellation requests.</p>
    <?php else: foreach ($requests as $r):
      $profilePic = $r['profile_picture'] && file_exists(__DIR__ . '/../' . $r['profile_picture']) ? '../' . $r['profile_picture'] : '../assets/profiles/profile_pic.png';
      $requestDate = date('F j, Y', strtotime($r['request_date']));
      $typeLabel = ($r['req_type'] === 'appointment') ? 'Appointment' : 'Schedule';
      $dateLabel = ($r['req_type'] === 'appointment') ? 'Appointment Date' : 'Schedule Date';
    ?>
      <div class="req" data-request-date="<?= htmlspecialchars($r['request_date']) ?>">
        <div class="req-left">
          <img src="<?= htmlspecialchars($profilePic) ?>" alt="Profile" class="req-avatar">
        </div>
        <div class="req-content">
          <strong class="req-name"><?= htmlspecialchars($r['consultant_name']) ?></strong>
          <p class="req-detail">Type: <?= htmlspecialchars($typeLabel) ?></p>
          <p class="req-detail"><?= htmlspecialchars($dateLabel) ?>: <?= htmlspecialchars($requestDate) ?></p>
          <?php if ($r['req_type'] === 'appointment' && !empty($r['consultee_name'])): ?>
            <p class="req-detail">Consultee: <?= htmlspecialchars($r['consultee_name']) ?></p>
          <?php endif; ?>
          <?php if ($r['req_type'] === 'appointment' && !empty($r['service_name'])): ?>
            <p class="req-detail">Service: <?= htmlspecialchars($r['service_name']) ?></p>
          <?php endif; ?>
          <p class="req-detail"><strong>Brief Reason:</strong> <?= htmlspecialchars($r['brief_reason']) ?></p>
          <button type="button" class="expand-detail-btn" aria-expanded="false">Expand to show detailed explanation</button>
          <div class="req-reason" style="display:none;">
            <strong>Detailed Explanation:</strong>
            <div class="req-reason-text"><?= nl2br(htmlspecialchars($r['detailed_explanation'])) ?></div>
          </div>
        </div>
        <div class="req-actions">
          <button class="btn btn-accept" data-id="<?= (int)$r['id'] ?>" data-type="<?= htmlspecialchars($r['req_type']) ?>">Approve</button>
          <button class="btn btn-reject" data-id="<?= (int)$r['id'] ?>" data-type="<?= htmlspecialchars($r['req_type']) ?>">Reject</button>
        </div>
        <span class="req-timestamp" style="display:none;"><?= strtotime($r['created_at'] ?? '0') ?></span>
      </div>
    <?php endforeach; endif; ?>
  </main>

  <!-- Modal Overlay -->
  <div class="modal-overlay" id="modalOverlay">
    <div class="modal-card">
      <h2 id="modalTitle">Confirm Action</h2>
      <p id="modalMessage">Are you sure?</p>
      <div id="rejectReasonWrap" class="reject-reason-wrap" style="display:none;">
        <label for="rejectReasonInput" class="reject-reason-label">Reason for rejection</label>
        <textarea id="rejectReasonInput" class="reject-reason-input" rows="4" placeholder="Enter reason why this request is rejected..."></textarea>
      </div>
      <div class="modal-actions">
        <button class="modal-btn modal-btn-secondary" id="modalCancel">Cancel</button>
        <button class="modal-btn modal-btn-primary" id="modalConfirm">Confirm</button>
      </div>
    </div>
  </div>

  <script>
    const searchInput = document.getElementById('searchInput');
    const sortSelect = document.getElementById('sortSelect');
    const requestsContainer = document.querySelector('.container');

    function getRequests() {
      return Array.from(document.querySelectorAll('.req'));
    }

    searchInput.addEventListener('input', function() {
      const searchTerm = this.value.toLowerCase();
      getRequests().forEach(req => {
        const name = req.querySelector('.req-name').textContent.toLowerCase();
        if (name.includes(searchTerm)) {
          req.style.display = '';
        } else {
          req.style.display = 'none';
        }
      });
    });

    sortSelect.addEventListener('change', function() {
      const sortOrder = this.value;
      const requests = getRequests();
      const sortedRequests = [...requests].sort((a, b) => {
        const timeA = parseInt(a.querySelector('.req-timestamp').textContent);
        const timeB = parseInt(b.querySelector('.req-timestamp').textContent);
        return sortOrder === 'oldest' ? timeA - timeB : timeB - timeA;
      });

      sortedRequests.forEach(req => {
        requestsContainer.appendChild(req);
      });
    });

    document.addEventListener('click', function(e) {
      const expandBtn = e.target.closest('.expand-detail-btn');
      if (!expandBtn) return;

      const reqContent = expandBtn.closest('.req-content');
      if (!reqContent) return;

      const reasonBlock = reqContent.querySelector('.req-reason');
      if (!reasonBlock) return;

      const isHidden = reasonBlock.style.display === 'none' || reasonBlock.style.display === '';
      reasonBlock.style.display = isHidden ? 'block' : 'none';
      expandBtn.setAttribute('aria-expanded', isHidden ? 'true' : 'false');
      expandBtn.textContent = isHidden
        ? 'Hide detailed explanation'
        : 'Expand to show detailed explanation';
    });

    const modal = document.getElementById('modalOverlay');
    const modalTitle = document.getElementById('modalTitle');
    const modalMessage = document.getElementById('modalMessage');
    const modalConfirm = document.getElementById('modalConfirm');
    const modalCancel = document.getElementById('modalCancel');
    const rejectReasonWrap = document.getElementById('rejectReasonWrap');
    const rejectReasonInput = document.getElementById('rejectReasonInput');

    let pendingAction = null;

    function showModal(title, message, onConfirm, confirmBtnText = 'Confirm', confirmBtnClass = 'modal-btn-primary', options = {}) {
      modalTitle.textContent = title;
      modalMessage.textContent = message;
      modalConfirm.textContent = confirmBtnText;
      modalConfirm.className = 'modal-btn ' + confirmBtnClass;
      const requiresReason = options.requiresReason === true;
      rejectReasonWrap.style.display = requiresReason ? 'block' : 'none';
      if (!requiresReason) {
        rejectReasonInput.value = '';
      }
      pendingAction = onConfirm;
      modal.classList.add('active');
    }

    function hideModal() {
      modal.classList.remove('active');
      pendingAction = null;
      rejectReasonWrap.style.display = 'none';
      rejectReasonInput.value = '';
    }

    function showAlert(title, message) {
      modalTitle.textContent = title;
      modalMessage.textContent = message;
      modalConfirm.textContent = 'OK';
      modalConfirm.className = 'modal-btn modal-btn-primary';
      modalCancel.style.display = 'none';
      pendingAction = hideModal;
      modal.classList.add('active');
    }

    modalConfirm.addEventListener('click', function() {
      const shouldClose = pendingAction ? pendingAction() !== false : true;
      if (shouldClose) {
        hideModal();
      }
      modalCancel.style.display = 'block';
    });

    modalCancel.addEventListener('click', hideModal);
    modal.addEventListener('click', function(e) {
      if (e.target === modal) hideModal();
    });

    document.addEventListener('click', function(e){
      const acc = e.target.closest('.btn-accept');
      const rej = e.target.closest('.btn-reject');
      if (!acc && !rej) return;
      const id = (acc||rej).getAttribute('data-id');
      const reqType = (acc||rej).getAttribute('data-type') || 'schedule';
      const action = acc ? 'approve' : 'reject';
      const isApprove = acc ? true : false;

      const title = isApprove ? 'Approve Cancellation?' : 'Reject Cancellation?';
      const message = isApprove
        ? (reqType === 'appointment'
            ? 'Are you sure you want to approve this appointment cancellation request? The appointment will be cancelled.'
            : 'Are you sure you want to approve this schedule cancellation request? All appointments on this date will be cancelled.')
        : 'Are you sure you want to reject this cancellation request?';
      const btnText = isApprove ? 'Approve' : 'Reject';
      const btnClass = isApprove ? 'modal-btn-success' : 'modal-btn-danger';

      showModal(title, message, function() {
        const rejectionReason = !isApprove ? rejectReasonInput.value.trim() : '';
        if (!isApprove && !rejectionReason) {
          showAlert('Required', 'Please enter a reason for rejection.');
          return false;
        }

        window.showLoader();
        const fd = new window.FormData();
        fd.append('action', action);
        fd.append('request_id', id);
        fd.append('request_type', reqType);
        if (!isApprove) {
          fd.append('rejection_reason', rejectionReason);
        }
        fetch('manage_requests.php', { method:'POST', body: fd }).then(r=>r.json()).then(j=>{
          window.hideLoader?.();
          if (j && j.success) {
            showAlert('Success', 'Request processed successfully');
            pendingAction = function() {
              window.showLoader();
              location.reload();
            };
          } else {
            showAlert('Error', j.message || 'Failed to process request');
          }
        }).catch(()=> {
          window.hideLoader?.();
          showAlert('Error', 'Network error occurred');
        });
        return true;
      }, btnText, btnClass, { requiresReason: !isApprove });
    });
  </script>
</body>
</html>
