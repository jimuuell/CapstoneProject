<?php
session_start();
include('../includes/connection.php');

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../auth/login.php');
    exit;
}

$success_message = '';
$error_message = '';
$bulk_results = [];

$mailer_available = false;
$mailer_issue = '';
try {
    if (file_exists(__DIR__ . '/../mailer.php')) {
        require_once __DIR__ . '/../mailer.php';
        $mailer_available = function_exists('sendVerificationEmail');
        if (!$mailer_available) {
            $mailer_issue = 'Mailer loaded but sendVerificationEmail() is unavailable.';
        }
    } else {
        $mailer_issue = 'mailer.php not found.';
    }
} catch (Throwable $e) {
    $mailer_available = false;
    $mailer_issue = 'Mailer setup failed: ' . $e->getMessage();
    error_log('Mailer setup failed in add_user.php: ' . $e->getMessage());
}

if (!function_exists('buildAccountCreatedEmail')) {
    function buildAccountCreatedEmail($first_name, $last_name, $school_id, $role, $service_load = [])
    {
        $full_name = trim($first_name . ' ' . $last_name);
        $role_label = ucfirst($role);
        if (!is_array($service_load)) {
            $service_load = [];
        }
        $service_load = array_values(array_filter(array_map('trim', $service_load), static function ($value) {
            return $value !== '';
        }));

        $subject = 'Your BPC LINK account has been created';
        $body_html = "<p>Dear " . htmlspecialchars($full_name) . ",</p>";
        $body_html .= "<p>Your BPC LINK account has been created successfully.</p>";
        $body_html .= "<p><strong>Role:</strong> " . htmlspecialchars($role_label) . "<br>";
        $body_html .= "<strong>School/Employee ID:</strong> " . htmlspecialchars($school_id) . "<br>";
        $body_html .= "<strong>Default Password:</strong> @BPClink01</p>";
        if ($role === 'consultant') {
            $service_label = !empty($service_load) ? htmlspecialchars(implode(', ', $service_load)) : 'No services assigned yet';
            $body_html .= "<p><strong>Service Load:</strong> " . $service_label . "</p>";
        }
        $body_html .= "<p>Please sign in and change your password as soon as possible.</p>";
        $body_html .= "<p>Best regards,<br>BPC LINK Team</p>";

        $body_text = "Dear " . $full_name . ",\n\n";
        $body_text .= "Your BPC LINK account has been created successfully.\n";
        $body_text .= "Role: " . $role_label . "\n";
        $body_text .= "School/Employee ID: " . $school_id . "\n";
        $body_text .= "Default Password: @BPClink01\n\n";
        if ($role === 'consultant') {
            $body_text .= "Service Load: " . (!empty($service_load) ? implode(', ', $service_load) : 'No services assigned yet') . "\n\n";
        }
        $body_text .= "Please sign in and change your password as soon as possible.\n\n";
        $body_text .= "Best regards,\nBPC LINK Team";

        return [$subject, $body_html, $body_text];
    }
}

$is_add_office = $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_office']);

// Handle office creation from Add User page
if ($is_add_office) {
    $office_name = trim($_POST['office_name'] ?? '');

    if ($office_name === '') {
        $error_message = "Office name is required.";
    } else {
        $check = $conn->prepare("SELECT office_id FROM offices WHERE LOWER(TRIM(office_name)) = LOWER(TRIM(?)) LIMIT 1");
        $check->bind_param('s', $office_name);
        $check->execute();
        $check->store_result();

        if ($check->num_rows > 0) {
            $error_message = "Office name already exists.";
        } else {
            $insert = $conn->prepare("INSERT INTO offices (office_name) VALUES (?)");
            $insert->bind_param('s', $office_name);
            if ($insert->execute()) {
                $success_message = "Office added successfully!";
            } else {
                $error_message = "Failed to add office.";
            }
            $insert->close();
        }
        $check->close();
    }
}

// Fetch offices for consultant dropdown
$officesQuery = "SELECT office_id, office_name FROM offices ORDER BY office_name";
$officesResult = $conn->query($officesQuery);
$officesListResult = $conn->query($officesQuery);

$has_office_services_table = false;
$officeServicesCheck = $conn->query("SHOW TABLES LIKE 'office_services'");
if ($officeServicesCheck && $officeServicesCheck->num_rows > 0) {
    $has_office_services_table = true;
} else {
    $conn->query("CREATE TABLE IF NOT EXISTS office_services (
        office_id INT NOT NULL,
        offer_id INT NOT NULL,
        PRIMARY KEY (office_id, offer_id),
        KEY idx_office_services_offer_id (offer_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $officeServicesCheckRetry = $conn->query("SHOW TABLES LIKE 'office_services'");
    $has_office_services_table = ($officeServicesCheckRetry && $officeServicesCheckRetry->num_rows > 0);
}

$conn->query("CREATE TABLE IF NOT EXISTS consultant_services (
    consultant_id INT NOT NULL,
    offer_id INT NOT NULL,
    PRIMARY KEY (consultant_id, offer_id),
    KEY idx_consultant_services_offer_id (offer_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");


// Handle bulk upload
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['bulk_upload']) && !$is_add_office) {
    $bulk_role = isset($_POST['bulk_role']) ? $_POST['bulk_role'] : 'consultee';
    $bulk_office_id = isset($_POST['bulk_office_id']) ? intval($_POST['bulk_office_id']) : 0;
    $bulk_consultee_position = isset($_POST['bulk_position']) ? trim($_POST['bulk_position']) : '';
    $allowed_consultee_positions = ['Student', 'Student Organization Officer'];

    if ($bulk_role === 'consultant' && $bulk_office_id <= 0) {
        $error_message = "Please select an office for this consultant upload.";
    }

    if ($bulk_role === 'consultee' && $bulk_consultee_position === '') {
        $error_message = "Please select a position for this consultee upload.";
    }

    if ($bulk_role === 'consultee' && $bulk_consultee_position !== '' && !in_array($bulk_consultee_position, $allowed_consultee_positions, true)) {
        $error_message = "Invalid consultee position selected.";
    }

    if (!$error_message && isset($_FILES['csv_file']) && $_FILES['csv_file']['error'] === UPLOAD_ERR_OK) {
        $file = $_FILES['csv_file']['tmp_name'];

        if (($handle = fopen($file, 'r')) !== FALSE) {
            $header = fgetcsv($handle); // Skip header row
            $has_consultee_position_column = false;
            $normalized_header = [];
            if (!is_array($header) || count($header) < 4) {
                $error_message = "Invalid CSV header. Expected at least: First Name, Last Name, Email, ID.";
            } else {
                $normalized_header = array_map(static function ($column) {
                    $column = trim((string)$column);
                    $column = preg_replace('/^\xEF\xBB\xBF/', '', $column);
                    return strtolower($column);
                }, $header);
            }

            if (!$error_message && $bulk_role === 'consultee') {
                $has_consultee_position_column = in_array('position', $normalized_header, true);

                $has_student_columns = in_array('year level', $normalized_header, true)
                    || in_array('section', $normalized_header, true)
                    || in_array('course', $normalized_header, true);
                $has_consultant_columns = in_array('contact info', $normalized_header, true)
                    || in_array('services', $normalized_header, true);

                if (in_array($bulk_consultee_position, $allowed_consultee_positions, true)) {
                    $student_required = ['first name', 'last name', 'email', 'school id'];
                    $student_header_prefix = array_slice($normalized_header, 0, 4);

                    if ($student_header_prefix !== $student_required || $has_consultant_columns) {
                        $error_message = "Template Mismatch";
                    }
                }
            }

            if (!$error_message && $bulk_role === 'consultant') {
                $consultant_required = ['first name', 'last name', 'email', 'employee id', 'contact info'];
                $consultant_header_prefix = array_slice($normalized_header, 0, 5);
                $has_consultee_columns = in_array('school id', $normalized_header, true)
                    || in_array('year level', $normalized_header, true)
                    || in_array('section', $normalized_header, true)
                    || in_array('course', $normalized_header, true)
                    || in_array('position', $normalized_header, true);

                if (count($normalized_header) < 5 || $consultant_header_prefix !== $consultant_required || $has_consultee_columns) {
                    $error_message = "Template Mismatch";
                }
            }
            if (!$error_message) {
                $row_number = 1;
                $success_count = 0;
                $error_count = 0;
                $bulk_email_sent_count = 0;
                $bulk_email_failed_count = 0;
                $created_accounts = [];
                $bulk_common_service_ids = [];
                $bulk_common_service_names = [];

                $conn->begin_transaction();

                try {
                if ($bulk_role === 'consultant') {
                    $officeSvcStmt = $conn->prepare("SELECT DISTINCT s.offer_id, s.offer_name
                                                     FROM consultants c
                                                     JOIN consultant_services cs ON cs.consultant_id = c.consultant_id
                                                     JOIN services s ON s.offer_id = cs.offer_id
                                                     WHERE c.office_id = ?
                                                     ORDER BY s.offer_name");
                    if ($officeSvcStmt) {
                        $officeSvcStmt->bind_param('i', $bulk_office_id);
                        $officeSvcStmt->execute();
                        $officeSvcRes = $officeSvcStmt->get_result();
                        while ($officeSvcRes && ($officeSvcRow = $officeSvcRes->fetch_assoc())) {
                            $bulk_common_service_ids[] = (int)$officeSvcRow['offer_id'];
                            $bulk_common_service_names[] = (string)$officeSvcRow['offer_name'];
                        }
                        $officeSvcStmt->close();
                    }

                    $bulk_common_service_ids = array_values(array_unique(array_filter(array_map('intval', $bulk_common_service_ids), static function ($value) {
                        return $value > 0;
                    })));
                    $bulk_common_service_names = array_values(array_unique(array_filter(array_map('trim', $bulk_common_service_names), static function ($value) {
                        return $value !== '';
                    })));
                }

                while (($data = fgetcsv($handle)) !== FALSE) {
                    $row_number++;
                    $service_names = [];

                    // Different handling based on role
                    if ($bulk_role === 'consultee') {
                        if (count($data) < 4) {
                            $bulk_results[] = "Row $row_number: Insufficient columns";
                            $error_count++;
                            continue;
                        }

                        $first_name = trim($data[0]);
                        $last_name = trim($data[1]);
                        $email = trim($data[2]);
                        $school_id = trim($data[3]);
                        $role = 'consultee';

                    } else { // consultant
                        if (count($data) < 4) {
                            $bulk_results[] = "Row $row_number: Insufficient columns";
                            $error_count++;
                            continue;
                        }

                        $first_name = trim($data[0]);
                        $last_name = trim($data[1]);
                        $email = trim($data[2]);
                        $school_id = trim($data[3]);
                        $office_id = intval($_POST['bulk_office_id'] ?? 0);
                        $service_ids = [];
                        $role = 'consultant';

                        if ($office_id <= 0) {
                            $bulk_results[] = "Row $row_number: Invalid Office ID";
                            $error_count++;
                            continue;
                        }

                        if (!empty($bulk_common_service_ids)) {
                            $service_ids = array_values(array_unique(array_merge($service_ids, $bulk_common_service_ids)));
                            if (!empty($bulk_common_service_names)) {
                                $service_names = array_values(array_unique(array_merge($service_names, $bulk_common_service_names)));
                            }
                        }
                    }

                    $password = password_hash('@BPClink01', PASSWORD_DEFAULT);

                    // Validate required fields
                    if (empty($first_name) || empty($last_name) || empty($email) || empty($school_id)) {
                        $bulk_results[] = "Row $row_number: Missing required fields";
                        $error_count++;
                        continue;
                    }

                    // Insert user
                    $stmt = $conn->prepare("INSERT INTO users (first_name, last_name, email, school_id, password, role) VALUES (?, ?, ?, ?, ?, ?)");
                    $stmt->bind_param("ssssss", $first_name, $last_name, $email, $school_id, $password, $role);

                    if ($stmt->execute()) {
                        $user_id = $conn->insert_id;

                        // Handle role-specific data
                        if ($role === 'consultee') {
                            $position = $bulk_consultee_position;
                            $is_student_position = in_array($position, ['Student', 'Student Organization Officer'], true);
                            $year_level = '';
                            $section = '';
                            $course = '';

                            if ($is_student_position) {
                                // Supports old templates that still include a Position column.
                                if ($has_consultee_position_column && count($data) >= 8) {
                                    $year_level = isset($data[5]) ? trim($data[5]) : '';
                                    $section = isset($data[6]) ? trim($data[6]) : '';
                                    $course = isset($data[7]) ? trim($data[7]) : '';
                                } else {
                                    $year_level = isset($data[4]) ? trim($data[4]) : '';
                                    $section = isset($data[5]) ? trim($data[5]) : '';
                                    $course = isset($data[6]) ? trim($data[6]) : '';
                                }
                            }

                            $stmt2 = $conn->prepare("INSERT INTO consultees (consultee_id, position, year_level, section, course) VALUES (?, ?, ?, ?, ?)");
                            $stmt2->bind_param("issss", $user_id, $position, $year_level, $section, $course);
                            $stmt2->execute();
                            $stmt2->close();

                        } elseif ($role === 'consultant') {
                            if ($office_id > 0) {
                                $contact_info = isset($data[4]) ? trim($data[4]) : '';
                                $stmt2 = $conn->prepare("INSERT INTO consultants (consultant_id, office_id, is_available, contact_info) VALUES (?, ?, 1, ?)");
                                $stmt2->bind_param("iis", $user_id, $office_id, $contact_info);
                                $stmt2->execute();
                                $stmt2->close();

                                if (!empty($service_ids)) {
                                    $svcLinkStmt = $conn->prepare("INSERT IGNORE INTO consultant_services (consultant_id, offer_id) VALUES (?, ?)");
                                    foreach ($service_ids as $offer_id) {
                                        $svcLinkStmt->bind_param('ii', $user_id, $offer_id);
                                        $svcLinkStmt->execute();
                                    }
                                    $svcLinkStmt->close();
                                }
                            } else {
                                $bulk_results[] = "Row $row_number: Invalid Office ID";
                                $error_count++;
                                continue;
                            }
                        }

                        $success_count++;
                        $created_accounts[] = [
                            'email' => $email,
                            'first_name' => $first_name,
                            'last_name' => $last_name,
                            'school_id' => $school_id,
                            'role' => $role,
                            'service_load' => $role === 'consultant' ? $service_names : [],
                            'row_number' => $row_number,
                        ];
                    } else {
                        $bulk_results[] = "Row $row_number: " . $stmt->error;
                        $error_count++;
                    }

                    $stmt->close();
                }

                $conn->commit();

                if ($mailer_available && !empty($created_accounts)) {
                    foreach ($created_accounts as $account) {
                        [$subject, $body_html, $body_text] = buildAccountCreatedEmail(
                            $account['first_name'],
                            $account['last_name'],
                            $account['school_id'],
                            $account['role'],
                            $account['service_load'] ?? []
                        );

                        $sent = sendVerificationEmail($account['email'], $subject, $body_html, $body_text);
                        if ($sent) {
                            $bulk_email_sent_count++;
                        } else {
                            $bulk_email_failed_count++;
                            $bulk_results[] = "Row " . $account['row_number'] . ": Account created but email was not sent.";
                        }
                    }
                }

                $success_message = "Bulk upload completed: $success_count users created, $error_count errors";
                if ($mailer_available && !empty($created_accounts)) {
                    $success_message .= ". Emails sent: $bulk_email_sent_count";
                    if ($bulk_email_failed_count > 0) {
                        $success_message .= ", failed: $bulk_email_failed_count";
                    }
                } elseif (!$mailer_available && !empty($created_accounts)) {
                    $success_message .= ". Email sending is disabled: " . $mailer_issue;
                }

                if ($error_count > 0 && !empty($bulk_results)) {
                    $success_message .= ". First error: " . $bulk_results[0];
                }

                } catch (Exception $e) {
                    $conn->rollback();
                    $error_message = "Bulk upload failed: " . $e->getMessage();
                }
            }

            fclose($handle);
        } else {
            $error_message = "Could not open CSV file";
        }
    } else {
        $error_message = "Please select a valid CSV file";
    }
}

// Handle single user addition
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['bulk_upload']) && !$is_add_office) {
    $first_name = trim($_POST['first_name']);
    $last_name = trim($_POST['last_name']);
    $email = trim($_POST['email']);
    $school_id = trim($_POST['school_id']);
    $role = $_POST['role'];
    $password = password_hash('@BPClink01', PASSWORD_DEFAULT);

    // Start transaction
    $conn->begin_transaction();

    try {
        // Insert into users table
        $stmt = $conn->prepare("INSERT INTO users (first_name, last_name, email, school_id, password, role) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("ssssss", $first_name, $last_name, $email, $school_id, $password, $role);

        if (!$stmt->execute()) {
            throw new Exception("Error creating user: " . $stmt->error);
        }

        $user_id = $conn->insert_id;

        $consultant_service_names = [];

        // Insert role-specific data
        if ($role === 'consultee') {
            $position = trim($_POST['position'] ?? '');
            $allowed_consultee_positions = ['Student', 'Student Organization Officer'];
            if ($position !== '' && !in_array($position, $allowed_consultee_positions, true)) {
                throw new Exception("Invalid consultee position selected.");
            }
            $year_level = trim($_POST['year_level'] ?? '');
            $section = trim($_POST['section'] ?? '');
            $course = trim($_POST['course'] ?? '');

            $stmt2 = $conn->prepare("INSERT INTO consultees (consultee_id, position, year_level, section, course) VALUES (?, ?, ?, ?, ?)");
            $stmt2->bind_param("issss", $user_id, $position, $year_level, $section, $course);

            if (!$stmt2->execute()) {
                throw new Exception("Error creating consultee profile: " . $stmt2->error);
            }
            $stmt2->close();

        } elseif ($role === 'consultant') {
            $office_id = intval($_POST['office_id']);
            $contact_info = trim($_POST['contact_info'] ?? '');
            $offer_ids = $_POST['offer_ids'] ?? [];
            $new_service_name = trim($_POST['new_service_name'] ?? '');

            if ($office_id <= 0) {
                throw new Exception("Please select an office for the consultant.");
            }

            $stmt2 = $conn->prepare("INSERT INTO consultants (consultant_id, office_id, is_available, contact_info) VALUES (?, ?, 1, ?)");
            $stmt2->bind_param("iis", $user_id, $office_id, $contact_info);

            if (!$stmt2->execute()) {
                throw new Exception("Error creating consultant profile: " . $stmt2->error);
            }
            $stmt2->close();

            if ($new_service_name !== '') {
                if ($office_id <= 0) {
                    throw new Exception("Please select an office before adding a service.");
                }

                $findSvc = $conn->prepare("SELECT offer_id FROM services WHERE LOWER(TRIM(offer_name)) = LOWER(TRIM(?)) LIMIT 1");
                $findSvc->bind_param('s', $new_service_name);
                $findSvc->execute();
                $svcResult = $findSvc->get_result();
                $new_offer_id = 0;
                if ($svcResult && ($svcRow = $svcResult->fetch_assoc())) {
                    $new_offer_id = (int) $svcRow['offer_id'];
                } else {
                    $insertSvc = $conn->prepare("INSERT INTO services (offer_name, offer_description) VALUES (?, NULL)");
                    $insertSvc->bind_param('s', $new_service_name);
                    if (!$insertSvc->execute()) {
                        throw new Exception("Error creating service: " . $insertSvc->error);
                    }
                    $new_offer_id = $conn->insert_id;
                    $insertSvc->close();
                }
                $findSvc->close();

                if ($new_offer_id > 0) {
                    $offer_ids[] = $new_offer_id;
                }
            }

            $offer_ids = array_unique(array_filter(array_map('intval', (array) $offer_ids)));
            if (!empty($offer_ids)) {
                $linkConsultantSvc = $conn->prepare("INSERT IGNORE INTO consultant_services (consultant_id, offer_id) VALUES (?, ?)");

                foreach ($offer_ids as $offer_id) {
                    if ($offer_id <= 0) {
                        continue;
                    }
                    $linkConsultantSvc->bind_param('ii', $user_id, $offer_id);
                    if (!$linkConsultantSvc->execute()) {
                        throw new Exception("Error linking consultant service: " . $linkConsultantSvc->error);
                    }
                }

                $linkConsultantSvc->close();

                $placeholders = implode(',', array_fill(0, count($offer_ids), '?'));
                $svcNamesStmt = $conn->prepare("SELECT offer_name FROM services WHERE offer_id IN ($placeholders) ORDER BY offer_name");
                if ($svcNamesStmt) {
                    $svcTypes = str_repeat('i', count($offer_ids));
                    $svcNamesStmt->bind_param($svcTypes, ...$offer_ids);
                    $svcNamesStmt->execute();
                    $svcNamesRes = $svcNamesStmt->get_result();
                    while ($svcNamesRes && ($svcNamesRow = $svcNamesRes->fetch_assoc())) {
                        $consultant_service_names[] = $svcNamesRow['offer_name'];
                    }
                    $svcNamesStmt->close();
                }
            }
        }

        $conn->commit();
        $success_message = "User created successfully!";

        if ($mailer_available) {
            [$subject, $body_html, $body_text] = buildAccountCreatedEmail($first_name, $last_name, $school_id, $role, $consultant_service_names);
            $sent = sendVerificationEmail($email, $subject, $body_html, $body_text);
            if ($sent) {
                $success_message .= " Account email sent.";
            } else {
                $success_message .= " Account created, but email was not sent.";
            }
        } else {
            $success_message .= " Email sending is disabled: " . $mailer_issue;
        }

    } catch (Exception $e) {
        $conn->rollback();
        $error_message = $e->getMessage();
    }

    $stmt->close();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Add New User</title>
    <link rel="stylesheet" href="../style/navbar.css" />
    <link rel="stylesheet" href="../style/admin_dash.css" />
    <link rel="stylesheet" href="../style/footer.css" />
    <link rel="stylesheet" href="../style/manage_users.css" />
    <link rel="stylesheet" href="../style/add_user.css" />
    <link rel="stylesheet" href="../style/loader.css" />
</head>
<body>
    <?php require_once __DIR__ . '/../includes/loader.php'; ?>
    <?php require_once __DIR__ . '/../includes/admin_nav.php'; ?>

    <main class="container dashboard-container">
        <div class="dashboard-header-section">
            <a href="manage_users.php" class="header-back-btn" aria-label="Back to Manage Users">
                <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M19 12H5M12 19l-7-7 7-7"/>
                </svg>
            </a>
            <h1 class="dashboard-main-title">Add New User</h1>
        </div>

        <?php if ($success_message): ?>
            <div class="alert alert-success page-alert"><?php echo htmlspecialchars($success_message); ?></div>
        <?php endif; ?>

        <?php if ($error_message): ?>
            <div class="alert alert-error page-alert"><?php echo htmlspecialchars($error_message); ?></div>
        <?php endif; ?>

        <div class="tabs-container">
            <div class="tabs main-tabs">
                <button type="button" class="tab-button active" onclick="switchTab('single'); return false;">Single User</button>
                <button type="button" class="tab-button" onclick="switchTab('bulk'); return false;">Bulk Upload</button>
                <button type="button" class="tab-button" onclick="switchTab('office'); return false;">Add Office</button>
            </div>

            <!-- Single User Form -->
            <div id="singleTab" class="tab-content active">
                <form action="add_user.php" method="POST" id="addUserForm">
                        <h2 class="form-section-title">Basic Information</h2>

                        <div class="form-row">
                            <div class="form-group">
                                <label for="first_name">First Name <span class="required">*</span></label>
                                <input type="text" id="first_name" name="first_name" required>
                            </div>

                            <div class="form-group">
                                <label for="last_name">Last Name <span class="required">*</span></label>
                                <input type="text" id="last_name" name="last_name" required>
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="form-group">
                                <label for="email">Email <span class="required">*</span></label>
                                <input type="email" id="email" name="email" required>
                            </div>

                            <div class="form-group">
                                <label for="school_id">School ID <span class="required">*</span></label>
                                <input type="text" id="school_id" name="school_id" placeholder="" required oninput="formatSchoolID()">
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="role">Role <span class="required">*</span></label>
                            <select id="role" name="role" required onchange="toggleRoleFields()">
                                <option value="">Select Role</option>
                                <option value="admin">Admin</option>
                                <option value="consultant">Consultant</option>
                                <option value="consultee">Consultee</option>
                            </select>
                        </div>

                        <div class="form-group password-note">
                            <strong>Default Password: @BPClink01</strong>
                        </div>

                        <!-- Consultee Specific Fields -->
                        <div id="consulteeFields" class="role-specific-fields">
                            <h3 class="role-section-title">Consultee Information</h3>

                            <div class="form-group">
                                <label for="position">Position</label>
                                <select id="position" name="position">
                                    <option value="">Select Position</option>
                                    <option value="Student">Student</option>
                                    <option value="Student Organization Officer">Student Organization Officer</option>
                                </select>
                                <div class="field-hint">Optional: Specify position or affiliation</div>
                            </div>

                            <div id="studentFields">
                                <div class="form-row">
                                    <div class="form-group">
                                        <label for="year_level">Year Level</label>
                                        <select id="year_level" name="year_level">
                                            <option value="">Select Year Level</option>
                                            <option value="1">1st Year</option>
                                            <option value="2">2nd Year</option>
                                            <option value="3">3rd Year</option>
                                            <option value="4">4th Year</option>
                                        </select>
                                    </div>

                                    <div class="form-group">
                                        <label for="section_select">Section</label>
                                        <select id="section_select" name="section_select" onchange="handleCustomSelect('section')">
                                            <option value="">Select Section</option>
                                            <option value="A">A</option>
                                            <option value="B">B</option>
                                            <option value="C">C</option>
                                            <option value="__custom__">Add new...</option>
                                        </select>
                                        <input type="text" id="section_custom" name="section_custom" placeholder="Enter Section" class="custom-input">
                                        <input type="hidden" id="section" name="section" value="">
                                    </div>
                                </div>

                                <div class="form-group">
                                    <label for="course_select">Course/Program</label>
                                    <select id="course_select" name="course_select" onchange="handleCustomSelect('course')">
                                        <option value="">Select Course/Program</option>
                                        <option value="BSIS">BSIS</option>
                                        <option value="BSIT">BSIT</option>
                                        <option value="BSA">BSA</option>
                                        <option value="__custom__">Add new...</option>
                                    </select>
                                    <input type="text" id="course_custom" name="course_custom" placeholder="Enter Course/Program" class="custom-input">
                                    <input type="hidden" id="course" name="course" value="">
                                    <div class="field-hint">Student's course or program</div>
                                </div>
                            </div>
                        </div>

                        <!-- Consultant Specific Fields -->
                        <div id="consultantFields" class="role-specific-fields">
                            <h3 class="role-section-title">Consultant Information</h3>

                            <div class="form-group">
                                <label for="office_id">Office <span class="required">*</span></label>
                                <select id="office_id" name="office_id">
                                    <option value="">Select Office</option>
                                    <?php
                                    $officesResult->data_seek(0); // Reset pointer
                                    while($office = $officesResult->fetch_assoc()):
                                    ?>
                                        <option value="<?php echo $office['office_id']; ?>">
                                            <?php echo htmlspecialchars($office['office_name']); ?>
                                        </option>
                                    <?php endwhile; ?>
                                </select>
                            </div>

                            <div class="form-group">
                                <label for="contact_info">Contact Information</label>
                                <input type="text" id="contact_info" name="contact_info" placeholder="Phone number or email">
                                <div class="field-hint">Optional: Contact details for the consultant</div>
                            </div>

                            <div class="form-group" id="serviceSection">
                                <label>Services</label>
                                <div id="serviceCheckboxes" class="service-list"></div>
                                <div class="field-hint">Select services for this consultant</div>

                                <div class="add-service-wrap">
                                    <label for="new_service_name">Add Service</label>
                                    <input type="text" id="new_service_name" name="new_service_name" placeholder="New service name" maxlength="200">
                                    <div class="field-hint">Creates a new service for the selected office</div>
                                </div>
                            </div>
                        </div>

                        <div class="form-actions">
                            <button type="submit" class="btn btn-primary">Create User</button>
                            <a href="manage_users.php" class="btn btn-secondary">Cancel</a>
                        </div>
                </form>
            </div>

            <!-- Bulk Upload Form -->
            <div id="bulkTab" class="tab-content">
                <!-- Sub-tabs for role selection -->
                <div class="tabs bulk-role-tabs">
                    <button type="button" class="tab-button active" onclick="switchBulkRole('consultee'); return false;">Bulk Add Consultees</button>
                    <button type="button" class="tab-button" onclick="switchBulkRole('consultant'); return false;">Bulk Add Consultants</button>
                </div>

                <!-- Consultee Bulk Upload -->
                <div id="consulteeBulkTab" class="tab-content bulk-panel">
                    <div class="instructions">
                        <h4>Bulk Add Consultees</h4>
                        <ul>
                            <li><strong>Required columns:</strong> First Name, Last Name, Email, School ID</li>
                            <li><strong>Default Password:</strong> @BPClink01 (auto-assigned)</li>
                            <li><strong>Optional columns:</strong> Year Level, Section, Course (for Student and Student Organization Officer)</li>
                            <li>Select the position for all consultees in this upload</li>
                            <li>First row should be headers</li>
                        </ul>
                    </div>

                    <form action="add_user.php" method="POST" enctype="multipart/form-data" id="consulteeBulkForm">
                        <input type="hidden" name="bulk_upload" value="1">
                        <input type="hidden" name="bulk_role" value="consultee">

                        <div class="form-group">
                            <label for="bulk_position">Position <span class="required">*</span></label>
                            <select id="bulk_position" name="bulk_position" required>
                                <option value="">Select Position</option>
                                <option value="Student" <?php echo (isset($_POST['bulk_position']) && $_POST['bulk_position'] === 'Student') ? 'selected' : ''; ?>>Student</option>
                                <option value="Student Organization Officer" <?php echo (isset($_POST['bulk_position']) && $_POST['bulk_position'] === 'Student Organization Officer') ? 'selected' : ''; ?>>Student Organization Officer</option>
                            </select>
                        </div>

                        <div class="upload-area">
                            <div class="upload-icon" aria-hidden="true">CSV</div>
                            <h3>Upload CSV File for Consultees</h3>
                            <p>Select CSV file with consultee data</p>
                            <input type="file" name="csv_file" id="csv_file_consultee" accept=".csv" required class="upload-input">
                            <a id="consulteeTemplateLink" href="../templates/consultee_upload_template.csv" download="consultee_upload_template.csv" class="csv-template">Download Consultee Template</a>
                        </div>

                        <?php if (!empty($bulk_results) && isset($_POST['bulk_role']) && $_POST['bulk_role'] === 'consultee'): ?>
                            <div class="results-container">
                                <h4>Upload Results:</h4>
                                <?php foreach ($bulk_results as $result): ?>
                                    <div class="result-item"><?php echo htmlspecialchars($result); ?></div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                        <div class="form-actions">
                            <button type="submit" class="btn btn-primary">Upload Consultees</button>
                            <a href="manage_users.php" class="btn btn-secondary">Cancel</a>
                        </div>
                    </form>
                </div>

                <!-- Consultant Bulk Upload -->
                <div id="consultantBulkTab" class="tab-content bulk-panel">
                    <div class="instructions">
                        <h4>Bulk Add Consultants</h4>
                        <ul>
                            <li><strong>Required columns:</strong> First Name, Last Name, Email, Employee ID</li>
                            <li><strong>Default Password:</strong> @BPClink01 (auto-assigned)</li>
                            <li><strong>Optional columns:</strong> Contact Info, Services (listed dynamically in template based on selected office)</li>
                            <li>Select the office for all consultants in this upload</li>
                            <li>First row should be headers</li>
                        </ul>
                    </div>

                    <form action="add_user.php" method="POST" enctype="multipart/form-data" id="consultantBulkForm">
                        <input type="hidden" name="bulk_upload" value="1">
                        <input type="hidden" name="bulk_role" value="consultant">

                        <div class="form-group">
                            <label for="bulk_office_id">Office <span class="required">*</span></label>
                            <select id="bulk_office_id" name="bulk_office_id" required>
                                <option value="">Select Office</option>
                                <?php
                                $officesResult->data_seek(0); // Reset pointer
                                while($office = $officesResult->fetch_assoc()):
                                ?>
                                    <option value="<?php echo $office['office_id']; ?>" <?php echo ((isset($_POST['bulk_office_id']) && (int)$_POST['bulk_office_id'] === (int)$office['office_id']) ? 'selected' : ''); ?>>
                                        <?php echo htmlspecialchars($office['office_name']); ?>
                                    </option>
                                <?php endwhile; ?>
                            </select>
                        </div>

                        <div class="upload-area">
                            <div class="upload-icon" aria-hidden="true">CSV</div>
                            <h3>Upload CSV File for Consultants</h3>
                            <p>Select CSV file with consultant data</p>
                            <input type="file" name="csv_file" id="csv_file_consultant" accept=".csv" required class="upload-input">
                            <a href="#" onclick="downloadConsultantTemplate(); return false;" class="csv-template">Download Consultant Template</a>
                        </div>

                        <?php if (!empty($bulk_results) && isset($_POST['bulk_role']) && $_POST['bulk_role'] === 'consultant'): ?>
                            <div class="results-container">
                                <h4>Upload Results:</h4>
                                <?php foreach ($bulk_results as $result): ?>
                                    <div class="result-item"><?php echo htmlspecialchars($result); ?></div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                        <div class="form-actions">
                            <button type="submit" class="btn btn-primary">Upload Consultants</button>
                            <a href="manage_users.php" class="btn btn-secondary">Cancel</a>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Add Office Tab -->
            <div id="officeTab" class="tab-content">
                <form id="addOfficeForm" action="add_user.php" method="POST">
                    <input type="hidden" name="add_office" value="1">
                    <div class="form-group">
                        <label for="office_name">Office Name <span class="required">*</span></label>
                        <input type="text" id="office_name" name="office_name" placeholder="Office name" maxlength="200">
                    </div>
                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary">Add Office</button>
                        <a href="manage_users.php" class="btn btn-secondary">Cancel</a>
                    </div>
                </form>

                <div class="form-group office-list-group">
                    <h3 class="office-list-title">Existing Offices</h3>
                    <?php if ($officesListResult && $officesListResult->num_rows > 0): ?>
                        <table class="user-table">
                            <thead>
                                <tr>
                                    <th>Office Name</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while($office = $officesListResult->fetch_assoc()): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($office['office_name']); ?></td>
                                    </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <div class="field-hint">No offices found.</div>
                    <?php endif; ?>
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

    <script>
        const serverErrorMessage = <?php echo json_encode((string)$error_message); ?>;
        if (serverErrorMessage) {
            document.addEventListener('DOMContentLoaded', function () {
                alert('Error: ' + serverErrorMessage);
            });
        }

        function switchTab(tab) {
            // Remove active class from top-level tabs and top-level content panels
            const mainButtons = document.querySelectorAll('.main-tabs .tab-button');
            mainButtons.forEach(btn => btn.classList.remove('active'));
            ['singleTab', 'bulkTab', 'officeTab'].forEach(function (panelId) {
                const panel = document.getElementById(panelId);
                if (panel) {
                    panel.classList.remove('active');
                }
            });

            // Add active class to selected tab
            if (tab === 'single') {
                mainButtons[0].classList.add('active');
                document.getElementById('singleTab').classList.add('active');
            } else if (tab === 'bulk') {
                mainButtons[1].classList.add('active');
                document.getElementById('bulkTab').classList.add('active');
            } else if (tab === 'office') {
                mainButtons[2].classList.add('active');
                document.getElementById('officeTab').classList.add('active');
            }
        }

        function switchBulkRole(role) {
            // Get all tab buttons and contents within bulkTab
            const bulkTabElement = document.getElementById('bulkTab');
            const bulkButtons = bulkTabElement.querySelectorAll('.tabs .tab-button');

            // Remove active class from all buttons
            bulkButtons.forEach(btn => btn.classList.remove('active'));

            // Hide all bulk content sections
            document.getElementById('consulteeBulkTab').style.display = 'none';
            document.getElementById('consultantBulkTab').style.display = 'none';

            // Show selected section and activate button
            if (role === 'consultee') {
                bulkButtons[0].classList.add('active');
                document.getElementById('consulteeBulkTab').style.display = 'block';
            } else if (role === 'consultant') {
                bulkButtons[1].classList.add('active');
                document.getElementById('consultantBulkTab').style.display = 'block';
            }
        }

        function updateConsulteeTemplateLink() {
            var positionSelect = document.getElementById('bulk_position');
            var templateLink = document.getElementById('consulteeTemplateLink');
            if (!positionSelect || !templateLink) {
                return;
            }

            var position = positionSelect.value;
            if (position === 'Student' || position === 'Student Organization Officer') {
                templateLink.setAttribute('href', '../templates/consultee_upload_template.csv');
                templateLink.setAttribute('download', 'consultee_upload_template.csv');
                templateLink.textContent = 'Download Student/Org Template';
            } else {
                templateLink.setAttribute('href', '../templates/consultee_upload_template.csv');
                templateLink.setAttribute('download', 'consultee_upload_template.csv');
                templateLink.textContent = 'Download Consultee Template';
            }
        }

        function downloadConsultantTemplate() {
            const csvEscape = function (value) {
                const str = value == null ? '' : String(value);
                if (/[",\n\r]/.test(str)) {
                    return '"' + str.replace(/"/g, '""') + '"';
                }
                return str;
            };

            const headers = ['First Name', 'Last Name', 'Email', 'Employee ID', 'Contact Info'];
            const csvContent = headers.map(csvEscape).join(',');

            const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
            const link = document.createElement("a");
            const url = URL.createObjectURL(blob);
            link.setAttribute("href", url);
            link.setAttribute("download", "consultant_upload_template.csv");
            link.style.visibility = "hidden";
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
        }

        // Initialize on page load
        document.addEventListener('DOMContentLoaded', function() {
            toggleRoleFields();
            toggleConsulteePositionFields();
            formatSchoolID();
            switchBulkRole('consultee');
            initCustomSelects();
            updateConsulteeTemplateLink();

            var positionSelect = document.getElementById('position');
            if (positionSelect) {
                positionSelect.addEventListener('change', toggleConsulteePositionFields);
            }

            var bulkPositionSelect = document.getElementById('bulk_position');
            if (bulkPositionSelect) {
                bulkPositionSelect.addEventListener('change', updateConsulteeTemplateLink);
            }

            var officeSelect = document.getElementById('office_id');
            if (officeSelect) {
                officeSelect.addEventListener('change', function () {
                    loadOfficeServices(officeSelect.value);
                });
                loadOfficeServices(officeSelect.value);
            }
        });

        function toggleRoleFields() {
            const role = document.getElementById('role').value;
            document.getElementById('consulteeFields').classList.toggle('active', role === 'consultee');
            document.getElementById('consultantFields').classList.toggle('active', role === 'consultant');
            toggleConsulteePositionFields();
        }

        function toggleConsulteePositionFields() {
            var position = document.getElementById('position');
            var studentFields = document.getElementById('studentFields');
            if (!position || !studentFields) {
                return;
            }
            var isStudent = position.value === 'Student' || position.value === 'Student Organization Officer';
            studentFields.style.display = isStudent ? 'block' : 'none';
        }

        function initCustomSelects() {
            ['section', 'course'].forEach(function(field) {
                const select = document.getElementById(field + '_select');
                const custom = document.getElementById(field + '_custom');
                const hidden = document.getElementById(field);

                if (!select || !custom || !hidden) {
                    return;
                }

                handleCustomSelect(field);

                custom.addEventListener('input', function() {
                    hidden.value = custom.value.trim();
                });
            });
        }

        function handleCustomSelect(field) {
            const select = document.getElementById(field + '_select');
            const custom = document.getElementById(field + '_custom');
            const hidden = document.getElementById(field);

            if (!select || !custom || !hidden) {
                return;
            }

            if (select.value === '__custom__') {
                custom.style.display = 'block';
                custom.value = '';
                hidden.value = '';
                custom.focus();
            } else {
                custom.style.display = 'none';
                custom.value = '';
                hidden.value = select.value;
            }
        }

        function formatSchoolID() {
            const schoolIdInput = document.getElementById('school_id');
            let value = schoolIdInput.value.toUpperCase();

            // Remove any existing "MA" prefix
            if (value.startsWith('MA')) {
                value = value.substring(2);
            }

            // Remove any non-alphanumeric characters
            value = value.replace(/[^A-Z0-9]/g, '');

            // Add MA prefix if there's content
            if (value.length > 0) {
                schoolIdInput.value = 'MA' + value;
            } else {
                schoolIdInput.value = '';
            }
        }

        function loadOfficeServices(officeId) {
            var serviceSection = document.getElementById('serviceSection');
            var serviceList = document.getElementById('serviceCheckboxes');
            if (!serviceSection || !serviceList) {
                return;
            }

            if (!officeId) {
                serviceSection.style.display = 'none';
                serviceList.innerHTML = '';
                return;
            }

            serviceSection.style.display = 'block';
            serviceList.innerHTML = '<div class="field-hint">Loading services...</div>';

            fetch('get_office_services.php?office_id=' + encodeURIComponent(officeId))
                .then(function (response) { return response.json(); })
                .then(function (data) {
                    if (!Array.isArray(data) || data.length === 0) {
                        serviceList.innerHTML = '<div class="field-hint">No services available for this office.</div>';
                        return;
                    }
                    serviceList.innerHTML = '';
                    data.forEach(function (service) {
                        var wrapper = document.createElement('label');
                        wrapper.className = 'service-item';
                        wrapper.innerHTML = '<input type="checkbox" name="offer_ids[]" value="' + service.offer_id + '"><span>' + escapeHtml(service.offer_name) + '</span>';
                        serviceList.appendChild(wrapper);
                    });
                })
                .catch(function () {
                    serviceList.innerHTML = '<div class="field-hint">Failed to load services.</div>';
                });
        }

        function escapeHtml(text) {
            var div = document.createElement('div');
            div.textContent = text == null ? '' : String(text);
            return div.innerHTML;
        }
    </script>
</body>
</html>
