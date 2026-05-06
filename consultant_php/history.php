<?php
session_start();
require_once __DIR__ . '/../includes/connection.php';
require_once __DIR__ . '/../includes/helpers.php';

if (!isset($_SESSION['user_id'])) { header('Location: ../login.php'); exit; }
$user_id = (int)$_SESSION['user_id'];

// Ensure table exists
$conn->query("CREATE TABLE IF NOT EXISTS consultant_actions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  consultant_id INT NOT NULL,
  action_type VARCHAR(64) NOT NULL,
  appointment_id INT NULL,
  details TEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_consultant (consultant_id),
  KEY idx_type (action_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$q = trim($_GET['q'] ?? '');
// purpose may be an offer_id (numeric) or a custom service encoded as 'c::' . base64(name)
$purpose = trim((string)($_GET['purpose'] ?? ''));
// sort direction for date ordering: 'asc' or 'desc'
$sort = strtolower(trim($_GET['sort'] ?? 'desc'));
$allowedSort = ['asc','desc'];
if (!in_array($sort, $allowedSort, true)) $sort = 'desc';

// Build dynamic WHERE for past appointments (done / cancelled)
$past = [];
$types = '';
$params = [];
$where = ["av.consultant_id = ?"]; $types .= 'i'; $params[] = $user_id;
$where[] = "a.status IN ('done','cancelled')";
// handle purpose filter: numeric offer_id or custom service (encoded)
if ($purpose !== '') {
  if (ctype_digit($purpose) && (int)$purpose > 0) {
    $where[] = "a.offer_id = ?"; $types .= 'i'; $params[] = (int)$purpose;
  } elseif (strpos($purpose, 'c::') === 0) {
    // custom service selected: decode base64 payload
    $decoded = base64_decode(substr($purpose, 3));
    if ($decoded !== false && $decoded !== '') {
      $where[] = "a.custom_service_name = ?"; $types .= 's'; $params[] = $decoded;
    }
  }
}
if ($q !== '') {
  $where[] = "(CONCAT(u.first_name,' ',u.last_name) LIKE ? OR s.offer_name LIKE ?)";
  $types .= 'ss'; $like = '%'.$q.'%'; $params[] = $like; $params[] = $like;
}
$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

// decide ORDER BY clause based on requested sort
$orderSql = ($sort === 'asc') ? 'av.available_date ASC, av.time_start ASC' : 'av.available_date DESC, av.time_start DESC';

$sql = "SELECT a.appointment_id, a.status,
                 av.available_date, av.time_start, av.time_end,
                 s.offer_name,
                 a.custom_service_name AS custom_service,
                 u.profile_picture AS consultee_profile,
                 u.first_name, u.last_name,
                 IFNULL(sm.minutes, '') AS minutes,
                 a.reason_for_cancellation AS cancel_reason,
                 (SELECT COUNT(*) FROM session_recordings sr WHERE sr.appointment_id = a.appointment_id) AS recordings_count
          FROM appointments a
          JOIN availability av ON av.availability_id = a.availability_id
          JOIN users u ON u.user_id = a.consultee_id
          LEFT JOIN services s ON s.offer_id = a.offer_id
          LEFT JOIN session_minutes sm ON sm.appointment_id = a.appointment_id
          $whereSql
     ORDER BY $orderSql
          LIMIT 500";

$stmt = $conn->prepare($sql);
if ($types !== '') { $stmt->bind_param($types, ...$params); }
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) $past[] = $row;
$stmt->close();

$profilePicture = $_SESSION['profile_picture'] ?? (function_exists('resolve_profile_url') ? resolve_profile_url(null) : '../assets/profiles/profile_pic.png');
$first = $_SESSION['first_name'] ?? ($_SESSION['email'] ?? 'User');
$projectWebBase = rtrim(get_project_web_base(), '/');
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <link rel="icon" href="<?= htmlspecialchars($projectWebBase . '/assets/icon.png') ?>" />
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>History</title>
  <link rel="stylesheet" href="../style/navbar.css" />
  <link rel="stylesheet" href="../style/appointment.css" />
</head>
<body>
  <header style="height:70px;">
     <div class="logo">
      <img src="<?= htmlspecialchars($projectWebBase . '/assets/logo.png') ?>" alt="BPC Logo">
      <h1><a href="cnt_dash.php" class="home-link">BPC LINK</a></h1>
    </div>
    <nav>
      <ul>
        <li><a href="cnt_dash.php">Home</a></li>
        <li><a href="appointment.php">Appointments</a></li>
        <li><a href="schedule.php">Schedule</a></li>
        <li><a href="history.php" class="active">History</a></li>
        <li>
          <a href="account.php">
            <img src="<?= htmlspecialchars($profilePicture) ?>" alt="Profile" class="nav-avatar">
            Hi, <?= htmlspecialchars($first) ?>
          </a>
        </li>
  <li><?php require_once __DIR__ . '/../includes/notification_bell.php'; ?></li>
      </ul>
    </nav>
  </header>

  <main class="appts-container">
    <div style="display:flex;justify-content:space-between;align-items:flex-end;margin-bottom:12px;gap:12px;flex-wrap:wrap;">
      <div>
        <h1 style="margin:0 0 6px 0">History</h1>
        <div class="muted">A record of past appointments, reports and recordings.</div>
      </div>

  <form id="toolbarForm" method="get" class="toolbar" style="margin:0;display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
        <div style="display:flex;align-items:center;gap:8px;">
          <div class="search-wrap" style="min-width:200px;">
            <img src="<?= htmlspecialchars($projectWebBase . '/assets/icons/search-interface-symbol.png') ?>" alt="" />
            <input type="search" id="searchAll" class="table-search" name="q" value="<?= htmlspecialchars($q) ?>" placeholder="Search appointments..." />
          </div>

        </div>
        <div class="select-wrap small-select-wrap">
            <select id="sortAll" class="table-sort" name="sort">
              <option value="desc"<?= ($sort === 'desc') ? ' selected' : '' ?>>Date (Newest First)</option>
              <option value="asc"<?= ($sort === 'asc') ? ' selected' : '' ?>>Date (Oldest First)</option>
            </select>
            <img src="<?= htmlspecialchars($projectWebBase . '/assets/icons/arrow-down-sign-to-navigate.png') ?>" alt="" class="select-caret" />
          </div>

        <div style="display:flex;gap:8px;align-items:center;">
          <div class="select-wrap">
            <select class="filter-service" name="purpose" aria-label="Filter by Service">
              <option value="0"<?= ($purpose === '' || $purpose === '0') ? ' selected' : '' ?>>All Services</option>
              <?php
                // List services that the logged-in consultant offers
                $svcStmt = $conn->prepare("SELECT s.offer_id, s.offer_name FROM consultant_services cs JOIN services s ON cs.offer_id = s.offer_id WHERE cs.consultant_id = ? ORDER BY s.offer_name");
                if ($svcStmt) {
                  $svcStmt->bind_param('i', $user_id);
                  $svcStmt->execute();
                  $svcRes = $svcStmt->get_result();
                  while ($row = $svcRes->fetch_assoc()) {
                    $sel = (ctype_digit($purpose) && (int)$purpose === (int)$row['offer_id']) ? ' selected' : '';
                    echo '<option value="'.(int)$row['offer_id'].'"'.$sel.'>'.htmlspecialchars($row['offer_name']).'</option>';
                  }
                  $svcStmt->close();
                }

                // Also include any distinct custom_service_name that this consultant has used
                $customStmt = $conn->prepare("SELECT DISTINCT a.custom_service_name FROM appointments a JOIN availability av ON a.availability_id = av.availability_id WHERE av.consultant_id = ? AND a.custom_service_name IS NOT NULL AND a.custom_service_name <> '' ORDER BY a.custom_service_name");
                if ($customStmt) {
                  $customStmt->bind_param('i', $user_id);
                  $customStmt->execute();
                  $customRes = $customStmt->get_result();
                  while ($r = $customRes->fetch_assoc()) {
                    $name = $r['custom_service_name'];
                    $val = 'c::' . base64_encode($name);
                    $sel = (strpos($purpose, 'c::') === 0 && base64_decode(substr($purpose, 3)) === $name) ? ' selected' : '';
                    echo '<option value="'.htmlspecialchars($val).'"'.$sel.'>'.htmlspecialchars($name).' (Custom)</option>';
                  }
                  $customStmt->close();
                }
              ?>
            </select>
            <img src="<?= htmlspecialchars($projectWebBase . '/assets/icons/arrow-down-sign-to-navigate.png') ?>" alt="" class="select-caret" />
          </div>
        </div>
      </form>
    </div>

    <?php if (empty($past)): ?>
      <div class="no-schedules">No past appointments found.</div>
    <?php else: ?>
      <div class="history-list" style="display:block;">
        <?php foreach ($past as $p):
          $dateLabel = htmlspecialchars((new DateTime($p['available_date']))->format('F j, Y'));
          $timeLabel = htmlspecialchars(date('g:i A', strtotime($p['time_start'])) . ' - ' . date('g:i A', strtotime($p['time_end'])));
          $status = strtolower($p['status'] ?? '');
        ?>
          <article class="card" style="background:#fff;border:1px solid #eef2ff;border-radius:10px;padding:14px;width:100%;margin-bottom:12px;box-sizing:border-box;">
            <div style="display:flex;gap:12px;align-items:flex-start;">
              <div style="flex:1">
                <div class="consultee-cell">
                  <img src="<?= htmlspecialchars(resolve_profile_url($p['consultee_profile'] ?? null)) ?>" alt="Avatar" class="avatar-sm" />
                  <div>
                    <h3 style="margin:0 0 6px 0;color:#1f2c6c;"><?= htmlspecialchars(($p['first_name'] ?? '') . ' ' . ($p['last_name'] ?? '')) ?></h3>
                    <div class="muted" style="margin-bottom:8px;"><?= htmlspecialchars($p['custom_service'] && $p['custom_service'] !== '' ? $p['custom_service'] : ($p['offer_name'] ?? '—')) ?></div>
                  </div>
                </div>
                <div style="display:flex;gap:8px;align-items:center;font-size:0.95rem;">
                  <span class="pill" style="background:#f6f8ff;color:#1f2c6c;"><?= $dateLabel ?></span>
                  <span class="muted"><?= $timeLabel ?></span>
                </div>
              </div>
              <div style="text-align:right;min-width:140px;">
                <div style="margin-bottom:0;">
                  <span class="status-badge <?= $status ?>"><?= ucfirst($status) ?></span>
                </div>
                <div style="display:flex;flex-direction:column;gap:8px;margin-top:8px;">
                  <?php if ($status !== 'cancelled'): ?>
                    <button type="button" class="btn btn-outline view-record-btn" data-appt="<?= (int)$p['appointment_id'] ?>">View / Record</button>
                    <?php if ((int)$p['recordings_count'] > 0): ?>
                      <button type="button" class="btn play-recordings-btn" data-appt="<?= (int)$p['appointment_id'] ?>">Play Recordings (<?= (int)$p['recordings_count'] ?>)</button>
                    <?php endif; ?>
                  <?php else: ?>
                    <button type="button" class="btn btn-outline show-reason-btn" data-appt="<?= (int)$p['appointment_id'] ?>" style="display:inline-block;text-align:center;">Show reason</button>
                  <?php endif; ?>
                </div>
              </div>
            </div>

            <?php if ($status === 'cancelled'): ?>
              <hr id="cancel-reason-divider-<?= (int)$p['appointment_id'] ?>" class="cancel-reason-divider" hidden style="border:0;height:1px;background:#e0e0e0;margin:12px 0;" />
              <div id="cancel-reason-<?= (int)$p['appointment_id'] ?>" class="cancel-reason" hidden style="padding-top:10px;color:#b00020;">
                <strong style="display:block;margin-bottom:6px;color:#b00020;">Cancellation reason</strong>
                <div style="color:#8b0000;"><?= nl2br(htmlspecialchars($p['cancel_reason'] ?? 'No reason provided')) ?></div>
              </div>
            <?php endif; ?>

            <?php if (!empty($p['minutes'])): ?>
              <hr id="minutes-divider-<?= (int)$p['appointment_id'] ?>" class="minutes-divider" hidden style="border:0;height:1px;background:#e0e0e0;margin:12px 0;" />
              <div id="minutes-<?= (int)$p['appointment_id'] ?>" class="session-minutes" hidden style="margin-top:12px;border-top:1px dashed #eef2ff;padding-top:10px;color:#333;">
                <strong style="display:block;margin-bottom:6px;color:#1f2c6c;">Consultation Report</strong>
                <div style="max-height:84px;overflow:hidden;color:#444;"><?= nl2br(htmlspecialchars(substr($p['minutes'],0,800))) ?></div>
              </div>
            <?php endif; ?>
            <?php
              // Load recordings for this appointment (if any) and display below minutes/reason
              $recordingsList = [];
              $recStmt = $conn->prepare("SELECT id, file_path, mime_type, created_at FROM session_recordings WHERE appointment_id = ? ORDER BY created_at DESC");
              if ($recStmt) {
                $recStmt->bind_param('i', $p['appointment_id']);
                $recStmt->execute();
                $recRes = $recStmt->get_result();
                while ($rr = $recRes->fetch_assoc()) $recordingsList[] = $rr;
                $recStmt->close();
              }
              if (!empty($recordingsList)):
            ?>
              <hr id="recordings-divider-<?= (int)$p['appointment_id'] ?>" class="recordings-divider" hidden style="border:0;height:1px;background:#e0e0e0;margin:12px 0;" />
              <div id="recordings-<?= (int)$p['appointment_id'] ?>" class="session-recordings" hidden style="margin-top:12px;border-top:1px dashed #eef2ff;padding-top:10px;color:#333;">
                <strong style="display:block;margin-bottom:6px;color:#1f2c6c;">Session recordings</strong>
                <?php foreach ($recordingsList as $rc): ?>
                  <?php $playUrl = build_session_recording_stream_url((int)$p['appointment_id'], (int)$rc['id']); ?>
                  <?php $downloadUrl = build_session_recording_stream_url((int)$p['appointment_id'], (int)$rc['id'], true); ?>
                  <div style="display:flex;align-items:center;gap:8px;margin-bottom:8px;">
                    <audio controls style="flex:1">
                      <source src="<?= htmlspecialchars($playUrl) ?>"<?= !empty($rc['mime_type']) ? ' type="' . htmlspecialchars($rc['mime_type']) . '"' : '' ?>>
                    </audio>
                    <span class="appt-meta" style="white-space:nowrap;"><?= htmlspecialchars($rc['created_at']) ?></span>
                    <a href="<?= htmlspecialchars($downloadUrl) ?>" download class="btn btn-outline" style="text-decoration:none;">Download</a>
                  </div>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </main>
  <script>
    (function(){
      // Helper to smooth-expand/collapse elements using CSS transitions.
      // We keep the `hidden` attribute as a non-JS fallback, but JS removes/adds it
      // only after transitions so we get an animated slide down/up effect.
      function expandToggle(el, divider, btn, showText, hideText, playOnShow) {
        if (!el) return;
        const isCollapsed = el.hasAttribute('hidden');
        if (isCollapsed) {
          // show: remove hidden, then add expanded class on next frame
          if (divider) { divider.removeAttribute('hidden'); divider.classList.add('expandable-divider'); }
          el.removeAttribute('hidden');
          el.classList.add('expandable');
          requestAnimationFrame(function(){ el.classList.add('expanded'); if (divider) divider.classList.add('expanded'); });
          if (btn && hideText) btn.textContent = hideText;
          if (playOnShow) {
            const aud = el.querySelector('audio');
            if (aud && typeof aud.play === 'function') { aud.play().catch(()=>{}); }
          }
        } else {
          // collapse: remove expanded class, then after transition, set hidden
          el.classList.remove('expanded');
          if (divider) divider.classList.remove('expanded');
          const onEnd = function(e){
            if (e && (e.propertyName === 'max-height' || e.propertyName === 'opacity')) {
              el.setAttribute('hidden','');
              el.removeEventListener('transitionend', onEnd);
            }
          };
          el.addEventListener('transitionend', onEnd);
          if (btn && showText) btn.textContent = showText;
          if (divider) {
            const onDivEnd = function(e){
              if (e && e.propertyName === 'opacity') { divider.setAttribute('hidden',''); divider.removeEventListener('transitionend', onDivEnd); }
            };
            divider.addEventListener('transitionend', onDivEnd);
          }
        }
      }

      document.addEventListener('click', function(e){
        if (!e || e.isTrusted === false) return; // only handle real user clicks
        const btn = e.target.closest('.show-reason-btn, .view-record-btn, .play-recordings-btn');
        if (!btn || (btn.tagName && btn.tagName.toUpperCase() !== 'BUTTON')) return;
        const appt = btn.getAttribute('data-appt');
        if (!appt) return;

        // Cancellation reason toggle
        if (btn.classList.contains('show-reason-btn')) {
          const el = document.getElementById('cancel-reason-' + appt);
          const divider = document.getElementById('cancel-reason-divider-' + appt);
          expandToggle(el, divider, btn, 'Show reason', 'Hide reason', false);
          return;
        }

        // View / Record toggles both minutes and recordings
        if (btn.classList.contains('view-record-btn')) {
          const minutesEl = document.getElementById('minutes-' + appt);
          const minutesDivider = document.getElementById('minutes-divider-' + appt);
          const recEl = document.getElementById('recordings-' + appt);
          const recDivider = document.getElementById('recordings-divider-' + appt);
          expandToggle(minutesEl, minutesDivider, btn, 'View / Record', 'Hide details', false);
          // Toggle recordings at the same time (if present)
          if (recEl) {
            // Use the same flow but without button text mutation (we already set it above)
            const recHidden = recEl.hasAttribute('hidden');
            if (recHidden) {
              if (recDivider) { recDivider.removeAttribute('hidden'); recDivider.classList.add('expandable-divider'); }
              recEl.removeAttribute('hidden');
              recEl.classList.add('expandable');
              requestAnimationFrame(function(){ recEl.classList.add('expanded'); if (recDivider) recDivider.classList.add('expanded'); });
            } else {
              recEl.classList.remove('expanded');
              if (recDivider) recDivider.classList.remove('expanded');
              recEl.addEventListener('transitionend', function te(e){ if (e && (e.propertyName === 'max-height' || e.propertyName === 'opacity')) { recEl.setAttribute('hidden',''); recEl.removeEventListener('transitionend', te); } });
              if (recDivider) { recDivider.addEventListener('transitionend', function td(e){ if (e && e.propertyName === 'opacity') { recDivider.setAttribute('hidden',''); recDivider.removeEventListener('transitionend', td); } }); }
            }
          }
          return;
        }

        // Play Recordings toggles recordings only and tries to autoplay the first audio
        if (btn.classList.contains('play-recordings-btn')) {
          const recEl = document.getElementById('recordings-' + appt);
          const recDivider = document.getElementById('recordings-divider-' + appt);
          expandToggle(recEl, recDivider, btn, 'Play Recordings', 'Hide recordings', true);
          return;
        }
      });

      // On DOMContentLoaded, mark the relevant elements so CSS transitions apply
      document.addEventListener('DOMContentLoaded', function(){
        document.querySelectorAll('.session-minutes, .session-recordings, .cancel-reason').forEach(function(el){
          if (el.hasAttribute('hidden')) el.classList.add('expandable'); else el.classList.add('expandable','expanded');
        });
        document.querySelectorAll('.minutes-divider, .recordings-divider, .cancel-reason-divider').forEach(function(d){ if (d.hasAttribute('hidden')) d.classList.add('expandable-divider'); else d.classList.add('expandable-divider','expanded'); });
      });

      // Auto-submit toolbar filters (debounced)
      const toolbarForm = document.getElementById('toolbarForm');
      if (toolbarForm) {
        const purposeSelect = toolbarForm.querySelector('select[name="purpose"]');
        const searchInput = toolbarForm.querySelector('input[name="q"]');
        const sortSelect = toolbarForm.querySelector('#sortAll');
        let timer = null;
        const debounce = (fn, wait=450) => {
          return function(...args){ clearTimeout(timer); timer = setTimeout(()=> fn.apply(this,args), wait); };
        };
        const submitForm = () => { toolbarForm.submit(); };
        const debouncedSubmit = debounce(submitForm, 450);
        if (purposeSelect) purposeSelect.addEventListener('change', () => debouncedSubmit());
        if (searchInput) searchInput.addEventListener('input', () => debouncedSubmit());
        if (sortSelect) sortSelect.addEventListener('change', () => debouncedSubmit());
      }
    })();
  </script>
</body>
</html>


