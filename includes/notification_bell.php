<?php
// Reusable include: notification bell + dropdown
// Place this in your header where the navbar is rendered: require_once __DIR__ . '/notification_bell.php';
?>
<link rel="stylesheet" href="../style/notifications.css">
<script>window.NOTIF_BASE = '../api'; window.APP_BASE = '../';</script>
<div class="notif-container">
  <button id="notifBell" class="notif-bell" aria-haspopup="true" aria-expanded="false" title="Notifications">
    <img src="../assets/icons/bell.png" alt="Notifications" style="height:25px;display:block" />
    <span id="notifCount" class="notif-count" style="display:none">0</span>
  </button>

  <!-- Dropdown card: header + tabs + list -->
  <div id="notifDropdown" class="notif-dropdown" aria-hidden="true">
    <div class="notif-card">
        <div class="notif-header">
          <h3>Notifications</h3>
        </div>
        <!-- Only General tab retained per request -->
      <div class="notif-list" role="feed" aria-live="polite">
        <!-- JS will populate notification items here -->
      </div>
    </div>
  </div>
</div>
<script src="../assets/js/notifications.js?v=<?php echo (int)@filemtime(__DIR__ . '/../assets/js/notifications.js'); ?>" defer></script>
<!-- Navbar helper (adds mobile hamburger toggle) -->
<script src="../assets/js/navbar.js" defer></script>
