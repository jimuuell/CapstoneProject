<?php
session_start();
require_once __DIR__ . '/../includes/connection.php';
if (file_exists(__DIR__ . '/../includes/helpers.php')) {
    require_once __DIR__ . '/../includes/helpers.php';
}
// NEW: include mailer
if (file_exists(__DIR__ . '/../mailer.php')) {
    require_once __DIR__ . '/../mailer.php';
}

// 1. Require login and correct role
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'consultant') {
    header('Location: ../auth/login.php');
    exit;
}

$user_id = (int) $_SESSION['user_id'];
$success_message = '';
$error_message = '';

// Load list of offices for select
$offices = [];
$ofst = $conn->prepare("SELECT office_id, office_name FROM offices ORDER BY office_name ASC");
if ($ofst) {
    $ofst->execute();
    $ors = $ofst->get_result();
    while ($o = $ors->fetch_assoc()) $offices[] = $o;
    $ofst->close();
}

// Load current consultant services
$my_services = [];
$ms = $conn->prepare("SELECT s.offer_id, s.offer_name FROM services s JOIN consultant_services cs ON s.offer_id = cs.offer_id WHERE cs.consultant_id = ? ORDER BY s.offer_name ASC");
if ($ms) {
    $ms->bind_param("i", $user_id);
    $ms->execute();
    $mrs = $ms->get_result();
    while ($r = $mrs->fetch_assoc()) $my_services[] = $r;
    $ms->close();
}

// 2. Handle POST actions (update profile / change password / manage services)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Update profile (existing flow)
    if (isset($_POST['action']) && $_POST['action'] === 'update_profile') {
        $fname = trim($_POST['fname'] ?? '');
        $lname = trim($_POST['lname'] ?? '');
        $contact_info = trim($_POST['contact_info'] ?? '');
        $remove_pic = isset($_POST['remove_profile_pic']) && $_POST['remove_profile_pic'] === '1';

        // NEW: handle editable email with verification
        $new_email = trim($_POST['email'] ?? '');
        // fetch current email from DB (safe source)
        $q = $conn->prepare("SELECT email FROM users WHERE user_id = ? LIMIT 1");
        $q->bind_param("i", $user_id);
        $q->execute();
        $cur = $q->get_result()->fetch_assoc();
        $q->close();
        $current_email = $cur['email'] ?? '';

        $profile_pic_path = null;
        if (!$remove_pic && isset($_FILES['profile_pic']) && $_FILES['profile_pic']['error'] === UPLOAD_ERR_OK) {
            $file = $_FILES['profile_pic'];
            $allowed = ['image/jpeg','image/png','image/gif','image/webp'];
            if (in_array($file['type'], $allowed) && $file['size'] <= 5*1024*1024) {
                $upload_dir = __DIR__ . '/../assets/profiles/';
                $db_prefix = 'assets/profiles/';
                if (!is_dir($upload_dir)) mkdir($upload_dir,0755,true);
                $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
                $fn = "user_{$user_id}_" . time() . "." . $ext;
                $physical = $upload_dir . $fn;
                if (move_uploaded_file($file['tmp_name'], $physical)) {
                    $profile_pic_path = $db_prefix . $fn;
                } else {
                    $error_message = "Failed to move uploaded file.";
                }
            } else {
                $error_message = "Invalid file type or size.";
            }
        }

        if (empty($error_message)) {
            $conn->begin_transaction();
            try {
                // update users table
                $sql = "UPDATE users SET first_name = ?, last_name = ?";
                $types = "ss";
                $params = [$fname, $lname];
                if ($remove_pic) {
                    $sql .= ", profile_picture = NULL";
                } elseif ($profile_pic_path) {
                    $sql .= ", profile_picture = ?";
                    $types .= "s";
                    $params[] = $profile_pic_path;
                }
                $sql .= " WHERE user_id = ?";
                $types .= "i";
                $params[] = $user_id;
                $stmt = $conn->prepare($sql);
                $stmt->bind_param($types, ...$params);
                $stmt->execute();
                $stmt->close();

                // update consultants table (only contact_info)
                $stmt2 = $conn->prepare("UPDATE consultants SET contact_info = ? WHERE consultant_id = ?");
                $stmt2->bind_param("si", $contact_info, $user_id);
                $stmt2->execute();
                $stmt2->close();

                // NEW: if email changed, create pending_email + verification code and send email
                if ($new_email !== '' && $new_email !== $current_email) {
                    // generate secure code
                    $code = bin2hex(random_bytes(16));
                    $expires = date('Y-m-d H:i:s', time() + 60*60*24); // 24 hours
                    $upd = $conn->prepare("UPDATE users SET pending_email = ?, email_verification_code = ?, email_verification_expires = ? WHERE user_id = ?");
                    $upd->bind_param("sssi", $new_email, $code, $expires, $user_id);
                    $upd->execute();
                    $upd->close();

                    // send verification email
                    $verifyUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http') . "://{$_SERVER['HTTP_HOST']}" . dirname(dirname($_SERVER['REQUEST_URI'])) . "/includes/verify_email.php?uid={$user_id}&code={$code}";
                    $subject = "Confirm your new email address";
                    $body = "<p>Hello " . htmlspecialchars($fname) . ",</p>
                             <p>You requested to change your account email to <strong>" . htmlspecialchars($new_email) . "</strong>.</p>
                             <p>Please confirm this change by clicking the button below (link valid 24 hours):</p>
                             <p><a href=\"" . htmlspecialchars($verifyUrl) . "\" style=\"display:inline-block;padding:10px 14px;background:#1f2c6c;color:#fff;border-radius:6px;text-decoration:none;\">Confirm new email</a></p>
                             <p>If you did not request this change, ignore this email.</p>";

                    if (function_exists('sendVerificationEmail')) {
                        sendVerificationEmail($new_email, $subject, $body);
                    }
                    $success_message = "Profile updated. A verification email was sent to {$new_email}. Please confirm to complete the email change.";
                } else {
                    $success_message = "Profile updated.";
                }

                $conn->commit();

                // update session values
                $_SESSION['first_name'] = $fname;
                if (function_exists('resolve_profile_url')) {
                    if ($remove_pic) $_SESSION['profile_picture'] = resolve_profile_url(null);
                    elseif ($profile_pic_path) $_SESSION['profile_picture'] = resolve_profile_url($profile_pic_path);
                } else {
                    if ($remove_pic) $_SESSION['profile_picture'] = '/CapstoneProject/assets/profiles/profile_pic.png';
                    elseif ($profile_pic_path) $_SESSION['profile_picture'] = $profile_pic_path;
                }

            } catch (Exception $e) {
                $conn->rollback();
                $error_message = "Update failed: " . $e->getMessage();
            }
        }
    }

    // Change password (existing)
    if (isset($_POST['action']) && $_POST['action'] === 'change_password') {
        $current = $_POST['current_pass'] ?? '';
        $new = $_POST['new_pass'] ?? '';
        $confirm = $_POST['confirm_pass'] ?? '';
    // Server-side password policy: min 8 chars, at least one uppercase, one lowercase, and one digit
    if ($new === '' || $new !== $confirm) {
      $error_message = "New passwords do not match or are empty.";
    } elseif (strlen($new) < 8) {
      $error_message = "Password must be at least 8 characters.";
    } elseif (!preg_match('/[A-Z]/', $new)) {
      $error_message = "Password must include at least one uppercase letter.";
    } elseif (!preg_match('/[a-z]/', $new)) {
      $error_message = "Password must include at least one lowercase letter.";
    } elseif (!preg_match('/[0-9]/', $new)) {
      $error_message = "Password must include at least one number.";
    } else {
            $s = $conn->prepare("SELECT password FROM users WHERE user_id = ?");
            $s->bind_param("i", $user_id);
            $s->execute();
            $res = $s->get_result();
            $row = $res->fetch_assoc();
            $s->close();
            if ($row && (password_verify($current, $row['password']) || $current === $row['password'])) {
                $hash = password_hash($new, PASSWORD_DEFAULT);
                $u = $conn->prepare("UPDATE users SET password = ? WHERE user_id = ?");
                $u->bind_param("si", $hash, $user_id);
                if ($u->execute()) $success_message = "Password changed.";
                else $error_message = "Failed to update password.";
                $u->close();
            } else {
                $error_message = "Incorrect current password.";
            }
        }
    }

  // Add service
  if (isset($_POST['action']) && $_POST['action'] === 'add_service') {
    $newName = trim($_POST['new_offer_name'] ?? '');
    if ($newName === '') {
      $error_message = 'Service name cannot be empty.';
    } else {
      $conn->begin_transaction();
      try {
        // try to find existing service (case-insensitive)
        $sid = null;
        $q = $conn->prepare("SELECT offer_id FROM services WHERE LOWER(offer_name) = LOWER(?) LIMIT 1");
        if ($q) { $q->bind_param('s', $newName); $q->execute(); $rr = $q->get_result(); if ($rr && $r = $rr->fetch_assoc()) $sid = (int)$r['offer_id']; $q->close(); }
        if (!$sid) {
          $ins = $conn->prepare("INSERT INTO services (offer_name, offer_description) VALUES (?, NULL)");
          if ($ins) { $ins->bind_param('s', $newName); $ins->execute(); $sid = $ins->insert_id; $ins->close(); }
        }
        if ($sid) {
          // link to consultant_services if not already
          $chk = $conn->prepare("SELECT 1 FROM consultant_services WHERE consultant_id = ? AND offer_id = ? LIMIT 1");
          if ($chk) { $chk->bind_param('ii', $user_id, $sid); $chk->execute(); $chk->store_result(); $exists = $chk->num_rows > 0; $chk->close(); }
          if (empty($exists)) {
            $link = $conn->prepare("INSERT INTO consultant_services (consultant_id, offer_id) VALUES (?, ?)");
            if ($link) { $link->bind_param('ii', $user_id, $sid); $link->execute(); $link->close(); }
          }
        }
        $conn->commit();
        $success_message = 'Service added.';
      } catch (Exception $e) {
        $conn->rollback();
        $error_message = 'Failed to add service: ' . $e->getMessage();
      }
    }
  }

  // Remove service
  if (isset($_POST['action']) && $_POST['action'] === 'remove_service') {
    $offerId = (int)($_POST['offer_id'] ?? 0);
    if ($offerId <= 0) {
      $error_message = 'Invalid service id.';
    } else {
      $stmt = $conn->prepare("DELETE FROM consultant_services WHERE consultant_id = ? AND offer_id = ? LIMIT 1");
      if ($stmt) {
        $stmt->bind_param('ii', $user_id, $offerId);
        if ($stmt->execute()) {
          $success_message = 'Service removed.';
        } else {
          $error_message = 'Failed to remove service.';
        }
        $stmt->close();
      } else {
        $error_message = 'Failed to prepare statement.';
      }
    }
  }

    // refresh my_services after changes
    $my_services = [];
    $ms = $conn->prepare("SELECT s.offer_id, s.offer_name FROM services s JOIN consultant_services cs ON s.offer_id = cs.offer_id WHERE cs.consultant_id = ? ORDER BY s.offer_name ASC");
    if ($ms) {
        $ms->bind_param("i", $user_id);
        $ms->execute();
        $mrs = $ms->get_result();
        while ($r = $mrs->fetch_assoc()) $my_services[] = $r;
        $ms->close();
    }
}

// 3. Fetch current consultant data
$stmt = $conn->prepare("SELECT u.first_name, u.last_name, u.email, u.profile_picture, u.school_id, c.office_id, o.office_name, c.contact_info FROM users u LEFT JOIN consultants c ON u.user_id = c.consultant_id LEFT JOIN offices o ON c.office_id = o.office_id WHERE u.user_id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$user_data = $result->fetch_assoc();
$stmt->close();

if (!$user_data) {
    session_destroy();
    header('Location: ../auth/login.php');
    exit;
}

$default_pic = '../assets/profiles/profile_pic.png';
$profile_pic_display = $user_data['profile_picture'] ? '../' . ltrim($user_data['profile_picture'], '/') : $default_pic;
$placeholder_pic_display = $default_pic;
?>
<!doctype html>
<html lang="en">
<head>
  <link rel="icon" href="/CapstoneProject/assets/icon.png" />
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title>Consultant Account</title>
  <link rel="stylesheet" href="../style/navbar.css" />
  <link rel="stylesheet" href="../style/footer.css" />
  <link rel="stylesheet" href="../style/consultee_acc.css?v=1.2" />
  <link rel="stylesheet" href="../style/loader.css" />
  <style>
    /* small helper for services list */
    .services-list { margin: 0; padding: 0; list-style: none; }
    .services-list li { display:flex; justify-content:space-between; align-items:center; padding:8px 0; border-bottom:1px solid #eee; }
    .services-list .service-name { font-weight:600; }
    .services-actions form { margin:0; }
    .services-add { display:flex; gap:8px; align-items:center; margin-top:8px; flex-wrap:wrap; }
    .services-add input[type="text"] { min-width:220px; max-width: calc(100% - 120px); padding:10px 14px; height:44px; border-radius:8px; border:1px solid var(--border-color); box-sizing:border-box; }
  </style>
</head>
<body>
    <?php require_once __DIR__ . '/../includes/loader.php'; ?>
<header>
  <div class="logo">
      <img src="../assets/logo.png" alt="BPC Logo">
      <h1><a href="cnt_dash.php" class="home-link">BPC LINK</a></h1>
    </div>
  <nav>
    <ul>
      <li><a href="cnt_dash.php">Home</a></li>
        <li><a href="appointment.php">Appointments</a></li>
        <li><a href="schedule.php">Schedule</a></li>
        <li><a href="history.php">History</a></li>
      <li><a href="account.php" class="active">
        <img src="<?= htmlspecialchars($profile_pic_display) ?>" alt="Profile" class="nav-avatar" onerror="this.src='<?= $placeholder_pic_display ?>'">
        Hi, <?= htmlspecialchars($_SESSION['first_name'] ?? 'User') ?>
      </a></li>
  <li><?php require_once __DIR__ . '/../includes/notification_bell.php'; ?></li>
    </ul>
  </nav>
</header>

<main class="settings-container">
  <div class="settings-sidebar">
    <div class="sidebar-profile">
      <img src="<?= htmlspecialchars($profile_pic_display) ?>" alt="Profile" class="sidebar-pic" onerror="this.src='<?= $placeholder_pic_display ?>'">
      <h3><?= htmlspecialchars($user_data['first_name'] . ' ' . $user_data['last_name']) ?></h3>
      <p><?= htmlspecialchars($user_data['email']) ?></p>
      <?php if (!empty($user_data['school_id'])): ?>
        <p class="sidebar-id" style="margin-top:6px; font-weight:600; color:var(--text-light);"><?= htmlspecialchars($user_data['school_id']) ?></p>
      <?php endif; ?>
    </div>
    <nav class="settings-nav">
      <a href="#profile" class="settings-nav-item active" data-tab="profile">Profile Information</a>
      <a href="#password" class="settings-nav-item" data-tab="password">Change Password</a>
      <a href="#terms" class="settings-nav-item" data-tab="terms">Terms and Conditions</a>
      <a href="../auth/logout.php" class="settings-nav-item logout">Logout</a>
    </nav>
  </div>

  <div class="settings-content">
    <?php if ($success_message): ?><div class="message success-message"><?= htmlspecialchars($success_message) ?></div><?php endif; ?>
    <?php if ($error_message): ?><div class="message error-message"><?= htmlspecialchars($error_message) ?></div><?php endif; ?>

    <div class="settings-panel active" id="profile-panel">
      <h2>Profile Information</h2>
      <form method="POST" action="account.php" enctype="multipart/form-data">
        <input type="hidden" name="action" value="update_profile">
        <input type="hidden" name="remove_profile_pic" id="removeProfilePicInput" value="0">

        <div class="form-group profile-pic-uploader">
          <img src="<?= htmlspecialchars($profile_pic_display) ?>" alt="Profile Picture" id="profilePicPreview" onerror="this.src='<?= $placeholder_pic_display ?>'">
          <div>
            <label for="profilePicInput" class="btn-upload">Change Photo</label>
            <button type="button" id="removePicBtn" class="btn-remove">Use Default</button>
            <input type="file" name="profile_pic" id="profilePicInput" accept="image/*">
            <p class="field-hint">Max 5MB. JPG, PNG, GIF, WEBP.</p>
          </div>
        </div>

        <div class="form-group-row">
          <div class="form-group">
            <label for="fname">First Name</label>
            <input type="text" name="fname" id="fname" value="<?= htmlspecialchars($user_data['first_name'] ?? '') ?>" required>
          </div>
          <div class="form-group">
            <label for="lname">Last Name</label>
            <input type="text" name="lname" id="lname" value="<?= htmlspecialchars($user_data['last_name'] ?? '') ?>" required>
          </div>
        </div>

        <div class="form-group-row">
          <div class="form-group">
            <label for="email">Email</label>
            <input type="email" name="email" id="email" value="<?= htmlspecialchars($user_data['email'] ?? '') ?>" required>
            <p class="field-hint">A verification link will be sent to confirm the new address.</p>
          </div>
          <div class="form-group">
            <label for="office_id">Office</label>
            <input type="text" id="office_id" value="<?= htmlspecialchars($user_data['office_name'] ?? 'N/A') ?>" disabled>
            <p class="field-hint">Office cannot be changed.</p>
          </div>
        </div>

        <div class="form-group">
          <label for="contact_info">Contact Info</label>
          <input type="text" name="contact_info" id="contact_info" value="<?= htmlspecialchars($user_data['contact_info'] ?? '') ?>">
          <p class="field-hint">Phone or email for consultees to contact you.</p>
        </div>

        <button type="submit" class="btn-save">Save Changes</button>
      </form>
    </div>

    <div class="settings-panel" id="password-panel">
      <h2>Change Password</h2>
      <form method="POST" action="account.php#password">
        <input type="hidden" name="action" value="change_password">
        <div class="form-group">
          <label for="current_pass">Current Password</label>
          <input type="password" name="current_pass" id="current_pass" required>
        </div>
        <div class="form-group">
          <label for="new_pass">New Password</label>
          <input type="password" name="new_pass" id="new_pass" required>
        </div>
        <div class="form-group">
          <label for="confirm_pass">Confirm New Password</label>
          <input type="password" name="confirm_pass" id="confirm_pass" required>
        </div>
        <button type="submit" class="btn-save">Update Password</button>
        <div id="acctPwdClientError" class="message error-message" style="display:none; margin-top:8px;" tabindex="-1"></div>
      </form>
    </div>

    <div class="settings-panel" id="terms-panel">
      <h2>Terms and Conditions</h2>
      <div class="terms-content">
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
    </div>
  </div>
</main>

<script>
document.addEventListener('DOMContentLoaded', function () {
  const navItems = document.querySelectorAll('.settings-nav-item[data-tab]');
  const panels = document.querySelectorAll('.settings-panel');
  const newFileName = 'account.php';
  function setActiveTab(tab) {
    navItems.forEach(i => i.classList.toggle('active', i.getAttribute('data-tab') === tab));
    panels.forEach(p => p.classList.toggle('active', p.id === tab + '-panel'));
  }
  const hash = window.location.hash.substring(1);
  if (['profile', 'password', 'terms'].includes(hash)) {
    setActiveTab(hash);
  } else {
    setActiveTab('profile');
  }
  navItems.forEach(it => it.addEventListener('click', function(e){
    if (!this.classList.contains('logout')) {
      e.preventDefault();
      setActiveTab(this.getAttribute('data-tab'));
      try { history.replaceState(null,null,newFileName + '#' + this.getAttribute('data-tab')); } catch(e){ location.hash = this.getAttribute('data-tab'); }
    }
  }));

  // Profile pic preview and remove
  const picInput = document.getElementById('profilePicInput');
  const picPreview = document.getElementById('profilePicPreview');
  const sidebarPic = document.querySelector('.sidebar-pic');
  const removeBtn = document.getElementById('removePicBtn');
  const removeInput = document.getElementById('removeProfilePicInput');
  const placeholder = '<?= $placeholder_pic_display ?>';

  if (picInput) {
    picInput.addEventListener('change', function(){
      if (this.files && this.files[0]) {
        const reader = new FileReader();
        reader.onload = function(e) { picPreview.src = e.target.result; if (sidebarPic) sidebarPic.src = e.target.result; }
        reader.readAsDataURL(this.files[0]);
        removeInput.value = '0';
      }
    });
  }
  if (removeBtn) {
    removeBtn.addEventListener('click', function(){
      removeInput.value = '1';
      picPreview.src = placeholder;
      if (sidebarPic) sidebarPic.src = placeholder;
      if (picInput) picInput.value = null;
    });
  }
  [picPreview, sidebarPic].forEach(img => img && img.addEventListener('error', ()=> img.src = placeholder));
});
</script>
<script>
// Client-side validation for account change-password form
document.addEventListener('DOMContentLoaded', function () {
  var pwdForm = document.querySelector('form[action="account.php#password"]') || document.querySelector('#password-panel form');
  if (!pwdForm) return;
  var clientError = document.getElementById('acctPwdClientError');
  pwdForm.addEventListener('submit', function (e) {
    if (!clientError) return;
    clientError.style.display = 'none'; clientError.textContent = '';
    var np = (pwdForm.querySelector('input[name="new_pass"]') || {}).value || '';
    var cp = (pwdForm.querySelector('input[name="confirm_pass"]') || {}).value || '';
    var msg = '';
    if (!np || !cp) msg = 'Please enter and confirm your new password.';
    else if (np !== cp) msg = 'New passwords do not match.';
    else if (np.length < 8) msg = 'Password must be at least 8 characters.';
    else if (!/[A-Z]/.test(np)) msg = 'Password must include at least one uppercase letter.';
    else if (!/[a-z]/.test(np)) msg = 'Password must include at least one lowercase letter.';
    else if (!/\d/.test(np)) msg = 'Password must include at least one number.';
    if (msg) { e.preventDefault(); clientError.textContent = msg; clientError.style.display = 'block'; clientError.focus(); window.scrollTo({ top: clientError.getBoundingClientRect().top + window.scrollY - 60, behavior: 'smooth' }); }
  });
});
</script>
</body>
</html>

<?php
if (isset($_GET['ajax']) && $_GET['ajax'] === 'service_suggest') {
    header('Content-Type: application/json; charset=utf-8');
    $q = trim((string)($_GET['q'] ?? ''));
    if ($q === '') { echo json_encode([]); exit; }
    $like = '%' . $q . '%';
    $out = [];
    $sql = "SELECT offer_id, offer_name FROM services WHERE offer_name LIKE ? ORDER BY offer_name LIMIT 10";
    if ($stmt = $conn->prepare($sql)) {
        $stmt->bind_param("s", $like);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($r = $res->fetch_assoc()) $out[] = $r;
        $stmt->close();
    }
    echo json_encode($out);
    $conn->close();
    exit;
}

