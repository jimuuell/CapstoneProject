<?php
session_start();
require_once __DIR__ . '/../includes/connection.php';
require_once __DIR__ . '/../includes/helpers.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}
$user_id = (int)$_SESSION['user_id'];

// --- MARK EXPIRED APPOINTMENTS ---
// Ensure 'expired' enum exists (best-effort) then mark appointments with date < today as expired
try {
  $colRes = $conn->query("SHOW COLUMNS FROM appointments LIKE 'status'");
  if ($colRes) {
    $col = $colRes->fetch_assoc();
    $type = $col['Type'] ?? '';
    if (strpos($type, "'expired'") === false) {
      // Add expired to enum (best-effort, keep common values)
      @$conn->query("ALTER TABLE appointments MODIFY `status` ENUM('approved','done','cancelled','expired') NOT NULL DEFAULT 'approved'");
    }
  }
  // Mark as expired where appointment date is strictly before today and not already final
  @$conn->query("UPDATE appointments a JOIN availability av ON a.availability_id = av.availability_id SET a.status = 'expired' WHERE av.available_date < CURDATE() AND a.status NOT IN ('done','cancelled','expired')");
} catch (Exception $e) {
  // non-fatal; continue (we'll treat expired as derived if DB change failed)
}

/* --- New helper: format time to 12-hour (e.g. 2:30 PM) --- */
function fmt_time_12(?string $t): string {
    if (empty($t)) return '';
    // Accept "HH:MM:SS" or "HH:MM"
    $dt = DateTime::createFromFormat('H:i:s', $t) ?: DateTime::createFromFormat('H:i', $t);
    if ($dt) return $dt->format('g:i A'); // e.g. 2:30 PM
    return $t;
}

try {
  $appTz = new DateTimeZone('Asia/Manila');
} catch (Exception $e) {
  $appTz = new DateTimeZone(date_default_timezone_get());
}
$nowInAppTz = new DateTime('now', $appTz);

// Handle AJAX feedback submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'submit_feedback') {
    header('Content-Type: application/json; charset=utf-8');
    $appointment_id = (int)($_POST['appointment_id'] ?? 0);
    $feedback = trim($_POST['feedback'] ?? '');

    if (!$appointment_id || $feedback === '') {
        echo json_encode(['success' => false, 'message' => 'Invalid input.']);
        exit;
    }

    // Verify appointment belongs to user and is eligible for feedback (done OR finished)
    $stmt = $conn->prepare("SELECT a.appointment_id FROM appointments a JOIN availability av ON a.availability_id = av.availability_id WHERE a.appointment_id = ? AND a.consultee_id = ? AND (
        a.status = 'done' OR CAST(CONCAT(av.available_date, ' ', COALESCE(av.time_end, av.time_start)) AS DATETIME) <= NOW()
      ) LIMIT 1");
    $stmt->bind_param("ii", $appointment_id, $user_id);
    $stmt->execute();
    $res = $stmt->get_result();
    if (!$res || $res->num_rows === 0) {
        echo json_encode(['success' => false, 'message' => 'Appointment not found or not eligible for feedback.']);
        $stmt->close();
        exit;
    }
    $stmt->close();

    // Update feedback
    $stmt = $conn->prepare("UPDATE appointments SET feedback = ? WHERE appointment_id = ?");
    $stmt->bind_param("si", $feedback, $appointment_id);
    $ok = $stmt->execute();
    $stmt->close();

  echo json_encode(['success' => (bool)$ok, 'message' => $ok ? 'Feedback submitted' : 'Failed to save feedback.']);
    exit;
}

// Fetch Current Appointments (only 'approved' status)
$current = [];
$stmt = $conn->prepare("
  SELECT a.appointment_id, a.status, a.created_at,
         -- MODIFIED: Use custom service name if available, otherwise use predefined service name
         COALESCE(a.custom_service_name, s.offer_name) AS service_name,
         av.available_date AS appointment_date, av.time_start, av.time_end, av.mode, av.location, av.meeting_link,
         c.consultant_id, u.first_name AS consultant_first, u.last_name AS consultant_last, u.profile_picture AS consultant_profile,
         c.contact_info AS consultant_contact,
         off.office_name,
         -- Calculate Queue Number for this timeslot (count only appointments in the same timeslot)
         (SELECT COUNT(*) FROM appointments a2 JOIN availability av2 ON a2.availability_id = av2.availability_id WHERE av2.available_date = av.available_date AND av2.time_start = av.time_start AND av2.time_end = av.time_end AND av2.consultant_id = av.consultant_id AND a2.status != 'cancelled' AND a2.queue_number <= a.queue_number) AS queue_number
  FROM appointments a
  JOIN availability av ON a.availability_id = av.availability_id
  JOIN consultants c ON av.consultant_id = c.consultant_id
  JOIN users u ON c.consultant_id = u.user_id
  LEFT JOIN offices off ON c.office_id = off.office_id
  LEFT JOIN services s ON a.offer_id = s.offer_id
  WHERE a.consultee_id = ? AND a.status = 'approved'
  ORDER BY av.available_date ASC, av.time_start ASC
");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$res = $stmt->get_result();
while ($r = $res->fetch_assoc()) {
    $r['ask_to_join_visible'] = false;
    $r['slot_start_ts'] = 0;
    $r['slot_end_ts'] = 0;

    if (strtolower($r['mode'] ?? '') === 'online') {
        $r['video_call_url'] = build_video_call_url((int)$r['appointment_id'], 'consultee');

        $slotDate = (string)($r['appointment_date'] ?? '');
        $slotStart = (string)($r['time_start'] ?? '');
        $slotEnd = trim((string)($r['time_end'] ?? ''));
        if ($slotEnd === '') {
          $slotEnd = $slotStart;
        }

        if ($slotDate !== '' && $slotStart !== '' && $slotEnd !== '') {
          try {
            $startDT = new DateTime($slotDate . ' ' . $slotStart, $appTz);
            $endDT = new DateTime($slotDate . ' ' . $slotEnd, $appTz);
            if ($endDT <= $startDT) {
              $endDT = clone $startDT;
              $endDT->modify('+1 minute');
            }

            $r['slot_start_ts'] = $startDT->getTimestamp();
            $r['slot_end_ts'] = $endDT->getTimestamp();
            $r['ask_to_join_visible'] = ($nowInAppTz >= $startDT && $nowInAppTz < $endDT);
          } catch (Exception $e) {
            $r['ask_to_join_visible'] = false;
          }
        }
    }
    $current[] = $r;
}
$stmt->close();

// Fetch Past Appointments (status = done)
$past = [];
$stmt = $conn->prepare("
  SELECT a.appointment_id, a.status, a.created_at,
         -- MODIFIED: Use custom service name if available, otherwise use predefined service name
         COALESCE(a.custom_service_name, s.offer_name) AS service_name,
         av.available_date AS appointment_date, av.time_start, av.time_end, av.mode, av.location, av.meeting_link,
         c.consultant_id, u.first_name AS consultant_first, u.last_name AS consultant_last, u.profile_picture AS consultant_profile,
         c.contact_info AS consultant_contact,
         off.office_name, a.feedback, a.reason_for_cancellation,
         -- Calculate Queue Number (per timeslot)
         (SELECT COUNT(*) FROM appointments a2 JOIN availability av2 ON a2.availability_id = av2.availability_id WHERE av2.available_date = av.available_date AND av2.time_start = av.time_start AND av2.time_end = av.time_end AND av2.consultant_id = av.consultant_id AND a2.status != 'cancelled' AND a2.queue_number <= a.queue_number) AS queue_number
  FROM appointments a
  JOIN availability av ON a.availability_id = av.availability_id
  JOIN consultants c ON av.consultant_id = c.consultant_id
  JOIN users u ON c.consultant_id = u.user_id
  LEFT JOIN offices off ON c.office_id = off.office_id
  LEFT JOIN services s ON a.offer_id = s.offer_id
  WHERE a.consultee_id = ? AND a.status = 'done'
  ORDER BY av.available_date DESC, av.time_start DESC
");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$res = $stmt->get_result();
while ($r = $res->fetch_assoc()) {
    if (strtolower($r['mode'] ?? '') === 'online') {
        $r['video_call_url'] = build_video_call_url((int)$r['appointment_id'], 'consultee');
    }
    $past[] = $r;
}
$stmt->close();

// --- NEW: Fetch Cancelled Appointments (status = cancelled) ---
$cancelled = [];
$stmt = $conn->prepare("
  SELECT a.appointment_id, a.status, a.created_at,
         -- MODIFIED: Use custom service name if available, otherwise use predefined service name
         COALESCE(a.custom_service_name, s.offer_name) AS service_name,
         av.available_date AS appointment_date, av.time_start, av.time_end, av.mode, av.location, av.meeting_link,
         c.consultant_id, u.first_name AS consultant_first, u.last_name AS consultant_last, u.profile_picture AS consultant_profile,
         c.contact_info AS consultant_contact,
         off.office_name, a.feedback, a.reason_for_cancellation,
         -- Calculate Queue Number (per timeslot)
         (SELECT COUNT(*) FROM appointments a2 JOIN availability av2 ON a2.availability_id = av2.availability_id WHERE av2.available_date = av.available_date AND av2.time_start = av.time_start AND av2.time_end = av.time_end AND av2.consultant_id = av.consultant_id AND a2.status != 'cancelled' AND a2.queue_number <= a.queue_number) AS queue_number
  FROM appointments a
  JOIN availability av ON a.availability_id = av.availability_id
  JOIN consultants c ON av.consultant_id = c.consultant_id
  JOIN users u ON c.consultant_id = u.user_id
  LEFT JOIN offices off ON c.office_id = off.office_id
  LEFT JOIN services s ON a.offer_id = s.offer_id
  WHERE a.consultee_id = ? AND a.status = 'cancelled'
  ORDER BY av.available_date DESC, av.time_start DESC
");
if ($stmt) {
  $stmt->bind_param("i", $user_id);
  $stmt->execute();
  $res = $stmt->get_result();
  while ($r = $res->fetch_assoc()) {
    if (strtolower($r['mode'] ?? '') === 'online') {
        $r['video_call_url'] = build_video_call_url((int)$r['appointment_id'], 'consultee');
    }
    $cancelled[] = $r;
  }
  $stmt->close();
}

// Fetch Expired Appointments (status = expired)
$expired = [];
$stmt = $conn->prepare("
  SELECT a.appointment_id, a.status, a.created_at,
         COALESCE(a.custom_service_name, s.offer_name) AS service_name,
         av.available_date AS appointment_date, av.time_start, av.time_end, av.mode, av.location, av.meeting_link,
         c.consultant_id, u.first_name AS consultant_first, u.last_name AS consultant_last, u.profile_picture AS consultant_profile,
         c.contact_info AS consultant_contact, off.office_name, a.feedback, a.reason_for_cancellation,
         (SELECT COUNT(*) FROM appointments a2 JOIN availability av2 ON a2.availability_id = av2.availability_id WHERE av2.available_date = av.available_date AND av2.time_start = av.time_start AND av2.time_end = av.time_end AND av2.consultant_id = av.consultant_id AND a2.status != 'cancelled' AND a2.queue_number <= a.queue_number) AS queue_number
  FROM appointments a
  JOIN availability av ON a.availability_id = av.availability_id
  JOIN consultants c ON av.consultant_id = c.consultant_id
  JOIN users u ON c.consultant_id = u.user_id
  LEFT JOIN offices off ON c.office_id = off.office_id
  LEFT JOIN services s ON a.offer_id = s.offer_id
  WHERE a.consultee_id = ? AND a.status = 'expired'
  ORDER BY av.available_date DESC, av.time_start DESC
");
if ($stmt) {
  $stmt->bind_param("i", $user_id);
  $stmt->execute();
  $res = $stmt->get_result();
  while ($r = $res->fetch_assoc()) $expired[] = $r;
  $stmt->close();
}

$profilePicture = $_SESSION['profile_picture'] ?? (function_exists('resolve_profile_url') ? resolve_profile_url(null) : '/CapstoneProject/assets/profiles/profile_pic.png');
$first = $_SESSION['first_name'] ?? ($_SESSION['email'] ?? 'User');
// capture optional request to auto-open feedback on My Appointments (e.g. ?open_feedback=123)
$open_feedback_id = isset($_GET['open_feedback']) ? (int)$_GET['open_feedback'] : 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <link rel="icon" href="/CapstoneProject/assets/icon.png" />
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title>My Appointments</title>
  <link rel="stylesheet" href="../style/navbar.css" />
  <link rel="stylesheet" href="../style/consultee_acc.css" />
  <link rel="stylesheet" href="../style/loader.css" />
   <link rel="stylesheet" href="../style/myappointments.css" />

</head>
<body>
  <?php require_once __DIR__ . '/../includes/loader.php'; ?>
   <header>
    <div class="logo">
      <img src="../assets/logo.png" alt="BPC Logo">
      <h1><a href="consultee.php" class="home-link">BPC LINK</a></h1>
    </div>
    <nav>
      <ul>
        <li><a href="consultee.php">Home</a></li>
        <li><a href="my_appointments.php" class="active">My Appointments</a></li>
        <li>
          <a href="consultee_acc.php">
            <img src="<?= htmlspecialchars($profilePicture) ?>" alt="Profile" class="nav-avatar">
            Hi, <?= htmlspecialchars($first) ?>
          </a>
        </li>
  <li><?php require_once __DIR__ . '/../includes/notification_bell.php'; ?></li>
      </ul>
    </nav>
  </header>

  <main class="settings-container">
    <div class="settings-sidebar">
      <div class="sidebar-profile">
        <img src="<?= htmlspecialchars($profilePicture) ?>" alt="Profile Picture" class="sidebar-pic" onerror="this.src='<?= htmlspecialchars(resolve_profile_url(null)) ?>'">
        <h3><?= htmlspecialchars($first) ?></h3>
        <br>
        <a href="setappointment.php" class="sched-appointment" aria-label="Schedule Appointment">Schedule Appointment +</a>
      </div>
      <nav class="settings-nav">
        <a href="#current" class="settings-nav-item active" data-tab="current">Current Appointments (<?= count($current) ?>)</a>

        <a href="#past" class="settings-nav-item" data-tab="past">Past Appointments (<?= count($past) ?>)</a>
        <a href="#expired" class="settings-nav-item" data-tab="expired">Expired Appointments (<?= count($expired) ?>)</a>
        <a href="#cancelled" class="settings-nav-item" data-tab="cancelled">Cancelled Appointments (<?= count($cancelled) ?>)</a>
      </nav>
    </div>

    <div class="settings-content">
      <!-- Messages placeholder -->
      <div id="messages"></div>

      <!-- Current Appointments Panel -->
      <div class="settings-panel active" id="current-panel">
        <h2>Current Appointments</h2>
        <?php if (empty($current)): ?>
          <div class="empty-state">No current appointments.</div>
        <?php else: ?>
          <div class="appointments-list">
            <?php foreach ($current as $a): ?>
              <div class="appointment-card" data-appointment='<?= json_encode($a, JSON_HEX_APOS|JSON_HEX_QUOT) ?>'>
                <div class="appointment-info">
                  <img src="<?= htmlspecialchars(resolve_profile_url($a['consultant_profile'] ?? null)) ?>" alt="Consultant" class="consultant-avatar" onerror="this.src='<?= htmlspecialchars(resolve_profile_url(null)) ?>'">
                  <div>
                    <div style="font-weight:700;"><?= htmlspecialchars($a['service_name'] ?? 'General Inquiry') ?></div>
                    <div class="appt-meta">
                      With: <?= htmlspecialchars($a['consultant_first'] . ' ' . $a['consultant_last']) ?><br>
                      <?= htmlspecialchars(date('M d, Y', strtotime($a['appointment_date']))) ?> at <?= htmlspecialchars(fmt_time_12($a['time_start'])) ?>
                      <!-- NEW: Display Queue Number -->
                      <strong style="margin-left: 8px; color: #1f2c6c;">Queue: #<?= htmlspecialchars($a['queue_number']) ?></strong>
                    </div>
                  </div>
                </div>
                <div class="appt-actions">
                  <?php if (!empty($a['video_call_url'])): ?>
                    <button
                      class="btn btn-primary btn-ask-join"
                      data-appointment-id="<?= (int)$a['appointment_id'] ?>"
                      data-join-url="<?= htmlspecialchars($a['video_call_url']) ?>"
                      style="<?= !empty($a['ask_to_join_visible']) ? '' : 'display:none;' ?>"
                      <?= !empty($a['ask_to_join_visible']) ? '' : 'disabled' ?>
                    >Ask to Join</button>
                    <span class="ask-join-countdown" style="display:none;"></span>
                  <?php endif; ?>
                  <button class="btn btn-outline btn-view">View</button>
                  <button class="btn btn-outline btn-cancel-request">Cancel</button>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
          <!-- Expired Appointments Panel -->
          <div class="settings-panel" id="expired-panel">
            <h2>Expired Appointments</h2>
            <?php if (empty($expired)): ?>
              <div class="empty-state">No expired appointments.</div>
            <?php else: ?>
              <div class="appointments-list">
                <?php foreach ($expired as $a): ?>
                  <div class="appointment-card" data-appointment='<?= json_encode($a, JSON_HEX_APOS|JSON_HEX_QUOT) ?>'>
                    <div class="appointment-info">
                      <img src="<?= htmlspecialchars(resolve_profile_url($a['consultant_profile'] ?? null)) ?>" alt="Consultant" class="consultant-avatar" onerror="this.src='<?= htmlspecialchars(resolve_profile_url(null)) ?>'">
                      <div>
                        <div style="font-weight:700;"><?= htmlspecialchars($a['service_name'] ?? 'General Inquiry') ?></div>
                        <div class="appt-meta">
                          With: <?= htmlspecialchars($a['consultant_first'] . ' ' . $a['consultant_last']) ?><br>
                          <?= htmlspecialchars(date('M d, Y', strtotime($a['appointment_date']))) ?> · <?= htmlspecialchars(fmt_time_12($a['time_start'])) ?> - <?= htmlspecialchars(fmt_time_12($a['time_end'])) ?>
                        </div>
                      </div>
                    </div>
                    <div class="appt-actions">
                      <button class="btn btn-outline btn-view">View</button>
                    </div>
                  </div>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </div>

      <!-- Past Appointments Panel -->
      <div class="settings-panel" id="past-panel">
        <h2>Past Appointments</h2>
        <?php if (empty($past)): ?>
          <div class="empty-state">No past appointments.</div>
        <?php else: ?>
          <div class="appointments-list">
            <?php foreach ($past as $a): ?>
              <div class="appointment-card" data-appointment='<?= json_encode($a, JSON_HEX_APOS|JSON_HEX_QUOT) ?>'>
                <div class="appointment-info">
                  <img src="<?= htmlspecialchars(resolve_profile_url($a['consultant_profile'] ?? null)) ?>" alt="Consultant" class="consultant-avatar" onerror="this.src='<?= htmlspecialchars(resolve_profile_url(null)) ?>'">
                  <div>
                    <div style="font-weight:700;"><?= htmlspecialchars($a['service_name'] ?? 'General Inquiry') ?></div>
                    <div class="appt-meta">
                      With: <?= htmlspecialchars($a['consultant_first'] . ' ' . $a['consultant_last']) ?><br>
                      <?= htmlspecialchars(date('M d, Y', strtotime($a['appointment_date']))) ?> · <?= htmlspecialchars(fmt_time_12($a['time_start'])) ?> - <?= htmlspecialchars(fmt_time_12($a['time_end'])) ?>
                    </div>
                  </div>
                </div>
                <div class="appt-actions">
                  <button class="btn btn-outline btn-view">View</button>
                  <button class="btn btn-primary btn-feedback">Feedback</button>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

      <!-- Cancelled Appointments Panel -->
      <div class="settings-panel" id="cancelled-panel">
        <h2>Cancelled Appointments</h2>
        <?php if (empty($cancelled)): ?>
          <div class="empty-state">No cancelled appointments.</div>
        <?php else: ?>
          <div class="appointments-list">
            <?php foreach ($cancelled as $a): ?>
              <div class="appointment-card" data-appointment='<?= json_encode($a, JSON_HEX_APOS|JSON_HEX_QUOT) ?>'>
                <div class="appointment-info">
                  <img src="<?= htmlspecialchars(resolve_profile_url($a['consultant_profile'] ?? null)) ?>" alt="Consultant" class="consultant-avatar" onerror="this.src='<?= htmlspecialchars(resolve_profile_url(null)) ?>'">
                  <div>
                    <div style="font-weight:700;"><?= htmlspecialchars($a['service_name'] ?? 'General Inquiry') ?></div>
                    <div class="appt-meta">
                      With: <?= htmlspecialchars($a['consultant_first'] . ' ' . $a['consultant_last']) ?><br>
                      <?= htmlspecialchars(date('M d, Y', strtotime($a['appointment_date']))) ?> · <?= htmlspecialchars(fmt_time_12($a['time_start'])) ?> - <?= htmlspecialchars(fmt_time_12($a['time_end'])) ?>
                    </div>
                  </div>
                </div>
                <div class="appt-actions">
                  <button class="btn btn-outline btn-view">View</button>
                  <button class="btn btn-outline btn-reason">Reason</button>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
      <!-- end cancelled panel -->
    </div>
  </main>

  <!-- Detail Modal -->
  <div id="detailModal" class="modal" role="dialog" aria-hidden="true">
    <div class="modal-box" role="document">
      <div class="modal-header">
        <strong id="detailTitle">Appointment Details</strong>
        <button class="modal-close" aria-label="Close" id="detailClose">✕</button>
      </div>
      <div id="detailBody"></div>
    </div>
  </div>

  <script>
    // Detect base path dynamically - works on both localhost and production
    const BASE_PATH = window.location.hostname === 'localhost' || window.location.hostname === '127.0.0.1' ? '/CapstoneProject' : '';
  </script>

  <!-- Feedback Modal -->
  <div id="feedbackModal" class="modal" role="dialog" aria-hidden="true">
    <div class="modal-box">
      <div class="modal-header">
        <strong>Submit Feedback</strong>
        <button class="modal-close" aria-label="Close" id="feedbackClose">✕</button>
      </div>
      <form id="feedbackForm">
        <input type="hidden" name="action" value="submit_feedback">
        <input type="hidden" name="appointment_id" id="feedbackAppointmentId" value="">
        <div class="row">
          <label class="label">Your feedback</label>
        </div>
        <div class="row">
          <textarea name="feedback" id="feedbackText" class="feedback" required></textarea>
        </div>
        <div style="display:flex; gap:8px; justify-content:flex-end; margin-top:12px;">
          <button type="button" class="btn btn-outline" id="feedbackCancel">Cancel</button>
          <button type="submit" class="btn btn-primary">Send Feedback</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Cancel Request Modal -->
    <div id="cancelModal" class="modal" role="dialog" aria-hidden="true">
      <div class="modal-box" role="document">
        <div class="modal-header">
          <strong>Request Cancellation</strong>
          <button class="modal-close" aria-label="Close" id="cancelClose">✕</button>
        </div>
        <form id="cancelForm">
          <input type="hidden" name="appointment_id" id="cancelAppointmentId" value="">
          <div class="row">
            <label class="label">Reason for cancellation (visible to consultant)</label>
          </div>
          <div class="row">
            <textarea id="cancelReason" name="reason" class="feedback" placeholder="Write an optional reason..."></textarea>
          </div>
          <div style="display:flex; gap:8px; justify-content:flex-end; margin-top:12px;">
            <button type="button" class="btn btn-outline" id="cancelDismiss">Cancel</button>
            <button type="submit" class="btn btn-primary">Send Request</button>
          </div>
        </form>
      </div>
    </div>

  <script>

<?php if (!empty($open_feedback_id)): ?>
<script>
document.addEventListener('DOMContentLoaded', function(){
  // switch to Past tab
  const pastNav = document.querySelector('.settings-nav a[data-tab="past"]');
  if (pastNav) pastNav.click();
  const apptId = <?= (int)$open_feedback_id ?>;
  // find the appointment card in the past panel and click its feedback button
  const cards = document.querySelectorAll('#past-panel .appointment-card');
  for (const c of cards) {
    try {
      const data = JSON.parse(c.getAttribute('data-appointment') || '{}' );
      if (data && Number(data.appointment_id) === apptId) {
        const fb = c.querySelector('.btn-feedback');
        if (fb) { fb.click(); return; }
      }
    } catch(e){ /* ignore parse errors */ }
  }
  // fallback: scroll to past
  location.hash = '#past';
});
</script>
<?php endif; ?>
(function(){
  const navItems = document.querySelectorAll('.settings-nav-item[data-tab]');
  const panels = {
    current: document.getElementById('current-panel'),
    expired: document.getElementById('expired-panel'),
    past: document.getElementById('past-panel'),
    cancelled: document.getElementById('cancelled-panel')
  };
  const joinPollers = new Map();
  const ASK_TO_JOIN_COUNTDOWN_WINDOW_SECONDS = 12 * 60 * 60;

  function stopJoinPoller(appointmentId) {
    const id = Number(appointmentId || 0);
    if (!id || !joinPollers.has(id)) return;
    const state = joinPollers.get(id);
    if (state && state.timer) {
      clearInterval(state.timer);
    }
    joinPollers.delete(id);
  }

  function setAskJoinButtonState(button, text, disabled) {
    if (!button) return;
    button.textContent = text;
    button.disabled = !!disabled;
  }

  function getCardAppointmentData(card) {
    if (!card) return null;
    try {
      return JSON.parse(card.getAttribute('data-appointment') || '{}');
    } catch (e) {
      return null;
    }
  }

  async function checkJoinAdmission(appointmentId, joinUrl, requestNotificationId, button) {
    const apptId = Number(appointmentId || 0);
    if (!apptId || !joinUrl) {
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
        showMessage('success', 'Approved. Redirecting to video call...');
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

  function refreshAskToJoinVisibility() {
    if (!panels.current) return;
    const nowUnix = Math.floor(Date.now() / 1000);
    const cards = panels.current.querySelectorAll('.appointment-card');

    function formatCountdown(secondsRemaining) {
      const seconds = Number(secondsRemaining || 0);
      if (seconds <= 0) return 'Ask to Join available now';

      const totalMinutes = Math.ceil(seconds / 60);
      const hours = Math.floor(totalMinutes / 60);
      const minutes = totalMinutes % 60;

      if (hours > 0) {
        if (minutes > 0) {
          return 'Ask to Join available in ' + hours + 'h ' + minutes + 'm';
        }
        return 'Ask to Join available in ' + hours + 'h';
      }

      return 'Ask to Join available in ' + totalMinutes + 'm';
    }

    cards.forEach(function(card) {
      const askBtn = card.querySelector('.btn-ask-join');
      if (!askBtn) return;
      const countdownEl = card.querySelector('.ask-join-countdown');

      const data = getCardAppointmentData(card);
      const appointmentId = Number((data && data.appointment_id) || askBtn.dataset.appointmentId || 0);
      const mode = String((data && data.mode) || '').toLowerCase();
      const startTs = Number((data && data.slot_start_ts) || 0);
      const endTs = Number((data && data.slot_end_ts) || 0);

      const inActiveSlot = mode === 'online' && startTs > 0 && endTs > 0 && nowUnix >= startTs && nowUnix < endTs;
      if (!inActiveSlot) {
        askBtn.style.display = 'none';
        askBtn.disabled = true;
        stopJoinPoller(appointmentId);

        const isBeforeSlot = mode === 'online' && startTs > 0 && endTs > 0 && nowUnix < startTs;
        const secondsUntilSlot = startTs - nowUnix;
        const shouldShowCountdown = isBeforeSlot && secondsUntilSlot <= ASK_TO_JOIN_COUNTDOWN_WINDOW_SECONDS;
        if (countdownEl) {
          if (shouldShowCountdown) {
            countdownEl.textContent = formatCountdown(secondsUntilSlot);
            countdownEl.style.display = 'inline-block';
          } else {
            countdownEl.textContent = '';
            countdownEl.style.display = 'none';
          }
        }
      } else {
        askBtn.style.display = '';
        if (askBtn.dataset.waiting !== '1') {
          askBtn.disabled = false;
          askBtn.textContent = 'Ask to Join';
        }
        if (countdownEl) {
          countdownEl.textContent = '';
          countdownEl.style.display = 'none';
        }
      }
    });
  }

  // Tab switching
  navItems.forEach(item => item.addEventListener('click', e => {
    e.preventDefault();
    navItems.forEach(i => i.classList.toggle('active', i === item));
    const tab = item.getAttribute('data-tab');
    Object.keys(panels).forEach(k => panels[k].classList.toggle('active', k === tab));
    history.replaceState(null, null, '#'+tab);
  }));

  // Delegated click handling for View / Feedback buttons
  document.addEventListener('click', function(e){
    const askJoinBtn = e.target.closest('.btn-ask-join');
    if (askJoinBtn) {
      const card = askJoinBtn.closest('.appointment-card');
      const data = getCardAppointmentData(card);
      if (!data || !data.appointment_id) {
        showMessage('error', 'Appointment data not found.');
        return;
      }

      const appointmentId = Number(data.appointment_id || 0);
      const joinUrl = askJoinBtn.dataset.joinUrl || data.video_call_url || '';
      if (!appointmentId || !joinUrl) {
        showMessage('error', 'Video call link is unavailable.');
        return;
      }

      setAskJoinButtonState(askJoinBtn, 'Sending request...', true);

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
          askJoinBtn.dataset.waiting = '0';
          setAskJoinButtonState(askJoinBtn, 'Joining...', true);
          showMessage('success', 'Approved. Redirecting to video call...');
          setTimeout(function() {
            window.location.href = joinUrl;
          }, 500);
          return;
        }

        const requestNotificationId = Number(payload.request_notification_id || 0);
        askJoinBtn.dataset.waiting = '1';
        setAskJoinButtonState(askJoinBtn, 'Waiting for approval...', true);
        showMessage('success', 'Join request sent. Waiting for consultant approval...');
        startJoinAdmissionPolling(appointmentId, joinUrl, requestNotificationId, askJoinBtn);
      })
      .catch(error => {
        askJoinBtn.dataset.waiting = '0';
        setAskJoinButtonState(askJoinBtn, 'Ask to Join', false);
        showMessage('error', error.message || 'Unable to send join request.');
      });

      return;
    }

    const viewBtn = e.target.closest('.btn-view');
    if (viewBtn) {
      const card = viewBtn.closest('.appointment-card');
      if (!card) return console.error('appointment card not found');
      let dataRaw = card.getAttribute('data-appointment') || '';
      try {
        const data = JSON.parse(dataRaw);
        showDetailModal(data);
      } catch (err) {
        console.error('Failed to parse appointment data:', err, dataRaw);
      }
      return;
    }

    // New: request cancellation (consultee -> consultant) - open a modal to collect reason
    const cancelBtn = e.target.closest('.btn-cancel-request');
    if (cancelBtn) {
      const card = cancelBtn.closest('.appointment-card');
      if (!card) return console.error('appointment card not found (cancel)');
      try {
        const data = JSON.parse(card.getAttribute('data-appointment') || '{}');
        if (!data || !data.appointment_id) return alert('Appointment data not found');
        // populate modal fields and open
        const cancelModal = document.getElementById('cancelModal');
        const cancelAppointmentId = document.getElementById('cancelAppointmentId');
        const cancelReason = document.getElementById('cancelReason');
        if (!cancelModal || !cancelAppointmentId || !cancelReason) return alert('UI not ready');
        cancelAppointmentId.value = data.appointment_id;
        cancelReason.value = '';
        cancelModal.classList.add('open');
        cancelReason.focus();
      } catch (err) { console.error('Failed to parse appointment data for cancel:', err); }
      return;
    }

    // New: show cancellation reason
    const reasonBtn = e.target.closest('.btn-reason');
    if (reasonBtn) {
      const card = reasonBtn.closest('.appointment-card');
      if (!card) return console.error('appointment card not found (reason)');
      try {
        const data = JSON.parse(card.getAttribute('data-appointment') || '{}');
        showReasonModal(data);
      } catch (err) {
        console.error('Failed to parse appointment data for reason:', err);
      }
      return;
    }

    const fbBtn = e.target.closest('.btn-feedback');
    if (fbBtn) {
      const card = fbBtn.closest('.appointment-card');
      if (!card) return console.error('appointment card not found (feedback)');
      try {
        const data = JSON.parse(card.getAttribute('data-appointment') || '{}');
        openFeedbackModal(data.appointment_id, data.feedback || '');
      } catch (err) {
        console.error('Failed to parse appointment data for feedback:', err);
      }
      return;
    }
  });

  // Detail modal helpers
  const detailModal = document.getElementById('detailModal');
  const detailBody = document.getElementById('detailBody');
  // SAFE: only attach listener if element exists; otherwise fallback to overlay click
  const detailCloseBtn = document.getElementById('detailClose');
  if (detailCloseBtn) {
    detailCloseBtn.addEventListener('click', () => detailModal.classList.remove('open'));
  } else if (detailModal) {
    detailModal.addEventListener('click', (e) => {
      // close when clicking the overlay outside the modal content or any element with modal-close class
      if (e.target === detailModal || e.target.classList.contains('modal-close')) {
        detailModal.classList.remove('open');
      }
    });
  }

  // JS helper: format "HH:MM:SS" or "HH:MM" to 12-hour string
  function getProfileUrl(profile) {
    if (!profile) return getDefaultProfileUrl();
    // Handle profile paths - strip leading slashes and construct full path
    const cleanPath = String(profile).replace(/^\//g, '');
    return BASE_PATH + '/' + cleanPath;
  }

  function getDefaultProfileUrl() {
    return BASE_PATH + '/assets/profiles/profile_pic.png';
  }
  function formatTime12(jsTime) {
    if (!jsTime) return '';
    // try to parse "HH:MM:SS" or "HH:MM"
    const m = jsTime.match(/^(\d{1,2}):(\d{2})(?::\d{2})?$/);
    if (!m) return jsTime;
    let h = parseInt(m[1], 10);
    const min = m[2];
    const am = h < 12;
    const hour12 = (h % 12) === 0 ? 12 : (h % 12);
    return hour12 + ':' + min + ' ' + (am ? 'AM' : 'PM');
  }

  function showDetailModal(a){
    // Ensure modal title uses the existing header element
    const titleEl = document.getElementById('detailTitle');
    if (titleEl) titleEl.textContent = 'Appointment Details';

    // Build only the body content (do not recreate header / close button)
    let body = '';

    // Add consultant profile and name at the top
    const consultantName = (a.consultant_first || '') + ' ' + (a.consultant_last || '');
    const profileUrl = getProfileUrl(a.consultant_profile);
    body += `<div class="row" style="margin-bottom: 16px; align-items: center;">
              <img src="${escapeHtml(profileUrl)}" alt="Consultant" class="consultant-profile-modal" onerror="this.src='${escapeHtml(getDefaultProfileUrl())}'">
              <div>
                <div style="font-weight: 700; font-size: 16px;">${escapeHtml(consultantName)}</div>
                <div class="appt-meta">${escapeHtml(a.consultant_contact || '')}</div>
              </div>
            </div>`;

    body += `<div class="row"><span class="label">Service:</span> ${escapeHtml(a.service_name || 'General Inquiry')}</div>`;
    body += `<div class="row"><span class="label">Status:</span> <span class="status-badge ${escapeHtml(a.status || '')}">${escapeHtml(a.status || '')}</span></div>`;
    body += `<div class="row"><span class="label">Date:</span> ${escapeHtml(new Date((a.appointment_date || '') + 'T00:00:00').toLocaleDateString('en-US', { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' }))}</div>`;
    body += `<div class="row"><span class="label">Time:</span> ${escapeHtml(formatTime12(a.time_start || ''))} - ${escapeHtml(formatTime12(a.time_end || ''))}</div>`;

    if ((a.mode || '').toLowerCase() === 'online') {
      body += `<div class="row"><span class="label">Mode:</span> Online Consultation (Video Call)</div>`;
    } else {
      const loc = a.location || a.office_name || 'Location not provided';
      body += `<div class="row"><span class="label">Location:</span> ${escapeHtml(loc)}</div>`;
    }

    const st = (a.status || '').toLowerCase();
    if (st === 'cancelled' || st === 'done') {
      body += `<div class="row"><span class="label">Created At:</span> ${escapeHtml(a.created_at || '')}</div>`;
    } else {
      body += `<div class="row"><span class="label">Created At:</span> ${escapeHtml(a.created_at || '')}</div>`;
    }

    detailBody.innerHTML = body;
    detailModal.classList.add('open');
  }

  // Show only the cancellation reason in modal (used by Reason button)
  function showReasonModal(a){
    const titleEl = document.getElementById('detailTitle');
    if (titleEl) titleEl.textContent = 'Cancellation Reason';
    let html = '';
    html += `<div class="row"><span class="label">Service:</span> ${escapeHtml(a.offer_name || a.service_name || '')}</div>`;
    html += `<div class="row"><span class="label">Reason:</span> ${escapeHtml(a.reason_for_cancellation || 'No reason provided')}</div>`;
    html += `<div class="row"><span class="label">Cancelled At:</span> ${escapeHtml(a.created_at || '')}</div>`;
    detailBody.innerHTML = html;
    detailModal.classList.add('open');
  }

  // Feedback modal
  const feedbackModal = document.getElementById('feedbackModal');
  const feedbackForm = document.getElementById('feedbackForm');
  const feedbackText = document.getElementById('feedbackText');
  const feedbackAppointmentId = document.getElementById('feedbackAppointmentId');
  document.getElementById('feedbackClose').addEventListener('click', () => feedbackModal.classList.remove('open'));

  function openFeedbackModal(appointmentId, existingFeedback = '') {
    feedbackAppointmentId.value = appointmentId;
    feedbackText.value = existingFeedback;
    feedbackModal.classList.add('open');
    feedbackText.focus();
  }

  // Submit feedback via AJAX
  if (feedbackForm) {
    feedbackForm.addEventListener('submit', async function(ev){
      ev.preventDefault();
      const formData = new FormData(feedbackForm);
      try {
        const resp = await fetch('my_appointments.php', { method: 'POST', body: formData });
        const j = await resp.json();
        if (j && j.success) {
          // show success message
          showMessage('success', j.message || 'Feedback submitted');
          // close modal
          feedbackModal.classList.remove('open');
          // update appointment card's data-feedback if present
          try {
            const apptId = Number(feedbackAppointmentId.value);
            const cards = document.querySelectorAll('.appointment-card');
            for (const c of cards) {
              try {
                const d = JSON.parse(c.getAttribute('data-appointment') || '{}');
                if (Number(d.appointment_id) === apptId) {
                  d.feedback = formData.get('feedback') || '';
                  c.setAttribute('data-appointment', JSON.stringify(d));
                  break;
                }
              } catch(e) { /* ignore parse errors */ }
            }
          } catch(e) { /* ignore */ }
        } else {
          showMessage('error', j && j.message ? j.message : 'Failed to save feedback.');
        }
      } catch (err) {
        console.error('Feedback submit error', err);
        showMessage('error', 'Network error while submitting feedback.');
      }
    });
  }

  // Helper to show messages in #messages
  function showMessage(type, text) {
    const container = document.getElementById('messages');
    if (!container) return;
    const el = document.createElement('div');
    el.className = 'msg ' + (type === 'success' ? 'success' : 'error');
    el.textContent = text;
    container.appendChild(el);
    // auto-dismiss after 4s
    setTimeout(() => { try { el.remove(); } catch(e){} }, 4000);
  }

  // Escape HTML helper
  function escapeHtml(unsafe) {
    return String(unsafe)
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;")
      .replace(/'/g, "&#039;");
  }

  // Cancel-request modal handlers
  const cancelModalEl = document.getElementById('cancelModal');
  const cancelCloseBtnEl = document.getElementById('cancelClose');
  const cancelDismissEl = document.getElementById('cancelDismiss');
  const cancelFormEl = document.getElementById('cancelForm');
  if (cancelCloseBtnEl) cancelCloseBtnEl.addEventListener('click', () => cancelModalEl.classList.remove('open'));
  if (cancelDismissEl) cancelDismissEl.addEventListener('click', () => cancelModalEl.classList.remove('open'));
  if (cancelFormEl) {
    cancelFormEl.addEventListener('submit', function(ev){
      ev.preventDefault();
      const apptId = document.getElementById('cancelAppointmentId').value;
      const reason = document.getElementById('cancelReason').value || '';
      if (!apptId) return alert('Appointment id missing');
      const fd = new FormData(); fd.append('appointment_id', apptId); fd.append('reason', reason);
      fetch('cancel_appointment.php', { method: 'POST', body: fd }).then(r=>r.json()).then(j=>{
        if (j && j.success) { alert('Cancellation request sent.'); location.reload(); }
        else alert(j.message || 'Failed to send cancellation request.');
      }).catch(()=> alert('Network error'));
    });
  }

  refreshAskToJoinVisibility();
  setInterval(refreshAskToJoinVisibility, 10000);
  window.addEventListener('beforeunload', function() {
    joinPollers.forEach(function(state) {
      if (state && state.timer) clearInterval(state.timer);
    });
    joinPollers.clear();
  });
})();
</script>

</body>
</html>
