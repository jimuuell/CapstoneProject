<!DOCTYPE html>
<html lang="en">
<head>
  <link rel="icon" href="assets/icon.png" />
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>About Us | BPC LINK</title>
  <link rel="stylesheet" href="style/navbar.css" />
  <link rel="stylesheet" href="style/aboutus.css" />
</head>
<body>
  <header>
    <div class="logo">
      <img src="assets/logo.png" alt="BPC Logo">
      <h1><a href="index.php" class="home-link">BPC LINK</a></h1>
    </div>
    <nav>
      <ul>
        <li><a href="index.php">Home</a></li>
        <li><a href="aboutus.php" class="active">About Us</a></li>
        <li><a href="auth/login.php">Sign In</a></li>
      </ul>
    </nav>
  </header>

  <section class="about-section">
    <div class="container">
      <h2>About BPC LINK</h2>
      <p class="intro">
        <strong>BPC LINK: Online Appointment Management System</strong> is a web-based platform designed to
        streamline office consultations within Bulacan Polytechnic College. It provides an organized, efficient,
        and contactless way for students, staff, and school offices to manage appointments.
      </p>

      <div class="about-grid">
        <div class="about-card">
          <h3>Purpose</h3>
          <p>The BPC LINK was created to modernize and streamline the consultation process at BPC. It aims to eliminate the common problems found in traditional, manual systems—such as scheduling delays, miscommunication, and long waiting lines—by providing a more organized and accessible online platform for both students and facilitators.
          </p>
        </div>
        <div class="about-card">
          <h3>Vision</h3>
          <p>To establish a fully digital and efficient consultation system that promotes convenience, transparency, and productivity, ensuring that every consultation experience is smooth, timely, and effective for the entire BPC community.
          </p>
        </div>
        <div class="about-card">
          <h3>Key Features</h3>
          <ul>
            <li>Online Appointment Scheduling</li>
            <li>Record Session Minutes with Speech-To-Text</li>
            <li>Mobile-responsive UI improvements</li>
            <li>In-app Notifications</li>
            <li>Schedule and Manage Availability</li>
            <li>History and Records Tracking</li>
            <li>Admin Management Tools</li>
            <li>Secure Login and Data Protection</li>


          </ul>
        </div>
      </div>
    </div>
  </section>

  <!-- ===== PROGRAMMERS SECTION ===== -->
  <section class="programmers">
    <div class="container">
      <h2>Meet the Programmers & Researchers</h2>
    <div class="sysinfo">
        <p>
        <strong>The BPC LINK system is a Capstone Project</strong> developed by Bachelor of Science in Information systems BSIS students of Bulacan Polytechnic College Main Campus.
This project serves as a culmination of the students’ academic learning and practical experience, aiming to provide an innovative digital solution that enhances the efficiency of the school’s consultation process. </p>
    </div>
      <div class="programmer-cards">
        <div class="card">
          <img src="assets/ana.jpg" alt="Programmer 1">
          <h3>Ana Maria Reyes</h3>
          <p>System Analyst</p>
        </div>
        <div class="card">
          <img src="assets/jd.jpeg" alt="Programmer 2">
          <h3>John Daniel Sarmiento</h3>
          <p>Back-End Developer</p>
        </div>
        <div class="card">
          <img src="assets/jl.jpg" alt="Programmer 3">
          <h3>John Lloyd Coria</h3>
          <p>Technical Writer</p>
        </div>
        <div class="card">
          <img src="assets/jim.jpg" alt="Programmer 4">
          <h3>Jim Well Diamante</h3>
          <p>Front-end Developer & Designer</p>
        </div>
      </div>
    </div>
  </section>

  <div id="progress-bar"></div>

<!-- ===== SCROLL TO TOP BUTTON ===== -->
<button id="scrollTopBtn" title="Go to top">↑</button>

<script>
  // Show or hide the scroll-to-top button
  const scrollTopBtn = document.getElementById("scrollTopBtn");
  const progressBar = document.getElementById("progress-bar");

  window.onscroll = function () {
    scrollFunction();
    progressIndicator();
  };

  function scrollFunction() {
    if (document.body.scrollTop > 200 || document.documentElement.scrollTop > 200) {
      scrollTopBtn.style.display = "block";
    } else {
      scrollTopBtn.style.display = "none";
    }
  }

  // Scroll progress calculation
  function progressIndicator() {
    const scrollTop = document.documentElement.scrollTop || document.body.scrollTop;
    const scrollHeight = document.documentElement.scrollHeight - document.documentElement.clientHeight;
    const scrolled = (scrollTop / scrollHeight) * 100;
    progressBar.style.width = scrolled + "%";
  }

  // Scroll to top smoothly
  scrollTopBtn.addEventListener("click", () => {
    window.scrollTo({ top: 0, behavior: "smooth" });
  });
</script>

  <!-- ===== FOOTER ===== -->
  <footer>
    <p>© 2025 BPC LINK | Developed by BSIS Students - Bulacan Polytechnic College</p>
  </footer>
  <!-- Navbar helper: adds mobile hamburger toggle -->
  <script src="assets/js/navbar.js" defer></script>
</body>
</html>
