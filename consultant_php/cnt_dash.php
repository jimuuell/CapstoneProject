<?php
session_start();
require_once __DIR__ . '/../includes/connection.php';
require_once __DIR__ . '/../includes/helpers.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

$user_id = (int)$_SESSION['user_id'];

if (empty($_SESSION['profile_picture'])) {
    $defaultAvatar = '/CapstoneProject/assets/profiles/profile_pic.png';
    $profileUrl = $defaultAvatar;

    $stmt = $conn->prepare("
        SELECT u.first_name, u.last_name, u.email, u.profile_picture,
               c.contact_info, c.office_id
        FROM users u
        LEFT JOIN consultants c ON c.consultant_id = u.user_id
        WHERE u.user_id = ? LIMIT 1
    ");
    if ($stmt) {
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res && $res->num_rows === 1) {
            $r = $res->fetch_assoc();

            $_SESSION['first_name'] = $r['first_name'];
            $_SESSION['last_name'] = $r['last_name'];
            $_SESSION['email'] = $r['email'];
            // store consultant-specific info if present
            $_SESSION['contact_info'] = $r['contact_info'] ?? null;
            $_SESSION['office_id'] = $r['office_id'] ?? null;

            $profile = $r['profile_picture'] ?? null;
            if (function_exists('resolve_profile_url')) {
                $profileUrl = resolve_profile_url($profile);
            } else {
                $profileUrl = $profile ? ('/' . ltrim($profile, '/')) : $defaultAvatar;
            }
        }
        $stmt->close();
    }
    $_SESSION['profile_picture'] = $profileUrl;
}

$first = $_SESSION['first_name'] ?? null;
$profilePicture = $_SESSION['profile_picture'] ?? (function_exists('resolve_profile_url') ? resolve_profile_url(null) : '/CapstoneProject/assets/profiles/profile_pic.png');

// Get consultant_id and office_id
$consultant_id = $user_id;
$office_id = $_SESSION['office_id'] ?? null;

// Get office name
$officeName = 'Sentry Office';
if ($office_id) {
    $stmt = $conn->prepare("SELECT `office_name` FROM `offices` WHERE `office_id` = ? LIMIT 1");
    if ($stmt) {
        $stmt->bind_param("i", $office_id);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result && $result->num_rows > 0) {
            $officeName = $result->fetch_assoc()['office_name'];
        }
        $stmt->close();
    }
}

// Get current date
$todayDate = date('Y-m-d');
$currentMonth = date('n'); // 1-12
$currentYear = date('Y');

// Use a stable timezone for "today" and time comparisons.
try {
  $tz = new DateTimeZone('Asia/Manila');
  $todayDt = new DateTime('now', $tz);
} catch (Exception $e) {
  $todayDt = new DateTime('now');
  $tz = $todayDt->getTimezone();
}
$todayDate = $todayDt->format('Y-m-d');

// Optional selected date (for highlighting a day when provided via ?date=YYYY-MM-DD)
$selectedDate = '';
if (!empty($_GET['date'])) {
  $d = trim($_GET['date']);
  if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && DateTime::createFromFormat('Y-m-d', $d)) {
    $selectedDate = $d;
  }
}

// Count appointments for today (only active/approved appointments)
$appointmentsToday = 0;
$stmt = $conn->prepare("SELECT COUNT(*) as `count`
                        FROM `appointments` `a`
                        JOIN `availability` `av` ON `a`.`availability_id` = `av`.`availability_id`
                        WHERE `av`.`consultant_id` = ? AND `av`.`available_date` = ?
                        AND `a`.`status` = 'approved'");
if ($stmt) {
    $stmt->bind_param("is", $consultant_id, $todayDate);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result) {
        $appointmentsToday = $result->fetch_assoc()['count'] ?? 0;
    }
    $stmt->close();
}

// If this consultant has their own appointment as a consultee today,
// show it in a separate card beneath Today's Appointments.
$peerConsultationToday = null;
$peerCallState = 'none';
$peerStmt = $conn->prepare("SELECT a.appointment_id, a.status, av.availability_id, av.available_date, av.time_start, av.time_end, av.mode, av.location, av.meeting_link, COALESCE(a.custom_service_name, s.offer_name) AS service_name, u.first_name AS consultant_first, u.last_name AS consultant_last, c.office_id, o.office_name, (
  SELECT COUNT(*) FROM appointments a2
  JOIN availability av2 ON a2.availability_id = av2.availability_id
  WHERE av2.available_date = av.available_date
    AND av2.time_start = av.time_start
    AND av2.time_end = av.time_end
    AND av2.consultant_id = av.consultant_id
    AND a2.status != 'cancelled'
    AND a2.appointment_id <= a.appointment_id
  ) AS queue_number, av.currently_serving_queue_number
  FROM appointments a
  JOIN availability av ON a.availability_id = av.availability_id
  LEFT JOIN services s ON a.offer_id = s.offer_id
  LEFT JOIN users u ON av.consultant_id = u.user_id
  LEFT JOIN consultants c ON av.consultant_id = c.consultant_id
  LEFT JOIN offices o ON c.office_id = o.office_id
  WHERE a.consultee_id = ?
  AND av.available_date = ?
  AND a.status NOT IN ('cancelled','done','expired')
  ORDER BY av.time_start ASC");

$peerAppointments = [];
if ($peerStmt) {
  $peerStmt->bind_param('is', $consultant_id, $todayDate);
  $peerStmt->execute();
  $peerRes = $peerStmt->get_result();
  while ($peerRes && ($row = $peerRes->fetch_assoc())) {
    $peerAppointments[] = $row;
  }
  $peerStmt->close();
}

if (!empty($peerAppointments)) {
  $nowDT = new DateTime('now', $tz);
  $nextUpcomingPeer = null;

  foreach ($peerAppointments as $candidate) {
    $startRaw = (($candidate['available_date'] ?? '') . ' ' . ($candidate['time_start'] ?? ''));
    $endRaw = (($candidate['available_date'] ?? '') . ' ' . (($candidate['time_end'] ?? '') ?: ($candidate['time_start'] ?? '')));

    if (!$startRaw || !$endRaw) {
      continue;
    }

    try {
      $startDT = new DateTime($startRaw, $tz);
      $endDT = new DateTime($endRaw, $tz);
    } catch (Exception $e) {
      continue;
    }

    if ($endDT <= $startDT) {
      $endDT = clone $startDT;
      $endDT->modify('+1 minute');
    }

    if ($nowDT >= $startDT && $nowDT < $endDT) {
      $peerConsultationToday = $candidate;
      break;
    }

    if ($nowDT < $startDT && $nextUpcomingPeer === null) {
      $nextUpcomingPeer = $candidate;
    }
  }

  if ($peerConsultationToday === null && $nextUpcomingPeer !== null) {
    $peerConsultationToday = $nextUpcomingPeer;
  }
}

if (!empty($peerConsultationToday) && !empty($peerConsultationToday['appointment_id'])) {
  $peerAppointmentId = (int)$peerConsultationToday['appointment_id'];
  $peerStateStmt = $conn->prepare("SELECT type, data, created_at
    FROM notifications
    WHERE user_id = ?
    AND type IN ('video_consultant_left_call', 'video_consultation_finished')
    ORDER BY created_at DESC
    LIMIT 50");
  if ($peerStateStmt) {
    $peerStateStmt->bind_param('i', $consultant_id);
    $peerStateStmt->execute();
    $peerStateRes = $peerStateStmt->get_result();
    while ($peerStateRes && ($peerRow = $peerStateRes->fetch_assoc())) {
      $payload = null;
      if (!empty($peerRow['data'])) {
        $decoded = json_decode($peerRow['data'], true);
        if (is_array($decoded)) {
          $payload = $decoded;
        }
      }

      $payloadAppointmentId = isset($payload['appointment_id']) ? (int)$payload['appointment_id'] : 0;
      if ($payloadAppointmentId !== $peerAppointmentId) {
        continue;
      }

      if (($peerRow['type'] ?? '') === 'video_consultation_finished') {
        $peerCallState = 'finished';
        break;
      }
      if (($peerRow['type'] ?? '') === 'video_consultant_left_call') {
        $peerCallState = 'left';
        break;
      }
    }
    $peerStateStmt->close();
  }
}

// Count total appointments (not cancelled)
$totalAppointments = 0;
$stmt = $conn->prepare("SELECT COUNT(*) as `count`
                        FROM `appointments` `a`
                        JOIN `availability` `av` ON `a`.`availability_id` = `av`.`availability_id`
                        WHERE `av`.`consultant_id` = ?
                        AND (`a`.`status` != 'cancelled' OR `a`.`status` IS NULL OR `a`.`status` = '')");
if ($stmt) {
    $stmt->bind_param("i", $consultant_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result) {
        $totalAppointments = $result->fetch_assoc()['count'] ?? 0;
    }
    $stmt->close();
}

// Get today's appointments (only approved — exclude done/cancelled)
$todayAppointments = [];
$stmt = $conn->prepare("
  SELECT `a`.`appointment_id`, `a`.`consultee_id`, `av`.`time_start`, `av`.`time_end`, `av`.`mode`, `a`.`status`,
       `u`.`first_name`, `u`.`last_name`, COALESCE(a.custom_service_name, s.offer_name) AS service_name
  FROM `appointments` `a`
  JOIN `availability` `av` ON `a`.`availability_id` = `av`.`availability_id`
  JOIN `users` `u` ON `a`.`consultee_id` = `u`.`user_id`
  LEFT JOIN `services` `s` ON `a`.`offer_id` = `s`.`offer_id`
  WHERE `av`.`consultant_id` = ? AND `av`.`available_date` = ?
  AND `a`.`status` = 'approved'
  ORDER BY `av`.`time_start` ASC
  LIMIT 10
");
if ($stmt) {
    $stmt->bind_param("is", $consultant_id, $todayDate);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $todayAppointments[] = $row;
    }
    $stmt->close();
}

// Count announcements
$announcementsCount = 0;
$stmt = $conn->prepare("SELECT COUNT(*) as `count` FROM `announcements`
                        WHERE `consultant_id` = ? AND `status` = 'posted'
                        AND (`expiration_date` IS NULL OR `expiration_date` >= CURDATE())");
if ($stmt) {
    $stmt->bind_param("i", $consultant_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result) {
        $announcementsCount = $result->fetch_assoc()['count'] ?? 0;
    }
    $stmt->close();
}

// Get appointments for calendar (current month) with full details
// If a ?date=YYYY-MM-DD was provided, use that month
$monthAppointments = [];
if (!empty($selectedDate)) {
  $monthStart = date('Y-m-01', strtotime($selectedDate));
} else {
  $monthStart = date('Y-m-01');
}
$monthEnd = date('Y-m-t', strtotime($monthStart));
$stmt = $conn->prepare("
    SELECT `av`.`available_date` AS `appointment_date`, `av`.`time_start`, `av`.`time_end`, `av`.`mode`,
      `u`.`first_name`, `u`.`last_name`, COALESCE(a.custom_service_name, s.offer_name) AS service_name
    FROM `appointments` `a`
    JOIN `availability` `av` ON `a`.`availability_id` = `av`.`availability_id`
    JOIN `users` `u` ON `a`.`consultee_id` = `u`.`user_id`
    LEFT JOIN `services` `s` ON `a`.`offer_id` = `s`.`offer_id`
    WHERE `av`.`consultant_id` = ?
    AND `av`.`available_date` >= ? AND `av`.`available_date` <= ?
    AND (`a`.`status` != 'cancelled' OR `a`.`status` IS NULL OR `a`.`status` = '')
    ORDER BY `av`.`available_date` ASC, `av`.`time_start` ASC
");
if ($stmt) {
    $stmt->bind_param("iss", $consultant_id, $monthStart, $monthEnd);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $date = $row['appointment_date'];
        if (!isset($monthAppointments[$date])) {
            $monthAppointments[$date] = [];
        }
        $monthAppointments[$date][] = $row;
    }
    $stmt->close();
}

// Helper function to format time
function fmt_time_12($time) {
    $timeObj = DateTime::createFromFormat('H:i:s', $time);
    if (!$timeObj) $timeObj = DateTime::createFromFormat('H:i', $time);
    return $timeObj ? $timeObj->format('g:iA') : $time;
}

// Calendar generation
$firstDayOfMonth = date('N', strtotime($monthStart)); // 1 (Monday) to 7 (Sunday)
$daysInMonth = date('t', strtotime($monthStart));
$currentDay = date('j');
$currentMonthName = date('F', strtotime($monthStart));
$currentYear = date('Y', strtotime($monthStart));

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <link rel="icon" href="/CapstoneProject/assets/icon.png" />
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Dashboard | <?= htmlspecialchars($officeName) ?></title>
  <link rel="stylesheet" href="../style/navbar.css" />
  <link rel="stylesheet" href="../style/footer.css" />
  <link rel="stylesheet" href="../style/cnt_dash.css" />
  <link rel="stylesheet" href="../style/loader.css" />
</head>
<body>
  <?php require_once __DIR__ . '/../includes/loader.php'; ?>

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
      <h1><a href="cnt_dash.php" class="home-link">BPC LINK</a></h1>
    </div>
    <nav>
      <ul>
        <li><a href="cnt_dash.php" class="active">Home</a></li>
        <li><a href="appointment.php">Appointments</a></li>
        <li><a href="schedule.php">Schedule</a></li>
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

  <!-- Main Dashboard Content -->
  <main class="dashboard-container">
    <div class="dashboard-header-section">
      <h1 class="dashboard-main-title">Dashboard | <?= htmlspecialchars($officeName) ?></h1>
      <p class="dashboard-subtitle">Monthly Calendar View</p>
    </div>

    <div class="dashboard-layout">
      <!-- Left Column -->
      <div class="dashboard-left">
        <!-- Calendar Section -->
        <div class="calendar-section">
          <div class="calendar-wrapper">
            <div class="calendar-header" data-month="<?= date('n', strtotime($monthStart)) ?>" data-year="<?= date('Y', strtotime($monthStart)) ?>">
                        <button type="button" class="month-prev" aria-label="Previous month">‹</button>
                        <div class="select-wrap calendar-filter" style="display:flex;align-items:center;justify-content:center;">
                            <span class="calendar-month"><?= strtoupper($currentMonthName) ?></span>
                        </div>
                        <button type="button" class="month-next" aria-label="Next month">›</button>
                      </div>
            <div class="calendar-grid">
              <!-- Day headers -->
              <div class="calendar-day-header">MON</div>
              <div class="calendar-day-header">TUE</div>
              <div class="calendar-day-header">WED</div>
              <div class="calendar-day-header">THU</div>
              <div class="calendar-day-header">FRI</div>
              <div class="calendar-day-header">SAT</div>
              <div class="calendar-day-header">SUN</div>

              <!-- Empty cells for days before month starts -->
              <?php
              $firstDayWeekday = $firstDayOfMonth - 1; // Convert to 0-6 (0 = Monday)
              for ($i = 0; $i < $firstDayWeekday; $i++) {
                echo '<div class="calendar-day empty"></div>';
              }

              // Days of the month
              for ($day = 1; $day <= $daysInMonth; $day++) {
                $dayPadded = str_pad($day, 2, '0', STR_PAD_LEFT);
                $monthPadded = str_pad($currentMonth, 2, '0', STR_PAD_LEFT);
                $dateStr = "$currentYear-$monthPadded-$dayPadded";
                $isToday = ($day == $currentDay && $currentMonth == date('n') && $currentYear == date('Y'));
                $hasAppointment = isset($monthAppointments[$dateStr]);
                $appointmentCount = $hasAppointment ? count($monthAppointments[$dateStr]) : 0;
                $class = 'calendar-day';
                if ($isToday) $class .= ' today';
                if ($hasAppointment) $class .= ' has-appointment';
                if ($selectedDate && $dateStr === $selectedDate) $class .= ' selected';

                // Prepare appointment data for tooltip
                $apptData = '';
                if ($hasAppointment) {
                  $apptInfo = [];
                  foreach ($monthAppointments[$dateStr] as $appt) {
                    $name = htmlspecialchars(($appt['first_name'] ?? '') . ' ' . ($appt['last_name'] ?? ''));
                    $time = fmt_time_12($appt['time_start']) . ' - ' . fmt_time_12($appt['time_end']);
                    $service = htmlspecialchars($appt['offer_name'] ?? 'N/A');
                    $apptInfo[] = "$name|$time|$service";
                  }
                  $apptData = htmlspecialchars(json_encode($monthAppointments[$dateStr], JSON_HEX_APOS | JSON_HEX_QUOT));
                }

                $dataAttr = $hasAppointment ? ' data-appointments="' . htmlspecialchars(json_encode($monthAppointments[$dateStr], JSON_HEX_APOS | JSON_HEX_QUOT)) . '"' : '';
                // always include the date for navigation
                $dateAttr = ' data-date="' . $dateStr . '"';
                $titleAttr = $hasAppointment ? ' title="' . $appointmentCount . ' appointment(s)"' : '';

                echo '<div class="' . $class . '"' . $dateAttr . $dataAttr . $titleAttr . '>' . $day . '</div>';
              }
              ?>
            </div>
          </div>
        </div>
      </div>

      <!-- Right Column -->
      <div class="dashboard-right">
        <!-- Statistics Cards -->
        <div class="stats-section">
          <div class="stat-card stat-card-today">
            <div class="stat-content">
              <p class="stat-label">Number of Appointments Today</p>
              <p class="stat-value"><?= str_pad($appointmentsToday, 2, '0', STR_PAD_LEFT) ?></p>
            </div>
          </div>
          <div class="stat-card stat-card-total">
            <div class="stat-content">
              <p class="stat-label">Total Number of Appointments</p>
              <p class="stat-value"><?= str_pad($totalAppointments, 2, '0', STR_PAD_LEFT) ?></p>
            </div>
          </div>
        </div>

        <!-- Today's Appointments List -->
        <div class="today-appointments-section">
          <div class="section-header">
            <h2 class="section-title">Consultee Appointments Today</h2>
            <a href="appointment.php" class="view-all-link">View All</a>
          </div>
          <div class="appointments-list">
            <?php if (empty($todayAppointments)): ?>
              <p class="no-appointments">No appointments scheduled for today.</p>
            <?php else: ?>
              <?php foreach ($todayAppointments as $appt): ?>
                <div class="appointment-item">
                  <span class="appointment-time"><?= fmt_time_12($appt['time_start']) ?> - <?= fmt_time_12($appt['time_end']) ?></span>
                  <span class="appointment-separator">-</span>
                  <a class="appointment-name" href="appointment.php?consultee_id=<?= (int)($appt['consultee_id'] ?? 0) ?>"><?= htmlspecialchars($appt['first_name'] . ' ' . $appt['last_name']) ?></a>
                  <span class="appointment-separator">-</span>
                  <span class="appointment-service"><?= htmlspecialchars($appt['service_name'] ?? ($appt['offer_name'] ?? 'N/A')) ?></span>
                </div>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>
        </div>

        <div class="today-peer-appointment-section">
          <div class="section-header">
            <h2 class="section-title">Peer Consultation Today</h2>
            <a href="appointment.php?tab=my" class="view-all-link">View My Appointments</a>
          </div>
          <div class="peer-card-body">
            <?php if (!empty($peerConsultationToday)): ?>
              <?php
                $peerMode = strtolower($peerConsultationToday['mode'] ?? '');
                $peerRawDate = $peerConsultationToday['available_date'] ?? '';
                $peerDateDisplay = $peerRawDate ? date('F j, Y', strtotime($peerRawDate)) : '';
                $peerStart = $peerConsultationToday['time_start'] ?? '';
                $peerEnd = $peerConsultationToday['time_end'] ?? '';
                $peerTimeDisplay = '';
                if ($peerStart) {
                    $peerTimeDisplay .= date('g:i A', strtotime($peerStart));
                }
                if ($peerEnd) {
                    $peerTimeDisplay .= $peerStart ? ' - ' . date('g:i A', strtotime($peerEnd)) : date('g:i A', strtotime($peerEnd));
                }

                $peerQueueNumber = (int)($peerConsultationToday['queue_number'] ?? 0);
                $peerCurrentServing = isset($peerConsultationToday['currently_serving_queue_number']) ? (int)$peerConsultationToday['currently_serving_queue_number'] : 0;
                $peerNextQueue = $peerCurrentServing + 1;

                $peerNow = new DateTime('now', $tz);
                $peerSchedStart = null;
                if (!empty($peerConsultationToday['time_start'])) {
                  try {
                    $peerSchedStart = new DateTime($peerConsultationToday['available_date'] . ' ' . $peerConsultationToday['time_start'], $tz);
                  } catch (Exception $e) {
                    $peerSchedStart = null;
                  }
                }
                $peerBeforeStart = $peerSchedStart && $peerNow < $peerSchedStart;
              ?>

              <div class="peer-appt-grid">
                <div class="peer-appt-item">
                  <div class="peer-appt-label">Service</div>
                  <div class="peer-appt-value"><?= htmlspecialchars($peerConsultationToday['service_name'] ?? 'Service') ?></div>
                </div>

                <div class="peer-appt-item">
                  <div class="peer-appt-label">Consultant</div>
                  <div class="peer-appt-value"><?= htmlspecialchars(trim(($peerConsultationToday['consultant_first'] ?? '') . ' ' . ($peerConsultationToday['consultant_last'] ?? '')) ?: 'Consultant') ?></div>
                </div>

                <div class="peer-appt-item">
                  <div class="peer-appt-label">Date</div>
                  <div class="peer-appt-value"><?= htmlspecialchars($peerDateDisplay) ?></div>
                </div>

                <div class="peer-appt-item">
                  <div class="peer-appt-label">Time</div>
                  <div class="peer-appt-value"><?= htmlspecialchars($peerTimeDisplay) ?></div>
                </div>

                <div class="peer-appt-item">
                  <div class="peer-appt-label">Consultation</div>
                  <div class="peer-appt-value"><?= $peerMode === 'online' ? 'Online' : 'In-Person' ?></div>
                </div>

                <div class="peer-appt-item">
                  <div class="peer-appt-label">Queue Status</div>
                  <div class="peer-appt-value" id="peerQueueStatusValue">
                    <?php
                      if ($peerQueueNumber <= 0) {
                        echo '—';
                      } else if ($peerBeforeStart) {
                        echo "#" . $peerQueueNumber . " — Waiting for timeslot to begin";
                      } else if ($peerQueueNumber === $peerNextQueue) {
                        echo "It's your turn — #" . $peerQueueNumber;
                      } else if ($peerQueueNumber > $peerNextQueue) {
                        $ahead = $peerQueueNumber - $peerNextQueue;
                        echo "#" . $peerQueueNumber . " — " . $ahead . " person" . ($ahead > 1 ? 's' : '') . " ahead";
                      } else {
                        echo "#" . $peerQueueNumber . " (already called)";
                      }
                    ?>
                  </div>
                </div>
              </div>

              <?php if ($peerMode === 'online'): ?>
                <?php
                  $peerIsYourTurn = ($peerQueueNumber === $peerNextQueue && !$peerBeforeStart);
                  $peerJoinUrl = build_video_call_url((int)$peerConsultationToday['appointment_id'], 'consultee');
                  $peerBtnText = 'Waiting for your turn...';
                  $peerBtnDisabled = true;
                  if ($peerCallState === 'finished') {
                    $peerBtnText = 'Consultation has ended';
                  } else if ($peerIsYourTurn) {
                    $peerBtnText = 'Ask to Join Video Call';
                    $peerBtnDisabled = false;
                  }
                ?>
                <div class="peer-appt-footer">
                  <a
                    id="peerJoinVideoCallBtn"
                    class="btn-join btn-full<?= $peerBtnDisabled ? ' disabled' : '' ?>"
                    href="<?= $peerBtnDisabled ? 'javascript:void(0)' : htmlspecialchars($peerJoinUrl) ?>"
                    data-join-href="<?= htmlspecialchars($peerJoinUrl) ?>"
                    data-call-state="<?= htmlspecialchars($peerCallState) ?>"
                    aria-disabled="<?= $peerBtnDisabled ? 'true' : 'false' ?>"
                  ><?= htmlspecialchars($peerBtnText) ?></a>
                  <div id="peerJoinRequestStatusBox" class="join-request-status" style="display:none;"></div>
                </div>
              <?php else: ?>
                <div class="peer-appt-footer">
                  <div class="btn-location btn-full"><strong>Location:</strong> <?= htmlspecialchars($peerConsultationToday['location'] ?? 'TBA') ?></div>
                </div>
              <?php endif; ?>
            <?php else: ?>
              <p class="no-appointments">No consultation scheduled for you today.</p>
            <?php endif; ?>
          </div>
        </div>

        <!-- Announcements Section -->
        <div class="announcements-section">
          <div class="announcements-info">
            <div class="announcements-icon">
              <svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                <path d="M13.73 21a2 2 0 0 1-3.46 0" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
              </svg>
            </div>
            <span class="announcements-text"><?= $announcementsCount ?> announcements posted</span>
          </div>
          <a href="announcement_manager.php" class="write-announcement-btn">Write an announcement</a>
        </div>
      </div>
    </div>
  </main>

  <footer>
    <div class="footer-content">
      <p>© 2025 BPC LINK | Online Appointment Management System</p>
      <p>Developed by BS Information Systems Students - Bulacan Polytechnic College</p>
    </div>
  </footer>

  <!-- Calendar Tooltip -->
  <div id="calendarTooltip" class="calendar-tooltip"></div>

  <script>
    (function(){
      const joinBtn = document.getElementById('peerJoinVideoCallBtn');
      const joinRequestStatusBox = document.getElementById('peerJoinRequestStatusBox');
      const queueStatusElement = document.getElementById('peerQueueStatusValue');
      const appointmentId = <?= !empty($peerConsultationToday['appointment_id']) ? (int)$peerConsultationToday['appointment_id'] : 0 ?>;
      if (!joinBtn || !queueStatusElement || !appointmentId) return;

      let latestCallState = (joinBtn.dataset.callState || 'none');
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
        const realHref = joinBtn.dataset.joinHref || '';
        if (!realHref) return;
        window.location.href = realHref;
      }

      async function checkAdmissionStatus() {
        if (!waitingForAdmission) return;
        try {
          const query = 'action=check_admission'
            + '&appointment_id=' + encodeURIComponent(String(appointmentId))
            + '&since_request_id=' + encodeURIComponent(String(joinRequestNotificationId || 0));

          const response = await fetch('../api/video_join_request.php?' + query, { cache: 'no-store' });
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
        try {
          showJoinRequestStatus('Sending join request...', 'pending');
          joinBtn.classList.add('disabled');
          joinBtn.href = 'javascript:void(0)';
          joinBtn.style.pointerEvents = 'none';
          joinBtn.setAttribute('aria-disabled', 'true');
          joinBtn.textContent = 'Sending request...';

          const response = await fetch('../api/video_join_request.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'request_join', appointment_id: appointmentId })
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

      joinBtn.addEventListener('click', function(event) {
        const disabled = joinBtn.getAttribute('aria-disabled') === 'true';
        if (disabled || !isCurrentTurn) {
          event.preventDefault();
          return;
        }
        event.preventDefault();
        sendAskToJoinRequest();
      });

      async function refreshCallState() {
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

          joinBtn.dataset.callState = latestCallState;
        } catch (error) {
          console.error('Failed to refresh consultation call state:', error);
        }
      }

      async function updateQueueStatus() {
        try {
          await refreshCallState();

          const response = await fetch('../consultee_php/get_queue_status.php', { cache: 'no-store' });
          const data = await response.json();
          if (data.error || !data.hasAppointment) {
            return;
          }

          if (data.statusMessage && queueStatusElement.textContent.trim() !== data.statusMessage.trim()) {
            queueStatusElement.textContent = data.statusMessage;
          }

          setJoinButtonState(!!data.isYourTurn);
        } catch (error) {
          console.error('Failed to update queue status:', error);
        }
      }

      updateQueueStatus();
      setInterval(updateQueueStatus, 15000);

      window.addEventListener('beforeunload', function() {
        stopAdmissionPolling();
      });
    })();
  </script>

  <script>
    // Calendar tooltip functionality and click navigation
    const calendarDays = document.querySelectorAll('.calendar-day');
    const tooltip = document.getElementById('calendarTooltip');

    calendarDays.forEach(day => {
      const appointmentsData = day.getAttribute('data-appointments');
      const dateForNav = day.getAttribute('data-date');

      // Tooltip handlers only if there are appointments
      if (appointmentsData) {
        let appointments = [];
        try {
          appointments = JSON.parse(appointmentsData);
        } catch (e) {
          console.error('Error parsing appointments data:', e);
        }

        day.addEventListener('mouseenter', (e) => {
          let tooltipContent = '<div class="tooltip-header">Appointments</div>';

            appointments.forEach(appt => {
            const name = (appt.first_name || '') + ' ' + (appt.last_name || '');
            const time = formatTime12(appt.time_start) + ' - ' + formatTime12(appt.time_end);
            // support both service_name (new) and offer_name (legacy)
            const service = appt.service_name || appt.offer_name || 'N/A';

            tooltipContent += `
              <div class="tooltip-appointment">
                <div class="tooltip-time">${time}</div>
                <div class="tooltip-name">${name}</div>
                <div class="tooltip-service">${service}</div>
              </div>
            `;
          });

          tooltip.innerHTML = tooltipContent;
          tooltip.style.display = 'block';

          updateTooltipPosition(e);
        });

        day.addEventListener('mouseleave', () => {
          tooltip.style.display = 'none';
        });

        day.addEventListener('mousemove', (e) => {
          updateTooltipPosition(e);
        });
      }

      // Navigation: clicking any day (has or not) with a date navigates to appointment page for that date
      if (dateForNav) {
        day.style.cursor = 'pointer';
        day.addEventListener('click', () => {
          window.location.href = 'appointment.php?date=' + encodeURIComponent(dateForNav);
        });
      }
    });

    function updateTooltipPosition(e) {
      const tooltip = document.getElementById('calendarTooltip');
      const x = e.clientX + 10;
      const y = e.clientY + 10;

      tooltip.style.left = x + 'px';
      tooltip.style.top = y + 'px';

      // Adjust if tooltip goes off screen
      const tooltipRect = tooltip.getBoundingClientRect();
      const windowWidth = window.innerWidth;
      const windowHeight = window.innerHeight;

      if (tooltipRect.right > windowWidth) {
        tooltip.style.left = (e.clientX - tooltipRect.width - 10) + 'px';
      }

      if (tooltipRect.bottom > windowHeight) {
        tooltip.style.top = (e.clientY - tooltipRect.height - 10) + 'px';
      }
    }

    function formatTime12(time) {
      if (!time) return '';
      const timeObj = new Date('2000-01-01 ' + time);
      if (isNaN(timeObj.getTime())) return time;

      let hours = timeObj.getHours();
      const minutes = timeObj.getMinutes();
      const ampm = hours >= 12 ? 'PM' : 'AM';
      hours = hours % 12;
      hours = hours ? hours : 12;
      const mins = minutes < 10 ? '0' + minutes : minutes;
      return hours + ':' + mins + ' ' + ampm;
    }
  </script>
  <script>
    // Month navigation for calendar header
    (function(){
      const header = document.querySelector('.calendar-header');
      if (!header) return;
      function goToMonth(offset){
        const y = parseInt(header.dataset.year || '0', 10);
        const m = parseInt(header.dataset.month || '0', 10);
        if (!y || !m) return;
        const dt = new Date(y, m - 1 + offset, 1);
        const yyyy = dt.getFullYear();
        const mm = String(dt.getMonth() + 1).padStart(2, '0');
        const dateStr = yyyy + '-' + mm + '-01';
        const url = new URL(window.location.href);
        url.searchParams.set('date', dateStr);
        window.location.href = url.toString();
      }
      const prev = header.querySelector('.month-prev');
      const next = header.querySelector('.month-next');
      if (prev) prev.addEventListener('click', ()=> goToMonth(-1));
      if (next) next.addEventListener('click', ()=> goToMonth(1));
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
