<?php
session_start();
include('../includes/connection.php');

// Include mailer for consultant notifications
$mailer_available = false;
try {
    if (file_exists(__DIR__ . '/../mailer.php')) {
        require_once __DIR__ . '/../mailer.php';
        $mailer_available = function_exists('sendVerificationEmail');
    }
} catch (Throwable $e) {
    $mailer_available = false;
    error_log('Mailer setup failed in manage_users.php: ' . $e->getMessage());
}

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../auth/login.php');
    exit;
}

// Ensure users table has is_archived column (soft delete)
$colCheck = $conn->prepare("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'is_archived' LIMIT 1");
if ($colCheck) {
    $colCheck->execute();
    $colCheck->store_result();
    if ($colCheck->num_rows === 0) {
        $conn->query("ALTER TABLE users ADD COLUMN is_archived TINYINT(1) NOT NULL DEFAULT 0");
    }
    $colCheck->close();
}

// Handle archive/restore actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['archive_user'])) {
    $user_id = (int)($_POST['user_id'] ?? 0);
    if ($user_id === (int)$_SESSION['user_id']) {
        $_SESSION['error_message'] = "You cannot archive your own account.";
    } else {
        $stmt = $conn->prepare("UPDATE users SET is_archived = 1 WHERE user_id = ?");
        $stmt->bind_param('i', $user_id);
        if ($stmt->execute()) {
            $_SESSION['success_message'] = "User archived successfully!";
        } else {
            $_SESSION['error_message'] = "Failed to archive user.";
        }
    }
    // Preserve filter state in redirect
    $filter_params = [];
    if (!empty($_POST['filter_search'])) $filter_params[] = 'search=' . urlencode($_POST['filter_search']);
    if (!empty($_POST['filter_role'])) $filter_params[] = 'role=' . urlencode($_POST['filter_role']);
    if (!empty($_POST['filter_office'])) $filter_params[] = 'office=' . urlencode($_POST['filter_office']);
    if (!empty($_POST['filter_status'])) $filter_params[] = 'status=' . urlencode($_POST['filter_status']);
    $redirect_url = 'manage_users.php' . (!empty($filter_params) ? '?' . implode('&', $filter_params) : '');
    header('Location: ' . $redirect_url);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['restore_user'])) {
    $user_id = (int)($_POST['user_id'] ?? 0);
    $stmt = $conn->prepare("UPDATE users SET is_archived = 0 WHERE user_id = ?");
    $stmt->bind_param('i', $user_id);
    if ($stmt->execute()) {
        $_SESSION['success_message'] = "User restored successfully!";
    } else {
        $_SESSION['error_message'] = "Failed to restore user.";
    }
    // Preserve filter state in redirect
    $filter_params = [];
    if (!empty($_POST['filter_search'])) $filter_params[] = 'search=' . urlencode($_POST['filter_search']);
    if (!empty($_POST['filter_role'])) $filter_params[] = 'role=' . urlencode($_POST['filter_role']);
    if (!empty($_POST['filter_office'])) $filter_params[] = 'office=' . urlencode($_POST['filter_office']);
    if (!empty($_POST['filter_status'])) $filter_params[] = 'status=' . urlencode($_POST['filter_status']);
    $redirect_url = 'manage_users.php' . (!empty($filter_params) ? '?' . implode('&', $filter_params) : '');
    header('Location: ' . $redirect_url);
    exit;
}

// Handle user update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_user'])) {
    $user_id = (int)($_POST['user_id'] ?? 0);
    $first_name = trim($_POST['first_name'] ?? '');
    $last_name = trim($_POST['last_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $school_id = trim($_POST['school_id'] ?? '');
    $role = trim($_POST['role'] ?? '');
    $consultee_position = trim($_POST['consultee_position'] ?? '');
    $consultee_course = trim($_POST['consultee_course'] ?? '');
    $consultee_year_level = trim($_POST['consultee_year_level'] ?? '');
    $consultee_section = trim($_POST['consultee_section'] ?? '');
    $current_password = trim($_POST['current_password'] ?? '');
    $new_password = trim($_POST['new_password'] ?? '');
    $confirm_new_password = trim($_POST['confirm_new_password'] ?? '');
    $service_offers = $_POST['service_offers'] ?? [];

    if (!is_array($service_offers)) {
        $service_offers = [];
    }
    $service_offers = array_values(array_filter(array_map('trim', $service_offers), static function ($value) {
        return $value !== '';
    }));

    $updateQuery = "UPDATE users SET first_name = ?, last_name = ?, email = ?, school_id = ?, role = ? WHERE user_id = ?";
    $stmt = $conn->prepare($updateQuery);
    if (!$stmt) {
        $_SESSION['error_message'] = "Failed to update user.";
        header('Location: manage_users.php');
        exit;
    }
    $stmt->bind_param("sssssi", $first_name, $last_name, $email, $school_id, $role, $user_id);

    // For consultants, fetch old services before updating
    $old_services = [];
    $services_changed = false;
    if ($role === 'consultant') {
        $getOldServices = $conn->prepare("SELECT GROUP_CONCAT(s.offer_name ORDER BY s.offer_name SEPARATOR '||') AS service_list FROM consultant_services cs JOIN services s ON s.offer_id = cs.offer_id WHERE cs.consultant_id = ?");
        if ($getOldServices) {
            $getOldServices->bind_param('i', $user_id);
            $getOldServices->execute();
            $oldResult = $getOldServices->get_result();
            if ($oldResult && ($oldRow = $oldResult->fetch_assoc())) {
                $old_services = !empty($oldRow['service_list']) ? explode('||', $oldRow['service_list']) : [];
            }
            $getOldServices->close();
        }
        // Check if services changed
        $services_changed = (count($old_services) !== count($service_offers)) ||
                           (count(array_diff($old_services, $service_offers)) > 0) ||
                           (count(array_diff($service_offers, $old_services)) > 0);
    }

    try {
        $password_changed = false;
        $conn->begin_transaction();

        if (!$stmt->execute()) {
            throw new Exception('Failed to update user.');
        }

        if ($role === 'consultant') {
            $deleteLinks = $conn->prepare("DELETE FROM consultant_services WHERE consultant_id = ?");
            if (!$deleteLinks) {
                throw new Exception('Failed to update consultant services.');
            }
            $deleteLinks->bind_param('i', $user_id);
            if (!$deleteLinks->execute()) {
                $deleteLinks->close();
                throw new Exception('Failed to update consultant services.');
            }
            $deleteLinks->close();

            if (!empty($service_offers)) {
                $findService = $conn->prepare("SELECT offer_id FROM services WHERE LOWER(TRIM(offer_name)) = LOWER(TRIM(?)) LIMIT 1");
                $createService = $conn->prepare("INSERT INTO services (offer_name, offer_description) VALUES (?, NULL)");
                $linkService = $conn->prepare("INSERT IGNORE INTO consultant_services (consultant_id, offer_id) VALUES (?, ?)");

                if (!$findService || !$createService || !$linkService) {
                    if ($findService) { $findService->close(); }
                    if ($createService) { $createService->close(); }
                    if ($linkService) { $linkService->close(); }
                    throw new Exception('Failed to update consultant services.');
                }

                foreach ($service_offers as $service_name) {
                    $offer_id = 0;

                    $findService->bind_param('s', $service_name);
                    $findService->execute();
                    $serviceResult = $findService->get_result();
                    if ($serviceResult && ($serviceRow = $serviceResult->fetch_assoc())) {
                        $offer_id = (int)$serviceRow['offer_id'];
                    }

                    if ($offer_id <= 0) {
                        $createService->bind_param('s', $service_name);
                        if (!$createService->execute()) {
                            throw new Exception('Failed to create consultant service offer.');
                        }
                        $offer_id = (int)$conn->insert_id;
                    }

                    if ($offer_id > 0) {
                        $linkService->bind_param('ii', $user_id, $offer_id);
                        if (!$linkService->execute()) {
                            throw new Exception('Failed to link consultant service offer.');
                        }
                    }
                }

                $findService->close();
                $createService->close();
                $linkService->close();
            }
        } elseif ($role === 'consultee') {
            $allowed_consultee_positions = ['Student', 'Student Organization Officer'];
            if ($consultee_position !== '' && !in_array($consultee_position, $allowed_consultee_positions, true)) {
                throw new Exception('Invalid consultee position selected.');
            }

            $upsertConsultee = $conn->prepare("INSERT INTO consultees (consultee_id, position, course, year_level, section) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE position = VALUES(position), course = VALUES(course), year_level = VALUES(year_level), section = VALUES(section)");
            if (!$upsertConsultee) {
                throw new Exception('Failed to update consultee information.');
            }
            $upsertConsultee->bind_param('issss', $user_id, $consultee_position, $consultee_course, $consultee_year_level, $consultee_section);
            if (!$upsertConsultee->execute()) {
                $upsertConsultee->close();
                throw new Exception('Failed to update consultee information.');
            }
            $upsertConsultee->close();
        }

        if ($role === 'admin') {
            $attempt_change = ($current_password !== '' || $new_password !== '' || $confirm_new_password !== '');

            if ($attempt_change) {
                if ($current_password === '' || $new_password === '' || $confirm_new_password === '') {
                    throw new Exception('Please fill in current password, new password, and confirm new password.');
                }
                if ($new_password !== $confirm_new_password) {
                    throw new Exception('New password and confirmation do not match.');
                }
                if (strlen($new_password) < 8) {
                    throw new Exception('Password must be at least 8 characters.');
                }
                if (!preg_match('/[A-Z]/', $new_password)) {
                    throw new Exception('Password must include at least one uppercase letter.');
                }
                if (!preg_match('/[a-z]/', $new_password)) {
                    throw new Exception('Password must include at least one lowercase letter.');
                }
                if (!preg_match('/[0-9]/', $new_password)) {
                    throw new Exception('Password must include at least one number.');
                }

                $storedPasswordStmt = $conn->prepare("SELECT password FROM users WHERE user_id = ? LIMIT 1");
                if (!$storedPasswordStmt) {
                    throw new Exception('Failed to verify current password.');
                }
                $storedPasswordStmt->bind_param('i', $user_id);
                $storedPasswordStmt->execute();
                $storedPasswordResult = $storedPasswordStmt->get_result();
                $storedPasswordRow = $storedPasswordResult ? $storedPasswordResult->fetch_assoc() : null;
                $storedPasswordStmt->close();

                if (!$storedPasswordRow) {
                    throw new Exception('User account not found for password change.');
                }

                $storedPassword = trim((string)($storedPasswordRow['password'] ?? ''));
                $currentValid = false;

                if ($storedPassword !== '' && password_verify($current_password, $storedPassword)) {
                    $currentValid = true;
                } else {
                    // Legacy support for older records still using weak hashes or plaintext.
                    $lowStored = strtolower($storedPassword);
                    if ($lowStored !== '' && ctype_xdigit($lowStored) && strlen($lowStored) === 32 && md5($current_password) === $lowStored) {
                        $currentValid = true;
                    } elseif ($lowStored !== '' && ctype_xdigit($lowStored) && strlen($lowStored) === 40 && sha1($current_password) === $lowStored) {
                        $currentValid = true;
                    } elseif ($current_password === $storedPassword) {
                        $currentValid = true;
                    }
                }

                if (!$currentValid) {
                    throw new Exception('Incorrect current password.');
                }

                if (($storedPassword !== '' && password_verify($new_password, $storedPassword)) || $new_password === $current_password) {
                    throw new Exception('New password must be different from current password.');
                }

                $newPasswordHash = password_hash($new_password, PASSWORD_DEFAULT);
                if (!$newPasswordHash) {
                    throw new Exception('Failed to secure new password.');
                }

                $updatePasswordStmt = $conn->prepare("UPDATE users SET password = ? WHERE user_id = ?");
                if (!$updatePasswordStmt) {
                    throw new Exception('Failed to update password.');
                }
                $updatePasswordStmt->bind_param('si', $newPasswordHash, $user_id);
                if (!$updatePasswordStmt->execute()) {
                    $updatePasswordStmt->close();
                    throw new Exception('Failed to update password.');
                }
                $updatePasswordStmt->close();
                $password_changed = true;
            }
        }

        $conn->commit();
        $_SESSION['success_message'] = $password_changed
            ? "User and password updated successfully!"
            : "User updated successfully!";

        // Preserve filter state in redirect
        $filter_params = [];
        if (!empty($_POST['filter_search'])) $filter_params[] = 'search=' . urlencode($_POST['filter_search']);
        if (!empty($_POST['filter_role'])) $filter_params[] = 'role=' . urlencode($_POST['filter_role']);
        if (!empty($_POST['filter_office'])) $filter_params[] = 'office=' . urlencode($_POST['filter_office']);
        if (!empty($_POST['filter_status'])) $filter_params[] = 'status=' . urlencode($_POST['filter_status']);
        $redirect_url = 'manage_users.php' . (!empty($filter_params) ? '?' . implode('&', $filter_params) : '');
        $store_redirect_url = $redirect_url; // Store for after email sending

        // Send email notification if consultant services changed
        if ($role === 'consultant' && $services_changed && $mailer_available) {
            $old_service_text = !empty($old_services) ? implode(', ', $old_services) : 'No services assigned';
            $new_service_text = !empty($service_offers) ? implode(', ', $service_offers) : 'No services assigned';

            $subject = 'Your Service Assignment Has Been Updated';
            $body_html = "<p>Dear " . htmlspecialchars($first_name . ' ' . $last_name) . ",</p>";
            $body_html .= "<p>This is to notify you that your service assignment has been updated by an administrator.</p>";
            $body_html .= "<p><strong>Previous Services:</strong><br>" . htmlspecialchars($old_service_text) . "</p>";
            $body_html .= "<p><strong>New Services:</strong><br>" . htmlspecialchars($new_service_text) . "</p>";
            $body_html .= "<p>If you have any questions about your new service assignment, please contact the administration.</p>";
            $body_html .= "<p>Best regards,<br>BPC LINK Team</p>";

            $body_text = "Dear " . $first_name . ' ' . $last_name . ",\n\n";
            $body_text .= "This is to notify you that your service assignment has been updated by an administrator.\n\n";
            $body_text .= "Previous Services:\n" . $old_service_text . "\n\n";
            $body_text .= "New Services:\n" . $new_service_text . "\n\n";
            $body_text .= "If you have any questions about your new service assignment, please contact the administration.\n\n";
            $body_text .= "Best regards,\nBPC LINK Team";

            try {
                sendVerificationEmail($email, $subject, $body_html, $body_text);
            } catch (Throwable $e) {
                error_log('Failed to send service update email to ' . $email . ': ' . $e->getMessage());
            }
        }
    } catch (Exception $e) {
        $conn->rollback();
        $_SESSION['error_message'] = $e->getMessage();
    }
    $stmt->close();

    // Preserve filter state in redirect with error case
    if (!isset($store_redirect_url)) {
        $filter_params = [];
        if (!empty($_POST['filter_search'])) $filter_params[] = 'search=' . urlencode($_POST['filter_search']);
        if (!empty($_POST['filter_role'])) $filter_params[] = 'role=' . urlencode($_POST['filter_role']);
        if (!empty($_POST['filter_office'])) $filter_params[] = 'office=' . urlencode($_POST['filter_office']);
        if (!empty($_POST['filter_status'])) $filter_params[] = 'status=' . urlencode($_POST['filter_status']);
        $store_redirect_url = 'manage_users.php' . (!empty($filter_params) ? '?' . implode('&', $filter_params) : '');
    }
    header('Location: ' . $store_redirect_url);
    exit;
}

$search = isset($_GET['search']) ? $_GET['search'] : '';
$role = isset($_GET['role']) ? $_GET['role'] : '';
$status = isset($_GET['status']) ? $_GET['status'] : 'active';
$office = isset($_GET['office']) ? $_GET['office'] : '';

$valid_roles = ['consultee', 'consultant', 'admin'];
if (!in_array($role, $valid_roles, true)) {
    $role = '';
}

$valid_statuses = ['active', 'archived'];
if (!in_array($status, $valid_statuses, true)) {
    $status = 'active';
}

// Validate office ID
if ($office !== '') {
    $office = (int)$office;
    $officeCheck = $conn->prepare("SELECT office_id FROM offices WHERE office_id = ? LIMIT 1");
    if ($officeCheck) {
        $officeCheck->bind_param('i', $office);
        $officeCheck->execute();
        $officeCheck->store_result();
        if ($officeCheck->num_rows === 0) {
            $office = '';
        }
        $officeCheck->close();
    }
}

// Fetch all offices for filter dropdown
$offices = [];
$officesQuery = $conn->prepare("SELECT office_id, office_name FROM offices ORDER BY office_name");
if ($officesQuery) {
    $officesQuery->execute();
    $officesResult = $officesQuery->get_result();
    while ($officeRow = $officesResult->fetch_assoc()) {
        $offices[] = $officeRow;
    }
    $officesQuery->close();
}

$search_term = "%" . $search . "%";

$usersQuery = "SELECT u.user_id, u.first_name, u.last_name, u.email, u.role, u.school_id, u.is_archived,
                      COALESCE(ct.position, '') AS consultee_position,
                      COALESCE(ct.year_level, '') AS consultee_year_level,
                      COALESCE(ct.section, '') AS consultee_section,
                      COALESCE(ct.course, '') AS consultee_course,
                      COALESCE(c.office_id, 0) AS consultant_office_id,
                      COALESCE(o.office_name, '') AS office_name,
                      COALESCE((
                          SELECT GROUP_CONCAT(s.offer_name ORDER BY s.offer_name SEPARATOR '||')
                          FROM consultant_services cs
                          JOIN services s ON s.offer_id = cs.offer_id
                          WHERE cs.consultant_id = u.user_id
                      ), '') AS service_offers
               FROM users u
               LEFT JOIN consultants c ON c.consultant_id = u.user_id
               LEFT JOIN consultees ct ON ct.consultee_id = u.user_id
               LEFT JOIN offices o ON o.office_id = c.office_id
               WHERE (u.first_name LIKE ? OR u.last_name LIKE ? OR u.email LIKE ? OR u.school_id LIKE ?)";


$params = [$search_term, $search_term, $search_term, $search_term];
$types = "ssss";

if ($role !== '') {
    $usersQuery .= " AND u.role = ?";
    $params[] = $role;
    $types .= "s";
}

if ($office !== '') {
    $usersQuery .= " AND c.office_id = ?";
    $params[] = $office;
    $types .= "i";
}

if ($status === 'active') {
    $usersQuery .= " AND (u.is_archived IS NULL OR u.is_archived = 0)";
} elseif ($status === 'archived') {
    $usersQuery .= " AND u.is_archived = 1";
}

$usersQuery .= " ORDER BY last_name, first_name";

$stmt = $conn->prepare($usersQuery);
$bind_params = [];
$bind_params[] = $types;
foreach ($params as $key => $value) {
    $bind_params[] = &$params[$key];
}
call_user_func_array([$stmt, 'bind_param'], $bind_params);
$stmt->execute();
$usersResult = $stmt->get_result();

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Users</title>
    <link rel="stylesheet" href="../style/navbar.css" />
    <link rel="stylesheet" href="../style/admin_dash.css" />
    <link rel="stylesheet" href="../style/footer.css" />
    <link rel="stylesheet" href="../style/manage_users.css" />
    <link rel="stylesheet" href="../style/loader.css" />
    <style>
    /* Edit User Modal - Floating card (guaranteed to load) */
    #editModal.modal { display: none; position: fixed; inset: 0; z-index: 9999; align-items: center; justify-content: center; padding: 24px;
        background: rgba(0,0,0,0.1);
        backdrop-filter: blur(8px); -webkit-backdrop-filter: blur(8px);
    }
    #editModal.modal.open { display: flex !important; }
    #editModal .modal-box { background: #fff; padding: 0; border-radius: 16px; width: 90%; max-width: 520px;
        box-shadow: 0 20px 60px rgba(0,0,0,0.12); border: 1px solid rgba(255,255,255,0.9);
        max-height: 90vh; display: flex; flex-direction: column; overflow: hidden;
    }
    #editModal .modal-header { display: flex; justify-content: space-between; align-items: center; padding: 28px 28px 0; }
    #editModal .modal-header h2 { margin: 0; color: #2d3748; font-size: 1.5rem; font-weight: 700; text-align: center; flex: 1; }
    #editModal .modal-close { background: transparent; border: none; font-size: 24px; cursor: pointer; color: #718096; padding: 0; width: 32px; height: 32px; }
    #editModal .modal-close:hover { color: #2d3748; }
    #editModal .edit-form { padding: 28px 32px 32px; overflow-y: auto; }
    #editModal .form-row { display: flex; gap: 16px; }
    #editModal .form-row .form-group { flex: 1; }
    #editModal .form-group { margin-bottom: 20px; }
    #editModal .form-group label { display: block; font-weight: 600; margin-bottom: 8px; font-size: 0.75rem; letter-spacing: 0.5px; color: #4a5568; text-transform: uppercase; }
    #editModal .form-group label .required { color: #e53e3e; }
    #editModal .form-group input, #editModal .form-group select { width: 100%; padding: 12px 14px; border: 1px solid #e2e8f0; border-radius: 10px; font-size: 0.95rem; box-sizing: border-box; background: #fff; color: #2d3748; }
    #editModal .form-group input:focus, #editModal .form-group select:focus { outline: none; border-color: #a78bfa; }
    #editModal .form-group input[readonly] { background-color: #f3f4f6; color: #6b7280; cursor: not-allowed; border-color: #e5e7eb; }
    #editModal .form-group input[readonly]:focus { border-color: #e5e7eb; }
    #editModal .form-group select[disabled] { background-color: #f3f4f6; color: #6b7280; cursor: not-allowed; border-color: #e5e7eb; }
    #editModal .form-group select[disabled]:focus { border-color: #e5e7eb; }
    #editModal .form-group select { appearance: none; -webkit-appearance: none; padding-right: 36px;
        background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 20 20'%3E%3Cpath d='M5 7.5L10 12.5L15 7.5' stroke='%236B7280' stroke-width='2' stroke-linecap='round'/%3E%3C/svg%3E");
        background-repeat: no-repeat; background-position: right 12px center;
    }
    #editModal .form-actions { display: flex; gap: 12px; margin-top: 28px; justify-content: center; flex-wrap: wrap; }
    #editModal .btn-save { display: inline-flex; align-items: center; gap: 8px; padding: 12px 28px; border: none; border-radius: 10px; font-weight: 600; cursor: pointer; background: #1f2c6c; color: #fff; }
    #editModal .btn-save:hover { background: #2e3e8d; }
    #editModal .btn-save::after { content: " →"; }
    #editModal .btn-cancel { padding: 12px 24px; border: 1px solid #e2e8f0; border-radius: 10px; font-weight: 600; cursor: pointer; background: transparent; color: #4a5568; }
    #editModal .btn-cancel:hover { background: #f7fafc; }
    #editModal .service-offer-row { display: flex; gap: 8px; margin-bottom: 10px; }
    #editModal .service-offer-row input { flex: 1; }
    #editModal .service-offer-row .remove-service { border: 1px solid #e2e8f0; background: #fff; color: #4a5568; border-radius: 8px; padding: 0 10px; cursor: pointer; }
    #editModal .btn-add-service { border: 1px dashed #cbd5e0; background: transparent; color: #4a5568; border-radius: 8px; padding: 8px 12px; cursor: pointer; }
    @media (max-width: 600px) { #editModal .form-row { flex-direction: column; } }

    /* Roles filter dropdown - pill design (same as first reference) */
    #userRoleFilter {
        padding: 12px 16px; padding-right: 40px;
        border: 1px solid #d1d5db; border-radius: 12px;
        width: 180px; height: 44px; box-sizing: border-box;
        font-family: "Lexend", sans-serif; font-size: 0.95rem; font-weight: 500;
        background-color: #ffffff; color: #1f2937;
        appearance: none; -webkit-appearance: none; -moz-appearance: none;
        background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 20 20' fill='none'%3E%3Cpath d='M5 7.5L10 12.5L15 7.5' stroke='%231f2937' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E");
        background-repeat: no-repeat; background-position: right 14px center; background-clip: padding-box;
    }
    #userRoleFilter:focus { outline: none; border-color: #a78bfa; }

    #userStatusFilter {
        padding: 12px 16px; padding-right: 40px;
        border: 1px solid #d1d5db; border-radius: 12px;
        width: 160px; height: 44px; box-sizing: border-box;
        font-family: "Lexend", sans-serif; font-size: 0.95rem; font-weight: 500;
        background-color: #ffffff; color: #1f2937;
        appearance: none; -webkit-appearance: none; -moz-appearance: none;
        background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 20 20' fill='none'%3E%3Cpath d='M5 7.5L10 12.5L15 7.5' stroke='%231f2937' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E");
        background-repeat: no-repeat; background-position: right 14px center; background-clip: padding-box;
    }
    #userStatusFilter:focus { outline: none; border-color: #a78bfa; }

    #userOfficeFilter {
        padding: 12px 16px; padding-right: 40px;
        border: 1px solid #d1d5db; border-radius: 12px;
        width: 200px; height: 44px; box-sizing: border-box;
        font-family: "Lexend", sans-serif; font-size: 0.95rem; font-weight: 500;
        background-color: #ffffff; color: #1f2937;
        appearance: none; -webkit-appearance: none; -moz-appearance: none;
        background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 20 20' fill='none'%3E%3Cpath d='M5 7.5L10 12.5L15 7.5' stroke='%231f2937' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E");
        background-repeat: no-repeat; background-position: right 14px center; background-clip: padding-box;
    }
    #userOfficeFilter:focus { outline: none; border-color: #a78bfa; }

    /* Search input - white, rounded, subtle shadow (match reference) */
    #userSearchInput {
        padding: 12px 16px; border: 1px solid #e5e7eb; border-radius: 12px;
        width: 260px; height: 44px; box-sizing: border-box;
        font-family: "Lexend", sans-serif; font-size: 0.95rem;
        background-color: #ffffff; color: #1f2937;
        box-shadow: 0 1px 2px rgba(0,0,0,0.04);
    }
    #userSearchInput::placeholder { color: #6b7280; }
    #userSearchInput:focus { outline: none; border-color: #a78bfa; box-shadow: 0 1px 2px rgba(0,0,0,0.04), 0 0 0 3px rgba(167,139,250,0.2); }

    /* Active filter highlight */
    .filter-active {
        border-color: #7886c7 !important;
        background-color: #eef2ff !important;
        box-shadow: 0 0 0 3px rgba(120, 134, 199, 0.2);
    }

    /* Alert messages - success and error */
    .alert {
        padding: 16px 20px; margin-bottom: 24px; border-radius: 12px;
        font-size: 0.95rem; font-weight: 500;
        border: 1px solid; display: flex; align-items: center; gap: 12px;
        animation: slideDown 0.3s ease-out;
    }
    @keyframes slideDown {
        from { opacity: 0; transform: translateY(-12px); }
        to { opacity: 1; transform: translateY(0); }
    }
    .alert-success {
        background-color: #ecfdf5; border-color: #a7f3d0; color: #065f46;
    }
    .alert-success::before {
        content: "✓"; font-weight: 700; font-size: 1.1rem;
    }
    .alert-error {
        background-color: #fef2f2; border-color: #fecaca; color: #7f1d1d;
    }
    .alert-error::before {
        content: "✕"; font-weight: 700; font-size: 1.1rem;
    }

    /* Service autocomplete dropdown */
    .service-offer-wrapper { position: relative; flex: 1; }
    .service-offer-wrapper input {
        width: 100%;
    }
    .service-suggestions-dropdown {
        display: none; position: absolute; top: 100%; left: 0; right: 0; z-index: 1000;
        background: #fff; border: 1px solid #e2e8f0; border-radius: 8px; margin-top: 4px;
        max-height: 200px; overflow-y: auto; box-shadow: 0 4px 12px rgba(0,0,0,0.1);
    }
    .service-suggestions-dropdown.show { display: block; }
    .service-suggestions-dropdown .suggestion-item {
        padding: 10px 12px; cursor: pointer; font-size: 0.9rem; color: #2d3748;
        border-bottom: 1px solid #f0f0f0; transition: all 0.15s ease;
    }
    .service-suggestions-dropdown .suggestion-item:last-child { border-bottom: none; }
    .service-suggestions-dropdown .suggestion-item:hover:not(.disabled) {
        background-color: #f7fafc; color: #1f2937; font-weight: 500;
    }
    .service-suggestions-dropdown .suggestion-item.disabled {
        color: #d1d5db; cursor: not-allowed; background-color: #fafbfc;
    }
    .service-suggestions-dropdown .suggestion-item.disabled:hover {
        background-color: #fafbfc; cursor: not-allowed;
    }
    .service-suggestions-dropdown .suggestion-item.no-match {
        padding: 10px 12px; text-align: center; color: #9ca3af; font-style: italic;
        cursor: default;
    }
    .service-suggestions-dropdown .suggestion-item.no-match:hover {
        background-color: transparent; cursor: default; font-weight: normal;
    }
    </style>
</head>
<body>
    <?php require_once __DIR__ . '/../includes/loader.php'; ?>
    <?php require_once __DIR__ . '/../includes/admin_nav.php'; ?>

    <main class="container dashboard-container">
        <div class="dashboard-header-section">
            <h1 class="dashboard-main-title">Manage Users</h1>
        </div>

        <?php if (isset($_SESSION['success_message'])): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($_SESSION['success_message']); unset($_SESSION['success_message']); ?></div>
        <?php endif; ?>
        <?php if (isset($_SESSION['error_message'])): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($_SESSION['error_message']); unset($_SESSION['error_message']); ?></div>
        <?php endif; ?>

        <div class="user-management-header">
            <a href="add_user.php" class="add-user-btn">Add New User</a>
            <form action="manage_users.php" method="GET" class="search-form" id="userSearchForm">
                <input type="text" name="search" id="userSearchInput" placeholder="Search by name, email, or ID" value="<?php echo htmlspecialchars($search); ?>" class="<?php echo $search !== '' ? 'filter-active' : ''; ?>">
                <select name="role" id="userRoleFilter" aria-label="Filter by role" class="<?php echo $role !== '' ? 'filter-active' : ''; ?>">
                    <option value="">All (Roles)</option>
                    <option value="consultee" <?php echo $role === 'consultee' ? 'selected' : ''; ?>>Consultee</option>
                    <option value="consultant" <?php echo $role === 'consultant' ? 'selected' : ''; ?>>Consultant</option>
                    <option value="admin" <?php echo $role === 'admin' ? 'selected' : ''; ?>>Admin</option>
                </select>
                <select name="office" id="userOfficeFilter" aria-label="Filter by office" class="<?php echo $office !== '' ? 'filter-active' : ''; ?>">
                    <option value="">All (Offices)</option>
                    <?php foreach ($offices as $officeOption): ?>
                        <option value="<?php echo (int)$officeOption['office_id']; ?>" <?php echo (int)$office === (int)$officeOption['office_id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($officeOption['office_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <select name="status" id="userStatusFilter" aria-label="Filter by status" class="<?php echo $status !== 'active' ? 'filter-active' : ''; ?>">
                    <option value="active" <?php echo $status === 'active' ? 'selected' : ''; ?>>Active</option>
                    <option value="archived" <?php echo $status === 'archived' ? 'selected' : ''; ?>>Archived</option>
                </select>
            </form>
        </div>

        <table class="user-table">
            <thead>
                <tr>
                    <th>Name</th>
                    <th>School ID</th>
                    <th>Email</th>
                    <th>Role</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($usersResult->num_rows > 0): ?>
                    <?php while($row = $usersResult->fetch_assoc()): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($row['first_name'] . ' ' . $row['last_name']); ?></td>
                            <td><?php echo htmlspecialchars($row['school_id']); ?></td>
                            <td><?php echo htmlspecialchars($row['email']); ?></td>
                            <td><?php echo htmlspecialchars(ucfirst($row['role'])); ?></td>
                            <td><?php echo !empty($row['is_archived']) ? 'Archived' : 'Active'; ?></td>
                            <td class="actions">
                                <a href="#" class="edit-link" role="button" data-user-id="<?php echo (int) $row['user_id']; ?>"
                                    data-first-name="<?php echo htmlspecialchars($row['first_name'], ENT_QUOTES); ?>"
                                    data-last-name="<?php echo htmlspecialchars($row['last_name'], ENT_QUOTES); ?>"
                                    data-email="<?php echo htmlspecialchars($row['email'], ENT_QUOTES); ?>"
                                    data-school-id="<?php echo htmlspecialchars($row['school_id'], ENT_QUOTES); ?>"
                                    data-role="<?php echo htmlspecialchars($row['role'], ENT_QUOTES); ?>"
                                    data-office-id="<?php echo (int)($row['consultant_office_id'] ?? 0); ?>"
                                    data-office-name="<?php echo htmlspecialchars((string)($row['office_name'] ?? ''), ENT_QUOTES); ?>"
                                    data-position="<?php echo htmlspecialchars((string)($row['consultee_position'] ?? ''), ENT_QUOTES); ?>"
                                    data-year-level="<?php echo htmlspecialchars((string)($row['consultee_year_level'] ?? ''), ENT_QUOTES); ?>"
                                    data-section="<?php echo htmlspecialchars((string)($row['consultee_section'] ?? ''), ENT_QUOTES); ?>"
                                    data-course="<?php echo htmlspecialchars((string)($row['consultee_course'] ?? ''), ENT_QUOTES); ?>"
                                    data-services="<?php echo htmlspecialchars((string)($row['service_offers'] ?? ''), ENT_QUOTES); ?>">Edit</a>
                                <?php if (!empty($row['is_archived'])): ?>
                                    <form method="POST" action="manage_users.php" style="display:inline" onsubmit="return confirm('Restore this user?');">
                                        <input type="hidden" name="restore_user" value="1">
                                        <input type="hidden" name="user_id" value="<?php echo (int)$row['user_id']; ?>">
                                        <input type="hidden" name="filter_search" value="<?php echo htmlspecialchars($search); ?>">
                                        <input type="hidden" name="filter_role" value="<?php echo htmlspecialchars($role); ?>">
                                        <input type="hidden" name="filter_office" value="<?php echo htmlspecialchars($office); ?>">
                                        <input type="hidden" name="filter_status" value="<?php echo htmlspecialchars($status); ?>">
                                        <button type="submit" class="delete" style="background:none;border:none;padding:0;cursor:pointer;">Restore</button>
                                    </form>
                                <?php else: ?>
                                    <form method="POST" action="manage_users.php" style="display:inline" onsubmit="return confirm('Archive this user?');">
                                        <input type="hidden" name="archive_user" value="1">
                                        <input type="hidden" name="user_id" value="<?php echo (int)$row['user_id']; ?>">
                                        <input type="hidden" name="filter_search" value="<?php echo htmlspecialchars($search); ?>">
                                        <input type="hidden" name="filter_role" value="<?php echo htmlspecialchars($role); ?>">
                                        <input type="hidden" name="filter_office" value="<?php echo htmlspecialchars($office); ?>">
                                        <input type="hidden" name="filter_status" value="<?php echo htmlspecialchars($status); ?>">
                                        <button type="submit" class="delete" style="background:none;border:none;padding:0;cursor:pointer;">Archive</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="6">No users found.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </main>

    <!-- Edit User Modal -->
    <div id="editModal" class="modal">
        <div class="modal-box">
            <div class="modal-header">
                <h2>Edit User</h2>
                <button type="button" class="modal-close" onclick="closeEditModal()" aria-label="Close">&times;</button>
            </div>
            <form method="POST" action="manage_users.php" class="edit-form">
                <input type="hidden" name="update_user" value="1">
                <input type="hidden" name="user_id" id="edit_user_id">
                <input type="hidden" name="filter_search" value="<?php echo htmlspecialchars($search); ?>">
                <input type="hidden" name="filter_role" value="<?php echo htmlspecialchars($role); ?>">
                <input type="hidden" name="filter_office" value="<?php echo htmlspecialchars($office); ?>">
                <input type="hidden" name="filter_status" value="<?php echo htmlspecialchars($status); ?>">
                <div class="form-row">
                    <div class="form-group">
                        <label for="edit_first_name">First name <span class="required">*</span></label>
                        <input type="text" name="first_name" id="edit_first_name" placeholder="First name" required>
                    </div>
                    <div class="form-group">
                        <label for="edit_last_name">Last name <span class="required">*</span></label>
                        <input type="text" name="last_name" id="edit_last_name" placeholder="Last name" required>
                    </div>
                </div>
                <div class="form-group">
                    <label for="edit_email">Email address <span class="required">*</span></label>
                    <input type="email" name="email" id="edit_email" placeholder="Eg. example@email.com" required>
                </div>
                <div class="form-group">
                    <label for="edit_school_id">School ID <span class="required">*</span></label>
                    <input type="text" name="school_id" id="edit_school_id" placeholder="Eg. 2024-12345" required>
                </div>
                <div class="form-group">
                    <label for="edit_role">Role</label>
                    <select name="_role_display" id="edit_role" disabled>
                        <option value="consultee">Consultee</option>
                        <option value="consultant">Consultant</option>
                        <option value="admin">Admin</option>
                    </select>
                    <input type="hidden" name="role" id="edit_role_hidden">
                </div>
                <div class="form-group" id="consultant_office_group" style="display:none;">
                    <label for="edit_consultant_office">Office</label>
                    <input type="text" id="edit_consultant_office" readonly>
                </div>
                <div class="form-group" id="consultee_position_group" style="display:none;">
                    <label for="edit_consultee_position">Position</label>
                    <select name="consultee_position" id="edit_consultee_position">
                        <option value="">Select Position</option>
                        <option value="Student">Student</option>
                        <option value="Student Organization Officer">Student Organization Officer</option>
                    </select>
                </div>
                <div class="form-group" id="consultee_course_group" style="display:none;">
                    <label for="edit_consultee_course">Course</label>
                    <input type="text" name="consultee_course" id="edit_consultee_course" placeholder="E.g. BSAIS, BSIS">
                </div>
                <div class="form-row" id="consultee_level_section_row" style="display:none;">
                    <div class="form-group">
                        <label for="edit_consultee_year_level">Year Level</label>
                        <select name="consultee_year_level" id="edit_consultee_year_level">
                            <option value="">Select Year</option>
                            <option value="1">1st Year</option>
                            <option value="2">2nd Year</option>
                            <option value="3">3rd Year</option>
                            <option value="4">4th Year</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="edit_consultee_section">Section</label>
                        <input type="text" name="consultee_section" id="edit_consultee_section" placeholder="E.g. A, B">
                    </div>
                </div>
                <div class="form-group" id="consultant_services_group" style="display:none;">
                    <label>Service Offers</label>
                    <div id="service_offers_container"></div>
                    <button type="button" class="btn-add-service" id="add_service_offer_btn">+ Add Service</button>
                </div>
                <div id="admin_password_group" style="display:none; margin-top: 8px; border-top: 1px solid #e5e7eb; padding-top: 18px;">
                    <div class="form-group" style="margin-bottom: 10px;">
                        <label style="text-transform:none; font-size:0.9rem; letter-spacing:0;">Change Password (Optional)</label>
                        <small style="color:#6b7280; display:block;">For admin account updates, verify current password before entering a new one.</small>
                    </div>
                    <div class="form-group">
                        <label for="edit_current_password">Current Password</label>
                        <input type="password" name="current_password" id="edit_current_password" placeholder="Type current password" autocomplete="current-password">
                    </div>
                    <div class="form-group">
                        <label for="edit_new_password">New Password</label>
                        <input type="password" name="new_password" id="edit_new_password" placeholder="At least 8 chars, upper/lowercase and number" autocomplete="new-password">
                    </div>
                    <div class="form-group">
                        <label for="edit_confirm_new_password">Confirm New Password</label>
                        <input type="password" name="confirm_new_password" id="edit_confirm_new_password" placeholder="Retype new password" autocomplete="new-password">
                    </div>
                </div>
                <div class="form-actions">
                    <button type="submit" class="btn-save">Save Changes</button>
                    <button type="button" class="btn-cancel" onclick="closeEditModal()">Cancel</button>
                </div>
            </form>
        </div>
    </div>

    <footer>
        <div class="footer-content">
            <p>© 2025 BPC LINK | Online Appointment Management System</p>
            <p>Developed by BS Information Systems Students - Bulacan Polytechnic College</p>
        </div>
    </footer>
    <script>
        (function () {
            var form = document.getElementById('userSearchForm');
            var input = document.getElementById('userSearchInput');
            var role = document.getElementById('userRoleFilter');
            var office = document.getElementById('userOfficeFilter');
            var status = document.getElementById('userStatusFilter');
            if (!form || !input || !role || !office || !status) return;

            var debounceTimer = null;
            var submitForm = function () {
                if (debounceTimer) {
                    clearTimeout(debounceTimer);
                }
                debounceTimer = setTimeout(function () {
                    form.submit();
                }, 300);
            };

            input.addEventListener('input', submitForm);
            role.addEventListener('change', function () {
                form.submit();
            });
            office.addEventListener('change', function () {
                form.submit();
            });
            status.addEventListener('change', function () {
                form.submit();
            });
        })();

        // Modal functions
        var currentConsultantOfficeId = 0;
        var currentConsultantId = 0;
        var officeServiceList = [];
        var activeDropdownInput = null;

        function fetchOfficeServiceSuggestions(officeId, excludeConsultantId) {
            var normalizedOfficeId = parseInt(officeId, 10) || 0;
            var normalizedConsultantId = parseInt(excludeConsultantId, 10) || 0;

            if (normalizedOfficeId <= 0) {
                officeServiceList = [];
                return;
            }

            var requestUrl = 'get_office_services.php?office_id=' + encodeURIComponent(String(normalizedOfficeId)) +
                '&exclude_consultant_id=' + encodeURIComponent(String(normalizedConsultantId));

            fetch(requestUrl)
                .then(function (response) {
                    if (!response.ok) {
                        throw new Error('Failed to load office services');
                    }
                    return response.json();
                })
                .then(function (services) {
                    officeServiceList = Array.isArray(services)
                        ? services.map(function (item) {
                            return item && item.offer_name ? String(item.offer_name).trim() : '';
                        }).filter(function (name) {
                            return name.length > 0;
                        })
                        : [];
                })
                .catch(function () {
                    officeServiceList = [];
                });
        }

        function showServiceDropdown(inputEl) {
            if (!inputEl) return;

            var wrapper = inputEl.closest('.service-offer-wrapper');
            if (!wrapper) return;

            var dropdown = wrapper.querySelector('.service-suggestions-dropdown');
            if (!dropdown) {
                dropdown = document.createElement('div');
                dropdown.className = 'service-suggestions-dropdown';
                wrapper.appendChild(dropdown);
            }

            // Collect all currently entered service values (excluding current input)
            var enteredServices = {};
            var allInputs = document.querySelectorAll('.service-offer-row input[name="service_offers[]"]');
            allInputs.forEach(function (input) {
                if (input !== inputEl) {
                    var val = (input.value || '').trim().toLowerCase();
                    if (val) enteredServices[val] = true;
                }
            });

            var filterText = (inputEl.value || '').trim().toLowerCase();
            var filtered = officeServiceList.filter(function (item) {
                return item.toLowerCase().indexOf(filterText) !== -1;
            });

            dropdown.innerHTML = '';

            if (filtered.length === 0 && officeServiceList.length === 0) {
                var noMatch = document.createElement('div');
                noMatch.className = 'suggestion-item no-match';
                noMatch.textContent = 'No services available';
                dropdown.appendChild(noMatch);
            } else if (filtered.length === 0) {
                var noMatch = document.createElement('div');
                noMatch.className = 'suggestion-item no-match';
                noMatch.textContent = 'No matching services';
                dropdown.appendChild(noMatch);
            } else {
                filtered.forEach(function (service) {
                    var item = document.createElement('div');
                    var isAlreadySelected = enteredServices[service.toLowerCase()];
                    item.className = 'suggestion-item' + (isAlreadySelected ? ' disabled' : '');
                    item.textContent = service;
                    if (!isAlreadySelected) {
                        item.addEventListener('click', function () {
                            inputEl.value = service;
                            hideAllDropdowns();
                        });
                    }
                    dropdown.appendChild(item);
                });
            }

            dropdown.classList.add('show');
            activeDropdownInput = inputEl;
        }

        function hideAllDropdowns() {
            var allDropdowns = document.querySelectorAll('.service-suggestions-dropdown');
            allDropdowns.forEach(function (dropdown) {
                dropdown.classList.remove('show');
            });
            activeDropdownInput = null;
        }

        function createServiceOfferInput(value) {
            var container = document.getElementById('service_offers_container');
            var row = document.createElement('div');
            row.className = 'service-offer-row';

            var wrapper = document.createElement('div');
            wrapper.className = 'service-offer-wrapper';

            var input = document.createElement('input');
            input.type = 'text';
            input.name = 'service_offers[]';
            input.placeholder = 'Service offer';
            input.value = value || '';

            // Make input readonly if it has an existing value
            var hasExistingValue = value && value.trim().length > 0;
            if (hasExistingValue) {
                input.setAttribute('readonly', 'readonly');
            }

            input.addEventListener('focus', function () {
                if (!hasExistingValue) {
                    showServiceDropdown(this);
                }
            });
            input.addEventListener('input', function () {
                if (!hasExistingValue) {
                    showServiceDropdown(this);
                }
            });
            input.addEventListener('blur', function () {
                setTimeout(function () {
                    if (activeDropdownInput === input) {
                        hideAllDropdowns();
                    }
                }, 200);
            });

            var removeBtn = document.createElement('button');
            removeBtn.type = 'button';
            removeBtn.className = 'remove-service';
            removeBtn.textContent = 'Remove';
            removeBtn.addEventListener('click', function () {
                row.remove();
            });

            wrapper.appendChild(input);
            row.appendChild(wrapper);
            row.appendChild(removeBtn);
            container.appendChild(row);
        }

        function toggleConsultantServices(role, serviceOffers, officeId, consultantId, officeName) {
            var group = document.getElementById('consultant_services_group');
            var container = document.getElementById('service_offers_container');
            var officeGroup = document.getElementById('consultant_office_group');
            var officeInput = document.getElementById('edit_consultant_office');
            if (!group || !container) return;

            if (role === 'consultant') {
                currentConsultantOfficeId = parseInt(officeId, 10) || 0;
                currentConsultantId = parseInt(consultantId, 10) || 0;
                group.style.display = 'block';
                if (officeGroup && officeInput) {
                    officeGroup.style.display = 'block';
                    officeInput.value = (officeName || '').trim() !== '' ? officeName : 'No office assigned';
                }
                container.innerHTML = '';

                if (Array.isArray(serviceOffers) && serviceOffers.length > 0) {
                    serviceOffers.forEach(function (serviceName) {
                        createServiceOfferInput(serviceName);
                    });
                } else {
                    createServiceOfferInput('');
                }

                fetchOfficeServiceSuggestions(currentConsultantOfficeId, currentConsultantId);
            } else {
                currentConsultantOfficeId = 0;
                currentConsultantId = 0;
                officeServiceList = [];
                group.style.display = 'none';
                if (officeGroup && officeInput) {
                    officeGroup.style.display = 'none';
                    officeInput.value = '';
                }
                container.innerHTML = '';
                hideAllDropdowns();
            }
        }

        function toggleConsulteePosition(role, position, course, yearLevel, section) {
            var group = document.getElementById('consultee_position_group');
            var courseGroup = document.getElementById('consultee_course_group');
            var levelSectionRow = document.getElementById('consultee_level_section_row');
            var select = document.getElementById('edit_consultee_position');
            var courseInput = document.getElementById('edit_consultee_course');
            var yearLevelSelect = document.getElementById('edit_consultee_year_level');
            var sectionInput = document.getElementById('edit_consultee_section');
            if (!group || !select) return;

            if (role === 'consultee') {
                group.style.display = 'block';
                select.value = position || '';

                // Show/hide course and year/section fields based on position
                var isStudent = (position || '').toLowerCase().includes('student');
                courseGroup.style.display = isStudent ? 'block' : 'none';
                levelSectionRow.style.display = isStudent ? 'flex' : 'none';

                if (isStudent) {
                    courseInput.value = course || '';
                    yearLevelSelect.value = yearLevel || '';
                    sectionInput.value = section || '';
                } else {
                    courseInput.value = '';
                    yearLevelSelect.value = '';
                    sectionInput.value = '';
                }
            } else {
                group.style.display = 'none';
                select.value = '';
                courseGroup.style.display = 'none';
                levelSectionRow.style.display = 'none';
            }
        }

        function toggleAdminPasswordFields(role) {
            var group = document.getElementById('admin_password_group');
            var currentInput = document.getElementById('edit_current_password');
            var newInput = document.getElementById('edit_new_password');
            var confirmInput = document.getElementById('edit_confirm_new_password');
            if (!group) return;

            if (role === 'admin') {
                group.style.display = 'block';
            } else {
                group.style.display = 'none';
                if (currentInput) currentInput.value = '';
                if (newInput) newInput.value = '';
                if (confirmInput) confirmInput.value = '';
            }
        }

        function openEditModal(userId, firstName, lastName, email, schoolId, role, officeId, officeName, services, position, course, yearLevel, section) {
            document.getElementById('edit_user_id').value = userId || '';
            document.getElementById('edit_first_name').value = firstName || '';
            document.getElementById('edit_last_name').value = lastName || '';
            document.getElementById('edit_email').value = email || '';
            document.getElementById('edit_school_id').value = schoolId || '';
            document.getElementById('edit_role').value = role || '';
            document.getElementById('edit_role_hidden').value = role || '';

            var serviceOffers = (services || '')
                .split('||')
                .map(function (item) { return item.trim(); })
                .filter(function (item) { return item.length > 0; });
            toggleConsultantServices(role || '', serviceOffers, officeId || 0, userId || 0, officeName || '');
            toggleConsulteePosition(role || '', position || '', course || '', yearLevel || '', section || '');
            toggleAdminPasswordFields(role || '');

            var modal = document.getElementById('editModal');
            modal.classList.add('open');
            modal.style.display = 'flex';
        }

        function closeEditModal() {
            var modal = document.getElementById('editModal');
            modal.classList.remove('open');
            modal.style.display = 'none';
            toggleAdminPasswordFields('');
        }

        // Edit link click handlers (data attributes avoid JS errors from special chars in names)
        document.addEventListener('DOMContentLoaded', function() {
            document.querySelectorAll('.edit-link').forEach(function(link) {
                link.addEventListener('click', function(e) {
                    e.preventDefault();
                    openEditModal(
                        this.getAttribute('data-user-id'),
                        this.getAttribute('data-first-name') || '',
                        this.getAttribute('data-last-name') || '',
                        this.getAttribute('data-email') || '',
                        this.getAttribute('data-school-id') || '',
                        this.getAttribute('data-role') || '',
                        this.getAttribute('data-office-id') || '0',
                        this.getAttribute('data-office-name') || '',
                        this.getAttribute('data-services') || '',
                        this.getAttribute('data-position') || '',
                        this.getAttribute('data-course') || '',
                        this.getAttribute('data-year-level') || '',
                        this.getAttribute('data-section') || ''
                    );
                    return false;
                });
            });

            var addServiceBtn = document.getElementById('add_service_offer_btn');
            if (addServiceBtn) {
                addServiceBtn.addEventListener('click', function () {
                    createServiceOfferInput('');
                });
            }

            var positionSelect = document.getElementById('edit_consultee_position');
            if (positionSelect) {
                positionSelect.addEventListener('change', function () {
                    var isStudent = (this.value || '').toLowerCase().includes('student');
                    var courseGroup = document.getElementById('consultee_course_group');
                    var levelSectionRow = document.getElementById('consultee_level_section_row');
                    if (courseGroup) courseGroup.style.display = isStudent ? 'block' : 'none';
                    if (levelSectionRow) levelSectionRow.style.display = isStudent ? 'flex' : 'none';
                    if (!isStudent) {
                        document.getElementById('edit_consultee_course').value = '';
                        document.getElementById('edit_consultee_year_level').value = '';
                        document.getElementById('edit_consultee_section').value = '';
                    }
                });
            }

            document.getElementById('editModal').addEventListener('click', function(event) {
                if (event.target === this) closeEditModal();
            });

            document.addEventListener('click', function (e) {
                if (!e.target.closest('.service-offer-wrapper') && !e.target.closest('.service-suggestions-dropdown')) {
                    hideAllDropdowns();
                }
            });
        });

    </script>
</body>
</html>
