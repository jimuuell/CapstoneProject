<?php
session_start();
require_once __DIR__ . '/../includes/connection.php';

if (!isset($_SESSION['user_id'])) {
  header('Location: ../login.php');
  exit;
}

$consultant_id = (int)$_SESSION['user_id'];
$subject = trim($_POST['subject'] ?? '');
$content = trim($_POST['content'] ?? '');
$expiration_date = trim($_POST['expiration_date'] ?? '');
$status = ($_POST['status'] ?? 'posted') === 'draft' ? 'draft' : 'posted';

$errors = [];
if ($subject === '') $errors[] = 'subject';
if ($content === '') $errors[] = 'content';
if ($expiration_date !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $expiration_date)) $errors[] = 'expiration_date';

if ($errors) {
  header('Location: cnt_dash.php?error=invalid_announcement&fields=' . urlencode(implode(',', $errors)));
  exit;
}

$stmt = $conn->prepare("INSERT INTO announcements (consultant_id, subject, content, expiration_date, status) VALUES (?,?,?,?,?)");
$exp = $expiration_date !== '' ? $expiration_date : null;
$stmt->bind_param('issss', $consultant_id, $subject, $content, $exp, $status);
if ($stmt->execute()) {
  $stmt->close();
  header('Location: cnt_dash.php?ann_created=1');
  exit;
}
$stmt->close();
header('Location: cnt_dash.php?error=server');
exit;
