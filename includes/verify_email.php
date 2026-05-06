<?php
session_start();
// fix: include connection.php from same directory
require_once __DIR__ . '/connection.php';

// params
$uid = isset($_GET['uid']) ? (int)$_GET['uid'] : 0;
$code = $_GET['code'] ?? '';

if (!$uid || !$code) {
    http_response_code(400);
    echo "Invalid request.";
    exit;
}

// lookup
$stmt = $conn->prepare("SELECT pending_email, email_verification_code, email_verification_expires FROM users WHERE user_id = ? LIMIT 1");
$stmt->bind_param("i", $uid);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$row || empty($row['pending_email']) || empty($row['email_verification_code'])) {
    echo "No pending email change found.";
    exit;
}

if (!hash_equals($row['email_verification_code'], $code)) {
    echo "Verification code does not match.";
    exit;
}

$expires = strtotime($row['email_verification_expires'] ?? '0');
if ($expires < time()) {
    echo "Verification code has expired.";
    exit;
}

// commit: set email = pending_email and clear pending fields
$newEmail = $row['pending_email'];
$u = $conn->prepare("UPDATE users SET email = ?, pending_email = NULL, email_verification_code = NULL, email_verification_expires = NULL WHERE user_id = ?");
$u->bind_param("si", $newEmail, $uid);
if ($u->execute()) {
    if (isset($_SESSION['user_id']) && (int)$_SESSION['user_id'] === $uid) {
        $_SESSION['email'] = $newEmail;
    }
    echo "Email verified and updated. You may close this page.";
} else {
    echo "Failed to update email. Try again later.";
}
exit;
?>
