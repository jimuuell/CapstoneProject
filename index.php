<?php
require_once __DIR__ . '/includes/connection.php';

$announcements = [];
$stmt = $conn->prepare("SELECT a.subject, a.content, a.created_at, o.office_name
  FROM announcements a
  LEFT JOIN consultants c ON c.consultant_id = a.consultant_id
  LEFT JOIN offices o ON o.office_id = c.office_id
  WHERE a.status = 'posted'
  ORDER BY a.created_at DESC
  LIMIT 20");
if ($stmt) {
  $stmt->execute();
  $res = $stmt->get_result();
  while ($r = $res->fetch_assoc()) $announcements[] = $r;
  $stmt->close();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <link rel="icon" href="assets/icon.png" />
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>BPC LINK | Online Appointment System</title>
  <link rel="stylesheet" href="style/LandingPage.css" />
   <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css" rel="stylesheet">
  <link rel="stylesheet" href="style/navbar.css" />
  <link rel="stylesheet" href="style/footer.css" />
  <link rel="stylesheet" href="style/pop-up.css" />
  <style>
  .ann-carousel{position:relative;min-height:120px;padding:15px;max-height:400px; margin-top: 15px;overflow-y:auto}
  .ann-item{position:absolute;left:0;top:0;width:100%;opacity:0;transition:opacity .45s ease;padding:12px;border-radius:8px}
  .ann-item.active{position:relative;opacity:1}
  .ann-subject{font-weight:800;color:#1f2c6c;font-size:18px}
  .ann-office{color:#475569;font-weight:700;margin-top:6px}
  .ann-content{color:#111;margin-top:8px}
  </style>
</head>
<body>
  <header>
    <div class="logo">
      <img src="assets/logo.png" alt="BPC Logo">
    </div>
    <nav>
      <ul>
        <li><a href="#" class="active">Home</a></li>
        <li><a href="aboutus.php">About Us</a></li>
        <li><a href="auth/login.php">Sign In</a></li>
      </ul>
    </nav>
  </header>

  <main>
    <section class="intro">
      <h2>BPC LINK</h2>
      <p class="subtitle">ONLINE APPOINTMENT SYSTEM</p>

      <p class="welcome"><strong>Welcome to BPC Appointment Management System.</strong><br>
      </p>

    <p class="description">Easily manage and schedule your office consultations online.
        The School Office Appointment Management System is a platform designed
        to simplify the process of setting appointments between consultees and
        school offices.
    </p>

   <button id="scheduleBtn" class="schedule-btn" role="button"> <i class="fas fa-calendar-plus" aria-hidden="true" style="margin-right:8px"></i>
        Schedule an Appointment</button>
 <!-- Modal -->
  <div id="loginModal" class="modal">
    <div class="modal-content">
      <span class="close">&times;</span>
      <h2 style="font-family: 'Lexend', sans-serif; font-size: 24px; padding-bottom: 17px;">LOGIN REQUIRED</h2>
      <p>You need to log in first to schedule an appointment.</p>
      <div class="modal-buttons">
        <a href="auth/login.php" class="login-btn">Sign In</a>
      </div>
    </div>
  </div>

    </section>


    <section class="advisory">
      <div class="advisory-card">
        <h3>TERMS AND CONDITIONS</h3>
        <div class="notice">
          <div class="notice-header">GENERAL</div>
          <div class="ann-carousel" data-interval="6000">
            <p>    These Terms and Conditions govern the use of the Appointment Management System of the institution. By accessing and using the system, all users agree to comply with the policies, responsibilities, and guidelines stated below.
<br>
<Strong>1. Purpose of the System</Strong>
<br>
The Appointment Management System is designed to facilitate the efficient scheduling, coordination, and management of consultations between consultants and consultees within the campus. The system aims to promote professionalism, accountability, data security, and alignment with the institution’s vision and mission.
<br>
<Strong>2. Responsibilities of Consultants</Strong>
<br>
Consultants who use the system agree to fulfill the following responsibilities. They must regularly anticipate, review, and manage their assigned schedules to ensure timely and effective consultations. Consultants are expected to responsibly accommodate inquiries, requests, and appointments submitted through the system. They must provide professional, ethical, and respectful services in all campus-related matters and ensure that all consultations align with institutional policies, standards, vision, and mission. Consultants are also responsible for maintaining the confidentiality of consultee information and using the system solely for official and authorized purposes. Familiarity with the system’s features, policies, and proper usage is required to ensure efficient service delivery.
<br>
<Strong>3. Responsibilities of Consultees</Strong>
<br>
Consultees who use the system agree to provide accurate, truthful, and complete personal information. They are accountable for the data they submit and the services or inquiries they request. Consultees must use the system appropriately, ethically, and solely for legitimate academic, administrative, or campus-related concerns. Actions that compromise system integrity or security, such as spamming, impersonation, use of fake identities, or submission of misleading information, are strictly prohibited. Consultees are expected to respect appointment schedules, consultation guidelines, and institutional policies, and to familiarize themselves with the system’s functionality, rules, and procedures.
<br>
<Strong>4. Data Privacy and Security</Strong>
<br>
All users are responsible for safeguarding their login credentials and personal information. The institution reserves the right to monitor system activity to ensure compliance with security policies and proper use. Any attempt to bypass, disrupt, or compromise system security measures is strictly prohibited and may result in disciplinary action.
<br>
<Strong>5. Proper Use of the System</Strong>
<br>
The system must not be used for unlawful activities, personal gain, harassment, or any action that disrupts campus operations. Users are prohibited from uploading, transmitting, or distributing malicious content, unauthorized data, or harmful materials. Misuse of the system may result in suspension or revocation of access, subject to institutional policies.
<br>
<Strong>6. System Familiarization and Compliance</Strong>
<br>
Both consultants and consultees are expected to take reasonable steps to understand how the system operates. Continued use of the system signifies acceptance of these Terms and Conditions and agreement to comply with all applicable institutional rules.
<br>
<Strong>7. Amendments and Enforcement</Strong>
<br>
The institution reserves the right to update or modify these Terms and Conditions at any time. Any violation of these terms may result in administrative or disciplinary action in accordance with campus regulations.</p>
          </div>
        </div>
      </div>
    </section>
  </main>

  <footer>
  <div class="footer-content">
    <p>© 2025 BPC LINK | Online Appointment Management System</p>
    <p>Developed by BS Information Systems Students - Bulacan Polytechnic College</p>
  </div>
</footer>

  <script>
    // Get modal and button
    const modal = document.getElementById("loginModal");
    const btn = document.getElementById("scheduleBtn");
    const span = document.querySelector(".close");

    // When the button is clicked, open the modal
    btn.onclick = function() {
      modal.style.display = "block";
    }

    // When the user clicks on the close button, close the modal
    span.onclick = function() {
      modal.style.display = "none";
    }

    // When the user clicks anywhere outside of the modal, close it
    window.onclick = function(event) {
      if (event.target == modal) {
        modal.style.display = "none";
      }
    }
  </script>

  <script>
    // Announcement carousel rotation with prev/next controls
    (function(){
      const carousel = document.querySelector('.ann-carousel');
      if (!carousel) return;
      const items = Array.from(carousel.querySelectorAll('.ann-item'));
      if (!items.length) return;
      const prevBtn = carousel.querySelector('.ann-prev');
      const nextBtn = carousel.querySelector('.ann-next');
      let idx = items.findIndex(i=> i.classList.contains('active'));
      if (idx < 0) idx = 0;
      const interval = parseInt(carousel.dataset.interval || 6000, 10);
      let timer = null;

      function show(i){
        items.forEach(it=> it.classList.remove('active'));
        idx = (i + items.length) % items.length;
        items[idx].classList.add('active');
      }
      function next(){ show(idx + 1); }
      function prev(){ show(idx - 1); }

      function startTimer(){ if (timer) clearInterval(timer); timer = setInterval(next, interval); }
      function stopTimer(){ if (timer) { clearInterval(timer); timer = null; } }

      if (prevBtn) prevBtn.addEventListener('click', function(e){ stopTimer(); prev(); setTimeout(startTimer, interval); });
      if (nextBtn) nextBtn.addEventListener('click', function(e){ stopTimer(); next(); setTimeout(startTimer, interval); });

      // start auto rotation
      startTimer();
    })();
  </script>

  <!-- Load navbar helper for mobile hamburger (adds toggle when needed) -->
  <script src="assets/js/navbar.js" defer></script>

</body>
</html>
