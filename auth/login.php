<?php
session_start();
require_once __DIR__ . '/../includes/connection.php';
// load helper that defines resolve_profile_url() so we can store a web-ready path in session
if (file_exists(__DIR__ . '/../includes/helpers.php')) {
    require_once __DIR__ . '/../includes/helpers.php';
}

$error_message = '';

// Process login
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // changed: use school_id field from users table
    $school_id = trim($_POST['school_id'] ?? '');
    $password  = trim($_POST['password'] ?? '');

    if ($school_id === '' || $password === '') {
        $error_message = 'Please enter your ID and password.';
    } else {
        // lookup user by users.school_id
        $stmt = $conn->prepare("
            SELECT user_id, email, password, role, COALESCE(is_archived, 0) AS is_archived
            FROM users
            WHERE school_id = ? LIMIT 1
        ");
        if ($stmt) {
            $stmt->bind_param("s", $school_id);
            $stmt->execute();
            $res = $stmt->get_result();

            if ($res && $res->num_rows === 1) {
                $row = $res->fetch_assoc();

                if ((int)($row['is_archived'] ?? 0) === 1) {
                    $error_message = 'This account is archived. Please contact the administrator.';
                }

                if ($error_message === '') {
                    $stored = isset($row['password']) ? trim($row['password']) : '';
                    $ok = false;
                    $rehashNeeded = false;

                    // 1) Prefer modern password_verify for bcrypt/argon2 hashes
                    if ($stored !== '' && password_verify($password, $stored)) {
                        $ok = true;
                        // if algorithm changed or cost updated, rehash
                        if (password_needs_rehash($stored, PASSWORD_DEFAULT)) {
                            $rehashNeeded = true;
                        }
                    } else {
                        // 2) Support some common legacy encodings: MD5, SHA1, or plaintext
                        $lowStored = strtolower($stored);
                        if ($lowStored !== '' && ctype_xdigit($lowStored) && strlen($lowStored) === 32 && md5($password) === $lowStored) {
                            $ok = true; $rehashNeeded = true;
                        } elseif ($lowStored !== '' && ctype_xdigit($lowStored) && strlen($lowStored) === 40 && sha1($password) === $lowStored) {
                            $ok = true; $rehashNeeded = true;
                        } elseif ($password === $stored) {
                            // plaintext legacy fallback
                            $ok = true; $rehashNeeded = true;
                        }
                    }

                    // If we authenticated with a legacy/weak hash or plaintext, upgrade to password_hash
                    if ($ok && $rehashNeeded) {
                        $newHash = password_hash($password, PASSWORD_DEFAULT);
                        if ($newHash) {
                            $up = $conn->prepare("UPDATE users SET password = ? WHERE user_id = ?");
                            if ($up) {
                                $up->bind_param('si', $newHash, $row['user_id']);
                                $up->execute();
                                $up->close();
                            }
                        }
                    }

                    if ($ok) {
                        $_SESSION['user_id'] = (int)$row['user_id'];
                        $_SESSION['email']   = $row['email'];
                        $_SESSION['role']    = $row['role'];

                    // Load profile info depending on role
                    if ($row['role'] === 'consultee') {
                        // fetch school_id from users and position from consultees
                        $c = $conn->prepare("
                            SELECT u.first_name, u.last_name, u.school_id, c.position, u.profile_picture
                            FROM users u
                            LEFT JOIN consultees c ON c.consultee_id = u.user_id
                            WHERE u.user_id = ? LIMIT 1
                        ");
                        if ($c) {
                            $c->bind_param("i", $_SESSION['user_id']);
                            $c->execute();
                            $cres = $c->get_result();
                            if ($cres && $cres->num_rows === 1) {
                                $crow = $cres->fetch_assoc();
                                $_SESSION['first_name'] = $crow['first_name'];
                                $_SESSION['last_name'] = $crow['last_name'];
                                $_SESSION['school_id'] = $crow['school_id']; // store school_id in session
                                $_SESSION['position'] = $crow['position'] ?? null;
                                // resolve profile picture to a web path so it works from any page
                                if (function_exists('resolve_profile_url')) {
                                    $_SESSION['profile_picture'] = resolve_profile_url($crow['profile_picture'] ?? null);
                                } else {
                                    $_SESSION['profile_picture'] = $crow['profile_picture'] ?? null;
                                }
                            }
                            $c->close();
                        }
                        $stmt->close();
                        $conn->close();
                        header("Location: ../consultee_php/consultee.php");
                        exit;
                    }

                    if ($row['role'] === 'consultant') {
                        $c = $conn->prepare("
                            SELECT u.first_name, u.last_name, con.office_id, con.contact_info, u.profile_picture
                            FROM consultants con
                            JOIN users u ON con.consultant_id = u.user_id
                            WHERE con.consultant_id = ? LIMIT 1
                        ");
                        if ($c) {
                            $c->bind_param("i", $_SESSION['user_id']);
                            $c->execute();
                            $cres = $c->get_result();
                            if ($cres && $cres->num_rows === 1) {
                                $crow = $cres->fetch_assoc();
                                $_SESSION['first_name'] = $crow['first_name'];
                                $_SESSION['last_name'] = $crow['last_name'];
                                $_SESSION['office_id'] = $crow['office_id'] ?? null;
                                $_SESSION['contact_info'] = $crow['contact_info'] ?? null;
                                if (function_exists('resolve_profile_url')) {
                                    $_SESSION['profile_picture'] = resolve_profile_url($crow['profile_picture'] ?? null);
                                } else {
                                    $_SESSION['profile_picture'] = $crow['profile_picture'] ?? null;
                                }
                            }
                            $c->close();
                        }
                        $stmt->close();
                        $conn->close();
                        header("Location: ../consultant_php/cnt_dash.php");
                        exit;
                    }

                    if ($row['role'] === 'admin') {
                        // admins may be stored in users table; load basic name if available
                        $c = $conn->prepare("SELECT first_name, last_name, profile_picture FROM users WHERE user_id = ? LIMIT 1");
                        if ($c) {
                            $c->bind_param("i", $_SESSION['user_id']);
                            $c->execute();
                            $cres = $c->get_result();
                            if ($cres && $cres->num_rows === 1) {
                                $crow = $cres->fetch_assoc();
                                $_SESSION['first_name'] = $crow['first_name'] ?? null;
                                $_SESSION['last_name'] = $crow['last_name'] ?? null;
                                if (function_exists('resolve_profile_url')) {
                                    $_SESSION['profile_picture'] = resolve_profile_url($crow['profile_picture'] ?? null);
                                } else {
                                    $_SESSION['profile_picture'] = $crow['profile_picture'] ?? null;
                                }
                            }
                            $c->close();
                        }
                        $stmt->close();
                        $conn->close();
                        header("Location: ../admin_php/admin_dash.php");
                        exit;
                    }

                        // default fallback
                        $stmt->close();
                        $conn->close();
                        header("Location: ../index.php");
                        exit;
                    } else {
                        $error_message = 'Incorrect password.';
                    }
                }
            } else {
                $error_message = 'User not found.';
            }
            $stmt->close();
        } else {
            error_log("DB prepare failed: " . $conn->error);
            $error_message = 'Database error.';
        }
    }
    $conn->close();
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="icon" href="../assets/icon.png" />
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width,initial-scale=1" />
    <link rel="stylesheet" href="../style/login.css" />
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css" rel="stylesheet">
    <title>Login</title>
</head>
<body>

    <div class="island login">
        <a href="../index.php" class="back-button" aria-label="Go back to Home">
            <i class="fas fa-arrow-left"></i>
        </a>

        <div class="panel-left">
            <h1 class="login-title">Log In</h1>

            <?php if (!empty($error_message)): ?>
                <div class="error-alert" role="alert">
                    <i class="fas fa-exclamation-circle"></i>
                    <span><?= htmlspecialchars($error_message) ?></span>
                </div>
            <?php endif; ?>

            <form class="login-form" action="login.php" method="post" novalidate>
                <label class="field">
                    <span class="icon"><i class="fas fa-user"></i></span>
                    <input type="text" name="school_id" placeholder="Type your ID" aria-label="School ID" required>
                </label>

                                <label class="field" style="position:relative;">
                                        <span class="icon"><i class="fas fa-lock"></i></span>
                                        <input id="password" type="password" name="password" placeholder="Type your Password" aria-label="Password" required>
                                        <button type="button" class="pw-toggle" aria-label="Show password" title="Show password" style="position:absolute;right:10px;top:50%;transform:translateY(-50%);background:transparent;border:none;color:#666;font-size:1rem;cursor:pointer;padding:6px;">
                                            <i class="fas fa-eye"></i>
                                        </button>
                                </label>

                <a class="forgot-pass" href="forgot.php">Forgot Password?</a>

                <button class="btn-signin" type="submit">Sign In</button>
            </form>
        </div>

        <div class="panel-right">
            <img src="../assets/login.png" style="width: 100%" alt="">
        </div>
    </div>

<script>

(function(){
    const pwToggle = document.querySelector('.pw-toggle');
    const pwInput = document.getElementById('password');
    if (!pwToggle || !pwInput) return;
    pwToggle.addEventListener('click', function(){
        const isPassword = pwInput.type === 'password';
        pwInput.type = isPassword ? 'text' : 'password';
        const icon = pwToggle.querySelector('i');
        if (icon) {
            icon.classList.toggle('fa-eye', !isPassword);
            icon.classList.toggle('fa-eye-slash', isPassword);
        }
        pwToggle.setAttribute('aria-pressed', String(isPassword));
        pwToggle.title = isPassword ? 'Hide password' : 'Show password';
    });
})();
</script>

</body>
</html>
