<?php
// includes/admin_nav.php

// Get the current page name
$current_page = basename($_SERVER['PHP_SELF']);

// Pending cancellation requests count (badge)
$pendingRequestsCount = 0;
if (isset($conn) && $conn instanceof mysqli) {
    $conn->query("CREATE TABLE IF NOT EXISTS schedule_cancellation_requests (
      id INT AUTO_INCREMENT PRIMARY KEY,
      consultant_id INT NOT NULL,
      schedule_date DATE NOT NULL,
      brief_reason VARCHAR(255) NOT NULL,
      detailed_explanation TEXT NOT NULL,
      status ENUM('pending','approved','rejected') DEFAULT 'pending',
      created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
      updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      KEY idx_consultant (consultant_id),
      KEY idx_status (status),
      KEY idx_date (schedule_date)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $conn->query("CREATE TABLE IF NOT EXISTS appointment_cancellation_requests (
      id INT AUTO_INCREMENT PRIMARY KEY,
      consultant_id INT NOT NULL,
      appointment_id INT NOT NULL,
      appointment_date DATE NOT NULL,
      brief_reason VARCHAR(255) NOT NULL,
      detailed_explanation TEXT NOT NULL,
      status ENUM('pending','approved','rejected') DEFAULT 'pending',
      created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
      updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      KEY idx_consultant (consultant_id),
      KEY idx_appointment (appointment_id),
      KEY idx_status (status),
      KEY idx_date (appointment_date)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $colCheck = $conn->query("SHOW COLUMNS FROM appointment_cancellation_requests LIKE 'appointment_id'");
    if ($colCheck && $colCheck->num_rows === 0) {
        $conn->query("ALTER TABLE appointment_cancellation_requests ADD COLUMN appointment_id INT NOT NULL AFTER consultant_id, ADD KEY idx_appointment (appointment_id)");
    }

    $stmtCount = $conn->prepare("SELECT
        (SELECT COUNT(*) FROM schedule_cancellation_requests WHERE status = 'pending')
        +
        (SELECT COUNT(*) FROM appointment_cancellation_requests WHERE status = 'pending')
        AS cnt
    ");
    if ($stmtCount) {
        $stmtCount->execute();
        $resCount = $stmtCount->get_result();
        if ($row = $resCount->fetch_assoc()) {
            $pendingRequestsCount = (int)$row['cnt'];
        }
        $stmtCount->close();
    }
}
?>
<header>
    <div class="logo">
        <img src="../assets/logo.png" alt="BPC Logo">
        <h1><a href="admin_dash.php" class="home-link">BPC LINK</a></h1>
    </div>
    <nav>
        <ul>
            <li><a href="admin_dash.php" class="<?php echo ($current_page == 'admin_dash.php') ? 'active' : ''; ?>">Dashboard</a></li>
            <li><a href="manage_users.php" class="<?php echo ($current_page == 'manage_users.php') ? 'active' : ''; ?>">Users</a></li>
            <li><a href="manage_appointments.php" class="<?php echo ($current_page == 'manage_appointments.php') ? 'active' : ''; ?>">Appointments</a></li>
            <li>
                <a href="manage_requests.php" class="<?php echo trim((($current_page == 'manage_requests.php') ? 'active' : '') . ' nav-link-with-badge'); ?>">
                    Requests
                    <?php if ($pendingRequestsCount > 0): ?>
                        <span class="nav-badge"><?php echo $pendingRequestsCount; ?></span>
                    <?php endif; ?>
                </a>
            </li>
            <li><a href="manage_announcements.php" class="<?php echo ($current_page == 'manage_announcements.php') ? 'active' : ''; ?>">Announcements</a></li>
            <li><a href="../auth/logout.php">Logout</a></li>
        </ul>
    </nav>
</header>
