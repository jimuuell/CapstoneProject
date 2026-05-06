<?php
session_start();
require_once __DIR__ . '/../includes/connection.php';
require_once __DIR__ . '/../includes/helpers.php';
// notifications helper (optional)
if (file_exists(__DIR__ . '/../includes/notifications.php')) {
  require_once __DIR__ . '/../includes/notifications.php';
}

if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}
$user_id = (int)$_SESSION['user_id'];

/* load profile */
if (empty($_SESSION['profile_picture'])) {
    $stmt = $conn->prepare("SELECT profile_picture, first_name FROM users WHERE user_id = ? LIMIT 1");
    if ($stmt) {
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $r = $stmt->get_result()->fetch_assoc() ?: [];
        $_SESSION['first_name'] = $r['first_name'] ?? $_SESSION['first_name'] ?? null;
        $_SESSION['profile_picture'] = resolve_profile_url($r['profile_picture'] ?? null);
        $stmt->close();
    }
}
$profilePicture = $_SESSION['profile_picture'] ?? '/assets/avatar.png';
$first = $_SESSION['first_name'] ?? ($_SESSION['email'] ?? 'User');
$showSuccessModal = false; // Initialize success modal flag

/* POST: create appointment */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $consultee_id = (int)$_SESSION['user_id'];
    $availability_id = (int)($_POST['availability_id'] ?? 0);

    // NEW LOGIC: Based on radio button selection
    $service_choice = $_POST['service_choice'] ?? '';
    $offer_id = null;
    $custom_service = null;

    if (is_numeric($service_choice)) {
        $offer_id = (int)$service_choice;
    } elseif ($service_choice === 'other') {
        $custom_service = trim($_POST['custom_service_text'] ?? '');
    }

    $errors = [];
    if (is_null($offer_id) && (is_null($custom_service) || $custom_service === '')) {
        $errors[] = 'Please select a service or specify a custom one.';
    }
    if (!$availability_id) {
        $errors[] = 'Please select a time slot.';
    }

    // Log POST data for debugging (optional - can be removed later)
    if (!empty($errors)) {
        error_log('Appointment booking validation errors: ' . json_encode([
            'service_choice' => $service_choice,
            'offer_id' => $offer_id,
            'custom_service' => $custom_service,
            'availability_id' => $availability_id,
            'errors' => $errors
        ]));
    }

    if (empty($errors)) {
        // Double booking check
        $stmt_double = $conn->prepare("SELECT 1 FROM appointments WHERE availability_id = ? AND consultee_id = ? AND status != 'cancelled' LIMIT 1");
        if ($stmt_double) {
            $stmt_double->bind_param("ii", $availability_id, $consultee_id);
            $stmt_double->execute();
            $stmt_double->store_result();
            if ($stmt_double->num_rows > 0) $errors[] = 'You have already booked an appointment for this time slot.';
            $stmt_double->close();
        } else {
            $errors[] = 'Database error during pre-check.';
        }

        // Capacity check
        if (empty($errors)) {
            $check = $conn->prepare("SELECT a.max_capacity, (SELECT COUNT(*) FROM appointments WHERE availability_id = a.availability_id AND status != 'cancelled') AS booked_count FROM availability a WHERE a.availability_id = ? AND a.is_active = 1");
            if ($check) {
                $check->bind_param("i", $availability_id);
                $check->execute();
                $check->store_result();
                if ($check->num_rows === 0) {
                    $errors[] = 'Selected time slot is no longer available.';
                } else {
                    $check->bind_result($max_capacity, $booked_count);
                    $check->fetch();
                    if ($booked_count >= $max_capacity) $errors[] = 'Selected time slot is now fully booked.';
                }
                $check->close();
            } else {
                $errors[] = 'Database error during validation.';
            }
        }
    }

      // Server-side: prevent booking on Sundays
      if (empty($errors) && $availability_id) {
        $dstmt = $conn->prepare("SELECT available_date FROM availability WHERE availability_id = ? LIMIT 1");
        if ($dstmt) {
          $dstmt->bind_param('i', $availability_id);
          $dstmt->execute();
          $dres = $dstmt->get_result();
          if ($dres && $rowd = $dres->fetch_assoc()) {
            $aday = $rowd['available_date'] ?? null;
            if ($aday) {
              $dow = (int)date('w', strtotime($aday)); // 0 = Sunday, 6 = Saturday
              if ($dow === 0) {
                $errors[] = 'Bookings are not allowed on Sundays. Please choose another date.';
              }
            }
          }
          $dstmt->close();
        }
      }

  if (empty($errors)) {
    // Assign queue number safely using a transaction to avoid race conditions
    $appointment_id = null;
    $queue_number = 1;
    if ($conn->begin_transaction()) {
      try {
        // Lock and compute current max queue number for this availability (exclude cancelled)
        $stmtMax = $conn->prepare("SELECT COALESCE(MAX(queue_number),0) AS maxq FROM appointments WHERE availability_id = ? AND status != 'cancelled' FOR UPDATE");
        if ($stmtMax) {
          $stmtMax->bind_param('i', $availability_id);
          $stmtMax->execute();
          $stmtMax->bind_result($maxq);
          $stmtMax->fetch();
          $stmtMax->close();
          $queue_number = (int)$maxq + 1;
        }

        // Insert appointment including queue_number
        $ins = $conn->prepare("INSERT INTO appointments (availability_id, consultee_id, offer_id, custom_service_name, queue_number, status) VALUES (?, ?, ?, ?, ?, 'approved')");
        if ($ins) {
          $ins->bind_param("iiisi", $availability_id, $consultee_id, $offer_id, $custom_service, $queue_number);
          if ($ins->execute()) {
            $appointment_id = $ins->insert_id;
            $ins->close();
            $conn->commit();
          } else {
            $ins->close();
            throw new Exception('Failed to create appointment: ' . $conn->error);
          }
        } else {
          throw new Exception('Database error: ' . $conn->error);
        }
      } catch (Exception $e) {
        $conn->rollback();
        $errors[] = $e->getMessage();
      }
    } else {
      $errors[] = 'Failed to start database transaction.';
    }

  if ($appointment_id) {

        // Try to fetch appointment + availability + consultant info for the notification
        $infoStmt = $conn->prepare("SELECT a.appointment_id, av.available_date, av.time_start, av.time_end, av.consultant_id, COALESCE(a.custom_service_name, s.offer_name) AS service_name, u.first_name AS consultant_first, u.last_name AS consultant_last FROM appointments a JOIN availability av ON a.availability_id = av.availability_id LEFT JOIN services s ON a.offer_id = s.offer_id LEFT JOIN users u ON av.consultant_id = u.user_id WHERE a.appointment_id = ? LIMIT 1");
        if ($infoStmt) {
          $infoStmt->bind_param('i', $appointment_id);
          $infoStmt->execute();
          $res = $infoStmt->get_result();
          if ($res && $row = $res->fetch_assoc()) {
            $svc = $row['service_name'] ?? 'Service';
            // Format date as: Month, D, YYYY (example: November, 9, 2025)
            $rawDate = $row['available_date'] ?? '';
            if ($rawDate) {
              $dObj = date_create($rawDate);
              $dt = $dObj ? date_format($dObj, 'F, j, Y') : $rawDate;
            } else {
              $dt = '';
            }
            // Format times to 12-hour clock (example: 1:30 PM)
            $ta = '';
            $tb = '';
            if (!empty($row['time_start'])) {
              $ta = date('g:i A', strtotime($row['time_start']));
            }
            if (!empty($row['time_end'])) {
              $tb = date('g:i A', strtotime($row['time_end']));
            }
            $consultantId = (int)($row['consultant_id'] ?? 0);
            $consultantName = trim(($row['consultant_first'] ?? '') . ' ' . ($row['consultant_last'] ?? '')) ?: 'Consultant';

            // Build English notification
            $title = 'Appointment confirmed';
            $body = "Your appointment for {$svc} with {$consultantName} on {$dt} ({$ta} - {$tb}) has been confirmed.";

            // Use helper if available
            if (function_exists('notify_user')) {
              notify_user($conn, $consultee_id, $consultantId, 'appointment_confirmed', $title, $body, '/consultee_php/my_appointments.php', ['appointment_id' => $appointment_id], 0, null);
            } else {
              $ns = $conn->prepare("INSERT INTO notifications (user_id, actor_id, type, title, body, url, data) VALUES (?,?,?,?,?,?,?)");
              if ($ns) {
                $json = json_encode(['appointment_id' => $appointment_id]);
                $type = 'appointment_confirmed';
                $url = '/consultee_php/my_appointments.php';
                $ns->bind_param('iisssss', $consultee_id, $consultantId, $type, $title, $body, $url, $json);
                $ns->execute();
                $ns->close();
              }
            }
            // Also notify the consultant that someone booked an appointment with them
            if ($consultantId && $consultantId !== $consultee_id) {
              $consulteeName = htmlspecialchars_decode($first);
              $cTitle = 'New appointment';
              $cBody = "{$consulteeName} has booked an appointment for {$svc} on {$dt} ({$ta} - {$tb}).";
              $cUrl = '/consultant_php/appointment.php';
              $cData = ['appointment_id' => $appointment_id];
              if (function_exists('notify_user')) {
                notify_user($conn, $consultantId, $consultee_id, 'appointment_booked', $cTitle, $cBody, $cUrl, $cData, 0, null);
              } else {
                $ns2 = $conn->prepare("INSERT INTO notifications (user_id, actor_id, type, title, body, url, data) VALUES (?,?,?,?,?,?,?)");
                if ($ns2) {
                  $json2 = json_encode($cData);
                  $type2 = 'appointment_booked';
                  $ns2->bind_param('iisssss', $consultantId, $consultee_id, $type2, $cTitle, $cBody, $cUrl, $json2);
                  $ns2->execute();
                  $ns2->close();
                }
              }
            }
          }
          $infoStmt->close();
        }

        $_SESSION['success'] = 'Appointment successfully booked!';
        $showSuccessModal = true;
      } else {
        if (empty($errors)) $errors[] = 'Failed to create appointment.';
      }
    }

    if (!empty($errors)) {
      $_SESSION['error'] = $errors[0] ?? 'An unknown error occurred.';
      header('Location: setappointment.php');
      exit;
    }
}

$offices = [];
$res = $conn->query("SELECT office_id, office_name FROM offices ORDER BY office_name");
if ($res) while ($r = $res->fetch_assoc()) $offices[] = $r;

?>
<!DOCTYPE html>
<html lang="en">
<head>
  <link rel="icon" href="/CapstoneProject/assets/icon.png" />
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title>Set Appointment</title>
  <link rel="stylesheet" href="../style/navbar.css" />
  <link rel="stylesheet" href="../style/consultee.css" />
  <link rel="stylesheet" href="../style/setappointment.css" />
  <link rel="stylesheet" href="../style/pop-up.css" />
  <link rel="stylesheet" href="../style/footer.css" />
  <link rel="stylesheet" href="../style/loader.css" />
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
      <li><a href="my_appointments.php">My Appointments</a></li>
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

<main class="page">

  <?php
    if (isset($_SESSION['error'])) {
        echo '<div class="page-notification error"><p>' . htmlspecialchars($_SESSION['error']) . '</p><button class="close-notification" onclick="this.parentElement.style.display=\'none\';">&times;</button></div>';
        unset($_SESSION['error']);
    }

    if (isset($_SESSION['success'])) {
        unset($_SESSION['success']);
    }
  ?>


  <h1 class="page-title">Schedule an Appointment</h1>

  <form id="setForm" method="POST" action="setappointment.php">
    <div class="grid">
      <div class="col">
        <div class="table-left">
          <div class="table-row office-cell">
            <div style="flex:1">
              <label class="block">1. Select an Office</label>
              <select id="officeSelect">
                <option value="">Select Office</option>
                <?php foreach ($offices as $o): ?>
                  <option value="<?= (int)$o['office_id'] ?>"><?= htmlspecialchars($o['office_name']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>

          <div class="table-row staff-cell" style="flex-direction:column;">
            <label class="block">2. Select a Service</label>
            <!-- NEW: Radio button container -->
            <div class="service-radio-group" id="serviceWrap">
              <div style="color:#777">Select an office first.</div>
            </div>
          </div>
        </div>
      </div>

      <div class="col">
        <div class="card-right">
            <div class="form-group">
            <label for="consultantSelect" class="block" id="consultantStepLabel">3. Select Staff</label>
            <select id="consultantSelect" name="consultant_id" required>
                <option value="">Select a service first</option>
            </select>
            </div>
            <div class="form-group">
            <label for="dateSelect" class="block">4. Select Date</label>
            <select id="dateSelect" name="date" required>
                <option value="">Select staff first</option>
            </select>
            </div>
            <div class="form-group">
              <label for="timeSelect" class="block">5. Select Time</label>
              <select id="timeSelect" name="time" required>
                <option value="">Select a date first</option>
              </select>
            </div>

            <input type="hidden" name="availability_id" id="availability_input">

            <button type="submit" class="btn-submit">Book Appointment</button>
        </div>
      </div>
    </div>
  </form>
</main>

<div id="confirmationModal" class="confirm-modal">
    <div class="modal-card">
        <h3 class="modal-title">Confirm Appointment</h3>
        <p class="modal-text">Are you sure you want to submit this appointment?</p>
        <div class="modal-actions">
            <button type="button" id="cancelBtn" class="btn-outline">Cancel</button>
            <button type="button" id="confirmBtn" class="btn-primary">Confirm & Submit</button>
        </div>
    </div>
</div>

<div id="successModal" class="confirm-modal" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="successTitle">
    <div class="confirm-box">
        <strong id="successTitle">Appointment Booked Successfully!</strong>
        <p id="successMessage">Your appointment request has been fulfilled. You will be redirected shortly.</p>
        <div class="confirm-actions">
            <button type="button" id="successBtn" class="confirm-yes">View My Appointments</button>
        </div>
    </div>
</div>

<footer>
  <div class="footer-content">
    <p>© 2025 BPC LINK | Online Appointment Management System</p>
    <p>Developed by BS Information Systems Students - Bulacan Polytechnic College</p>
  </div>
</footer>

<script>
const officeSelect = document.getElementById('officeSelect');
const serviceWrap = document.getElementById('serviceWrap');
const consultantSelect = document.getElementById('consultantSelect');
const dateSelect = document.getElementById('dateSelect');
const timeSelect = document.getElementById('timeSelect');
const availabilityInput = document.getElementById('availability_input');

function isFacultyOfficeSelected() {
  if (!officeSelect) return false;
  const selectedOption = officeSelect.options[officeSelect.selectedIndex];
  if (!selectedOption) return false;
  return selectedOption.text.trim().toLowerCase() === 'faculty office';
}

function getStaffNoun(lowercase = false) {
  const noun = isFacultyOfficeSelected() ? 'Teacher' : 'Staff';
  return lowercase ? noun.toLowerCase() : noun;
}

function updateStaffLabels() {
  const consultantStepLabel = document.getElementById('consultantStepLabel');
  if (consultantStepLabel) {
    consultantStepLabel.textContent = '3. Select ' + getStaffNoun();
  }
}

// --- NEW: Event delegation for radio buttons ---
serviceWrap.addEventListener('change', e => {
    if (e.target.name === 'service_choice') {
        const officeId = officeSelect.value;
        const choice = e.target.value;

        // Show/hide custom text input
        const customInput = document.getElementById('custom_service_text');
        if (customInput) {
            customInput.style.display = (choice === 'other') ? 'block' : 'none';
        }

        if (choice === 'other') {
            loadAllConsultantsForOffice(officeId);
        } else {
            loadConsultantsByService(officeId, choice);
        }
    }
});

officeSelect.addEventListener('change', () => {
  updateStaffLabels();
  const officeId = officeSelect.value;
  serviceWrap.innerHTML = '<div style="color:#777">Loading services…</div>';
  consultantSelect.innerHTML = '<option value="">Select a service first</option>';
  dateSelect.innerHTML = `<option value="">Select ${getStaffNoun(true)} first</option>`;
  timeSelect.innerHTML = '<option value="">Select a date first</option>';
  availabilityInput.value = '';

  if (!officeId) {
    serviceWrap.innerHTML = '<div style="color:#777">Select an office first.</div>';
    return;
  }

  fetch(`get_services_by_office.php?office_id=${officeId}`)
    .then(r => r.json())
    .then(list => {
      serviceWrap.innerHTML = '';
      if (!Array.isArray(list)) list = [];

      list.forEach(s => {
        const radioHtml = `
          <label class="service-radio-label">
            <input type="radio" name="service_choice" value="${s.offer_id}">
            <span>${escapeHtml(s.offer_name)}</span>
          </label>`;
        serviceWrap.insertAdjacentHTML('beforeend', radioHtml);
      });

      const otherHtml = `
        <label class="service-radio-label">
          <input type="radio" name="service_choice" value="other">
          <span>Other...</span>
        </label>
        <input type="text" name="custom_service_text" id="custom_service_text" class="custom-service-input" style="display:none;" placeholder="Please specify...">`;
      serviceWrap.insertAdjacentHTML('beforeend', otherHtml);

    }).catch(() => {
      serviceWrap.innerHTML = '<div style="color:#c33">Failed to load services.</div>';
    });
});

function selectService(selectedElement, offerId) {
    Array.from(serviceWrap.querySelectorAll('.staff-item')).forEach(x => x.classList.remove('selected'));
    if(selectedElement) selectedElement.classList.add('selected');

    if (offerId) {
        // Predefined service selected
        offerInput.value = offerId;
        customServiceWrap.style.display = 'none';
        // Clear the custom input value so it's not submitted
        customServiceInput.value = '';
    } else {
        // "Other" service selected
        offerInput.value = '';
        customServiceWrap.style.display = 'block';
        customServiceInput.focus();
    }
}

function loadConsultantsByService(officeId, offerId) {
  consultantSelect.innerHTML = '<option value="">Loading staff…</option>';
  dateSelect.innerHTML = `<option value="">Select ${getStaffNoun(true)} first</option>`;
  timeSelect.innerHTML = '<option value="">Select a date first</option>';
  fetch(`get_consultants_by_service.php?office_id=${officeId}&offer_id=${offerId}`)
    .then(r => r.json())
    .then(data => {
      consultantSelect.innerHTML = `<option value="">Select ${getStaffNoun()}</option>`;
      if (!Array.isArray(data) || data.length === 0) {
        consultantSelect.innerHTML = '<option value="">No staff available for this service</option>';
        return;
      }
      data.forEach(c => {
        const opt = document.createElement('option');
        opt.value = c.consultant_id;
        opt.text = `${escapeHtml(c.first_name)} ${escapeHtml(c.last_name)}`;
        consultantSelect.appendChild(opt);
      });
    }).catch(() => {
      consultantSelect.innerHTML = '<option value="">Failed to load staff</option>';
    });
}

function loadAllConsultantsForOffice(officeId) {
    consultantSelect.innerHTML = '<option value="">Loading all staff…</option>';
  dateSelect.innerHTML = `<option value="">Select ${getStaffNoun(true)} first</option>`;
    timeSelect.innerHTML = '<option value="">Select a date first</option>';
    fetch(`get_consultants.php?office_id=${officeId}`)
        .then(r => r.json())
        .then(data => {
      consultantSelect.innerHTML = `<option value="">Select ${getStaffNoun()}</option>`;
            if (!Array.isArray(data) || data.length === 0) {
                consultantSelect.innerHTML = '<option value="">No staff available in this office</option>';
                return;
            }
            data.forEach(c => {
                if (c.is_available) {
                    const opt = document.createElement('option');
                    opt.value = c.consultant_id;
                    opt.text = `${escapeHtml(c.first_name)} ${escapeHtml(c.last_name)}`;
                    consultantSelect.appendChild(opt);
                }
            });
        }).catch(() => {
            consultantSelect.innerHTML = '<option value="">Failed to load staff</option>';
        });
}

consultantSelect.addEventListener('change', () => {
  const consultantId = consultantSelect.value;
  dateSelect.innerHTML = '<option value="">Loading dates…</option>';
  timeSelect.innerHTML = '<option value="">Select a date first</option>';
  availabilityInput.value = '';
  if (!consultantId) { dateSelect.innerHTML = `<option value="">Select a ${getStaffNoun(true)} first</option>`; return; }

  fetch(`get_dates.php?consultant_id=${consultantId}`)
    .then(r => r.json())
    .then(d => {
      dateSelect.innerHTML = '<option value="">Select Available Date</option>';
      if (!Array.isArray(d) || d.length === 0) { dateSelect.innerHTML = '<option value="">No available dates</option>'; return; }
      d.forEach(item => {
        // Skip Sundays client-side (Date.getDay() === 0)
        try {
          const dt = new Date(item.date + 'T00:00:00');
          if (isNaN(dt.getTime())) return;
          if (dt.getDay() === 0) return; // do not show Sundays
          const opt = document.createElement('option');
          opt.value = item.date;
          opt.text = dt.toLocaleDateString('en-US', { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' });
          dateSelect.appendChild(opt);
        } catch (err) {
          // if parsing fails, skip this date
        }
      });
    }).catch(() => {
      dateSelect.innerHTML = '<option value="">Failed to load dates</option>';
    });
});

dateSelect.addEventListener('change', () => {
  const consultantId = consultantSelect.value;
  const date = dateSelect.value;
  timeSelect.innerHTML = '<option>Loading times…</option>';
  availabilityInput.value = '';
  if (!consultantId || !date) { timeSelect.innerHTML = '<option value="">Select a date first</option>'; return; }

  fetch(`get_times.php?consultant_id=${consultantId}&date=${date}`)
    .then(r => r.json())
    .then(list => {
      timeSelect.innerHTML = '<option value="">Select Available Time</option>';
      if (!Array.isArray(list) || list.length === 0) { timeSelect.innerHTML = '<option value="">No available times</option>'; return; }

      // Get current date and time
      const now = new Date();
      const todayDateStr = now.getFullYear() + '-' +
                          String(now.getMonth() + 1).padStart(2, '0') + '-' +
                          String(now.getDate()).padStart(2, '0');
      const currentTime = String(now.getHours()).padStart(2, '0') + ':' +
                         String(now.getMinutes()).padStart(2, '0');

      // Check if selected date is today
      const isToday = (date === todayDateStr);

      list.forEach(t => {
        // If it's today, skip times that have already passed
        if (isToday && t.time_start <= currentTime) {
          return; // Skip this time slot
        }

        const opt = document.createElement('option');
        opt.value = t.availability_id;
        // SHOW MODE (online / face-to-face) instead of booked counts
        const modeLabel = (t.mode === 'online') ? 'Online Meeting' : 'Face-to-Face';
        opt.text = `${formatTime(t.time_start)} - ${formatTime(t.time_end)} (${modeLabel})`;
        timeSelect.appendChild(opt);
      });

      // If no times are available after filtering, update the message
      if (timeSelect.children.length === 1) {
        timeSelect.innerHTML = '<option value="">No available times</option>';
      }
    }).catch(() => {
      timeSelect.innerHTML = '<option value="">Failed to load times</option>';
    });
});

timeSelect.addEventListener('change', () => {
  availabilityInput.value = timeSelect.value;
});

// MODIFIED: Simplified validation + confirm
document.getElementById('setForm').addEventListener('submit', function(e){
  e.preventDefault(); // Always prevent default submission first

  // --- SIMPLIFIED VALIDATION ---
  // We will let the PHP backend handle the detailed service validation.
  // The frontend will only check for the major fields.
  const serviceRadio = document.querySelector('input[name="service_choice"]:checked');
  if (!serviceRadio) {
    alert('Please select a service.');
    return;
  }
  if (!consultantSelect.value) {
    alert(`Please select a ${getStaffNoun(true)}.`);
    return;
  }
  if (!dateSelect.value) {
    alert('Please select a date.');
    return;
  }
  if (!availabilityInput.value) {
    alert('Please select a time.');
    return;
  }
  // --- END OF SIMPLIFIED VALIDATION ---

  // If basic validation passes, show the confirmation modal
  const modal = document.getElementById('confirmationModal');
  modal.classList.add('open');

  document.getElementById('confirmBtn').onclick = () => {
    modal.classList.remove('open');
    e.target.submit(); // Programmatically submit the form
  };

  document.getElementById('cancelBtn').onclick = () => {
    modal.classList.remove('open');
  };
});

function formatTime(t){ if(!t) return ''; const m = t.match(/^(\d{1,2}):(\d{2})/); if(!m) return t; let h=parseInt(m[1],10), min=m[2], ap=h<12?'AM':'PM', hh=(h%12)||12; return hh+':'+min+' '+ap; }
function escapeHtml(s){return String(s||'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));}

// --- SUCCESS MODAL HANDLING ---
(function(){
  updateStaffLabels();
  const successModal = document.getElementById('successModal');
  const successBtn = document.getElementById('successBtn');

  // Check if PHP set the showSuccessModal flag
  const hasSuccess = <?php echo isset($showSuccessModal) && $showSuccessModal ? 'true' : 'false'; ?>;

  if (hasSuccess && successModal) {
    // Show the success modal
    successModal.classList.add('open');
    successModal.setAttribute('aria-hidden', 'false');
    successBtn.focus();

    // Auto-redirect after 5 seconds
    const redirectTimer = setTimeout(() => {
      window.location.href = 'my_appointments.php';
    }, 5000);

    // Allow manual redirect via button
    successBtn.addEventListener('click', () => {
      clearTimeout(redirectTimer);
      window.location.href = 'my_appointments.php';
    });

    // Prevent form reset by blocking escape key on success modal
    document.addEventListener('keydown', function(e) {
      if (hasSuccess && e.key === 'Escape' && successModal.classList.contains('open')) {
        e.preventDefault();
      }
    });
  }
})();
// --- END: SUCCESS MODAL HANDLING ---

</script>
</body>
</html>
