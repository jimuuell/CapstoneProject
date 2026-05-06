<?php
session_start();
require_once __DIR__ . '/../includes/connection.php';
require_once __DIR__ . '/../includes/helpers.php';
// notifications helper (provides notify_user etc.)
if (file_exists(__DIR__ . '/../includes/notifications.php')) {
    require_once __DIR__ . '/../includes/notifications.php';
}

// Ensure display preference columns exist (once)
function ensureAnnouncementDisplayColumns(mysqli $conn): void {
  static $checked = false;
  if ($checked) return;
  $checked = true;
  foreach (['show_consultant_name','show_office_name'] as $col) {
    $res = $conn->query("SHOW COLUMNS FROM announcements LIKE '" . $conn->real_escape_string($col) . "'");
    $exists = $res && $res->num_rows > 0;
    if ($res) $res->close();
    if (!$exists) {
      $conn->query("ALTER TABLE announcements ADD COLUMN `{$col}` TINYINT(1) NOT NULL DEFAULT 1");
    }
  }
}

ensureAnnouncementDisplayColumns($conn);

if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

$user_id = (int)$_SESSION['user_id'];

// Quick test: create a test notification for this consultee when ?test_notif=1 is present
if (isset($_GET['test_notif']) && $_GET['test_notif'] === '1') {
    // actor = current user (or 0)
    $actor = $_SESSION['user_id'] ?? $user_id;
    $title = 'Test notification';
    $body = "This is a test notification. The notification should appear in the bell menu shortly. It is valid for 1 hour.";
    // expires in 1 hour
    $expires = date('Y-m-d H:i:s', time() + 3600);
    // use notify_user if available, otherwise fallback to direct insert
    if (function_exists('notify_user')) {
        notify_user($conn, $user_id, $actor, 'test', $title, $body, '/consultee_php/my_appointments.php', null, 0, $expires);
    } else {
        $stmt = $conn->prepare("INSERT INTO notifications (user_id, actor_id, type, title, body, url, expires_at) VALUES (?,?,?,?,?,?,?)");
        if ($stmt) {
            $type = 'test';
            $url = '/consultee_php/my_appointments.php';
            $stmt->bind_param('iisssss', $user_id, $actor, $type, $title, $body, $url, $expires);
            $stmt->execute();
            $stmt->close();
        }
    }
    $_SESSION['notif_flash'] = 'A test notification was sent to your account.';
    // redirect to remove the query string and avoid duplicate sends
    header('Location: consultee.php');
    exit;
}

// ensure profile picture is loaded in session (if not, fetch it)
if (empty($_SESSION['profile_picture'])) {
    $defaultAvatar = '/CapstoneProject/assets/avatar.png';
    $profileUrl = $defaultAvatar;

    $stmt = $conn->prepare("SELECT first_name, last_name, email, profile_picture, u.school_id, c.position
                            FROM users u
                            LEFT JOIN consultees c ON c.consultee_id = u.user_id
                            WHERE u.user_id = ? LIMIT 1");
    if ($stmt) {
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res && $res->num_rows === 1) {
            $r = $res->fetch_assoc();
            // store profile fields to session
            $_SESSION['first_name'] = $r['first_name'];
            $_SESSION['last_name'] = $r['last_name'];
            $_SESSION['email'] = $r['email'];
            // ensure school_id is stored in session
            $_SESSION['school_id'] = $r['school_id'] ?? null;
            $_SESSION['position'] = $r['position'] ?? null;

            $profile = $r['profile_picture'] ?? null;
            $profileUrl = resolve_profile_url($profile);
        }
        $stmt->close();
    }
    $_SESSION['profile_picture'] = $profileUrl;
}

// now use session values for display
$first = $_SESSION['first_name'] ?? null;
$profilePicture = $_SESSION['profile_picture'] ?? '../assets/avatar.png';

// Fetch today's appointment for this consultee (if any)
$todayAppointment = null;
// Compute today in local timezone (Asia/Manila) to avoid TZ mismatch with stored dates
try {
  $tz = new DateTimeZone('Asia/Manila');
  $todayDt = new DateTime('now', $tz);
} catch (Exception $e) {
  $todayDt = new DateTime('now');
  $tz = $todayDt->getTimezone();
}
$today = $todayDt->format('Y-m-d');
$apptStmt = $conn->prepare("SELECT a.appointment_id, a.status, av.availability_id, av.available_date, av.time_start, av.time_end, av.mode, av.location, av.meeting_link, COALESCE(a.custom_service_name, s.offer_name) AS service_name, u.first_name AS consultant_first, u.last_name AS consultant_last, c.office_id, o.office_name, (
    SELECT COUNT(*) FROM appointments a2
    JOIN availability av2 ON a2.availability_id = av2.availability_id
    WHERE av2.available_date = av.available_date
      AND av2.time_start = av.time_start
      AND av2.time_end = av.time_end
      AND av2.consultant_id = av.consultant_id
      AND a2.status != 'cancelled'
      AND a2.appointment_id <= a.appointment_id
  ) AS queue_number, av.currently_serving_queue_number FROM appointments a JOIN availability av ON a.availability_id = av.availability_id LEFT JOIN services s ON a.offer_id = s.offer_id LEFT JOIN users u ON av.consultant_id = u.user_id LEFT JOIN consultants c ON av.consultant_id = c.consultant_id LEFT JOIN offices o ON c.office_id = o.office_id WHERE a.consultee_id = ? AND av.available_date = ? AND a.status NOT IN ('cancelled','done') ORDER BY av.time_start ASC");

$todayAppointments = [];
if ($apptStmt) {
  $apptStmt->bind_param('is', $user_id, $today);
  $apptStmt->execute();
  $resA = $apptStmt->get_result();
  while ($resA && ($row = $resA->fetch_assoc())) {
    $todayAppointments[] = $row;
  }
  $apptStmt->close();
}

// Pick the first appointment today that has not yet passed its end time.
// If all today's appointments already ended, today's card stays empty.
$ended = false;
if (!empty($todayAppointments)) {
  $nowDT = new DateTime('now', $tz);
  $nextUpcomingAppointment = null;

  foreach ($todayAppointments as $candidateAppointment) {
    $start_dt = (($candidateAppointment['available_date'] ?? '') . ' ' . ($candidateAppointment['time_start'] ?? ''));
    $end_dt = (($candidateAppointment['available_date'] ?? '') . ' ' . (($candidateAppointment['time_end'] ?? '') ?: ($candidateAppointment['time_start'] ?? '')));

    if (!$start_dt || !$end_dt) continue;

    try {
      $startDT = new DateTime($start_dt, $tz);
      $endDT = new DateTime($end_dt, $tz);
    } catch (Exception $e) {
      continue;
    }

    if ($endDT <= $startDT) {
      $endDT = clone $startDT;
      $endDT->modify('+1 minute');
    }

    // First priority: currently ongoing appointment.
    if ($nowDT >= $startDT && $nowDT < $endDT) {
      $todayAppointment = $candidateAppointment;
      break;
    }

    // Second priority: nearest upcoming appointment today.
    if ($nowDT < $startDT && $nextUpcomingAppointment === null) {
      $nextUpcomingAppointment = $candidateAppointment;
    }
  }

  if (empty($todayAppointment) && $nextUpcomingAppointment !== null) {
    $todayAppointment = $nextUpcomingAppointment;
  }

  $ended = empty($todayAppointment);
}

$todayCallState = 'none';
if (!empty($todayAppointment) && !empty($todayAppointment['appointment_id'])) {
  $appointmentForState = (int)$todayAppointment['appointment_id'];
  $stateStmt = $conn->prepare("SELECT type, data, created_at
    FROM notifications
    WHERE user_id = ?
      AND type IN ('video_consultant_left_call', 'video_consultation_finished')
    ORDER BY created_at DESC
    LIMIT 50");
  if ($stateStmt) {
    $stateStmt->bind_param('i', $user_id);
    $stateStmt->execute();
    $stateRes = $stateStmt->get_result();
    while ($stateRes && ($stateRow = $stateRes->fetch_assoc())) {
      $payload = null;
      if (!empty($stateRow['data'])) {
        $decoded = json_decode($stateRow['data'], true);
        if (is_array($decoded)) {
          $payload = $decoded;
        }
      }

      $payloadAppointmentId = isset($payload['appointment_id']) ? (int)$payload['appointment_id'] : 0;
      if ($payloadAppointmentId !== $appointmentForState) {
        continue;
      }

      if (($stateRow['type'] ?? '') === 'video_consultation_finished') {
        $todayCallState = 'finished';
        break;
      }
      if (($stateRow['type'] ?? '') === 'video_consultant_left_call') {
        $todayCallState = 'left';
        break;
      }
    }
    $stateStmt->close();
  }
}

// Fetch latest posted announcements for carousel (filtered based on consultee's profile)
$announcements = [];

// Get consultee's year, course, and section
$consultee_year = null;
$consultee_course = null;
$consultee_section = null;

$profile_stmt = $conn->prepare("SELECT year_level, course, section FROM consultees WHERE consultee_id = ? LIMIT 1");
if ($profile_stmt) {
  $profile_stmt->bind_param('i', $user_id);
  $profile_stmt->execute();
  $profile_res = $profile_stmt->get_result();
  if ($profile_res && $profile_res->num_rows === 1) {
    $profile_row = $profile_res->fetch_assoc();
    $consultee_year = $profile_row['year_level'];
    $consultee_course = $profile_row['course'];
    $consultee_section = $profile_row['section'];
  }
  $profile_stmt->close();
}

// Fetch announcements that are either:
// 1. Public (is_public = 1)
// 2. Targeted to this consultee's year/course/section combination
// AND exclude expired announcements
$aStmt = $conn->prepare("
  SELECT DISTINCT a.announcement_id, a.subject, a.content, a.created_at,
    a.show_consultant_name, a.show_office_name,
    o.office_name,
    u.first_name AS consultant_first, u.last_name AS consultant_last
  FROM announcements a
  LEFT JOIN consultants c ON c.consultant_id = a.consultant_id
  LEFT JOIN offices o ON o.office_id = c.office_id
  LEFT JOIN users u ON u.user_id = a.consultant_id
  WHERE a.status = 'posted'
    AND (a.expiration_date IS NULL OR a.expiration_date > ?)
    AND (
      EXISTS (
        SELECT 1 FROM announcement_targets at
        WHERE at.announcement_id = a.announcement_id
        AND at.is_public = 1
      )
      OR EXISTS (
        SELECT 1 FROM announcement_targets at
        WHERE at.announcement_id = a.announcement_id
        AND at.is_public = 0
        AND COALESCE(at.year_level, '') = COALESCE(CAST(? AS CHAR CHARACTER SET utf8mb4) COLLATE utf8mb4_general_ci, '')
        AND COALESCE(at.course, '') = COALESCE(CAST(? AS CHAR CHARACTER SET utf8mb4) COLLATE utf8mb4_general_ci, '')
        AND COALESCE(at.section, '') = COALESCE(CAST(? AS CHAR CHARACTER SET utf8mb4) COLLATE utf8mb4_general_ci, '')
      )
    )
  ORDER BY a.created_at DESC
  LIMIT 20
");
if ($aStmt) {
  $aStmt->bind_param('ssss', $today, $consultee_year, $consultee_course, $consultee_section);
  $aStmt->execute();
  $resAnn = $aStmt->get_result();
  while ($r = $resAnn->fetch_assoc()) $announcements[] = $r;
  $aStmt->close();
}

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <link rel="icon" href="/CapstoneProject/assets/icon.png" />
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>BPC LINK | Online Appointment System</title>
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css" rel="stylesheet">
  <link rel="stylesheet" href="../style/consultee.css" />
  <link rel="stylesheet" href="../style/navbar.css" />
  <link rel="stylesheet" href="../style/footer.css" />
  <link rel="stylesheet" href="../style/loader.css" />
</head>
<body>
  <?php require_once __DIR__ . '/../includes/loader.php'; ?>

  <!-- Terms and Conditions Modal -->
  <div id="termsModal" class="terms-modal">
    <div class="terms-modal-content">
      <div class="terms-modal-header">
        <h3>TERMS AND CONDITIONS</h3>
        <button class="terms-modal-close" id="termsModalClose" aria-label="Close">&times;</button>
      </div>
      <div class="terms-modal-body" id="termsModalScroll">
        <p>These Terms and Conditions govern the use of the Appointment Management System of the institution. By accessing and using the system, all users agree to comply with the policies, responsibilities, and guidelines stated below.</p>
        <p><strong>1. Purpose of the System</strong></p>
        <p>The Appointment Management System is designed to facilitate the efficient scheduling, coordination, and management of consultations between consultants and consultees within the campus. The system aims to promote professionalism, accountability, data security, and alignment with the institution's vision and mission.</p>
        <p><strong>2. Responsibilities of Consultants</strong></p>
        <p>Consultants who use the system agree to fulfill the following responsibilities. They must regularly anticipate, review, and manage their assigned schedules to ensure timely and effective consultations. Consultants are expected to responsibly accommodate inquiries, requests, and appointments submitted through the system. They must provide professional, ethical, and respectful services in all campus-related matters and ensure that all consultations align with institutional policies, standards, vision, and mission. Consultants are also responsible for maintaining the confidentiality of consultee information and using the system solely for official and authorized purposes. Familiarity with the system's features, policies, and proper usage is required to ensure efficient service delivery.</p>
        <p><strong>3. Responsibilities of Consultees</strong></p>
        <p>Consultees who use the system agree to provide accurate, truthful, and complete personal information. They are accountable for the data they submit and the services or inquiries they request. Consultees must use the system appropriately, ethically, and solely for legitimate academic, administrative, or campus-related concerns. Actions that compromise system integrity or security, such as spamming, impersonation, use of fake identities, or submission of misleading information, are strictly prohibited. Consultees are expected to respect appointment schedules, consultation guidelines, and institutional policies, and to familiarize themselves with the system's functionality, rules, and procedures.</p>
        <p><strong>4. Data Privacy and Security</strong></p>
        <p>All users are responsible for safeguarding their login credentials and personal information. The institution reserves the right to monitor system activity to ensure compliance with security policies and proper use. Any attempt to bypass, disrupt, or compromise system security measures is strictly prohibited and may result in disciplinary action.</p>
        <p><strong>5. Proper Use of the System</strong></p>
        <p>The system must not be used for unlawful activities, personal gain, harassment, or any action that disrupts campus operations. Users are prohibited from uploading, transmitting, or distributing malicious content, unauthorized data, or harmful materials. Misuse of the system may result in suspension or revocation of access, subject to institutional policies.</p>
        <p><strong>6. System Familiarization and Compliance</strong></p>
        <p>Both consultants and consultees are expected to take reasonable steps to understand how the system operates. Continued use of the system signifies acceptance of these Terms and Conditions and agreement to comply with all applicable institutional rules.</p>
        <p><strong>7. Amendments and Enforcement</strong></p>
        <p>The institution reserves the right to update or modify these Terms and Conditions at any time. Any violation of these terms may result in administrative or disciplinary action in accordance with campus regulations.</p>
      </div>
      <div class="terms-modal-footer">
        <button class="terms-btn-dismiss" id="termsModalDismiss" disabled>Do not show again</button>
      </div>
    </div>
  </div>

  <header>
    <div class="logo">
      <img src="../assets/logo.png" alt="BPC Logo">
      <h1><a href="consultee.php" class="home-link">BPC LINK</a></h1>
    </div>
    <nav>
      <ul>
        <li><a href="consultee.php" class="active">Home</a></li>
        <li><a href="my_appointments.php">My Appointments</a></li>
        <li>
          <a class="account-tab" href="consultee_acc.php">
            <img src="<?= htmlspecialchars($profilePicture) ?>" alt="Profile" class="nav-avatar">
            Hi, <?= htmlspecialchars($first ?: ($_SESSION['email'] ?? 'User')) ?>

          </a>
        </li>
  <li><?php require_once __DIR__ . '/../includes/notification_bell.php'; ?></li>
      </ul>
    </nav>
  </header>

 <main>
    <section class="intro">
      <h2>BPC LINK</h2>
      <p class="subtitle">ONLINE APPOINTMENT SYSTEM</p>

      <p class="welcome"><strong>Welcome<?= $first ? ' ' . htmlspecialchars($first) . ',': '' ?> to BPC Appointment Management System.</strong><br>
      </p>

      <p class="description">Easily manage and schedule your office consultations online.
          The School Office Appointment Management System is a platform designed
          to simplify the process of setting appointments between consultees and
          school offices.
      </p>

    <a href="setappointment.php" class="schedule-btn" role="button" aria-label="Schedule an Appointment">
        <i class="fas fa-calendar-plus" aria-hidden="true" style="margin-right:8px"></i>
        Schedule an Appointment
    </a>
    </section>

    <!-- Right column (Today's appointment + Advisory) is rendered below -->

    <div class="right-column">
      <section class="appt-card">
        <div class="appt-card-header">
          <h4>TODAY'S APPOINTMENT</h4>
        </div>
        <div class="appt-card-body">
          <?php if (!empty($todayAppointment)): ?>
          <?php
            $mode = strtolower($todayAppointment['mode'] ?? '');
            $rawDate = $todayAppointment['available_date'] ?? '';
            $dateDisplay = $rawDate ? date('F j, Y', strtotime($rawDate)) : '';
            $tstart = $todayAppointment['time_start'] ?? '';
            $tend = $todayAppointment['time_end'] ?? '';
            $timeDisplay = '';
            if ($tstart) {
                $timeDisplay .= date('g:i A', strtotime($tstart));
            }
            if ($tend) {
                $timeDisplay .= $tstart ? ' - ' . date('g:i A', strtotime($tend)) : date('g:i A', strtotime($tend));
            }
          ?>

            <div class="appt-grid grid-2cols">
              <div class="appt-item">
                <div class="appt-label">Service</div>
                <div class="appt-value"><?= htmlspecialchars($todayAppointment['service_name'] ?? 'Service') ?></div>
              </div>

              <div class="appt-item">
                <div class="appt-label">Registrar Office</div>
                <div class="appt-value"><?= htmlspecialchars(trim(($todayAppointment['consultant_first'] ?? '') . ' ' . ($todayAppointment['consultant_last'] ?? '')) ?: 'Consultant') ?></div>
              </div>

              <div class="appt-item">
                <div class="appt-label">Date</div>
                <div class="appt-value"><?= htmlspecialchars($dateDisplay) ?></div>
              </div>

              <div class="appt-item">
                <div class="appt-label">Time</div>
                <div class="appt-value"><?= htmlspecialchars($timeDisplay) ?></div>
              </div>

              <div class="appt-item">
                <div class="appt-label">Consultation</div>
                <div class="appt-value"><?= $mode === 'online' ? 'Online' : 'In‑Person' ?></div>
              </div>

              <div class="appt-item info-wrapper">
                <div class="appt-label">Queue Status
                  <span class="info-icon" title="'Ahead' means there is a current queue for this timeslot. You will receive an in-app notification and email when it's your turn." aria-hidden="false">i</span>
                </div>
                <div class="appt-value">
                  <?php
                    $q = (int)($todayAppointment['queue_number'] ?? 0);
                    $current_serving = isset($todayAppointment['currently_serving_queue_number']) ? (int)$todayAppointment['currently_serving_queue_number'] : 0;
                    $next = $current_serving + 1;

                    // Check if current time is before the scheduled start time
                    $now = new DateTime('now', $tz);
                    $schedStart = null;
                    if (!empty($todayAppointment['time_start'])) {
                      try {
                        $schedStart = new DateTime($todayAppointment['available_date'] . ' ' . $todayAppointment['time_start'], $tz);
                      } catch (Exception $e) {
                        $schedStart = null;
                      }
                    }
                    $beforeStartTime = $schedStart && $now < $schedStart;

                    if ($q <= 0) {
                      echo '—';
                    } else if ($beforeStartTime) {
                      // If it's before the scheduled start time, show waiting message
                      echo "#" . $q . " — Waiting for timeslot to begin";
                    } else if ($q == $next) {
                      echo "It's your turn — #" . $q;
                    } else if ($q > $next) {
                      $ahead = $q - $next;
                      echo "#" . $q . " — " . $ahead . " person" . ($ahead > 1 ? 's' : '') . " ahead";
                    } else {
                      echo "#" . $q . " (already called)";
                    }
                  ?>
                </div>
              </div>
            </div>

          <?php else: ?>
            <div class="no-appointment">No appointment today</div>
          <?php endif; ?>
        </div>

        <?php if (!empty($todayAppointment)): ?>
          <?php if ($mode === 'online'): ?>
            <div class="appt-footer">
              <?php
                // Determine if it's the consultee's turn
                $isYourTurn = ($q == $next && !$beforeStartTime);
                $joinUrl = build_video_call_url((int)$todayAppointment['appointment_id'], 'consultee');
                $btnText = 'Waiting for your turn...';
                $btnDisabled = true;

                if ($todayCallState === 'finished') {
                  $btnText = 'Consultation has ended';
                  $btnDisabled = true;
                } else if ($isYourTurn) {
                  $btnText = 'Ask to Join Video Call';
                  $btnDisabled = false;
                }
              ?>
              <a
                id="joinVideoCallBtn"
                class="btn-join btn-full<?= $btnDisabled ? ' disabled' : '' ?>"
                href="<?= $btnDisabled ? 'javascript:void(0)' : htmlspecialchars($joinUrl) ?>"
                data-join-href="<?= htmlspecialchars($joinUrl) ?>"
                data-call-state="<?= htmlspecialchars($todayCallState) ?>"
                aria-disabled="<?= $btnDisabled ? 'true' : 'false' ?>"
              ><?= htmlspecialchars($btnText) ?></a>
              <div id="joinRequestStatusBox" class="join-request-status" style="display: none;"></div>
            </div>
          <?php else: ?>
            <div class="appt-footer">
              <div class="btn-location btn-full"><strong>Location:</strong> <?= htmlspecialchars($todayAppointment['location'] ?? 'TBA') ?></div>
            </div>
          <?php endif; ?>
        <?php endif; ?>
      </section>
    </div>
  </main>

  <!-- Advisory: full-width below main -->
  <section class="advisory full-width">
    <div class="advisory-card">
      <h3>ANNOUNCEMENT</h3>
      <div class="notice">
        <div class="notice-header">NOTICE TO THE CONSULTEE</div>
        <div class="ann-carousel" data-interval="6000">
          <button class="ann-prev" aria-label="Previous announcement">‹</button>
          <button class="ann-next" aria-label="Next announcement">›</button>
          <?php if (!empty($announcements)): ?>
            <?php foreach ($announcements as $i => $a): ?>
              <?php
                $showConsultant = !empty($a['show_consultant_name']);
                $showOffice = !empty($a['show_office_name']);
                $consultantName = trim(($a['consultant_first'] ?? '') . ' ' . ($a['consultant_last'] ?? ''));
              ?>
              <div class="ann-item<?= $i === 0 ? ' active' : '' ?>">
                <div class="ann-subject"><?= htmlspecialchars($a['subject']) ?></div>
                <?php if ($showOffice && !empty($a['office_name'])): ?>
                  <div class="ann-office">Office: <?= htmlspecialchars($a['office_name']) ?></div>
                <?php endif; ?>
                <?php if ($showConsultant && $consultantName !== ''): ?>
                  <div class="ann-office">Consultant: <?= htmlspecialchars($consultantName) ?></div>
                <?php endif; ?>
                <div class="ann-content"><?= nl2br(htmlspecialchars($a['content'])) ?></div>
              </div>
            <?php endforeach; ?>
          <?php else: ?>
            <div class="ann-item active"><div class="ann-subject">No announcements</div><div class="ann-content">There are no announcements at this time.</div></div>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </section>

 <footer>
    <div class="footer-content">
      <p>© 2025 BPC LINK | Online Appointment Management System</p>
      <p>Developed by BS Information Systems Students - Bulacan Polytechnic College</p>
    </div>
  </footer>
  <script>
    // Announcement carousel rotation with prev/next controls (consultee page)
    (function(){
      const carousel = document.querySelector('.ann-carousel');
      if (!carousel) return;
      const items = Array.from(carousel.querySelectorAll('.ann-item'));
      if (!items.length) return;
      const prevBtn = carousel.querySelector('.ann-prev');
      const nextBtn = carousel.querySelector('.ann-next');
      let idx = items.findIndex(i=> i.classList.contains('active'));
      if (idx < 0) idx = 0;
      const interval = parseInt(carousel.dataset.interval || 6000, 10);
      let timer = null;

      function show(i){
        items.forEach(it=> it.classList.remove('active'));
        idx = (i + items.length) % items.length;
        items[idx].classList.add('active');
      }
      function next(){ show(idx + 1); }
      function prev(){ show(idx - 1); }

      function startTimer(){ if (timer) clearInterval(timer); timer = setInterval(next, interval); }
      function stopTimer(){ if (timer) { clearInterval(timer); timer = null; } }

      if (prevBtn) prevBtn.addEventListener('click', function(e){ stopTimer(); prev(); setTimeout(startTimer, interval); });
      if (nextBtn) nextBtn.addEventListener('click', function(e){ stopTimer(); next(); setTimeout(startTimer, interval); });

      // start auto rotation
      startTimer();
    })();

    // Real-time queue status update
    (function(){
      const queueStatusElement = document.querySelector('.appt-value');
      if (!queueStatusElement) return; // No appointment today, exit
      const joinBtn = document.getElementById('joinVideoCallBtn');
      const joinRequestStatusBox = document.getElementById('joinRequestStatusBox');
      const appointmentId = <?= !empty($todayAppointment['appointment_id']) ? (int)$todayAppointment['appointment_id'] : 0 ?>;
      let latestCallState = (joinBtn && joinBtn.dataset.callState) ? joinBtn.dataset.callState : 'none';
      let waitingForAdmission = false;
      let joinRequestNotificationId = 0;
      let admissionPollTimer = null;
      let isCurrentTurn = false;

      function stopAdmissionPolling() {
        if (admissionPollTimer) {
          clearInterval(admissionPollTimer);
          admissionPollTimer = null;
        }
      }

      function showJoinRequestStatus(message, state) {
        if (!joinRequestStatusBox) return;
        joinRequestStatusBox.textContent = message;
        joinRequestStatusBox.className = 'join-request-status join-request-status-' + state;
        joinRequestStatusBox.style.display = 'block';
      }

      function hideJoinRequestStatus() {
        if (!joinRequestStatusBox) return;
        joinRequestStatusBox.style.display = 'none';
        joinRequestStatusBox.textContent = '';
        joinRequestStatusBox.className = 'join-request-status';
      }

      function safeRedirectToVideoRoom() {
        if (!joinBtn) return;
        const realHref = joinBtn.dataset.joinHref || '';
        if (!realHref) return;
        window.location.href = realHref;
      }

      async function checkAdmissionStatus() {
        if (!appointmentId || !waitingForAdmission) return;

        try {
          const query = 'action=check_admission'
            + '&appointment_id=' + encodeURIComponent(String(appointmentId))
            + '&since_request_id=' + encodeURIComponent(String(joinRequestNotificationId || 0));

          const response = await fetch('../api/video_join_request.php?' + query, {
            cache: 'no-store'
          });
          if (!response.ok) return;

          const payload = await response.json();
          if (!payload || payload.success !== true) return;

          if (payload.admitted) {
            waitingForAdmission = false;
            stopAdmissionPolling();
            showJoinRequestStatus('Approved. Redirecting you to the video call...', 'success');
            setTimeout(safeRedirectToVideoRoom, 500);
          }
        } catch (error) {
          console.error('Failed to check join admission:', error);
        }
      }

      function startAdmissionPolling() {
        stopAdmissionPolling();
        admissionPollTimer = setInterval(checkAdmissionStatus, 2500);
      }

      async function sendAskToJoinRequest() {
        if (!joinBtn || !appointmentId) return;

        try {
          showJoinRequestStatus('Sending join request...', 'pending');
          joinBtn.classList.add('disabled');
          joinBtn.href = 'javascript:void(0)';
          joinBtn.style.pointerEvents = 'none';
          joinBtn.setAttribute('aria-disabled', 'true');
          joinBtn.textContent = 'Sending request...';

          const response = await fetch('../api/video_join_request.php', {
            method: 'POST',
            headers: {
              'Content-Type': 'application/json'
            },
            body: JSON.stringify({
              action: 'request_join',
              appointment_id: appointmentId
            })
          });

          const payload = await response.json().catch(function () { return null; });
          if (!response.ok || !payload || payload.success !== true) {
            const msg = (payload && payload.message) ? payload.message : 'Unable to send join request.';
            throw new Error(msg);
          }

          joinRequestNotificationId = Number(payload.request_notification_id || 0);
          waitingForAdmission = true;
          showJoinRequestStatus('Join request sent. Waiting for your consultant to admit you...', 'pending');
          setJoinButtonState(true);
          startAdmissionPolling();
          checkAdmissionStatus();
        } catch (error) {
          waitingForAdmission = false;
          setJoinButtonState(isCurrentTurn);
          showJoinRequestStatus(error.message || 'Unable to send join request.', 'error');
          console.error(error);
        }
      }

      function setJoinButtonState(isYourTurn) {
        if (!joinBtn) return;
        isCurrentTurn = !!isYourTurn;

        if (latestCallState === 'finished') {
          waitingForAdmission = false;
          stopAdmissionPolling();
          joinBtn.classList.add('disabled');
          joinBtn.href = 'javascript:void(0)';
          joinBtn.textContent = 'Consultation has ended';
          joinBtn.style.pointerEvents = 'none';
          joinBtn.setAttribute('aria-disabled', 'true');
          hideJoinRequestStatus();
          return;
        }

        if (waitingForAdmission) {
          joinBtn.classList.add('disabled');
          joinBtn.href = 'javascript:void(0)';
          joinBtn.textContent = 'Waiting for consultant approval...';
          joinBtn.style.pointerEvents = 'none';
          joinBtn.setAttribute('aria-disabled', 'true');
          return;
        }

        if (isYourTurn) {
          joinBtn.classList.remove('disabled');
          joinBtn.href = 'javascript:void(0)';
          joinBtn.textContent = 'Ask to Join Video Call';
          joinBtn.style.pointerEvents = 'auto';
          joinBtn.setAttribute('aria-disabled', 'false');
        } else {
          waitingForAdmission = false;
          stopAdmissionPolling();
          joinBtn.classList.add('disabled');
          joinBtn.href = 'javascript:void(0)';
          joinBtn.textContent = 'Waiting for your turn...';
          joinBtn.style.pointerEvents = 'none';
          joinBtn.setAttribute('aria-disabled', 'true');
          hideJoinRequestStatus();
        }
      }

      if (joinBtn) {
        joinBtn.addEventListener('click', function(event) {
          const disabled = joinBtn.getAttribute('aria-disabled') === 'true';
          if (disabled) {
            event.preventDefault();
            return;
          }

          if (!isCurrentTurn) {
            event.preventDefault();
            return;
          }

          event.preventDefault();
          sendAskToJoinRequest();
        });
      }

      async function refreshCallState() {
        if (!appointmentId) return;
        try {
          const response = await fetch('../api/get_notifications.php', { cache: 'no-store' });
          if (!response.ok) return;

          const payload = await response.json();
          const notifications = Array.isArray(payload.notifications) ? payload.notifications : [];
          let latestLeft = null;
          let latestFinished = null;

          notifications.forEach(function(note) {
            if (!note) return;
            const data = note.data || {};
            const noteAppointmentId = Number(data.appointment_id || 0);
            if (noteAppointmentId !== Number(appointmentId)) return;

            if (note.type === 'video_consultation_finished' || data.event === 'video_consultation_finished') {
              if (!latestFinished || note.created_at > latestFinished.created_at) latestFinished = note;
            } else if (note.type === 'video_consultant_left_call' || data.event === 'video_consultant_left_call') {
              if (!latestLeft || note.created_at > latestLeft.created_at) latestLeft = note;
            }
          });

          if (latestFinished) {
            latestCallState = 'finished';
          } else if (latestLeft) {
            latestCallState = 'left';
          } else {
            latestCallState = 'none';
          }

          if (joinBtn) joinBtn.dataset.callState = latestCallState;
        } catch (error) {
          console.error('Failed to refresh consultation call state:', error);
        }
      }

      // Function to fetch and update queue status
      async function updateQueueStatus() {
        try {
          await refreshCallState();

          const response = await fetch('get_queue_status.php');
          const data = await response.json();

          if (data.error) {
            console.error('Queue status error:', data.error);
            return;
          }

          if (!data.hasAppointment) {
            return; // No appointment, nothing to update
          }

          // Find the queue status element (inside info-wrapper)
          const infoWrapper = document.querySelector('.appt-item.info-wrapper');
          if (infoWrapper) {
            const valueElement = infoWrapper.querySelector('.appt-value');
            if (valueElement && data.statusMessage) {
              // Only update if the content has changed
              if (valueElement.textContent.trim() !== data.statusMessage.trim()) {
                valueElement.textContent = data.statusMessage;

                // Optional: Add a brief highlight effect when status changes
                valueElement.style.transition = 'background-color 0.3s ease';
                valueElement.style.backgroundColor = '#fff3cd';
                setTimeout(() => {
                  valueElement.style.backgroundColor = '';
                }, 1000);
              }
            }
          }

          // Update Join/Rejoin/Ended button state
          setJoinButtonState(!!data.isYourTurn);

          // Optional: Show notification when it's your turn
          if (data.isYourTurn && !sessionStorage.getItem('turn_notified')) {
            sessionStorage.setItem('turn_notified', 'true');
            // You could trigger a browser notification here if permissions are granted
          }
        } catch (error) {
          console.error('Failed to update queue status:', error);
        }
      }

      // Update immediately on page load
      updateQueueStatus();

      // Poll every 15 seconds for updates
      setInterval(updateQueueStatus, 15000);

      // Clear notification flag when page is refreshed/closed
      window.addEventListener('beforeunload', function() {
        sessionStorage.removeItem('turn_notified');
        stopAdmissionPolling();
      });
    })();
  </script>

  <!-- Terms Modal Script -->
  <script>
    (function() {
      const modal = document.getElementById('termsModal');
      const closeBtn = document.getElementById('termsModalClose');
      const closeBtnFooter = document.getElementById('termsModalCloseBtn');
      const dismissBtn = document.getElementById('termsModalDismiss');
      const scrollContainer = document.getElementById('termsModalScroll');
      const storageKey = 'termsModalDismissed_<?= $_SESSION['user_id'] ?? 'guest' ?>';

      // Check if user has dismissed the modal
      function checkIfDismissed() {
        return localStorage.getItem(storageKey) === 'true';
      }

      // Show modal on page load if not dismissed
      function initModal() {
        if (!checkIfDismissed()) {
          modal.classList.add('show');
        }
      }

      // Close modal temporarily
      function closeModal() {
        modal.classList.remove('show');
      }

      // Dismiss modal permanently
      function dismissModal() {
        localStorage.setItem(storageKey, 'true');
        closeModal();
      }

      // Check scroll position
      function handleScroll() {
        if (scrollContainer) {
          const scrollTop = scrollContainer.scrollTop;
          const scrollHeight = scrollContainer.scrollHeight;
          const clientHeight = scrollContainer.clientHeight;
          const isAtBottom = scrollHeight - scrollTop - clientHeight < 10;

          dismissBtn.disabled = !isAtBottom;
        }
      }

      // Event listeners
      if (closeBtn) closeBtn.addEventListener('click', closeModal);
      if (closeBtnFooter) closeBtnFooter.addEventListener('click', closeModal);
      if (dismissBtn) dismissBtn.addEventListener('click', dismissModal);
      if (scrollContainer) scrollContainer.addEventListener('scroll', handleScroll);

      // Initialize on page load
      window.addEventListener('load', initModal);
    })();
  </script>
</body>
</html>
