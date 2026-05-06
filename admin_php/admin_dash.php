<?php
session_start();
include('../includes/connection.php');


if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../auth/login.php');
    exit;
}


$totalUsersQuery = "SELECT COUNT(*) as total_users FROM users";
$totalUsersResult = $conn->query($totalUsersQuery);
$totalUsers = $totalUsersResult->fetch_assoc()['total_users'];


$totalAppointmentsQuery = "SELECT COUNT(*) as total_appointments FROM appointments";
$totalAppointmentsResult = $conn->query($totalAppointmentsQuery);
$totalAppointments = $totalAppointmentsResult->fetch_assoc()['total_appointments'];


$totalConsultantsQuery = "SELECT COUNT(*) as total_consultants FROM consultants";
$totalConsultantsResult = $conn->query($totalConsultantsQuery);
$totalConsultants = $totalConsultantsResult->fetch_assoc()['total_consultants'];


$totalConsulteesQuery = "SELECT COUNT(*) as total_consultees FROM consultees";
$totalConsulteesResult = $conn->query($totalConsulteesQuery);
$totalConsultees = $totalConsulteesResult->fetch_assoc()['total_consultees'];



$completedQuery = "SELECT COUNT(*) as completed FROM appointments WHERE status = 'done'";
$completedResult = $conn->query($completedQuery);
$completed = $completedResult->fetch_assoc()['completed'] ?? 0;

$completionRate = $totalAppointments > 0 ? round(($completed / $totalAppointments) * 100, 1) : 0;


$cancelledQuery = "SELECT COUNT(*) as cancelled FROM appointments WHERE status = 'cancelled'";
$cancelledResult = $conn->query($cancelledQuery);
$cancelled = $cancelledResult->fetch_assoc()['cancelled'] ?? 0;

$cancellationRate = $totalAppointments > 0 ? round(($cancelled / $totalAppointments) * 100, 1) : 0;


$waitTimeQuery = "SELECT AVG(TIMESTAMPDIFF(MINUTE, a.created_at, av.available_date)) as avg_wait 
                  FROM appointments a 
                  JOIN availability av ON a.availability_id = av.availability_id 
                  WHERE a.status = 'done'";
$waitTimeResult = $conn->query($waitTimeQuery);
$avgWaitTime = $waitTimeResult->fetch_assoc()['avg_wait'] ?? 0;



$pendingCancelQuery = "SELECT COUNT(*) as pending FROM cancellation_requests WHERE status = 'pending'";
$pendingCancelResult = $conn->query($pendingCancelQuery);
$pendingCancellations = $pendingCancelResult->fetch_assoc()['pending'] ?? 0;


$pendingRescheduleQuery = "SELECT COUNT(*) as pending FROM reschedule_requests WHERE status = 'pending'";
$pendingRescheduleResult = $conn->query($pendingRescheduleQuery);
$pendingReschedules = $pendingRescheduleResult->fetch_assoc()['pending'] ?? 0;


$cancelDetailsQuery = "SELECT cr.*, u.first_name, u.last_name 
                      FROM cancellation_requests cr 
                      JOIN appointments a ON cr.appointment_id = a.appointment_id
                      JOIN users u ON a.consultee_id = u.user_id 
                      WHERE cr.status = 'pending' 
                      ORDER BY cr.created_at DESC LIMIT 5";
$cancelDetails = $conn->query($cancelDetailsQuery);

$rescheduleDetailsQuery = "SELECT rr.*, u.first_name, u.last_name 
                          FROM reschedule_requests rr 
                          JOIN appointments a ON rr.appointment_id = a.appointment_id
                          JOIN users u ON a.consultee_id = u.user_id 
                          WHERE rr.status = 'pending' 
                          ORDER BY rr.created_at DESC LIMIT 5";
$rescheduleDetails = $conn->query($rescheduleDetailsQuery);



$expiredQuery = "SELECT COUNT(*) as expired FROM appointments WHERE status = 'expired'";
$expiredResult = $conn->query($expiredQuery);
$expiredAppointments = $expiredResult->fetch_assoc()['expired'] ?? 0;


$gapsQuery = "SELECT COUNT(*) as gaps FROM appointments a 
             WHERE a.availability_id NOT IN (SELECT availability_id FROM availability)";
$gapsResult = $conn->query($gapsQuery);
$availabilityGaps = $gapsResult->fetch_assoc()['gaps'] ?? 0;


$unreadNotifQuery = "SELECT COUNT(*) as unread FROM notifications WHERE is_read = 0";
$unreadNotifResult = $conn->query($unreadNotifQuery);
$unreadNotifications = $unreadNotifResult->fetch_assoc()['unread'] ?? 0;



$heatmapQuery = "SELECT DATE(av.available_date) as date, COUNT(a.appointment_id) as count
                 FROM appointments a
                 JOIN availability av ON a.availability_id = av.availability_id
                 WHERE av.available_date >= CURDATE() AND av.available_date < DATE_ADD(CURDATE(), INTERVAL 7 DAY)
                 AND a.status = 'approved'
                 GROUP BY DATE(av.available_date)
                 ORDER BY av.available_date";
$heatmapResult = $conn->query($heatmapQuery);
$heatmapData = [];
while ($row = $heatmapResult->fetch_assoc()) {
    $heatmapData[$row['date']] = $row['count'];
}



$topConsultantsQuery = "SELECT c.consultant_id, u.first_name, u.last_name, COUNT(a.appointment_id) as completed_count
                        FROM consultants c
                        JOIN users u ON c.consultant_id = u.user_id
                        LEFT JOIN availability av ON c.consultant_id = av.consultant_id
                        LEFT JOIN appointments a ON av.availability_id = a.availability_id AND a.status = 'done'
                        GROUP BY c.consultant_id, u.first_name, u.last_name
                        ORDER BY completed_count DESC
                        LIMIT 5";
$topConsultants = $conn->query($topConsultantsQuery);


$officePerformanceQuery = "SELECT o.office_id, o.office_name, 
                          COUNT(a.appointment_id) as total_appointments,
                          SUM(CASE WHEN a.status = 'done' THEN 1 ELSE 0 END) as completed,
                          SUM(CASE WHEN a.status = 'cancelled' THEN 1 ELSE 0 END) as cancelled
                          FROM offices o
                          LEFT JOIN consultants c ON o.office_id = c.office_id
                          LEFT JOIN availability av ON c.consultant_id = av.consultant_id
                          LEFT JOIN appointments a ON av.availability_id = a.availability_id
                          GROUP BY o.office_id, o.office_name
                          ORDER BY total_appointments DESC";
$officePerformance = $conn->query($officePerformanceQuery);


$recentActivityQuery = "SELECT 'appointment' as type, 'completed' as status, a.appointment_id as id, u.first_name, u.last_name, a.created_at
                       FROM appointments a
                       JOIN users u ON a.consultee_id = u.user_id
                       WHERE a.status = 'done'
                       UNION ALL
                       SELECT 'cancellation', 'requested', cr.id, u.first_name, u.last_name, cr.created_at
                       FROM cancellation_requests cr
                       JOIN appointments a ON cr.appointment_id = a.appointment_id
                       JOIN users u ON a.consultee_id = u.user_id
                       UNION ALL
                       SELECT 'announcement', 'posted', ann.announcement_id, u.first_name, u.last_name, ann.created_at
                       FROM announcements ann
                       JOIN users u ON ann.consultant_id = u.user_id
                       WHERE ann.status = 'posted'
                       ORDER BY created_at DESC
                       LIMIT 10";
$recentActivity = $conn->query($recentActivityQuery);


$announcementImpactQuery = "SELECT ann.announcement_id, ann.subject, 
                            COUNT(DISTINCT at.id) as total_targets,
                            MAX(at.is_public) as is_public
                            FROM announcements ann
                            LEFT JOIN announcement_targets at ON ann.announcement_id = at.announcement_id
                            WHERE ann.status = 'posted'
                            GROUP BY ann.announcement_id, ann.subject
                            ORDER BY ann.created_at DESC
                            LIMIT 5";
$announcementImpact = $conn->query($announcementImpactQuery);

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard</title>
    <link rel="stylesheet" href="../style/navbar.css" />
    <link rel="stylesheet" href="../style/admin_dash.css" />
    <link rel="stylesheet" href="../style/footer.css" />
</head>
<body>
    <?php require_once __DIR__ . '/../includes/admin_nav.php'; ?>

    <main class="container dashboard-container">
        <div class="dashboard-header-section">
            <h1 class="dashboard-main-title">Admin Dashboard</h1>
            <p class="dashboard-subtitle">Complete System Overview & Management</p>
        </div>

        
        <div class="dashboard-section">
            <h2 class="section-title">System Overview</h2>
            <div class="dashboard-cards">
                <div class="card">
                    <h3>Total Users</h3>
                    <p><?php echo $totalUsers; ?></p>
                </div>
                <div class="card">
                    <h3>Total Appointments</h3>
                    <p><?php echo $totalAppointments; ?></p>
                </div>
                <div class="card">
                    <h3>Total Consultants</h3>
                    <p><?php echo $totalConsultants; ?></p>
                </div>
                <div class="card">
                    <h3>Total Consultees</h3>
                    <p><?php echo $totalConsultees; ?></p>
                </div>
            </div>
        </div>

        
        <div class="dashboard-section">
            <h2 class="section-title">Real-Time Analytics</h2>
            <div class="analytics-grid">
                <div class="analytics-card">
                    <div class="analytics-header">
                        <h3>Completion Rate</h3>
                        <span class="badge badge-success"><?php echo $completionRate; ?>%</span>
                    </div>
                    <p class="analytics-stat"><?php echo $completed; ?> of <?php echo $totalAppointments; ?> completed</p>
                </div>
                <div class="analytics-card">
                    <div class="analytics-header">
                        <h3>Cancellation Rate</h3>
                        <span class="badge badge-warning"><?php echo $cancellationRate; ?>%</span>
                    </div>
                    <p class="analytics-stat"><?php echo $cancelled; ?> appointments cancelled</p>
                </div>
                <div class="analytics-card">
                    <div class="analytics-header">
                        <h3>Avg Wait Time</h3>
                        <span class="badge badge-info"><?php echo round($avgWaitTime); ?> min</span>
                    </div>
                    <p class="analytics-stat">Average time to appointment</p>
                </div>
                <div class="analytics-card">
                    <div class="analytics-header">
                        <h3>Expired Appointments</h3>
                        <span class="badge badge-danger"><?php echo $expiredAppointments; ?></span>
                    </div>
                    <p class="analytics-stat">Need cleanup</p>
                </div>
            </div>
        </div>

        
        <div class="dashboard-section">
            <h2 class="section-title">⚠️ System Alerts & Pending Actions</h2>
            <div class="alerts-grid">
                <div class="alert-card alert-warning">
                    <div class="alert-icon">🔗</div>
                    <div class="alert-content">
                        <h3 style="color: #721c24; margin: 0 0 8px 0; font-weight: 600;">Availability Gaps</h3>
                        <p class="alert-number" style="color: #721c24; font-size: 2em; font-weight: 700; margin: 0 0 8px 0;"><?php echo $availabilityGaps; ?></p>
                        <a href="#" class="alert-link" style="color: #721c24; text-decoration: none; font-weight: 500;">Review →</a>
                    </div>
                </div>
                <div class="alert-card alert-info">
                    <div class="alert-icon">🔔</div>
                    <div class="alert-content">
                        <h3 style="color: #0c5460; margin: 0 0 8px 0; font-weight: 600;">Unread Notifications</h3>
                        <p class="alert-number" style="color: #0c5460; font-size: 2em; font-weight: 700; margin: 0 0 8px 0;"><?php echo $unreadNotifications; ?></p>
                        <a href="#" class="alert-link" style="color: #0c5460; text-decoration: none; font-weight: 500;">View All →</a>
                    </div>
                </div>
            </div>
        </div>

        
        <div class="dashboard-section">
            <h2 class="section-title">🏆 Top Performing Consultants</h2>
            <div class="performers-table">
                <table>
                    <thead>
                        <tr>
                            <th>Rank</th>
                            <th>Consultant Name</th>
                            <th>Completed Appointments</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $rank = 1;
                        while($row = $topConsultants->fetch_assoc()): 
                        ?>
                            <tr>
                                <td class="rank-cell">
                                    <?php if ($rank == 1): ?>
                                        <span class="medal">🥇</span>
                                    <?php elseif ($rank == 2): ?>
                                        <span class="medal">🥈</span>
                                    <?php elseif ($rank == 3): ?>
                                        <span class="medal">🥉</span>
                                    <?php else: ?>
                                        #<?php echo $rank; ?>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo htmlspecialchars($row['first_name'] . ' ' . $row['last_name']); ?></td>
                                <td><strong><?php echo $row['completed_count'] ?? 0; ?></strong></td>
                            </tr>
                        <?php 
                        $rank++;
                        endwhile; 
                        ?>
                    </tbody>
                </table>
            </div>
        </div>

        
        <div class="dashboard-section">
            <h2 class="section-title">📍 Office Performance Summary</h2>
            <div class="office-grid">
                <?php while($row = $officePerformance->fetch_assoc()): ?>
                    <div class="office-card">
                        <h3><?php echo htmlspecialchars($row['office_name']); ?></h3>
                        <div class="office-stats">
                            <div class="stat-item">
                                <span class="stat-label">Total</span>
                                <span class="stat-value"><?php echo $row['total_appointments'] ?? 0; ?></span>
                            </div>
                            <div class="stat-item">
                                <span class="stat-label">Completed</span>
                                <span class="stat-value" style="color: #27ae60;"><?php echo $row['completed'] ?? 0; ?></span>
                            </div>
                            <div class="stat-item">
                                <span class="stat-label">Cancelled</span>
                                <span class="stat-value" style="color: #e74c3c;"><?php echo $row['cancelled'] ?? 0; ?></span>
                            </div>
                        </div>
                    </div>
                <?php endwhile; ?>
            </div>
        </div>

        
        <div class="dashboard-section">
            <h2 class="section-title">📅 Busiest Days (Next 7 Days)</h2>
            <div class="heatmap-container">
                <?php 
                $today = date('Y-m-d');
                for ($i = 0; $i < 7; $i++) {
                    $date = date('Y-m-d', strtotime("+$i days", strtotime($today)));
                    $count = $heatmapData[$date] ?? 0;
                    $dayName = date('D', strtotime($date));
                    $dateOnly = date('d', strtotime($date));
                    

                    if ($count == 0) $intensity = 'intensity-0';
                    elseif ($count <= 2) $intensity = 'intensity-1';
                    elseif ($count <= 5) $intensity = 'intensity-2';
                    elseif ($count <= 8) $intensity = 'intensity-3';
                    else $intensity = 'intensity-4';
                ?>
                    <div class="heatmap-day <?php echo $intensity; ?>" title="<?php echo $count; ?> appointments">
                        <div class="day-name"><?php echo $dayName; ?></div>
                        <div class="day-date"><?php echo $dateOnly; ?></div>
                        <div class="day-count"><?php echo $count; ?></div>
                    </div>
                <?php } ?>
            </div>
        </div>

        
        <div class="dashboard-section">
            <h2 class="section-title">📢 Recent System Activity</h2>
            <div class="activity-feed">
                <?php while($row = $recentActivity->fetch_assoc()): ?>
                    <div class="activity-item">
                        <div class="activity-icon">
                            <?php 
                            if ($row['type'] == 'appointment') echo '✓';
                            elseif ($row['type'] == 'cancellation') echo '✕';
                            elseif ($row['type'] == 'announcement') echo '📢';
                            ?>
                        </div>
                        <div class="activity-content">
                            <p class="activity-text">
                                <strong><?php echo htmlspecialchars($row['first_name'] . ' ' . $row['last_name']); ?></strong>
                                <?php 
                                if ($row['type'] == 'appointment') echo 'completed an appointment';
                                elseif ($row['type'] == 'cancellation') echo 'requested a cancellation';
                                elseif ($row['type'] == 'announcement') echo 'posted an announcement';
                                ?>
                            </p>
                            <span class="activity-time"><?php echo date('M d, Y \a\t H:i', strtotime($row['created_at'])); ?></span>
                        </div>
                    </div>
                <?php endwhile; ?>
            </div>
        </div>

        
        <div class="dashboard-section">
            <h2 class="section-title">📣 Announcement Impact</h2>
            <div class="announcements-table">
                <table>
                    <thead>
                        <tr>
                            <th>Subject</th>
                            <th>Reach</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while($row = $announcementImpact->fetch_assoc()): ?>
                            <tr>
                                <td><?php echo htmlspecialchars(substr($row['subject'], 0, 50)); ?></td>
                                <td>
                                    <?php 
                                    if ($row['is_public']) {
                                        echo '<span class="badge-public">Public to All</span>';
                                    } else {
                                        echo $row['total_targets'] . ' targeted groups';
                                    }
                                    ?>
                                </td>
                                <td><span class="badge badge-success">Posted</span></td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>

        
        <div class="dashboard-section">
            <h2 class="section-title">⚡ Quick Actions</h2>
            <div class="quick-actions-grid">
                <a href="../admin_php/manage_users.php" class="quick-action-btn">
                    <div class="action-icon">👥</div>
                    <div class="action-text">Manage Users</div>
                </a>
                <a href="../consultant_php/appointment.php" class="quick-action-btn">
                    <div class="action-icon">📅</div>
                    <div class="action-text">View Appointments</div>
                </a>
                <a href="../admin_php/admin_dash.php" class="quick-action-btn">
                    <div class="action-icon">📊</div>
                    <div class="action-text">Refresh Dashboard</div>
                </a>
                <a href="../includes/admin_nav.php" class="quick-action-btn">
                    <div class="action-icon">⚙️</div>
                    <div class="action-text">System Settings</div>
                </a>
            </div>
        </div>

    </main>

    <footer>
        <div class="footer-content">
            <p>© 2025 BPC LINK | Online Appointment Management System</p>
            <p>Developed by BS Information Systems Students - Bulacan Polytechnic College</p>
        </div>
    </footer>
</body>
</html>
