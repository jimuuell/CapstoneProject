<?php
session_start();
require_once __DIR__ . '/../includes/connection.php';

$uid = isset($_GET['uid']) ? (int)$_GET['uid'] : 0;
$code = $_GET['code'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $uid = (int)($_POST['uid'] ?? 0);
    $code = $_POST['code'] ?? '';
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['confirm'] ?? '';

  // Server-side password policy:
  // - Minimum length: 8
  // - Must include at least one uppercase, one lowercase, and one digit
  // (No special character requirement enforced here)
  if ($password === '' || $confirm === '') {
    $error = 'Please enter and confirm your new password.';
  } elseif ($password !== $confirm) {
    $error = 'Passwords do not match.';
  } elseif (strlen($password) < 8) {
    $error = 'Password must be at least 8 characters.';
  } elseif (!preg_match('/[A-Z]/', $password)) {
    $error = 'Password must include at least one uppercase letter.';
  } elseif (!preg_match('/[a-z]/', $password)) {
    $error = 'Password must include at least one lowercase letter.';
  } elseif (!preg_match('/[0-9]/', $password)) {
    $error = 'Password must include at least one number.';
  } else {
    // validate token by fetching the expiry and comparing with PHP time()
    $stmt = $conn->prepare("SELECT id, expires FROM password_resets WHERE user_id = ? AND token = ? LIMIT 1");
    if ($stmt) {
      $stmt->bind_param("is", $uid, $code);
      $stmt->execute();
      $res = $stmt->get_result();
      if ($res && $res->num_rows === 1) {
        $row = $res->fetch_assoc();
        $expires_at = $row['expires'] ?? null;
        $expires_ts = $expires_at ? strtotime($expires_at) : false;
        if ($expires_ts !== false && $expires_ts > time()) {
          // token is valid; update password
          $hash = password_hash($password, PASSWORD_DEFAULT);
          $u = $conn->prepare("UPDATE users SET password = ? WHERE user_id = ? LIMIT 1");
          if ($u) {
            $u->bind_param("si", $hash, $uid);
            if ($u->execute()) {
              // remove any reset tokens for this user (prepared and executed)
              $del = $conn->prepare("DELETE FROM password_resets WHERE user_id = ?");
              if ($del) {
                $del->bind_param("i", $uid);
                $del->execute();
                $del->close();
              }
              $_SESSION['success'] = 'Password updated. You can now sign in.';
              header('Location: login.php');
              exit;
            } else {
              $error = 'Failed to update password.';
            }
            $u->close();
          } else {
            $error = 'Failed to prepare password update.';
          }
        } else {
          $error = 'Invalid or expired reset token.';
        }
      } else {
        $error = 'Invalid or expired reset token.';
      }
      $stmt->close();
    } else {
      $error = 'Database error while validating token.';
    }
    }
} else {
    // GET: show form only if token valid (optional allow show and then validate on POST)
    if ($uid && $code) {
    // fetch expiry and validate with PHP time() to avoid DB/PHP timezone mismatch
    $stmt = $conn->prepare("SELECT id, expires FROM password_resets WHERE user_id = ? AND token = ? LIMIT 1");
    if ($stmt) {
      $stmt->bind_param("is", $uid, $code);
      $stmt->execute();
      $res = $stmt->get_result();
      if ($res && $res->num_rows === 1) {
        $row = $res->fetch_assoc();
        $expires_at = $row['expires'] ?? null;
        $expires_ts = $expires_at ? strtotime($expires_at) : false;
        if ($expires_ts === false || $expires_ts <= time()) {
          $error = 'Invalid or expired reset link.';
        }
      } else {
        $error = 'Invalid or expired reset link.';
      }
      $stmt->close();
    } else {
      $error = 'Database error while validating reset link.';
    }
    } else {
        $error = 'Invalid reset link.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <link rel="icon" href="../assets/icon.png" />
  <meta charset="utf-8">
  <title>Reset Password</title>
  <link rel="stylesheet" href="../style/login.css">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css" rel="stylesheet">
</head>
<body>
  <div class="center-wrapper">
    <div class="island login">
      <a href="login.php" class="back-button" aria-label="Back"><i class="fas fa-arrow-left"></i></a>
      <div class="panel-left">
        <h1 class="reset-title">Reset Password</h1>
  <p class="message-guide">Choose a new password (minimum 8 characters). Password must include at least one uppercase letter, one lowercase letter, and one number. After changing, you'll be redirected to the login page. If your link has expired, request a new one from the Forgot Password page.</p>

  <div id="clientError" class="alert error" style="display:none;" tabindex="-1"></div>
  <?php if (!empty($error)): ?><div class="alert error"><?=htmlspecialchars($error)?></div><?php endif; ?>
        <?php if (empty($error)): ?>
        <form method="post" action="reset_password.php" novalidate>
          <input type="hidden" name="uid" value="<?=htmlspecialchars($uid)?>">
          <input type="hidden" name="code" value="<?=htmlspecialchars($code)?>">
          <label class="field">
            <input type="password" name="password" placeholder="New password" required>
          </label>
          <label class="field">
            <input type="password" name="confirm" placeholder="Confirm new password" required>
          </label>
          <br>
          <button class="btn-signin" type="submit">Set New Password</button>
        </form>
        <?php endif; ?>
      </div>
    </div>
  </div>
</body>
<script>
document.addEventListener('DOMContentLoaded', function(){
  var form = document.querySelector('form');
  if (!form) return;
  var clientError = document.getElementById('clientError');
  form.addEventListener('submit', function(e){
    if (!clientError) return;
    clientError.style.display = 'none';
    clientError.textContent = '';
    var pwd = (form.querySelector('input[name="password"]') || {}).value || '';
    var conf = (form.querySelector('input[name="confirm"]') || {}).value || '';
    var msg = '';
    if (!pwd || !conf) {
      msg = 'Please enter and confirm your new password.';
    } else if (pwd !== conf) {
      msg = 'Passwords do not match.';
    } else if (pwd.length < 8) {
      msg = 'Password must be at least 8 characters.';
    } else if (!/[A-Z]/.test(pwd)) {
      msg = 'Password must include at least one uppercase letter.';
    } else if (!/[a-z]/.test(pwd)) {
      msg = 'Password must include at least one lowercase letter.';
    } else if (!/\d/.test(pwd)) {
      msg = 'Password must include at least one number.';
    }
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
</html>
