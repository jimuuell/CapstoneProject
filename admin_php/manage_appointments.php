<?php
session_start();
include('../includes/connection.php');
require_once __DIR__ . '/../includes/notifications.php';

// Check if user is logged in and is an admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../auth/login.php');
    exit;
}
function sendCancellationNotification(mysqli $conn, int $appointment_id, string $reason, int $actor_id): void {
    $sql = "SELECT a.consultee_id,
                   av.consultant_id,
                   av.available_date,
                   av.time_start,
                   av.time_end,
                   COALESCE(a.custom_service_name, s.offer_name, 'Service') AS service_name,
                   CONCAT(consultee.first_name,' ',consultee.last_name) AS consultee_name,
                   CONCAT(consultant.first_name,' ',consultant.last_name) AS consultant_name
            FROM appointments a
            JOIN availability av ON a.availability_id = av.availability_id
            JOIN users consultee ON a.consultee_id = consultee.user_id
            JOIN consultants c ON av.consultant_id = c.consultant_id
            JOIN users consultant ON c.consultant_id = consultant.user_id
            LEFT JOIN services s ON a.offer_id = s.offer_id
            WHERE a.appointment_id = ?
            LIMIT 1";
    $stmt = $conn->prepare($sql);
    if (!$stmt) return;
    $stmt->bind_param('i', $appointment_id);
    $stmt->execute();
    $info = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$info) return;

    $consultee_id = (int)$info['consultee_id'];
    $consultant_id = (int)$info['consultant_id'];
    $service = $info['service_name'] ?? 'Service';
    $date = $info['available_date'] ? date('F j, Y', strtotime($info['available_date'])) : 'your scheduled date';
    $timeStart = $info['time_start'] ?? '';
    $timeEnd = $info['time_end'] ?? '';
    $timeStart12 = $timeStart ? (DateTime::createFromFormat('H:i:s', $timeStart) ?: DateTime::createFromFormat('H:i', $timeStart)) : null;
    $timeEnd12 = $timeEnd ? (DateTime::createFromFormat('H:i:s', $timeEnd) ?: DateTime::createFromFormat('H:i', $timeEnd)) : null;
    $timeRange = trim(($timeStart12 ? $timeStart12->format('g:i A') : $timeStart) . ($timeEnd ? ' - ' . ($timeEnd12 ? $timeEnd12->format('g:i A') : $timeEnd) : ''));

    $title = 'Appointment cancelled by admin';
    $bodyConsultee = "Your appointment for {$service} on {$date}" . ($timeRange ? " ({$timeRange})" : "") . " was cancelled by admin. Reason: {$reason}.";
    $bodyConsultant = "The appointment with {$info['consultee_name']} for {$service} on {$date}" . ($timeRange ? " ({$timeRange})" : "") . " was cancelled by admin. Reason: {$reason}.";

    if ($consultee_id) {
        notify_user($conn, $consultee_id, $actor_id, 'appointment_cancelled', $title, $bodyConsultee, '../consultee_php/my_appointments.php', ['appointment_id' => $appointment_id]);
    }
    if ($consultant_id) {
        notify_user($conn, $consultant_id, $actor_id, 'appointment_cancelled', $title, $bodyConsultant, '../consultant_php/appointment.php', ['appointment_id' => $appointment_id]);
    }
}

// Handle appointment actions (cancel, update status)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action']) && isset($_POST['appointment_id'])) {
        $appointment_id = intval($_POST['appointment_id']);
        $action = $_POST['action'];

        if ($action === 'cancel') {
            $reason = $_POST['reason'] ?? 'Cancelled by admin';
            $updateQuery = "UPDATE appointments SET status = 'cancelled', reason_for_cancellation = ? WHERE appointment_id = ?";
            $stmt = $conn->prepare($updateQuery);
            $stmt->bind_param("si", $reason, $appointment_id);
            if ($stmt->execute()) {
                sendCancellationNotification($conn, $appointment_id, $reason, (int)$_SESSION['user_id']);
                $_SESSION['success_message'] = "Appointment cancelled successfully.";
            }
        } elseif ($action === 'update_status') {
            $new_status = $_POST['status'];
            $updateQuery = "UPDATE appointments SET status = ? WHERE appointment_id = ?";
            $stmt = $conn->prepare($updateQuery);
            $stmt->bind_param("si", $new_status, $appointment_id);
            if ($stmt->execute()) {
                $_SESSION['success_message'] = "Appointment status updated successfully.";
            }
        }
        header('Location: manage_appointments.php');
        exit;
    }
}

// Filters
$status_filter = isset($_GET['status']) ? $_GET['status'] : '';
$date_filter = isset($_GET['date']) ? $_GET['date'] : '';
$office_filter = isset($_GET['office']) ? $_GET['office'] : '';
$search = isset($_GET['search']) ? $_GET['search'] : '';

// Build query with filters
$query = "SELECT
    a.appointment_id,
    a.status,
    a.created_at,
    a.reason_for_cancellation,
    a.feedback,
    av.available_date,
    consultee.first_name as consultee_first,
    consultee.last_name as consultee_last,
    consultee.school_id as consultee_id,
    consultant.first_name as consultant_first,
    consultant.last_name as consultant_last,
    o.office_name,
    COALESCE(a.custom_service_name, s.offer_name, 'N/A') as service_name,
    sr.file_path as recording_file,
    sr.created_at as recording_date
FROM appointments a
JOIN availability av ON a.availability_id = av.availability_id
JOIN users consultee ON a.consultee_id = consultee.user_id
JOIN consultants c ON av.consultant_id = c.consultant_id
JOIN users consultant ON c.consultant_id = consultant.user_id
JOIN offices o ON c.office_id = o.office_id
LEFT JOIN services s ON a.offer_id = s.offer_id
LEFT JOIN session_recordings sr ON a.appointment_id = sr.appointment_id
WHERE 1=1";

$params = [];
$types = "";

if (!empty($status_filter)) {
    $query .= " AND a.status = ?";
    $params[] = $status_filter;
    $types .= "s";
}

if (!empty($date_filter)) {
    $query .= " AND DATE(av.available_date) = ?";
    $params[] = $date_filter;
    $types .= "s";
}

if (!empty($office_filter)) {
    $query .= " AND o.office_id = ?";
    $params[] = (int)$office_filter;
    $types .= "i";
}

if (!empty($search)) {
    $query .= " AND (consultee.first_name LIKE ? OR consultee.last_name LIKE ? OR consultant.first_name LIKE ? OR consultant.last_name LIKE ? OR consultee.school_id LIKE ?)";
    $search_term = "%{$search}%";
    $params[] = $search_term;
    $params[] = $search_term;
    $params[] = $search_term;
    $params[] = $search_term;
    $params[] = $search_term;
    $types .= "sssss";
}

$query .= " ORDER BY av.available_date DESC, a.appointment_id DESC";

$stmt = $conn->prepare($query);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$appointmentsResult = $stmt->get_result();

// Get statistics
$statsQuery = "SELECT
    COUNT(*) as total,
    SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved,
    SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
    SUM(CASE WHEN status = 'done' THEN 1 ELSE 0 END) as completed,
    SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled,
    SUM(CASE WHEN status = 'expired' THEN 1 ELSE 0 END) as expired
FROM appointments";
$statsResult = $conn->query($statsQuery);
$stats = $statsResult->fetch_assoc();

// Fetch offices for filter dropdown
$offices = [];
$officesQuery = "SELECT office_id, office_name FROM offices ORDER BY office_name";
$officesResult = $conn->query($officesQuery);
if ($officesResult) {
    while ($row = $officesResult->fetch_assoc()) {
        $offices[] = $row;
    }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Appointments - Admin</title>
    <link rel="stylesheet" href="../style/navbar.css" />
    <link rel="stylesheet" href="../style/admin_dash.css" />
    <link rel="stylesheet" href="../style/footer.css" />
    <style>
        .filters-section {
            background: white;
            padding: 24px;
            border-radius: 12px;
            margin-bottom: 24px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }

        .filters-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 16px;
            margin-top: 16px;
        }

        .filter-group {
            display: flex;
            flex-direction: column;
        }

        .filter-group label {
            font-size: 14px;
            font-weight: 600;
            color: #1f2c6c;
            margin-bottom: 8px;
        }

        .filter-group select,
        .filter-group input {
            padding: 10px 12px;
            border: 2px solid #e0e0e0;
            border-radius: 8px;
            font-size: 14px;
            transition: border-color 0.3s;
        }

        .filter-group select:focus,
        .filter-group input:focus {
            outline: none;
            border-color: #1f2c6c;
        }

        .filter-actions {
            display: flex;
            gap: 12px;
            align-items: flex-end;
        }

        .btn-filter,
        .btn-reset {
            padding: 10px 24px;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            border: none;
            text-decoration: none;
            display: inline-block;
        }

        .btn-filter {
            background: #1f2c6c;
            color: white;
        }

        .btn-filter:hover {
            background: #152047;
        }

        .btn-reset {
            background: #e0e0e0;
            color: #333;
        }

        .btn-reset:hover {
            background: #d0d0d0;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 16px;
            margin-bottom: 24px;
        }

        .stat-card {
            background: white;
            padding: 20px;
            border-radius: 12px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
            text-align: center;
        }

        .stat-card h3 {
            font-size: 14px;
            color: #666;
            margin-bottom: 8px;
            font-weight: 500;
        }

        .stat-card .stat-number {
            font-size: 32px;
            font-weight: 700;
            color: #1f2c6c;
        }

        .stat-card.approved .stat-number { color: #27ae60; }
        .stat-card.pending .stat-number { color: #f39c12; }
        .stat-card.completed .stat-number { color: #3498db; }
        .stat-card.cancelled .stat-number { color: #e74c3c; }
        .stat-card.expired .stat-number { color: #95a5a6; }

        .appointments-table-container {
            background: white;
            padding: 24px;
            border-radius: 12px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
            overflow-x: auto;
        }

        .appointments-table {
            width: 100%;
            border-collapse: collapse;
        }

        .appointments-table thead {
            background: #f8f9fa;
        }

        .appointments-table th {
            padding: 16px;
            text-align: left;
            font-weight: 600;
            color: #1f2c6c;
            border-bottom: 2px solid #e0e0e0;
            font-size: 14px;
        }

        .appointments-table td {
            padding: 16px;
            border-bottom: 1px solid #f0f0f0;
            font-size: 14px;
        }

        .appointments-table tr:hover {
            background: #f8f9fa;
        }

        .status-badge {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            display: inline-block;
        }

        .status-approved { background: #d4edda; color: #155724; }
        .status-pending { background: #fff3cd; color: #856404; }
        .status-done { background: #d1ecf1; color: #0c5460; }
        .status-cancelled { background: #f8d7da; color: #721c24; }
        .status-expired { background: #e2e3e5; color: #383d41; }

        .action-buttons {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }

        .btn-action {
            padding: 6px 12px;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
            border: none;
            transition: all 0.3s;
            text-decoration: none;
            display: inline-block;
        }

        .btn-view {
            background: #3498db;
            color: white;
        }

        .btn-view:hover {
            background: #2980b9;
        }

        .btn-cancel {
            background: #e74c3c;
            color: white;
        }

        .btn-cancel:hover {
            background: #c0392b;
        }

        .btn-delete {
            background: #95a5a6;
            color: white;
        }

        .btn-delete:hover {
            background: #7f8c8d;
        }

        .empty-state {
            text-align: center;
            padding: 40px;
            color: #999;
        }

        .success-message {
            background: #d4edda;
            color: #155724;
            padding: 12px 16px;
            border-radius: 8px;
            margin-bottom: 16px;
            border: 1px solid #c3e6cb;
        }

        .search-box {
            display: flex;
            gap: 12px;
            margin-bottom: 16px;
        }

        .search-box input {
            flex: 1;
            padding: 10px 12px;
            border: 2px solid #e0e0e0;
            border-radius: 8px;
            font-size: 14px;
        }

        .search-box input:focus {
            outline: none;
            border-color: #1f2c6c;
        }

        .search-box button {
            padding: 10px 24px;
            background: #1f2c6c;
            color: white;
            border: none;
            border-radius: 8px;
            font-weight: 600;
            cursor: pointer;
            transition: background 0.3s;
        }

        .search-box button:hover {
            background: #152047;
        }

        /* Modal Styles */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            z-index: 1000;
            align-items: center;
            justify-content: center;
        }

        .modal.active {
            display: flex;
        }

        .modal-content {
            background: white;
            padding: 32px;
            border-radius: 12px;
            max-width: 500px;
            width: 90%;
        }

        .modal-header {
            font-size: 24px;
            font-weight: 700;
            color: #1f2c6c;
            margin-bottom: 16px;
        }

        .modal-body {
            margin-bottom: 24px;
            max-height: 60vh;
            overflow-y: auto;
            padding-right: 8px;
        }

        .modal-body::-webkit-scrollbar {
            width: 8px;
        }

        .modal-body::-webkit-scrollbar-track {
            background: #f1f1f1;
            border-radius: 4px;
        }

        .modal-body::-webkit-scrollbar-thumb {
            background: #1f2c6c;
            border-radius: 4px;
        }

        .modal-body::-webkit-scrollbar-thumb:hover {
            background: #152047;
        }

        .modal-body label {
            display: block;
            font-weight: 600;
            margin-bottom: 8px;
            color: #333;
        }

        .modal-body select,
        .modal-body textarea {
            width: 100%;
            padding: 10px 12px;
            border: 2px solid #e0e0e0;
            border-radius: 8px;
            font-size: 14px;
            margin-bottom: 16px;
        }

        .modal-body textarea {
            resize: vertical;
            min-height: 100px;
        }

        .modal-actions {
            display: flex;
            gap: 12px;
            justify-content: flex-end;
        }

        .btn-modal {
            padding: 10px 24px;
            border-radius: 8px;
            font-weight: 600;
            cursor: pointer;
            border: none;
            transition: all 0.3s;
        }

        .btn-modal-primary {
            background: #1f2c6c;
            color: white;
        }

        .btn-modal-primary:hover {
            background: #152047;
        }

        .btn-modal-secondary {
            background: #e0e0e0;
            color: #333;
        }

        .btn-modal-secondary:hover {
            background: #d0d0d0;
        }

        .btn-modal-danger {
            background: #e74c3c;
            color: white;
        }

        .btn-modal-danger:hover {
            background: #c0392b;
        }
    </style>
</head>
<body>
    <?php require_once __DIR__ . '/../includes/admin_nav.php'; ?>

    <main class="container dashboard-container">
        <div class="dashboard-header-section">
            <h1 class="dashboard-main-title">Manage Appointments</h1>
            <p class="dashboard-subtitle">View and manage all system appointments</p>
        </div>

        <?php if (isset($_SESSION['success_message'])): ?>
            <div class="success-message">
                <?php
                echo htmlspecialchars($_SESSION['success_message']);
                unset($_SESSION['success_message']);
                ?>
            </div>
        <?php endif; ?>

        <!-- Statistics Cards -->
        <div class="stats-grid">
            <div class="stat-card">
                <h3>Total Appointments</h3>
                <div class="stat-number"><?php echo $stats['total']; ?></div>
            </div>
            <div class="stat-card approved">
                <h3>Approved</h3>
                <div class="stat-number"><?php echo $stats['approved']; ?></div>
            </div>
            <div class="stat-card pending">
                <h3>Pending</h3>
                <div class="stat-number"><?php echo $stats['pending']; ?></div>
            </div>
            <div class="stat-card completed">
                <h3>Completed</h3>
                <div class="stat-number"><?php echo $stats['completed'] ?? 0; ?></div>
            </div>
            <div class="stat-card cancelled">
                <h3>Cancelled</h3>
                <div class="stat-number"><?php echo $stats['cancelled'] ?? 0; ?></div>
            </div>
            <div class="stat-card expired">
                <h3>Expired</h3>
                <div class="stat-number"><?php echo $stats['expired']; ?></div>
            </div>
        </div>

        <!-- Filters Section -->
        <div class="filters-section">
            <h2 class="section-title">Filters & Search</h2>
            <form method="GET" action="manage_appointments.php" id="filtersForm">
                <div class="search-box">
                    <input type="text" name="search" id="searchInput" placeholder="Search by consultee/consultant name or ID..." value="<?php echo htmlspecialchars($search); ?>" autocomplete="off">
                </div>
                <div class="filters-grid">
                    <div class="filter-group">
                        <label>Status</label>
                        <select name="status" onchange="this.form.submit()">
                            <option value="">All Statuses</option>
                            <option value="pending" <?php echo $status_filter === 'pending' ? 'selected' : ''; ?>>Pending</option>
                            <option value="approved" <?php echo $status_filter === 'approved' ? 'selected' : ''; ?>>Approved</option>
                            <option value="done" <?php echo $status_filter === 'done' ? 'selected' : ''; ?>>Completed</option>
                            <option value="cancelled" <?php echo $status_filter === 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                            <option value="expired" <?php echo $status_filter === 'expired' ? 'selected' : ''; ?>>Expired</option>
                        </select>
                    </div>
                    <div class="filter-group">
                        <label>Date</label>
                        <input type="date" name="date" value="<?php echo htmlspecialchars($date_filter); ?>" onchange="this.form.submit()">
                    </div>
                    <div class="filter-group">
                        <label>Office</label>
                        <select name="office" onchange="this.form.submit()">
                            <option value="">All Offices</option>
                            <?php foreach ($offices as $office): ?>
                                <option value="<?php echo (int)$office['office_id']; ?>" <?php echo (string)$office_filter === (string)$office['office_id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($office['office_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </form>
        </div>

        <!-- Appointments Table -->
        <div class="appointments-table-container">
            <h2 class="section-title" style="margin-bottom: 16px;">All Appointments</h2>
            <?php if ($appointmentsResult->num_rows > 0): ?>
                <table class="appointments-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Consultee</th>
                            <th>Consultant</th>
                            <th>Office / Service</th>
                            <th>Date & Time</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while($row = $appointmentsResult->fetch_assoc()): ?>
                            <tr>
                                <td><strong>#<?php echo $row['appointment_id']; ?></strong></td>
                                <td>
                                    <?php echo htmlspecialchars($row['consultee_first'] . ' ' . $row['consultee_last']); ?>
                                    <br><small style="color: #666;"><?php echo htmlspecialchars($row['consultee_id']); ?></small>
                                </td>
                                <td>
                                    <?php echo htmlspecialchars($row['consultant_first'] . ' ' . $row['consultant_last']); ?>
                                </td>
                                <td>
                                    <strong><?php echo htmlspecialchars($row['office_name']); ?></strong>
                                    <br><small style="color: #666;"><?php echo htmlspecialchars($row['service_name']); ?></small>
                                </td>
                                <td>
                                    <?php echo date('M d, Y', strtotime($row['available_date'])); ?>
                                </td>
                                <td>
                                    <span class="status-badge status-<?php echo $row['status']; ?>">
                                        <?php echo ucfirst($row['status']); ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="action-buttons">
                                        <button class="btn-action btn-view" onclick='viewAppointment(<?php echo json_encode([
                                            "id" => $row["appointment_id"],
                                            "status" => $row["status"],
                                            "consultee" => $row["consultee_first"] . " " . $row["consultee_last"],
                                            "consultee_id" => $row["consultee_id"],
                                            "consultant" => $row["consultant_first"] . " " . $row["consultant_last"],
                                            "office" => $row["office_name"],
                                            "service" => $row["service_name"],
                                            "date" => date("F d, Y", strtotime($row["available_date"])),
                                            "created" => date("F d, Y h:i A", strtotime($row["created_at"])),
                                            "recording_file" => $row["recording_file"],
                                            "recording_date" => $row["recording_date"] ? date("F d, Y h:i A", strtotime($row["recording_date"])) : null,
                                            "cancellation_reason" => $row["reason_for_cancellation"],
                                            "feedback" => $row["feedback"]
                                        ]); ?>)'>View</button>
                                    </div>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <div class="empty-state">
                    <p>No appointments found matching your criteria.</p>
                </div>
            <?php endif; ?>
        </div>
    </main>

    <!-- Cancel Modal (Removed) -->

    <!-- View Details Modal -->
    <div id="viewModal" class="modal">
        <div class="modal-content" style="max-width: 600px;">
            <div class="modal-header">Appointment Details</div>
            <div class="modal-body">
                <div style="display: grid; gap: 16px;">
                    <div>
                        <label style="font-weight: 600; color: #1f2c6c; display: block; margin-bottom: 4px;">Appointment ID:</label>
                        <p id="view_id" style="margin: 0; font-size: 16px;">#000</p>
                    </div>
                    <div>
                        <label style="font-weight: 600; color: #1f2c6c; display: block; margin-bottom: 4px;">Status:</label>
                        <span id="view_status" class="status-badge">-</span>
                    </div>
                    <div>
                        <label style="font-weight: 600; color: #1f2c6c; display: block; margin-bottom: 4px;">Consultee:</label>
                        <p id="view_consultee" style="margin: 0; font-size: 16px;">-</p>
                        <small id="view_consultee_id" style="color: #666;">-</small>
                    </div>
                    <div>
                        <label style="font-weight: 600; color: #1f2c6c; display: block; margin-bottom: 4px;">Consultant:</label>
                        <p id="view_consultant" style="margin: 0; font-size: 16px;">-</p>
                    </div>
                    <div>
                        <label style="font-weight: 600; color: #1f2c6c; display: block; margin-bottom: 4px;">Office:</label>
                        <p id="view_office" style="margin: 0; font-size: 16px;">-</p>
                    </div>
                    <div>
                        <label style="font-weight: 600; color: #1f2c6c; display: block; margin-bottom: 4px;">Service:</label>
                        <p id="view_service" style="margin: 0; font-size: 16px;">-</p>
                    </div>
                    <div>
                        <label style="font-weight: 600; color: #1f2c6c; display: block; margin-bottom: 4px;">Appointment Date:</label>
                        <p id="view_date" style="margin: 0; font-size: 16px;">-</p>
                    </div>
                    <div>
                        <label style="font-weight: 600; color: #1f2c6c; display: block; margin-bottom: 4px;">Created At:</label>
                        <p id="view_created" style="margin: 0; font-size: 14px; color: #666;">-</p>
                    </div>
                    <div id="cancellationSection" style="border-top: 2px solid #e74c3c; padding-top: 16px; margin-top: 8px; display: none; background: #fff5f5; padding: 12px; border-radius: 6px;">
                        <label style="font-weight: 600; color: #721c24; display: block; margin-bottom: 4px;">❌ Cancellation Reason:</label>
                        <p id="view_cancellation_reason" style="margin: 0; font-size: 14px; color: #721c24;">-</p>
                    </div>
                    <div id="recordingSection" style="border-top: 2px solid #e0e0e0; padding-top: 16px; margin-top: 8px; display: none;">
                        <label style="font-weight: 600; color: #1f2c6c; display: block; margin-bottom: 4px;">🎙️ Session Recording:</label>
                        <p id="view_recording" style="margin: 0; font-size: 14px; color: #666;">No recording available</p>
                        <a id="view_recording_link" href="#" target="_blank" style="display: none; margin-top: 8px; padding: 8px 16px; background: #3498db; color: white; text-decoration: none; border-radius: 6px; font-weight: 600; font-size: 12px; display: inline-block;">📥 Download Recording</a>
                    </div>
                    <div id="feedbackSection" style="border-top: 2px solid #e0e0e0; padding-top: 16px; margin-top: 8px; display: none; background: #f0f8ff; padding: 12px; border-radius: 6px;">
                        <label style="font-weight: 600; color: #1f2c6c; display: block; margin-bottom: 4px;">💬 Consultee Feedback:</label>
                        <p id="view_feedback" style="margin: 0; font-size: 14px; color: #333; line-height: 1.5;">No feedback provided</p>
                    </div>
                </div>
            </div>
            <div class="modal-actions">
                <button type="button" class="btn-modal btn-modal-secondary" onclick="closeModal('viewModal')">Close</button>
            </div>
        </div>
    </div>

    <!-- Delete Modal (Removed) -->

    <footer>
        <div class="footer-content">
            <p>© 2025 BPC LINK | Online Appointment Management System</p>
            <p>Developed by BS Information Systems Students - Bulacan Polytechnic College</p>
        </div>
    </footer>

    <script>
        // Auto-search with debounce
        (function() {
            var searchInput = document.getElementById('searchInput');
            var filtersForm = document.getElementById('filtersForm');
            var debounceTimer;
            if (searchInput && filtersForm) {
                searchInput.addEventListener('input', function() {
                    clearTimeout(debounceTimer);
                    debounceTimer = setTimeout(function() {
                        filtersForm.submit();
                    }, 400);
                });
            }
        })();

        function closeModal(modalId) {
            document.getElementById(modalId).classList.remove('active');
        }

        function viewAppointment(data) {
            // Populate the view modal with appointment data
            document.getElementById('view_id').textContent = '#' + data.id;
            document.getElementById('view_consultee').textContent = data.consultee;
            document.getElementById('view_consultee_id').textContent = data.consultee_id;
            document.getElementById('view_consultant').textContent = data.consultant;
            document.getElementById('view_office').textContent = data.office;
            document.getElementById('view_service').textContent = data.service;
            document.getElementById('view_date').textContent = data.date;
            document.getElementById('view_created').textContent = data.created;

            // Handle cancellation reason - only show for cancelled appointments
            const cancellationSection = document.getElementById('cancellationSection');
            const cancellationReasonElement = document.getElementById('view_cancellation_reason');

            if (data.status === 'cancelled') {
                cancellationSection.style.display = 'block';
                cancellationReasonElement.textContent = data.cancellation_reason || 'No reason provided';
            } else {
                cancellationSection.style.display = 'none';
            }

            // Handle recording data - only show for done appointments
            const recordingSection = document.getElementById('recordingSection');
            const recordingElement = document.getElementById('view_recording');
            const recordingLink = document.getElementById('view_recording_link');

            // Handle feedback - only show for done appointments
            const feedbackSection = document.getElementById('feedbackSection');
            const feedbackElement = document.getElementById('view_feedback');

            if (data.status === 'done') {
                recordingSection.style.display = 'block';
                feedbackSection.style.display = 'block';
                if (data.recording_file) {
                    recordingElement.textContent = 'Recording: ' + data.recording_date;
                    recordingLink.href = data.recording_file;
                    recordingLink.style.display = 'inline-block';
                } else {
                    recordingElement.textContent = 'No recording available';
                    recordingLink.style.display = 'none';
                }
                if (data.feedback) {
                    feedbackElement.textContent = data.feedback;
                } else {
                    feedbackElement.textContent = 'No feedback provided';
                }
            } else {
                // Hide both sections for non-done appointments
                recordingSection.style.display = 'none';
                feedbackSection.style.display = 'none';
            }

            // Update status badge
            const statusBadge = document.getElementById('view_status');
            statusBadge.textContent = data.status.charAt(0).toUpperCase() + data.status.slice(1);
            statusBadge.className = 'status-badge status-' + data.status;

            // Show the modal
            document.getElementById('viewModal').classList.add('active');
        }

        // Close modal when clicking outside
        window.onclick = function(event) {
            if (event.target.classList.contains('modal')) {
                event.target.classList.remove('active');
            }
        }
    </script>
</body>
</html>
