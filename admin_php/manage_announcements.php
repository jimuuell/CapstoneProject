<?php
session_start();
include('../includes/connection.php');

// Check if user is logged in and is an admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../auth/login.php');
    exit;
}

// Ensure the display preference columns exist; add them once if missing
function ensureAnnouncementDisplayColumns(mysqli $conn): void {
  static $checked = false;
  if ($checked) return;
  $checked = true;
  $cols = ['show_consultant_name', 'show_office_name'];
  foreach ($cols as $col) {
    $res = $conn->query("SHOW COLUMNS FROM announcements LIKE '" . $conn->real_escape_string($col) . "'");
    $exists = $res && $res->num_rows > 0;
    if ($res) $res->close();
    if (!$exists) {
      $conn->query("ALTER TABLE announcements ADD COLUMN `{$col}` TINYINT(1) NOT NULL DEFAULT 1");
    }
  }
}

ensureAnnouncementDisplayColumns($conn);

// Ensure consultant_id allows NULL for system announcements
$conn->query("ALTER TABLE announcements MODIFY COLUMN consultant_id INT(11) NULL");

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // Create system-wide announcement
    if ($action === 'create') {
        $subject = trim($_POST['subject'] ?? '');
        $content = trim($_POST['content'] ?? '');
        $expiration = trim($_POST['expiration_date'] ?? '');
        $visibility_type = $_POST['visibility_type'] ?? 'public';
        $is_public = ($visibility_type === 'public') ? 1 : 0;

        $errors = [];
        if ($subject === '') $errors[] = 'Subject is required';
        if ($content === '') $errors[] = 'Content is required';

        // Validate targeting if not public
        if (!$is_public) {
            $targets = $_POST['announcement_targets'] ?? [];
            if (empty($targets)) {
                $errors[] = 'Please select at least one target group for specific announcements';
            }
        }

        if (empty($errors)) {
            $exp = $expiration !== '' ? $expiration : null;
            $system_consultant_id = null; // NULL represents system/admin announcement
            $status = 'posted';
            $show_consultant_name = 0; // Don't show consultant name for system announcements
            $show_office_name = 0; // Don't show office name for system announcements

            // Insert as system announcement (consultant_id = NULL for admin)
            $ins = $conn->prepare("INSERT INTO announcements (consultant_id, subject, content, expiration_date, status, show_consultant_name, show_office_name) VALUES (?, ?, ?, ?, ?, ?, ?)");
            if ($ins) {
                $ins->bind_param('issssii', $system_consultant_id, $subject, $content, $exp, $status, $show_consultant_name, $show_office_name);
                $ins->execute();
                $aid = $conn->insert_id;
                $ins->close();

                // Insert targets
                if ($is_public) {
                    $ins_target = $conn->prepare("INSERT INTO announcement_targets (announcement_id, is_public) VALUES (?, 1)");
                    if ($ins_target) {
                        $ins_target->bind_param('i', $aid);
                        $ins_target->execute();
                        $ins_target->close();
                    }
                } else {
                    $targets = $_POST['announcement_targets'] ?? [];
                    foreach ($targets as $target) {
                        $parts = explode('|', $target);
                        $year = $parts[0] ?? null;
                        $course = $parts[1] ?? null;
                        $section = $parts[2] ?? null;
                        $ins_target = $conn->prepare("INSERT INTO announcement_targets (announcement_id, is_public, year_level, course, section) VALUES (?, 0, ?, ?, ?)");
                        if ($ins_target) {
                            $ins_target->bind_param('isss', $aid, $year, $course, $section);
                            $ins_target->execute();
                            $ins_target->close();
                        }
                    }
                }

                $_SESSION['success'] = 'System announcement created successfully.';
            } else {
                $_SESSION['error'] = 'Database error.';
            }
        } else {
            $_SESSION['error'] = implode('; ', $errors);
        }
        header('Location: manage_announcements.php');
        exit;
    }

    // Edit announcement (admin can only edit system announcements)
    if ($action === 'edit') {
        $aid = (int)($_POST['announcement_id'] ?? 0);
        $subject = trim($_POST['subject'] ?? '');
        $content = trim($_POST['content'] ?? '');
        $expiration = trim($_POST['expiration_date'] ?? '');
        $visibility_type = $_POST['visibility_type'] ?? 'public';
        $is_public = ($visibility_type === 'public') ? 1 : 0;

        if ($aid > 0) {
            // Verify this is a system announcement (consultant_id IS NULL)
            $verify = $conn->prepare("SELECT consultant_id FROM announcements WHERE announcement_id = ? LIMIT 1");
            $verify->bind_param('i', $aid);
            $verify->execute();
            $vres = $verify->get_result();
            $verify->close();

            if ($vres && $vres->num_rows > 0) {
                $vrow = $vres->fetch_assoc();
                if ($vrow['consultant_id'] === NULL && $subject !== '' && $content !== '') {
                    $exp = $expiration !== '' ? $expiration : null;
                    $u = $conn->prepare("UPDATE announcements SET subject = ?, content = ?, expiration_date = ? WHERE announcement_id = ?");
                    if ($u) {
                        $u->bind_param('sssi', $subject, $content, $exp, $aid);
                        $u->execute();
                        $u->close();

                        // Update targets
                        $conn->query("DELETE FROM announcement_targets WHERE announcement_id = " . $aid);
                        if ($is_public) {
                            $ins_target = $conn->prepare("INSERT INTO announcement_targets (announcement_id, is_public) VALUES (?, 1)");
                            if ($ins_target) {
                                $ins_target->bind_param('i', $aid);
                                $ins_target->execute();
                                $ins_target->close();
                            }
                        } else {
                            $targets = $_POST['announcement_targets'] ?? [];
                            foreach ($targets as $target) {
                                $parts = explode('|', $target);
                                $year = $parts[0] ?? null;
                                $course = $parts[1] ?? null;
                                $section = $parts[2] ?? null;
                                $ins_target = $conn->prepare("INSERT INTO announcement_targets (announcement_id, is_public, year_level, course, section) VALUES (?, 0, ?, ?, ?)");
                                if ($ins_target) {
                                    $ins_target->bind_param('isss', $aid, $year, $course, $section);
                                    $ins_target->execute();
                                    $ins_target->close();
                                }
                            }
                        }

                        $_SESSION['success'] = 'Announcement updated successfully.';
                    }
                } else {
                    $_SESSION['error'] = 'Only system announcements posted by admin can be edited.';
                }
            }
        }
        header('Location: manage_announcements.php');
        exit;
    }


    // Permanent delete
    if ($action === 'permanent_delete') {
        $aid = (int)($_POST['announcement_id'] ?? 0);
        if ($aid > 0) {
            // Delete targets first
            $conn->query("DELETE FROM announcement_targets WHERE announcement_id = $aid");
            // Delete announcement
            $d = $conn->prepare("DELETE FROM announcements WHERE announcement_id = ?");
            if ($d) {
                $d->bind_param('i', $aid);
                $d->execute();
                $d->close();
                $_SESSION['success'] = 'Announcement permanently deleted.';
            }
        }
        header('Location: manage_announcements.php');
        exit;
    }

}

// Get filter parameters
$filter_status = $_GET['status'] ?? 'all';
$filter_consultant = $_GET['consultant'] ?? 'all';
$filter_date_from = $_GET['date_from'] ?? '';
$filter_date_to = $_GET['date_to'] ?? '';
$search = $_GET['search'] ?? '';

// Build query
$where = [];
if ($filter_status !== 'all') {
    if ($filter_status === 'active') {
        $where[] = "a.status = 'posted' AND (a.expiration_date IS NULL OR a.expiration_date >= CURDATE())";
    } elseif ($filter_status === 'expired') {
        $where[] = "a.expiration_date < CURDATE()";
    } else {
        $where[] = "a.status = '" . $conn->real_escape_string($filter_status) . "'";
    }
}

if ($filter_consultant !== 'all') {
    if ($filter_consultant === 'system') {
        $where[] = "a.consultant_id IS NULL";
    } else {
        $where[] = "a.consultant_id = " . (int)$filter_consultant;
    }
}

if ($filter_date_from !== '') {
    $where[] = "DATE(a.created_at) >= '" . $conn->real_escape_string($filter_date_from) . "'";
}

if ($filter_date_to !== '') {
    $where[] = "DATE(a.created_at) <= '" . $conn->real_escape_string($filter_date_to) . "'";
}

if ($search !== '') {
    $search_escaped = $conn->real_escape_string($search);
    $where[] = "(a.subject LIKE '%$search_escaped%' OR a.content LIKE '%$search_escaped%')";
}

$where_clause = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

// Fetch announcements with consultant info
$query = "SELECT a.*,
          u.first_name, u.last_name,
          o.office_name,
          at.is_public,
          COUNT(DISTINCT at.id) as target_count
          FROM announcements a
          LEFT JOIN users u ON a.consultant_id = u.user_id
          LEFT JOIN consultants c ON a.consultant_id = c.consultant_id
          LEFT JOIN offices o ON c.office_id = o.office_id
          LEFT JOIN announcement_targets at ON a.announcement_id = at.announcement_id
          $where_clause
          GROUP BY a.announcement_id
          ORDER BY a.created_at DESC";

$result = $conn->query($query);

// Fetch all consultants for filter dropdown
$consultants = $conn->query("SELECT c.consultant_id, u.first_name, u.last_name, o.office_name
                             FROM consultants c
                             JOIN users u ON c.consultant_id = u.user_id
                             LEFT JOIN offices o ON c.office_id = o.office_id
                             ORDER BY u.first_name");

// Get statistics
$stats_query = "SELECT
    COUNT(*) as total,
    SUM(CASE WHEN status = 'posted' AND (expiration_date IS NULL OR expiration_date >= CURDATE()) THEN 1 ELSE 0 END) as active,
    SUM(CASE WHEN status = 'draft' THEN 1 ELSE 0 END) as drafts,
    SUM(CASE WHEN status = 'deleted' THEN 1 ELSE 0 END) as deleted,
    SUM(CASE WHEN expiration_date < CURDATE() THEN 1 ELSE 0 END) as expired,
    SUM(CASE WHEN consultant_id IS NULL THEN 1 ELSE 0 END) as system_wide
    FROM announcements";
$stats = $conn->query($stats_query)->fetch_assoc();

// Fetch available targets (year, course, section combinations from consultees)
$available_targets = [];
$targets_stmt = $conn->prepare("
  SELECT DISTINCT year_level, course, section
  FROM consultees
  WHERE year_level IS NOT NULL AND course IS NOT NULL AND section IS NOT NULL
  ORDER BY year_level, course, section
");
if ($targets_stmt) {
  $targets_stmt->execute();
  $targets_res = $targets_stmt->get_result();
  while ($t = $targets_res->fetch_assoc()) {
    $available_targets[] = $t;
  }
  $targets_stmt->close();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Announcements - Admin</title>
    <link rel="stylesheet" href="../style/navbar.css">
    <link rel="stylesheet" href="../style/admin_dash.css">
    <link rel="stylesheet" href="../style/announcement_manager.css">
    <link rel="stylesheet" href="../style/footer.css">
    <style>
        .announcements-container {
            padding: 20px;
            max-width: 1400px;
            margin: 0 auto;
        }

        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
        }

        .page-header h1 {
            font-size: 28px;
            color: #1f2c6c;
            font-weight: 700;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: white;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            text-align: center;
        }

        .stat-card h3 {
            font-size: 14px;
            color: #1f2c6c;
            margin-bottom: 10px;
            text-transform: uppercase;
            font-weight: 700;
        }

        .stat-card .stat-value {
            font-size: 32px;
            font-weight: bold;
            background: linear-gradient(135deg, #1f2c6c 0%, #2d3d99 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .filters-section {
            background: white;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            margin-bottom: 20px;
        }

        .filters-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 15px;
        }

        .filter-group {
            display: flex;
            flex-direction: column;
        }

        .filter-group label {
            font-size: 14px;
            color: #666;
            margin-bottom: 5px;
        }

        .filter-group input,
        .filter-group select {
            padding: 8px;
            border: 1px solid #ddd;
            border-radius: 4px;
            font-size: 14px;
        }

        .filter-actions {
            display: flex;
            gap: 10px;
        }

        .btn {
            padding: 10px 20px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 14px;
            transition: all 0.3s;
        }

        .btn-primary {
            background: linear-gradient(135deg, #1f2c6c 0%, #2d3d99 100%);
            color: white;
        }

        .btn-primary:hover {
            background: linear-gradient(135deg, #1a2356 0%, #253080 100%);
        }

        .btn-success {
            background: linear-gradient(135deg, #1f2c6c 0%, #2d3d99 100%);
            color: white;
        }

        .btn-success:hover {
            background: linear-gradient(135deg, #1a2356 0%, #253080 100%);
        }

        .btn-danger {
            background: #e74c3c;
            color: white;
        }

        .btn-danger:hover {
            background: #c0392b;
        }

        .btn-secondary {
            background: #95a5a6;
            color: white;
        }

        .btn-secondary:hover {
            background: #7f8c8d;
        }

        .announcements-table {
            background: white;
            border-radius: 8px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            overflow: hidden;
        }

        .table-actions {
            padding: 15px 20px;
            border-bottom: 1px solid #eee;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th {
            background: #f8f9fa;
            padding: 15px;
            text-align: left;
            font-weight: 600;
            color: #333;
            border-bottom: 2px solid #dee2e6;
        }

        td {
            padding: 15px;
            border-bottom: 1px solid #eee;
        }

        tr:hover {
            background: #f8f9fa;
        }

        .badge {
            display: inline-block;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: 600;
        }

        .badge-posted {
            background: #d4edda;
            color: #155724;
        }

        .badge-draft {
            background: #fff3cd;
            color: #856404;
        }

        .badge-deleted {
            background: #f8d7da;
            color: #721c24;
        }

        .badge-expired {
            background: #e2e3e5;
            color: #383d41;
        }

        .badge-system {
            background: #d1ecf1;
            color: #0c5460;
        }

        .badge-public {
            background: #d1ecf1;
            color: #0c5460;
        }

        .action-buttons {
            display: flex;
            gap: 5px;
        }

        .btn-sm {
            padding: 5px 10px;
            font-size: 12px;
        }

        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            z-index: 1000;
            overflow-y: auto;
        }

        .modal.active {
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .modal-content {
            background: white;
            padding: 30px;
            border-radius: 8px;
            max-width: 800px;
            width: 90%;
            max-height: 90vh;
            overflow-y: auto;
        }

        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }

        .modal-header h2 {
            margin: 0;
        }

        .close-modal {
            font-size: 24px;
            cursor: pointer;
            color: #999;
        }

        .close-modal:hover {
            color: #333;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            margin-bottom: 5px;
            font-weight: 600;
            color: #333;
        }

        .form-group input,
        .form-group textarea,
        .form-group select {
            width: 100%;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 4px;
            font-size: 14px;
        }

        .form-group textarea {
            min-height: 150px;
            resize: vertical;
        }

        .checkbox-group {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
        }

        .checkbox-item {
            display: flex;
            align-items: center;
            padding: 8px 12px;
            border: 1px solid #ddd;
            border-radius: 4px;
            cursor: pointer;
        }

        .checkbox-item:hover {
            background: #f8f9fa;
        }

        .checkbox-item input {
            margin-right: 8px;
        }

        .alert {
            padding: 15px;
            margin-bottom: 20px;
            border-radius: 4px;
        }

        .alert-success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }

        .alert-error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }

        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: #999;
        }

        .empty-state-icon {
            font-size: 48px;
            margin-bottom: 15px;
        }

        .targeting-toggle {
            display: flex;
            align-items: center;
            justify-content: space-between;
            cursor: pointer;
            padding: 12px;
            background: #f8f9fa;
            border-radius: 4px;
            margin-bottom: 15px;
            transition: background 0.3s;
        }

        .targeting-toggle:hover {
            background: #e9ecef;
        }

        .targeting-toggle .arrow {
            transition: transform 0.3s;
            font-size: 18px;
            color: #1f2c6c;
        }

        .targeting-toggle .arrow.open {
            transform: rotate(180deg);
        }

        .targeting-content {
            max-height: 0;
            overflow: hidden;
            transition: max-height 0.3s ease-out;
        }

        .targeting-content.open {
            max-height: 600px;
        }
    </style>
</head>
<body>
    <?php require_once __DIR__ . '/../includes/admin_nav.php'; ?>

    <div class="announcements-container">
        <!-- Page Header -->
        <div class="page-header">
            <h1>📢 Announcement Management</h1>
            <button class="btn btn-success" onclick="openCreateModal()">+ Create System Announcement</button>
        </div>

        <!-- Alerts -->
        <?php if (isset($_SESSION['success'])): ?>
            <div class="alert alert-success">
                <?php
                echo $_SESSION['success'];
                unset($_SESSION['success']);
                ?>
            </div>
        <?php endif; ?>

        <?php if (isset($_SESSION['error'])): ?>
            <div class="alert alert-error">
                <?php
                echo $_SESSION['error'];
                unset($_SESSION['error']);
                ?>
            </div>
        <?php endif; ?>

        <!-- Statistics -->
        <div class="stats-grid">
            <div class="stat-card">
                <h3>Total Announcements</h3>
                <div class="stat-value"><?php echo $stats['total']; ?></div>
            </div>
            <div class="stat-card">
                <h3>Active</h3>
                <div class="stat-value" style="color: #27ae60;"><?php echo $stats['active']; ?></div>
            </div>
            <div class="stat-card">
                <h3>Drafts</h3>
                <div class="stat-value" style="color: #f39c12;"><?php echo $stats['drafts']; ?></div>
            </div>
            <div class="stat-card">
                <h3>Expired</h3>
                <div class="stat-value" style="color: #95a5a6;"><?php echo $stats['expired']; ?></div>
            </div>
            <div class="stat-card">
                <h3>System-Wide</h3>
                <div class="stat-value" style="color: #3498db;"><?php echo $stats['system_wide']; ?></div>
            </div>
            <div class="stat-card">
                <h3>Deleted</h3>
                <div class="stat-value" style="color: #e74c3c;"><?php echo $stats['deleted']; ?></div>
            </div>
        </div>

        <!-- Filters -->
        <div class="filters-section">
            <form method="GET" action="">
                <div class="filters-grid">
                    <div class="filter-group">
                        <label>Status</label>
                        <select name="status">
                            <option value="all" <?php echo $filter_status === 'all' ? 'selected' : ''; ?>>All Status</option>
                            <option value="active" <?php echo $filter_status === 'active' ? 'selected' : ''; ?>>Active</option>
                            <option value="posted" <?php echo $filter_status === 'posted' ? 'selected' : ''; ?>>Posted</option>
                            <option value="draft" <?php echo $filter_status === 'draft' ? 'selected' : ''; ?>>Draft</option>
                            <option value="expired" <?php echo $filter_status === 'expired' ? 'selected' : ''; ?>>Expired</option>
                            <option value="deleted" <?php echo $filter_status === 'deleted' ? 'selected' : ''; ?>>Deleted</option>
                        </select>
                    </div>
                    <div class="filter-group">
                        <label>Consultant/Office</label>
                        <select name="consultant">
                            <option value="all" <?php echo $filter_consultant === 'all' ? 'selected' : ''; ?>>All</option>
                            <option value="system" <?php echo $filter_consultant === 'system' ? 'selected' : ''; ?>>System (Admin)</option>
                            <?php while ($c = $consultants->fetch_assoc()): ?>
                                <option value="<?php echo $c['consultant_id']; ?>" <?php echo $filter_consultant == $c['consultant_id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($c['first_name'] . ' ' . $c['last_name'] . ' (' . $c['office_name'] . ')'); ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    <div class="filter-group">
                        <label>Date From</label>
                        <input type="date" name="date_from" value="<?php echo htmlspecialchars($filter_date_from); ?>">
                    </div>
                    <div class="filter-group">
                        <label>Date To</label>
                        <input type="date" name="date_to" value="<?php echo htmlspecialchars($filter_date_to); ?>">
                    </div>
                    <div class="filter-group">
                        <label>Search</label>
                        <input type="text" name="search" placeholder="Search subject or content..." value="<?php echo htmlspecialchars($search); ?>">
                    </div>
                </div>
                <div class="filter-actions">
                    <button type="submit" class="btn btn-primary">Apply Filters</button>
                    <a href="manage_announcements.php" class="btn btn-secondary">Clear Filters</a>
                </div>
            </form>
        </div>

        <!-- Announcements Table -->
        <div class="announcements-table">
            <div class="table-actions">
                <div>
                    <?php echo $result->num_rows; ?> announcement(s) found
                </div>
            </div>

            <?php if ($result->num_rows > 0): ?>
                <table>
                    <thead>
                        <tr>
                            <th>Subject</th>
                            <th width="160">By</th>
                            <th>Status</th>
                            <th>Visibility</th>
                            <th>Created</th>
                            <th>Expires</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($row = $result->fetch_assoc()): ?>
                            <tr>
                                    <td>
                                        <strong><?php echo htmlspecialchars(substr($row['subject'], 0, 60)); ?></strong>
                                        <?php if ($row['consultant_id'] === NULL): ?>
                                            <span class="badge badge-system">SYSTEM</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div style="display: flex; flex-direction: column; gap: 4px;">
                                            <?php
                                            if ($row['consultant_id'] === NULL) {
                                                echo '<strong style="color: #1f2c6c;">System Admin</strong>';
                                                echo '<small style="color: #999;">-</small>';
                                            } else {
                                                echo '<strong style="color: #1f2c6c;">' . htmlspecialchars($row['first_name'] . ' ' . $row['last_name']) . '</strong>';
                                                if ($row['office_name']) {
                                                    echo '<small style="color: #666;">' . htmlspecialchars($row['office_name']) . '</small>';
                                                }
                                            }
                                            ?>
                                        </div>
                                    </td>
                                    <td>
                                        <?php
                                        $is_expired = $row['expiration_date'] && strtotime($row['expiration_date']) < time();
                                        if ($is_expired) {
                                            echo '<span class="badge badge-expired">Expired</span>';
                                        } elseif ($row['status'] === 'posted') {
                                            echo '<span class="badge badge-posted">Posted</span>';
                                        } elseif ($row['status'] === 'draft') {
                                            echo '<span class="badge badge-draft">Draft</span>';
                                        } else {
                                            echo '<span class="badge badge-deleted">Deleted</span>';
                                        }
                                        ?>
                                    </td>
                                    <td>
                                        <?php
                                        if ($row['is_public']) {
                                            echo '<span class="badge badge-public">Public to All</span>';
                                        } else {
                                            echo $row['target_count'] . ' target group(s)';
                                        }
                                        ?>
                                    </td>
                                    <td><?php echo date('M d, Y', strtotime($row['created_at'])); ?></td>
                                    <td>
                                        <?php
                                        if ($row['expiration_date']) {
                                            echo date('M d, Y', strtotime($row['expiration_date']));
                                        } else {
                                            echo '<em>Never</em>';
                                        }
                                        ?>
                                    </td>
                                    <td>
                                        <div class="action-buttons">
                                            <button type="button" class="btn btn-primary btn-sm" onclick="viewAnnouncement(<?php echo $row['announcement_id']; ?>)">View</button>
                                            <?php if ($row['consultant_id'] === NULL): ?>
                                                <button type="button" class="btn btn-primary btn-sm" onclick="editAnnouncement(<?php echo $row['announcement_id']; ?>)">Edit</button>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </form>
            <?php else: ?>
                <div class="empty-state">
                    <div class="empty-state-icon">📭</div>
                    <h3>No announcements found</h3>
                    <p>Try adjusting your filters or create a new announcement.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Create/Edit Modal -->
    <div id="announcementModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2 id="modalTitle">Create System Announcement</h2>
                <span class="close-modal" onclick="closeModal()">&times;</span>
            </div>
            <form id="announcementForm" method="POST">
                <input type="hidden" name="action" value="create" id="formAction">
                <input type="hidden" name="announcement_id" id="announcementId">

                <div class="form-group">
                    <label>Subject *</label>
                    <input type="text" name="subject" id="subject" required>
                </div>

                <div class="form-group">
                    <label>Content *</label>
                    <textarea name="content" id="content" required></textarea>
                </div>

                <div class="form-group">
                    <label>Expiration Date (Optional)</label>
                    <input type="date" name="expiration_date" id="expiration_date">
                </div>

                <div class="form-group">
                    <label>Visibility</label>
                    <select name="visibility_type" id="visibility_type" onchange="toggleVisibilityOptions()">
                        <option value="public">Public to All</option>
                        <option value="specific">Specific Groups</option>
                    </select>
                </div>

                <!-- Target Selection (hidden by default) -->
                <div id="target-selection" style="margin-top:12px; padding:12px; background-color:#f5f5f5; border-radius:4px; display:none;">
                    <label style="font-weight:bold; display:block; margin-bottom:8px;">Select Groups (you can choose multiple)</label>
                    <div id="targets-container" style="max-height:400px; overflow-y:auto; border:1px solid #ddd; padding:8px; background-color:white; border-radius:4px;">
                        <?php foreach ($available_targets as $t):
                            $target_value = ($t['year_level'] ?? '') . '|' . ($t['course'] ?? '') . '|' . ($t['section'] ?? '');
                            $target_label = 'Year: ' . ($t['year_level'] ?? 'N/A') . ' | Course: ' . ($t['course'] ?? 'N/A') . ' | Section: ' . ($t['section'] ?? 'N/A');
                        ?>
                            <div style="padding:6px 0; border-bottom:1px solid #f0f0f0;">
                                <input type="checkbox" name="announcement_targets[]" value="<?php echo htmlspecialchars($target_value); ?>" id="target-<?php echo md5($target_value); ?>" />
                                <label for="target-<?php echo md5($target_value); ?>" style="display:inline; font-weight:normal; margin-left:4px;"><?php echo htmlspecialchars($target_label); ?></label>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="form-group">
                    <button type="submit" class="btn btn-success">Save Announcement</button>
                    <button type="button" class="btn btn-secondary" onclick="closeModal()">Cancel</button>
                </div>
            </form>
        </div>
    </div>

    <!-- View Modal -->
    <div id="viewModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Announcement Details</h2>
                <span class="close-modal" onclick="closeViewModal()">&times;</span>
            </div>
            <div id="viewContent"></div>
        </div>
    </div>

    <script>
        function openCreateModal() {
            document.getElementById('modalTitle').textContent = 'Create System Announcement';
            document.getElementById('formAction').value = 'create';
            document.getElementById('announcementForm').reset();
            document.getElementById('announcementId').value = '';
            document.getElementById('visibility_type').value = 'public';
            toggleVisibilityOptions();
            document.getElementById('announcementModal').classList.add('active');
        }

        function editAnnouncement(id) {
            // Fetch announcement details via AJAX and populate form
            fetch(`get_announcement.php?id=${id}`)
                .then(response => response.json())
                .then(data => {
                    document.getElementById('modalTitle').textContent = 'Edit Announcement';
                    document.getElementById('formAction').value = 'edit';
                    document.getElementById('announcementId').value = data.announcement_id;
                    document.getElementById('subject').value = data.subject;
                    document.getElementById('content').value = data.content;
                    document.getElementById('expiration_date').value = data.expiration_date || '';

                    // Set visibility based on targets
                    if (data.is_public) {
                        document.getElementById('visibility_type').value = 'public';
                    } else {
                        document.getElementById('visibility_type').value = 'specific';
                        // Pre-check targets
                        if (data.targets && data.targets.length > 0) {
                            // Uncheck all first
                            document.querySelectorAll('input[name="announcement_targets[]"]').forEach(cb => cb.checked = false);
                            // Check matching targets
                            data.targets.forEach(target => {
                                const targetValue = target.year_level + '|' + target.course + '|' + target.section;
                                const checkbox = document.querySelector('input[name="announcement_targets[]"][value="' + targetValue.replace(/"/g, '&quot;') + '"]');
                                if (checkbox) checkbox.checked = true;
                            });
                        }
                    }
                    toggleVisibilityOptions();
                    document.getElementById('announcementModal').classList.add('active');
                });
        }

        function viewAnnouncement(id) {
            fetch(`get_announcement.php?id=${id}`)
                .then(response => response.json())
                .then(data => {
                    let targetingInfo = '';
                    if (data.is_public) {
                        targetingInfo = '<p><strong>Visibility:</strong> Public to All</p>';
                    } else if (data.targets && data.targets.length > 0) {
                        targetingInfo = '<p><strong>Targeted to:</strong></p><ul style="margin: 10px 0; padding-left: 20px;">';
                        data.targets.forEach(target => {
                            targetingInfo += `<li>Year ${target.year_level} | ${target.course} | Section ${target.section}</li>`;
                        });
                        targetingInfo += '</ul>';
                    } else {
                        targetingInfo = '<p><strong>Visibility:</strong> No specific targets</p>';
                    }

                    const content = `
                        <div style="padding: 20px;">
                            <h3>${data.subject}</h3>
                            <p><strong>By:</strong> ${data.consultant_name || 'System Admin'}</p>
                            <p><strong>Status:</strong> ${data.status}</p>
                            <p><strong>Created:</strong> ${data.created_at}</p>
                            ${data.expiration_date ? '<p><strong>Expires:</strong> ' + data.expiration_date + '</p>' : ''}
                            ${targetingInfo}
                            <hr>
                            <div>${data.content.replace(/\n/g, '<br>')}</div>
                        </div>
                    `;
                    document.getElementById('viewContent').innerHTML = content;
                    document.getElementById('viewModal').classList.add('active');
                });
        }

        function closeModal() {
            document.getElementById('announcementModal').classList.remove('active');
        }

        function closeViewModal() {
            document.getElementById('viewModal').classList.remove('active');
        }

        function toggleVisibilityOptions() {
            const visibilityType = document.getElementById('visibility_type').value;
            const targetSelection = document.getElementById('target-selection');
            if (visibilityType === 'specific') {
                targetSelection.style.display = 'block';
            } else {
                targetSelection.style.display = 'none';
            }
        }

        // Close modal when clicking outside
        window.onclick = function(event) {
            const modal = document.getElementById('announcementModal');
            const viewModal = document.getElementById('viewModal');
            if (event.target === modal) {
                closeModal();
            }
            if (event.target === viewModal) {
                closeViewModal();
            }
        }
    </script>
</body>
</html>
