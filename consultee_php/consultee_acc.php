<?php
session_start();
require_once __DIR__ . '/../includes/connection.php';
// load helper that defines resolve_profile_url()
if (file_exists(__DIR__ . '/../includes/helpers.php')) {
    require_once __DIR__ . '/../includes/helpers.php';
}
// NEW: include mailer
if (file_exists(__DIR__ . '/../mailer.php')) {
    require_once __DIR__ . '/../mailer.php';
}

// 1. Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php'); // Path is correct
    exit;
}

$user_id = $_SESSION['user_id'];
$success_message = '';
$error_message = '';

// 2. Handle Form Submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // ACTION: Update Profile
    if (isset($_POST['action']) && $_POST['action'] === 'update_profile') {
        $fname = trim($_POST['fname'] ?? '');
        $lname = trim($_POST['lname'] ?? '');
        // NOTE: position editing removed from UI. Only update position if it was submitted.
        $position_str = null;
        if (isset($_POST['position'])) {
            $positions = $_POST['position'] ?? [];
            if (!is_array($positions)) $positions = [$positions];
            $position_str = implode(', ', array_map('trim', $positions));
        }

        // NEW: handle editable email with verification
        $new_email = trim($_POST['email'] ?? '');
        // fetch current email from DB (safe source)
        $q = $conn->prepare("SELECT email FROM users WHERE user_id = ? LIMIT 1");
        $q->bind_param("i", $user_id);
        $q->execute();
        $cur = $q->get_result()->fetch_assoc();
        $q->close();
        $current_email = $cur['email'] ?? '';

        $profile_pic_path = null; // This will be the DB path
        $remove_pic = isset($_POST['remove_profile_pic']) && $_POST['remove_profile_pic'] === '1';

        // Handle File Upload, *unless* user is removing pic
        if (!$remove_pic && isset($_FILES['profile_pic']) && $_FILES['profile_pic']['error'] === UPLOAD_ERR_OK) {
            $file = $_FILES['profile_pic'];
            $allowed_types = ['image/jpeg', 'image/png', 'image/gif','image/webp'];
            $max_size = 5 * 1024 * 1024; // 5 MB

            if (in_array($file['type'], $allowed_types) && $file['size'] <= $max_size) {
                $upload_dir = '../assets/profiles/';
                $db_path_prefix = 'assets/profiles/';

                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0755, true);
                }

                $ext = pathinfo($file['name'], PATHINFO_EXTENSION) ?: 'jpg';
                $filename = "user_{$user_id}_" . time() . "." . $ext;

                $physical_file_path = $upload_dir . $filename;
                $profile_pic_path = $db_path_prefix . $filename; // Path for DB

                if (!move_uploaded_file($file['tmp_name'], $physical_file_path)) {
                    $error_message = "Failed to move uploaded file.";
                    $profile_pic_path = null; // Don't save to DB if move failed
                }
            } else {
                $error_message = "Invalid file type or size (Max 5MB: JPG, PNG, GIF, WEBP).";
            }
        }

        // Update database (names + profile pic + position). Email change handled separately.
        if (empty($error_message)) {
            $conn->begin_transaction();
            try {
                // Prepare UPDATE for users (first/last and optionally profile_picture)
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

                $stmt_user = $conn->prepare($sql);
                $stmt_user->bind_param($types, ...$params);
                $stmt_user->execute();
                $stmt_user->close();

// Update consultees.position only when position data was provided by the form
                if ($position_str !== null) {
                    $stmt_consultee = $conn->prepare("UPDATE consultees SET position = ? WHERE consultee_id = ?");
                    $stmt_consultee->bind_param("si", $position_str, $user_id);
                    $stmt_consultee->execute();
                    $stmt_consultee->close();
                }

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
                    $verifyUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http') . "://{$_SERVER['HTTP_HOST']}" . dirname($_SERVER['REQUEST_URI']) . "/../includes/verify_email.php?uid={$user_id}&code={$code}";
                    $subject = "Confirm your new email address";
                    $body = "<p>Hello " . htmlspecialchars($fname) . ",</p>
                             <p>You requested to change your account email to <strong>" . htmlspecialchars($new_email) . "</strong>.</p>
                             <p>Please confirm this change by clicking the button below (link valid 24 hours):</p>
                             <p><a href=\"" . htmlspecialchars($verifyUrl) . "\" style=\"display:inline-block;padding:10px 14px;background:#1f2c6c;color:#fff;border-radius:6px;text-decoration:none;\">Confirm new email</a></p>
                             <p>If you did not request this change, ignore this email.</p>";
                    // use existing mailer wrapper
                    if (function_exists('sendVerificationEmail')) {
                        sendVerificationEmail($new_email, $subject, $body);
                    }
                    $success_message = "Profile updated. A verification email was sent to {$new_email}. Please confirm to complete email change.";
                } else {
                    $success_message = "Profile updated successfully!";
                }

                $conn->commit();

                // Update session variables for display
                $_SESSION['first_name'] = $fname;
                if ($remove_pic) {
                    $_SESSION['profile_picture'] = resolve_profile_url(null);
                } elseif (!empty($profile_pic_path)) {
                    $_SESSION['profile_picture'] = resolve_profile_url($profile_pic_path);
                }

            } catch (Exception $e) {
                $conn->rollback();
                $error_message = "An error occurred while updating the profile: " . $e->getMessage();
            }
        }
    }

    // ACTION: Change Password
    if (isset($_POST['action']) && $_POST['action'] === 'change_password') {
        // ... (existing password change logic remains the same) ...
        $current_pass = $_POST['current_pass'] ?? '';
        $new_pass = $_POST['new_pass'] ?? '';
        $confirm_pass = $_POST['confirm_pass'] ?? '';

        // Server-side password policy: min 8 chars, at least one uppercase, one lowercase, and one digit
        if (empty($new_pass) || $new_pass !== $confirm_pass) {
            $error_message = "New passwords do not match or are empty.";
        } elseif (strlen($new_pass) < 8) {
            $error_message = "Password must be at least 8 characters.";
        } elseif (!preg_match('/[A-Z]/', $new_pass)) {
            $error_message = "Password must include at least one uppercase letter.";
        } elseif (!preg_match('/[a-z]/', $new_pass)) {
            $error_message = "Password must include at least one lowercase letter.";
        } elseif (!preg_match('/[0-9]/', $new_pass)) {
            $error_message = "Password must include at least one number.";
        } else {
            // Get current hashed password
            $stmt = $conn->prepare("SELECT password FROM users WHERE user_id = ?");
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $result = $stmt->get_result();
            $user = $result->fetch_assoc();
            $stmt->close();

            if ($user && password_verify($current_pass, $user['password'])) {
                // Current password is correct, hash and update new one
                $new_pass_hashed = password_hash($new_pass, PASSWORD_DEFAULT);
                $stmt_update = $conn->prepare("UPDATE users SET password = ? WHERE user_id = ?");
                $stmt_update->bind_param("si", $new_pass_hashed, $user_id);
                if ($stmt_update->execute()) {
                    $success_message = "Password changed successfully!";
                } else {
                    $error_message = "Failed to update password.";
                }
                $stmt_update->close();
            } else {
                $error_message = "Incorrect current password.";
            }
        }
    }
}

// 3. Fetch Current User Data (after potential updates)
$stmt = $conn->prepare("SELECT u.first_name, u.last_name, u.email, u.profile_picture, u.school_id, c.position, c.year_level, c.section, c.course
                       FROM users u
                       LEFT JOIN consultees c ON u.user_id = c.consultee_id
                       WHERE u.user_id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$user_data = $result->fetch_assoc();
$stmt->close();

if (!$user_data) {
    // This shouldn't happen if user is logged in, but as a fallback
    session_destroy();
    header('Location: ../login.php'); // Path is correct
    exit;
}

// Set session name if not already set (e.g., on first load after login)
if (!isset($_SESSION['first_name'])) {
    $_SESSION['first_name'] = $user_data['first_name'];
}

// Prepare position data for checkboxes
$current_positions = array_map('trim', explode(',', $user_data['position'] ?? ''));
$predefined_positions = ["Student", "Student Organization Officer"];
$custom_positions = array_diff($current_positions, $predefined_positions);

// Helper for image paths
$default_pic = '../assets/profiles/profile_pic.png'; // <-- Your default image path
$profile_pic_display = $user_data['profile_picture'] ? '../' . ltrim($user_data['profile_picture'], '/') : $default_pic;
$placeholder_pic_display = $default_pic; // <-- Use the same default for errors and JS

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="icon" href="/CapstoneProject/assets/icon.png" />
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>BPC LINK | Account Settings</title>

    <link rel="stylesheet" href="../style/navbar.css" />
    <link rel="stylesheet" href="../style/footer.css" />
    <link rel="stylesheet" href="../style/consultee_acc.css?v=1.1" />
    <link rel="stylesheet" href="../style/loader.css" />


</head>
<?php require_once __DIR__ . '/../includes/loader.php'; ?>
<body>
    <header>
      <div class="logo">
      <img src="../assets/logo.png" alt="BPC Logo">
      <h1><a href="consultee.php" class="home-link">BPC LINK</a></h1>
    </div>
      <nav>
        <ul>
          <li><a href="../consultee_php/consultee.php">Home</a></li>
          <li><a href="../consultee_php/my_appointments.php">My Appointments</a></li>
          <li>
            <a href="consultee_acc.php" class="active">
              <img src="<?= htmlspecialchars($profile_pic_display) ?>" alt="Profile" class="nav-avatar" onerror="this.src='<?= $placeholder_pic_display ?>'">
              Hi, <?= htmlspecialchars($_SESSION['first_name'] ?? 'User') ?>
            </a>
          </li>
                    <li><?php require_once __DIR__ . '/../includes/notification_bell.php'; ?></li>
        </ul>
      </nav>
    </header>

    <main class="settings-container">
        <!-- Left Sidebar Navigation -->
        <div class="settings-sidebar">
            <div class="sidebar-profile">
                <img src="<?= htmlspecialchars($profile_pic_display) ?>" alt="Profile Picture" class="sidebar-pic" onerror="this.src='<?= $placeholder_pic_display ?>'">
                <h3><?= htmlspecialchars($user_data['first_name'] . ' ' . $user_data['last_name']) ?></h3>
                <p><?= htmlspecialchars($user_data['email']) ?></p>

                <?php if (!empty($user_data['school_id'])): ?>
                    <p class="sidebar-id"> <?= htmlspecialchars($user_data['school_id']) ?></p>
                <?php else: ?>
                    <p class="sidebar-id muted">School ID: —</p>
                <?php endif; ?>

                <?php
                // Format: BSIS-4B (Course-YearSection)
                if (!empty($user_data['course']) && !empty($user_data['year_level']) && !empty($user_data['section'])):
                    // Extract year number from "1st Year", "2nd Year", etc.
                    preg_match('/(\d+)/', $user_data['year_level'], $matches);
                    $yearNumber = $matches[1] ?? '';
                    $formattedCourseYear = htmlspecialchars($user_data['course']) . '-' . $yearNumber . htmlspecialchars($user_data['section']);
                ?>
                    <p class="sidebar-course-year"><?= $formattedCourseYear ?></p>
                <?php endif; ?>

                <?php
                    $display_positions = implode(', ', array_filter($current_positions));
                ?>
                <?php if (!empty($display_positions)): ?>
                    <p class="sidebar-position"><?= htmlspecialchars($display_positions) ?></p>
                <?php else: ?>
                    <p class="sidebar-position muted">Position: —</p>
                <?php endif; ?>


            </div>
            <nav class="settings-nav">
                <a href="#profile" class="settings-nav-item active" data-tab="profile">
                    Profile Information
                </a>
                <a href="#password" class="settings-nav-item" data-tab="password">
                    Change Password
                </a>
                <a href="#terms" class="settings-nav-item" data-tab="terms">
                    Terms and Conditions
                </a>
                <a href="../auth/logout.php" class="settings-nav-item logout">
                    Logout
                </a>
            </nav>
        </div>

        <!-- Right Content Panels -->
        <div class="settings-content">

            <!-- Success/Error Messages -->
            <?php if ($success_message): ?>
                <div class="message success-message"><?= htmlspecialchars($success_message) ?></div>
            <?php endif; ?>
            <?php if ($error_message): ?>
                <div class="message error-message"><?= htmlspecialchars($error_message) ?></div>
            <?php endif; ?>

            <!-- Panel 1: Profile Information -->
            <div class="settings-panel active" id="profile-panel">
                <h2>Profile Information</h2>
                <form method="POST" action="consultee_acc.php" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="update_profile">
                    <!-- Hidden input to signal pic removal -->
                    <input type="hidden" name="remove_profile_pic" id="removeProfilePicInput" value="0">

                    <div class="form-group profile-pic-uploader">
                        <img src="<?= htmlspecialchars($profile_pic_display) ?>" alt="Profile Picture" id="profilePicPreview" onerror="this.src='<?= $placeholder_pic_display ?>'">
                        <div>
                            <label for="profilePicInput" class="btn-upload">Change Photo</label>
                            <button type="button" id="removePicBtn" class="btn-remove">Use Default</button>
                            <input type="file" name="profile_pic" id="profilePicInput" accept="image/*">
                            <p class="field-hint">Max 5MB. JPG, PNG, or GIF.</p>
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
                            <p class="field-hint">If you change your email, a verification link will be sent to confirm the new address.</p>
                        </div>
                    </div>

                    <!-- Position, year level, and section removed from form (displayed in sidebar only) -->

                    <button type="submit" class="btn-save">Save Changes</button>
                </form>
            </div>

            <!-- Panel 2: Change Password -->
            <div class="settings-panel" id="password-panel">
                <h2>Change Password</h2>
                <form method="POST" action="consultee_acc.php#password">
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
                    <div id="pwdClientError" class="alert error" style="display:none; margin-top:8px;" tabindex="-1"></div>
                </form>
            </div>

            <!-- Panel 3: Terms and Conditions -->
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

        // --- Tab Switching ---
        const navItems = document.querySelectorAll('.settings-nav-item[data-tab]');
        const panels = document.querySelectorAll('.settings-panel');
        const newFileName = 'consultee_acc.php'; // UPDATED FILENAME

        function setActiveTab(tabName) {
            navItems.forEach(item => {
                item.classList.toggle('active', item.getAttribute('data-tab') === tabName);
            });
            panels.forEach(panel => {
                panel.classList.toggle('active', panel.id === tabName + '-panel');
            });
        }

        // Check for hash on page load (e.g., #password, #terms)
        const currentHash = window.location.hash.substring(1);
        if (['profile', 'password', 'terms'].includes(currentHash)) {
            setActiveTab(currentHash);
        } else {
            setActiveTab('profile'); // Default
        }

        navItems.forEach(item => {
            item.addEventListener('click', function (e) {
                e.preventDefault();
                const tabName = this.getAttribute('data-tab');
                setActiveTab(tabName);
                // Update URL hash without jumping
                try {
                    // UPDATED JAVASCRIPT FILENAME
                    history.replaceState(null, null, newFileName + '#' + tabName);
                } catch (e) {
                    window.location.hash = tabName;
                }
            });
        });

        // --- Profile Picture Preview ---
        const picInput = document.getElementById('profilePicInput');
        const picPreview = document.getElementById('profilePicPreview');
        const sidebarPic = document.querySelector('.sidebar-pic');
        const removePicBtn = document.getElementById('removePicBtn'); // New button
        const removePicInput = document.getElementById('removeProfilePicInput'); // New hidden input
        const placeholderSrc = '<?= $placeholder_pic_display ?>';

        picInput.addEventListener('change', function () {
            if (this.files && this.files[0]) {
                const reader = new FileReader();
                reader.onload = function (e) {
                    picPreview.src = e.target.result;
                    // Also update the sidebar pic for immediate feedback
                    sidebarPic.src = e.target.result;
                }
                reader.readAsDataURL(this.files[0]);

                // IMPORTANT: Reset the remove flag if a new file is chosen
                removePicInput.value = '0';
            }
        });

        // Handle "Use Default" button click
        removePicBtn.addEventListener('click', function() {
            // Set the hidden input value to '1' to signal removal
            removePicInput.value = '1';

            // Reset the visual previews to the default image
            picPreview.src = placeholderSrc;
            sidebarPic.src = placeholderSrc;

            // Clear the file input so it doesn't submit a file
            picInput.value = null;
        });

        // Handle image loading errors for preview and sidebar
        [picPreview, sidebarPic].forEach(img => {
            img.addEventListener('error', () => {
                img.src = placeholderSrc;
            });
        });


        // Position-editing UI removed; no client-side handlers needed.

    });
    </script>
    <script>
    // Client-side validation for change-password form
    document.addEventListener('DOMContentLoaded', function () {
        var pwdForm = document.querySelector('form[action="consultee_acc.php#password"]') || document.querySelector('#password-panel form');
        if (!pwdForm) return;
        var clientError = document.getElementById('pwdClientError');
        pwdForm.addEventListener('submit', function (e) {
            if (!clientError) return;
            clientError.style.display = 'none';
            clientError.textContent = '';
            var np = (pwdForm.querySelector('input[name="new_pass"]') || {}).value || '';
            var cp = (pwdForm.querySelector('input[name="confirm_pass"]') || {}).value || '';
            var msg = '';
            if (!np || !cp) msg = 'Please enter and confirm your new password.';
            else if (np !== cp) msg = 'New passwords do not match.';
            else if (np.length < 8) msg = 'Password must be at least 8 characters.';
            else if (!/[A-Z]/.test(np)) msg = 'Password must include at least one uppercase letter.';
            else if (!/[a-z]/.test(np)) msg = 'Password must include at least one lowercase letter.';
            else if (!/\d/.test(np)) msg = 'Password must include at least one number.';
            if (msg) {
                e.preventDefault();
                clientError.textContent = msg;
                clientError.style.display = 'block';
                clientError.focus();
                window.scrollTo({ top: clientError.getBoundingClientRect().top + window.scrollY - 60, behavior: 'smooth' });
            }
        });
    });
    </script>
</body>
</html>

