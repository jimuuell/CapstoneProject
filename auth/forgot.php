<?php
session_start();
require_once __DIR__ . '/../includes/connection.php';
require_once __DIR__ . '/../mailer.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $identifier = trim($_POST['identifier'] ?? '');
    if ($identifier === '') {
        $error = 'Please enter your email or School ID.';
    } else {
        // find user by email or school_id
        $stmt = $conn->prepare("SELECT user_id, email, first_name FROM users WHERE email = ? OR school_id = ? LIMIT 1");
        $stmt->bind_param("ss", $identifier, $identifier);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res && $res->num_rows === 1) {
            $user = $res->fetch_assoc();
            $uid = (int)$user['user_id'];
            $email = $user['email'];
            $name = $user['first_name'] ?: '';

            // ensure password_resets table exists
            $conn->query("
                CREATE TABLE IF NOT EXISTS password_resets (
                  id INT AUTO_INCREMENT PRIMARY KEY,
                  user_id INT NOT NULL,
                  token VARCHAR(128) NOT NULL,
                  expires DATETIME NOT NULL,
                  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                  INDEX(user_id),
                  FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");

            $token = bin2hex(random_bytes(24));
            $expires = date('Y-m-d H:i:s', time() + 3600); // 1 hour

            $ins = $conn->prepare("INSERT INTO password_resets (user_id, token, expires) VALUES (?, ?, ?)");
            $ins->bind_param("iss", $uid, $token, $expires);
            if ($ins->execute()) {
                // build reset link
                $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
                $host = $_SERVER['HTTP_HOST'];
                $path = dirname($_SERVER['PHP_SELF']);
                $link = "{$scheme}://{$host}{$path}/reset_password.php?uid={$uid}&code={$token}";

                $subject = "Password reset request";
                $bodyHtml = "<p>Hi " . htmlspecialchars($name) . ",</p>"
                          . "<p>We received a request to reset your password. Click the link below to set a new password (valid 1 hour):</p>"
                          . "<p><a href=\"" . htmlspecialchars($link) . "\">Reset your password</a></p>"
                          . "<p>If you didn't request this, you can ignore this email.</p>";

                sendVerificationEmail($email, $subject, $bodyHtml);
                $_SESSION['success'] = 'If the account exists, a reset link was sent to the registered email.';
                header('Location: login.php');
                exit;
            } else {
                $error = 'Failed to create reset token. Try again later.';
            }
        } else {
            // do not reveal whether user exists
            $_SESSION['success'] = 'If the account exists, a reset link was sent to the registered email.';
            header('Location: login.php');
            exit;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <link rel="icon" href="../assets/icon.png" />
  <meta charset="utf-8">
  <title>Forgot Password</title>
  <link rel="stylesheet" href="../style/login.css">
  <link rel="stylesheet" href="../style/pop-up.css">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css" rel="stylesheet">
</head>
<body>
  <div class="center-wrapper">
    <div class="island login">
      <a href="login.php" class="back-button" aria-label="Back"><i class="fas fa-arrow-left"></i></a>
      <div class="panel-left">
        <h1 class="reset-title">Forgot Password</h1>
        <p class="message-guide">Enter the email address or School ID associated with your account. If an account exists we'll send a reset link (valid for 1 hour). Please check your inbox and spam/junk folder.</p><br><br>
        <?php if (!empty($error)): ?><div class="alert error"><?=htmlspecialchars($error)?></div><?php endif; ?>
        <form id="forgotForm" method="post" action="forgot.php" novalidate>
          <label class="field">
            <input type="text" name="identifier" placeholder="Enter registered email or School ID" required>
          </label>
          <br>
          <button class="btn-signin" type="submit">Send Reset Link</button>
        </form>
      </div>
    </div>
  </div>

  <!-- Modal popup (uses styles from style/pop-up.css) -->
  <div id="resetModal" class="modal" role="dialog" aria-modal="true" aria-hidden="true">
    <div class="modal-content">
      <h3>Please check your email</h3>
      <p>The reset link has been sent (if the account exists). The link is valid for 1 hour. Please check your inbox and spam/junk folders.</p>
    </div>
  </div>

  <script>
    (function(){
      const form = document.getElementById('forgotForm');
      const modal = document.getElementById('resetModal');
      const closeBtn = document.getElementById('modalClose');

      function showModal(){
        if(!modal) return;
        modal.style.display = 'block';
        modal.setAttribute('aria-hidden', 'false');
      }
      function hideModal(){
        if(!modal) return;
        modal.style.display = 'none';
        modal.setAttribute('aria-hidden', 'true');
      }

      if(closeBtn) closeBtn.addEventListener('click', hideModal);
      if(modal) modal.addEventListener('click', function(e){ if(e.target === modal) hideModal(); });

      if(form){
        form.addEventListener('submit', function(e){
          // simple client-side check: require identifier
          const identifier = (form.elements['identifier'] && form.elements['identifier'].value || '').trim();
          if(identifier === ''){
            // let HTML5 required handle it; do nothing special
            return;
          }
          // show modal immediately then submit the form after short delay so user sees it
          e.preventDefault();
          showModal();
          // give user a brief moment to read modal before navigation
          setTimeout(function(){
            // submit the form normally (will navigate away)
            form.submit();
          }, 800);
        });
      }
    })();
  </script>
</body>
</html>
