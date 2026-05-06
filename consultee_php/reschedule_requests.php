<?php
session_start();
require_once __DIR__ . '/../includes/connection.php';
require_once __DIR__ . '/../includes/helpers.php';

if (!isset($_SESSION['user_id'])) { header('Location: ../login.php'); exit; }
$user_id = (int)$_SESSION['user_id'];

$requests = [];
$stmt = $conn->prepare("SELECT rr.id, rr.appointment_id, rr.proposer_id, rr.proposed_date, rr.proposed_time_start, rr.proposed_time_end, rr.reason, rr.status, rr.created_at, a.availability_id, av.mode, av.location, av.meeting_link, av.available_date AS original_date, av.time_start AS original_time_start, av.time_end AS original_time_end, CONCAT(u.first_name,' ',u.last_name) AS proposer_name, u.profile_picture FROM reschedule_requests rr JOIN appointments a ON rr.appointment_id = a.appointment_id JOIN availability av ON a.availability_id = av.availability_id JOIN users u ON rr.proposer_id = u.user_id WHERE a.consultee_id = ? AND rr.status = 'pending' ORDER BY rr.created_at DESC");
if ($stmt) { $stmt->bind_param('i', $user_id); $stmt->execute(); $res = $stmt->get_result(); while ($r = $res->fetch_assoc()) $requests[] = $r; $stmt->close(); }

$profilePicture = $_SESSION['profile_picture'] ?? (function_exists('resolve_profile_url') ? resolve_profile_url(null) : '../assets/profiles/profile_pic.png');
$first = $_SESSION['first_name'] ?? ($_SESSION['email'] ?? 'User');

function fmt_time_12h(?string $t): string {
    if (!$t) return '';
    $d = DateTime::createFromFormat('H:i:s', $t) ?: DateTime::createFromFormat('H:i', $t);
    return $d ? $d->format('g:i A') : $t;
}
?>
<!doctype html>
<html>
<head>
  <link rel="icon" href="../assets/icon.png" />
  <meta charset="utf-8" />
  <title>Reschedule Requests</title>
  <link rel="stylesheet" href="../style/navbar.css" />
<link rel="stylesheet" href="../style/loader.css" />
<link rel="stylesheet" href="../style/request_page.css" />
</head>
<body>
  <header>
    <div class="logo">
      <img src="../assets/logo.png" alt="BPC Logo">
      <h1><a href="consultee.php" class="home-link">BPC LINK</a></h1>
    </div>
    <nav>
      <ul>
        <li><a href="consultee.php" class="active">Home</a></li>
        <li><a href="my_appointments.php">My Appointments</a></li>
        <li>
          <a href="consultee_acc.php">
            <img src="<?= htmlspecialchars($profilePicture) ?>" alt="Profile" class="nav-avatar">
            Hi, <?= htmlspecialchars($first ?: ($_SESSION['email'] ?? 'User')) ?>
          </a>
        </li>
  <li><?php require_once __DIR__ . '/../includes/notification_bell.php'; ?></li>
      </ul>
    </nav>
  </header>
  <main class="container">
    <div class="page-header">
      <h1>Reschedule Proposals</h1>
      <div class="header-controls">
        <select id="sortSelect" class="sort-select">
          <option value="newest">Newest First</option>
          <option value="oldest">Oldest First</option>
        </select>
        <div class="search-wrapper">
          <svg class="search-icon" xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <circle cx="11" cy="11" r="8"></circle>
            <path d="m21 21-4.35-4.35"></path>
          </svg>
          <input type="text" id="searchInput" class="search-input" placeholder="Search by name...">
        </div>
      </div>
    </div>
    <?php if (empty($requests)): ?>
      <p class="empty-message">No pending proposals.</p>
    <?php else: foreach ($requests as $r):
      $profilePic = $r['profile_picture'] && file_exists(__DIR__ . '/../' . $r['profile_picture']) ? '../' . $r['profile_picture'] : '../assets/profiles/profile_pic.png';
    ?>
      <div class="req" data-appointment-datetime="<?= htmlspecialchars($r['proposed_date'] . ' ' . $r['proposed_time_start']) ?>">
        <div class="req-left">
          <img src="<?= htmlspecialchars($profilePic) ?>" alt="Profile" class="req-avatar">
        </div>
        <div class="req-content">
          <strong class="req-name"><?= htmlspecialchars($r['proposer_name']) ?></strong>
          <p class="req-detail">Original: <?= htmlspecialchars($r['original_date']) ?> <?= fmt_time_12h($r['original_time_start']) ?><?= $r['original_time_end'] ? ' - '.fmt_time_12h($r['original_time_end']) : '' ?></p>
          <p class="req-detail">Proposed: <?= htmlspecialchars($r['proposed_date']) ?> <?= fmt_time_12h($r['proposed_time_start']) ?><?= $r['proposed_time_end'] ? ' - '.fmt_time_12h($r['proposed_time_end']) : '' ?></p>
          <p class="req-reason">Message: <?= htmlspecialchars($r['reason'] ?? '') ?></p>
        </div>
        <div class="req-actions">
          <button class="btn btn-accept" data-id="<?= (int)$r['id'] ?>">Accept</button>
          <button class="btn btn-reject" data-id="<?= (int)$r['id'] ?>">Reject</button>
        </div>
        <span class="req-timestamp" style="display:none;"><?= strtotime($r['created_at'] ?? '0') ?></span>
      </div>
    <?php endforeach; endif; ?>
  </main>


  <div class="modal-overlay" id="modalOverlay">
    <div class="modal-card">
      <h2 id="modalTitle">Confirm Action</h2>
      <p id="modalMessage">Are you sure?</p>
      <div class="modal-actions">
        <button class="modal-btn modal-btn-secondary" id="modalCancel">Cancel</button>
        <button class="modal-btn modal-btn-primary" id="modalConfirm">Confirm</button>
      </div>
    </div>
  </div>

  <script>
    const searchInput = document.getElementById('searchInput');
    const sortSelect = document.getElementById('sortSelect');
    const requestsContainer = document.querySelector('.container');

    function getRequests() {
      return Array.from(document.querySelectorAll('.req'));
    }

    function removeExpiredRequests() {
      const now = new Date();
      getRequests().forEach(req => {
        const datetime = req.getAttribute('data-appointment-datetime');
        if (datetime) {
          const appointmentDate = new Date(datetime);
          if (appointmentDate < now) {
            req.remove();
          }
        }
      });
    }

    removeExpiredRequests();

    searchInput.addEventListener('input', function() {
      const searchTerm = this.value.toLowerCase();
      getRequests().forEach(req => {
        const name = req.querySelector('.req-name').textContent.toLowerCase();
        if (name.includes(searchTerm)) {
          req.style.display = '';
        } else {
          req.style.display = 'none';
        }
      });
    });

    sortSelect.addEventListener('change', function() {
      const sortOrder = this.value;
      const requests = getRequests();
      const sortedRequests = [...requests].sort((a, b) => {
        const timeA = parseInt(a.querySelector('.req-timestamp').textContent);
        const timeB = parseInt(b.querySelector('.req-timestamp').textContent);
        return sortOrder === 'oldest' ? timeA - timeB : timeB - timeA;
      });

      sortedRequests.forEach(req => {
        requestsContainer.appendChild(req);
      });
    });

    const modal = document.getElementById('modalOverlay');
    const modalTitle = document.getElementById('modalTitle');
    const modalMessage = document.getElementById('modalMessage');
    const modalConfirm = document.getElementById('modalConfirm');
    const modalCancel = document.getElementById('modalCancel');

    let pendingAction = null;

    function showModal(title, message, onConfirm, confirmBtnText = 'Confirm', confirmBtnClass = 'modal-btn-primary') {
      modalTitle.textContent = title;
      modalMessage.textContent = message;
      modalConfirm.textContent = confirmBtnText;
      modalConfirm.className = 'modal-btn ' + confirmBtnClass;
      pendingAction = onConfirm;
      modal.classList.add('active');
    }

    function hideModal() {
      modal.classList.remove('active');
      pendingAction = null;
    }

    function showAlert(title, message) {
      modalTitle.textContent = title;
      modalMessage.textContent = message;
      modalConfirm.textContent = 'OK';
      modalConfirm.className = 'modal-btn modal-btn-primary';
      modalCancel.style.display = 'none';
      pendingAction = hideModal;
      modal.classList.add('active');
    }

    modalConfirm.addEventListener('click', function() {
      if (pendingAction) pendingAction();
      hideModal();
      modalCancel.style.display = 'block';
    });

    modalCancel.addEventListener('click', hideModal);
    modal.addEventListener('click', function(e) {
      if (e.target === modal) hideModal();
    });

    document.addEventListener('click', function(e){
      const acc = e.target.closest('.btn-accept');
      const rej = e.target.closest('.btn-reject');
      if (!acc && !rej) return;
      const id = (acc||rej).getAttribute('data-id');
      const action = acc ? 'accept' : 'reject';
      const isAccept = acc ? true : false;

      const title = isAccept ? 'Accept Reschedule?' : 'Reject Reschedule?';
      const message = isAccept ? 'Are you sure you want to accept this reschedule proposal?' : 'Are you sure you want to reject this reschedule proposal?';
      const btnText = isAccept ? 'Accept' : 'Reject';
      const btnClass = isAccept ? 'modal-btn-success' : 'modal-btn-danger';

      showModal(title, message, function() {
        const fd = new FormData();
        fd.append('action', action);
        fd.append('request_id', id);
        fetch('respond_reschedule.php', { method:'POST', body: fd }).then(r=>r.json()).then(j=>{
          if (j && j.success) {
            showAlert('Success', 'Request processed successfully');
            setTimeout(() => location.reload(), 1500);
          } else {
            showAlert('Error', j.message || 'Failed to process request');
          }
        }).catch(()=> showAlert('Error', 'Network error occurred'));
      }, btnText, btnClass);
    });
  </script>
</body>
</html>
