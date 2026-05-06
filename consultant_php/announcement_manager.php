<?php
session_start();
require_once __DIR__ . '/../includes/connection.php';

if (!isset($_SESSION['user_id'])) {
  header('Location: ../login.php');
  exit;
}

$consultant_id = (int)$_SESSION['user_id'];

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

// Handle POST actions: save (create/update), delete, set status
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $action = $_POST['action'] ?? '';

  if ($action === 'save') {
    $aid = isset($_POST['announcement_id']) ? (int)$_POST['announcement_id'] : 0;
    $subject = trim($_POST['subject'] ?? '');
    $content = trim($_POST['content'] ?? '');
    $expiration = trim($_POST['expiration_date'] ?? '');
    $visibility_type = $_POST['visibility_type'] ?? 'public';
    $is_public = ($visibility_type === 'public') ? 1 : 0;
    $show_consultant_name = isset($_POST['show_consultant_name']) ? 1 : 0;
    $show_office_name = isset($_POST['show_office_name']) ? 1 : 0;
  // Determine status from save_mode (button) or fallback to posted
  $save_mode = $_POST['save_mode'] ?? null;
  $status = ($save_mode === 'draft') ? 'draft' : 'posted';

    $errors = [];
    if ($subject === '') $errors[] = 'Subject is required';
    if ($content === '') $errors[] = 'Content is required';
    if ($expiration !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $expiration)) $errors[] = 'Invalid expiration date';

    // Validate targeting if not public
    if (!$is_public) {
      $targets = $_POST['announcement_targets'] ?? [];
      if (empty($targets)) {
        $errors[] = 'Please select at least one target group for specific announcements';
      }
    }

    if (!empty($errors)) {
      $_SESSION['error'] = implode('; ', $errors);
      header('Location: announcement_manager.php');
      exit;
    }

    $exp = $expiration !== '' ? $expiration : null;

  if ($aid > 0) {
      $u = $conn->prepare("UPDATE announcements SET subject = ?, content = ?, expiration_date = ?, show_consultant_name = ?, show_office_name = ?, status = ? WHERE announcement_id = ? AND consultant_id = ?");
      if ($u) {
        $u->bind_param('sssiisii', $subject, $content, $exp, $show_consultant_name, $show_office_name, $status, $aid, $consultant_id);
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
        $_SESSION['success'] = 'Announcement updated.';
      } else {
        $_SESSION['error'] = 'Database error.';
      }
  } else {
      $ins = $conn->prepare("INSERT INTO announcements (consultant_id, subject, content, expiration_date, show_consultant_name, show_office_name, status) VALUES (?,?,?,?,?,?,?)");
      if ($ins) {
        $ins->bind_param('isssiis', $consultant_id, $subject, $content, $exp, $show_consultant_name, $show_office_name, $status);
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
        $_SESSION['success'] = 'Announcement created.';
      } else {
        $_SESSION['error'] = 'Database error.';
      }
    }
    header('Location: announcement_manager.php');
    exit;
  }

  // Soft-delete: mark announcement as 'deleted' instead of removing row
  if ($action === 'delete') {
    $aid = (int)($_POST['announcement_id'] ?? 0);
    if ($aid > 0) {
      $d = $conn->prepare("UPDATE announcements SET status = 'deleted' WHERE announcement_id = ? AND consultant_id = ?");
      if ($d) {
        $d->bind_param('ii', $aid, $consultant_id);
        $d->execute();
        $d->close();
        $_SESSION['success'] = 'Announcement moved to deleted.';
      } else {
        $_SESSION['error'] = 'Database error.';
      }
    }
    header('Location: announcement_manager.php');
    exit;
  }

  if ($action === 'set_status') {
    $aid = (int)($_POST['announcement_id'] ?? 0);
    $status = (isset($_POST['status']) && $_POST['status'] === 'draft') ? 'draft' : 'posted';
    if ($aid > 0) {
      $s = $conn->prepare("UPDATE announcements SET status = ? WHERE announcement_id = ? AND consultant_id = ?");
      if ($s) {
        $s->bind_param('sii', $status, $aid, $consultant_id);
        $s->execute();
        $s->close();
        $_SESSION['success'] = 'Status updated.';
      } else {
        $_SESSION['error'] = 'Database error.';
      }
    }
    header('Location: announcement_manager.php');
    exit;
  }

  // Restore an announcement from deleted/expired back to posted
  if ($action === 'restore') {
    $aid = (int)($_POST['announcement_id'] ?? 0);
    if ($aid > 0) {
      $r = $conn->prepare("UPDATE announcements SET status = 'posted' WHERE announcement_id = ? AND consultant_id = ?");
      if ($r) {
        $r->bind_param('ii', $aid, $consultant_id);
        $r->execute();
        $r->close();
        $_SESSION['success'] = 'Announcement restored.';
      } else {
        $_SESSION['error'] = 'Database error.';
      }
    }
    header('Location: announcement_manager.php');
    exit;
  }

  // Permanently delete an announcement row
  if ($action === 'permanent_delete') {
    $aid = (int)($_POST['announcement_id'] ?? 0);
    if ($aid > 0) {
      $p = $conn->prepare("DELETE FROM announcements WHERE announcement_id = ? AND consultant_id = ?");
      if ($p) {
        $p->bind_param('ii', $aid, $consultant_id);
        $p->execute();
        $p->close();
        $_SESSION['success'] = 'Announcement permanently deleted.';
      } else {
        $_SESSION['error'] = 'Database error.';
      }
    }
    header('Location: announcement_manager.php');
    exit;
  }

}

// Fetch announcements for this consultant
$announcements = [];
$stmt = $conn->prepare("SELECT announcement_id, subject, content, expiration_date, show_consultant_name, show_office_name, status, created_at FROM announcements WHERE consultant_id = ? ORDER BY created_at DESC");
if ($stmt) {
  $stmt->bind_param('i', $consultant_id);
  $stmt->execute();
  $res = $stmt->get_result();
  while ($r = $res->fetch_assoc()) $announcements[] = $r;
  $stmt->close();
}

// Fetch available targets (year, course, section combinations from consultees)
$available_targets = [];
$targets_stmt = $conn->prepare("
  SELECT DISTINCT year_level, course, section
  FROM consultees
  WHERE year_level IS NOT NULL OR course IS NOT NULL OR section IS NOT NULL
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

// If editing, load announcement targets
$editing_targets = [];
if (isset($_GET['edit'])) {
  $eid = (int)$_GET['edit'];
  $edit_targets_stmt = $conn->prepare("SELECT is_public, year_level, course, section FROM announcement_targets WHERE announcement_id = ?");
  if ($edit_targets_stmt) {
    $edit_targets_stmt->bind_param('i', $eid);
    $edit_targets_stmt->execute();
    $edit_targets_res = $edit_targets_stmt->get_result();
    while ($et = $edit_targets_res->fetch_assoc()) {
      $editing_targets[] = $et;
    }
    $edit_targets_stmt->close();
  }
}

// helper: today for expiration checks
$today = date('Y-m-d');

// If editing, load announcement
$editing = null;
if (isset($_GET['edit'])) {
  $eid = (int)$_GET['edit'];
  foreach ($announcements as $a) {
    if ((int)$a['announcement_id'] === $eid) { $editing = $a; break; }
  }
}

$show_consultant_pref = $editing ? (int)($editing['show_consultant_name'] ?? 1) : 1;
$show_office_pref = $editing ? (int)($editing['show_office_name'] ?? 1) : 1;

?>
<?php
// provide basic display variables for header
$first = $_SESSION['first_name'] ?? null;
$profilePicture = $_SESSION['profile_picture'] ?? '../assets/avatar.png';
?>
<!doctype html>
<html lang="en">
<head>
  <link rel="icon" href="/CapstoneProject/assets/icon.png" />
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title>Announcement Manager</title>
  <link rel="stylesheet" href="../style/navbar.css" />
  <link rel="stylesheet" href="../style/cnt_dash.css" />
  <link rel="stylesheet" href="../style/pop-up.css" />
  <link rel="stylesheet" href="../style/announcement_manager.css" />
</head>
<body>
  <header>
    <div class="logo">
      <img src="../assets/logo.png" alt="BPC Logo">
      <h1><a href="cnt_dash.php" class="home-link">BPC LINK</a></h1>
    </div>
    <nav>
      <ul>
        <li><a href="cnt_dash.php">Home</a></li>
        <li><a href="appointment.php">Appointments</a></li>
        <li><a href="schedule.php">Schedule</a></li>
        <li><a href="history.php">History</a></li>
        <li>
          <a href="account.php">
            <img src="<?= htmlspecialchars($profilePicture) ?>" alt="Profile" class="nav-avatar">
            Hi, <?= htmlspecialchars($first ?: ($_SESSION['email'] ?? 'User')) ?>
          </a>
        </li>
  <li><?php require_once __DIR__ . '/../includes/notification_bell.php'; ?></li>
      </ul>
    </nav>
  </header>
  <div class="manager">
    <h2>Announcement Manager</h2>
    <?php if (!empty($_SESSION['error'])): ?>
      <div class="flash flash-error" role="alert" data-autoclose="true">
        <div class="flash-content"><strong>Error:</strong> <?= htmlspecialchars($_SESSION['error']) ?></div>
        <button class="flash-close" aria-label="Close">&times;</button>
      </div>
      <?php unset($_SESSION['error']); endif; ?>
    <?php if (!empty($_SESSION['success'])): ?>
      <div class="flash flash-success" role="status" data-autoclose="true">
        <div class="flash-content"><strong>OK:</strong> <?= htmlspecialchars($_SESSION['success']) ?></div>
        <button class="flash-close" aria-label="Close">&times;</button>
      </div>
      <?php unset($_SESSION['success']); endif; ?>

    <div class="two-col">
      <div class="col-left">
        <div class="card">
          <nav class="tabs">
            <button class="tab-item active" data-target="panel-create">Create Announcement</button>
            <button class="tab-item" data-target="panel-manage">Manage Post</button>
            <button class="tab-item" data-target="panel-drafts">Draft</button>
                <button class="tab-item" data-target="panel-archive">Archive</button>
          </nav>
        </div>
      </div>

      <div class="col-right">
        <div id="panel-create" class="panel card" style="display:block;">
          <h3><?= $editing ? 'Edit Announcement' : 'Create Announcement' ?></h3>
          <form method="POST" action="announcement_manager.php" id="createForm">
            <input type="hidden" name="action" value="save" />
            <input type="hidden" name="announcement_id" value="<?= htmlspecialchars($editing['announcement_id'] ?? '') ?>" />
            <div><label>Subject</label><input type="text" name="subject" value="<?= htmlspecialchars($editing['subject'] ?? '') ?>" required /></div>
            <div style="margin-top:8px;"><label>Content</label><textarea name="content" required><?= htmlspecialchars($editing['content'] ?? '') ?></textarea></div>
            <div style="margin-top:8px;"><label>Expiration Date (optional)</label><input type="date" name="expiration_date" value="<?= htmlspecialchars($editing['expiration_date'] ?? '') ?>" min="<?= date('Y-m-d', strtotime('+1 day')) ?>" /></div>

            <div style="margin-top:12px; display:flex; gap:12px; align-items:center; flex-wrap:wrap;">
              <label style="display:flex; align-items:center; gap:6px;">
                <input type="checkbox" name="show_consultant_name" value="1" <?= $show_consultant_pref ? 'checked' : '' ?> />
                <span>Show consultant name in post</span>
              </label>
              <label style="display:flex; align-items:center; gap:6px;">
                <input type="checkbox" name="show_office_name" value="1" <?= $show_office_pref ? 'checked' : '' ?> />
                <span>Show office name in post</span>
              </label>
            </div>

            <!-- Visibility Settings -->
            <div style="margin-top:12px; padding-top:12px; border-top:1px solid #e0e0e0;">
              <label style="font-weight:bold; display:block; margin-bottom:8px;">Visibility</label>
              <?php
                $current_visibility = 'public';
                if ($editing && !empty($editing_targets)) {
                  $current_visibility = $editing_targets[0]['is_public'] ? 'public' : 'specific';
                }
              ?>
              <div style="margin-bottom:12px;">
                <input type="radio" id="vis-public" name="visibility_type" value="public" <?= $current_visibility === 'public' ? 'checked' : '' ?> onchange="toggleVisibilityOptions()">
                <label for="vis-public" style="display:inline; font-weight:normal; margin-left:4px;">Public (all consultees can see)</label>
              </div>
              <div style="margin-bottom:12px;">
                <input type="radio" id="vis-specific" name="visibility_type" value="specific" <?= $current_visibility === 'specific' ? 'checked' : '' ?> onchange="toggleVisibilityOptions()">
                <label for="vis-specific" style="display:inline; font-weight:normal; margin-left:4px;">Specific Groups (by year, course, section)</label>
              </div>

              <!-- Target Selection (hidden by default) -->
              <div id="target-selection" style="margin-top:12px; padding:12px; background-color:#f5f5f5; border-radius:4px; display:<?= $current_visibility === 'specific' ? 'block' : 'none' ?>;">
                <label style="font-weight:bold; display:block; margin-bottom:8px;">Select Groups (you can choose multiple)</label>
                <div id="targets-container" style="max-height:300px; overflow-y:auto; border:1px solid #ddd; padding:8px; background-color:white; border-radius:4px;">
                  <?php foreach ($available_targets as $t):
                    $target_value = ($t['year_level'] ?? '') . '|' . ($t['course'] ?? '') . '|' . ($t['section'] ?? '');
                    $target_label = 'Year: ' . ($t['year_level'] ?? 'N/A') . ' | Course: ' . ($t['course'] ?? 'N/A') . ' | Section: ' . ($t['section'] ?? 'N/A');
                    $is_checked = false;
                    if ($editing && !empty($editing_targets)) {
                      foreach ($editing_targets as $et) {
                        if (!$et['is_public'] && $et['year_level'] == $t['year_level'] && $et['course'] == $t['course'] && $et['section'] == $t['section']) {
                          $is_checked = true;
                          break;
                        }
                      }
                    }
                  ?>
                    <div style="padding:6px 0; border-bottom:1px solid #f0f0f0;">
                      <input type="checkbox" name="announcement_targets[]" value="<?= htmlspecialchars($target_value) ?>" id="target-<?= md5($target_value) ?>" <?= $is_checked ? 'checked' : '' ?> />
                      <label for="target-<?= md5($target_value) ?>" style="display:inline; font-weight:normal; margin-left:4px;"><?= htmlspecialchars($target_label) ?></label>
                    </div>
                  <?php endforeach; ?>
                </div>
              </div>
            </div>

            <div style="margin-top:12px; display:flex; gap:12px;">
              <button class="btn btn-primary" type="submit" name="save_mode" value="posted">Publish</button>
              <button class="btn btn-muted" type="submit" name="save_mode" value="draft">Save as Draft</button>
              <a class="btn btn-muted" href="announcement_manager.php">Reset</a>
            </div>
          </form>
        </div>

        <div id="panel-manage" class="panel card" style="display:none;">
          <h3>Published Announcements</h3>
          <?php foreach ($announcements as $a):
            if ($a['status'] !== 'posted') continue;
            if (!empty($a['expiration_date']) && $a['expiration_date'] < $today) continue;
            $aid = (int)$a['announcement_id'];
            $visibility_info = 'Public';
            $targets_query = $conn->prepare("SELECT is_public, year_level, course, section FROM announcement_targets WHERE announcement_id = ?");
            if ($targets_query) {
              $targets_query->bind_param('i', $aid);
              $targets_query->execute();
              $targets_res = $targets_query->get_result();
              $targets_data = [];
              while ($row = $targets_res->fetch_assoc()) {
                $targets_data[] = $row;
              }
              $targets_query->close();
              if (!empty($targets_data) && !$targets_data[0]['is_public']) {
                $visibility_info = count($targets_data) . ' target group(s)';
              }
            }
          ?>
            <div class="list-item">
              <div class="list-main">
                <div><strong><?= htmlspecialchars($a['subject']) ?></strong></div>
                <div class="meta">Posted: <?= htmlspecialchars($a['created_at']) ?> | <?= htmlspecialchars($visibility_info) ?><?php if ($a['expiration_date']): ?> — Expires: <?= htmlspecialchars($a['expiration_date']) ?><?php endif; ?></div>
                <div style="margin-top:6px;"><?= nl2br(htmlspecialchars(substr($a['content'], 0, 400))) ?><?php if (strlen($a['content'])>400) echo '...'; ?></div>
              </div>
              <div class="list-actions">
                <button class="more-btn" aria-expanded="false">⋯</button>
                <div class="more-menu" role="menu" aria-hidden="true">
                  <a class="menu-item" href="announcement_manager.php?edit=<?= (int)$a['announcement_id'] ?>">Edit</a>
                  <form method="POST" action="announcement_manager.php">
                    <input type="hidden" name="action" value="delete" />
                    <input type="hidden" name="announcement_id" value="<?= (int)$a['announcement_id'] ?>" />
                    <button class="menu-item btn-danger" type="submit">Delete</button>
                  </form>
                  <form method="POST" action="announcement_manager.php">
                    <input type="hidden" name="action" value="set_status" />
                    <input type="hidden" name="announcement_id" value="<?= (int)$a['announcement_id'] ?>" />
                    <input type="hidden" name="status" value="draft" />
                    <button class="menu-item" type="submit">Move to Drafts</button>
                  </form>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>

        <div id="panel-drafts" class="panel card" style="display:none; margin-top:12px;">
          <h3>Drafts</h3>
          <?php foreach ($announcements as $a):
            if ($a['status'] !== 'draft') continue;
            if (!empty($a['expiration_date']) && $a['expiration_date'] < $today) continue;
            $aid = (int)$a['announcement_id'];
            $visibility_info = 'Public';
            $targets_query = $conn->prepare("SELECT is_public, year_level, course, section FROM announcement_targets WHERE announcement_id = ?");
            if ($targets_query) {
              $targets_query->bind_param('i', $aid);
              $targets_query->execute();
              $targets_res = $targets_query->get_result();
              $targets_data = [];
              while ($row = $targets_res->fetch_assoc()) {
                $targets_data[] = $row;
              }
              $targets_query->close();
              if (!empty($targets_data) && !$targets_data[0]['is_public']) {
                $visibility_info = count($targets_data) . ' target group(s)';
              }
            }
          ?>
            <div class="list-item">
              <div class="list-main">
                <div><strong><?= htmlspecialchars($a['subject']) ?></strong></div>
                <div class="meta">Saved: <?= htmlspecialchars($a['created_at']) ?> | <?= htmlspecialchars($visibility_info) ?><?php if ($a['expiration_date']): ?> — Expires: <?= htmlspecialchars($a['expiration_date']) ?><?php endif; ?></div>
                <div style="margin-top:6px;"><?= nl2br(htmlspecialchars(substr($a['content'], 0, 400))) ?><?php if (strlen($a['content'])>400) echo '...'; ?></div>
              </div>
              <div class="list-actions">
                <button class="more-btn" aria-expanded="false">⋯</button>
                <div class="more-menu" role="menu" aria-hidden="true">
                  <a class="menu-item" href="announcement_manager.php?edit=<?= (int)$a['announcement_id'] ?>">Edit</a>
                  <form method="POST" action="announcement_manager.php">
                    <input type="hidden" name="action" value="delete" />
                    <input type="hidden" name="announcement_id" value="<?= (int)$a['announcement_id'] ?>" />
                    <button class="menu-item btn-danger" type="submit">Delete</button>
                  </form>
                  <form method="POST" action="announcement_manager.php">
                    <input type="hidden" name="action" value="set_status" />
                    <input type="hidden" name="announcement_id" value="<?= (int)$a['announcement_id'] ?>" />
                    <input type="hidden" name="status" value="posted" />
                    <button class="menu-item btn-primary" type="submit">Publish</button>
                  </form>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>

        <div id="panel-archive" class="panel card" style="display:none; margin-top:12px;">
          <h3>Archive (Expired & Deleted)</h3>
          <?php foreach ($announcements as $a):
            $is_deleted = ($a['status'] === 'deleted');
            $is_expired = (!empty($a['expiration_date']) && $a['expiration_date'] < $today);
            if (!($is_deleted || $is_expired)) continue;
          ?>
            <div class="list-item">
              <div class="list-main">
                <div><strong><?= htmlspecialchars($a['subject']) ?></strong></div>
                <div class="meta">
                  <?php if ($is_deleted): ?>Deleted<?php else: ?>Expired<?php endif; ?>: <?= htmlspecialchars($a['created_at']) ?><?php if ($a['expiration_date']): ?> — Expires: <?= htmlspecialchars($a['expiration_date']) ?><?php endif; ?></div>
                <div style="margin-top:6px;"><?= nl2br(htmlspecialchars(substr($a['content'], 0, 400))) ?><?php if (strlen($a['content'])>400) echo '...'; ?></div>
              </div>
              <div class="list-actions">
                <button class="more-btn" aria-expanded="false">⋯</button>
                <div class="more-menu" role="menu" aria-hidden="true">
                  <?php if (!$is_deleted): ?>
                    <a class="menu-item" href="announcement_manager.php?edit=<?= (int)$a['announcement_id'] ?>">Edit</a>
                  <?php else: ?>
                    <a class="menu-item" href="announcement_manager.php?edit=<?= (int)$a['announcement_id'] ?>">View</a>
                  <?php endif; ?>
                  <form method="POST" action="announcement_manager.php">
                    <input type="hidden" name="action" value="restore" />
                    <input type="hidden" name="announcement_id" value="<?= (int)$a['announcement_id'] ?>" />
                    <button class="menu-item" type="submit">Restore</button>
                  </form>
                  <form method="POST" action="announcement_manager.php">
                    <input type="hidden" name="action" value="permanent_delete" />
                    <input type="hidden" name="announcement_id" value="<?= (int)$a['announcement_id'] ?>" />
                    <button class="menu-item btn-danger" type="submit">Permanently Delete</button>
                  </form>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
  </div>

  <!-- Confirmation modal removed: actions now submit directly -->

  <script>
    function toggleVisibilityOptions() {
      const visibilityType = document.querySelector('input[name="visibility_type"]:checked').value;
      const targetSelection = document.getElementById('target-selection');
      if (visibilityType === 'specific') {
        targetSelection.style.display = 'block';
      } else {
        targetSelection.style.display = 'none';
      }
    }

    document.addEventListener('DOMContentLoaded', function(){
      // Tab switching logic
      const tabs = document.querySelectorAll('.tab-item');
      const panels = document.querySelectorAll('.panel');
      function activate(targetId){
        panels.forEach(p => p.style.display = (p.id === targetId) ? 'block' : 'none');
        tabs.forEach(t => t.classList.toggle('active', t.getAttribute('data-target') === targetId));
      }
      tabs.forEach(t => t.addEventListener('click', () => activate(t.getAttribute('data-target'))));
      // If editing, open create panel
      <?php if ($editing): ?>
        activate('panel-create');
      <?php endif; ?>

      // More-menu toggle logic
      document.querySelectorAll('.more-btn').forEach(btn=>{
        btn.addEventListener('click', function(e){
          e.stopPropagation();
          const expanded = btn.getAttribute('aria-expanded') === 'true';
          // close any open menus
          document.querySelectorAll('.more-menu').forEach(m=>{
            m.setAttribute('aria-hidden','true');
            const b = m.parentElement.querySelector('.more-btn');
            if(b) b.setAttribute('aria-expanded','false');
          });
          const menu = btn.parentElement.querySelector('.more-menu');
          if(!expanded){
            menu.setAttribute('aria-hidden','false');
            btn.setAttribute('aria-expanded','true');
          } else {
            menu.setAttribute('aria-hidden','true');
            btn.setAttribute('aria-expanded','false');
          }
        });
      });

      // Close menus when clicking outside
      document.addEventListener('click', function(){
        document.querySelectorAll('.more-menu').forEach(m=> m.setAttribute('aria-hidden','true'));
        document.querySelectorAll('.more-btn').forEach(b=> b.setAttribute('aria-expanded','false'));
      });

      // Flash messages: close button and auto-dismiss
      document.querySelectorAll('.flash').forEach(f => {
        const close = f.querySelector('.flash-close');
        const dismiss = () => {
          f.classList.add('hide');
          setTimeout(()=> { try{ f.remove(); } catch(e){} }, 260);
        };
        if (close) close.addEventListener('click', dismiss);
        const autoclose = f.getAttribute('data-autoclose');
        if (autoclose === null || autoclose === 'true') {
          setTimeout(dismiss, 5000);
        }
      });

      // Confirmation modal removed: actions will submit directly now
    });
  </script>

</body>
</html>
