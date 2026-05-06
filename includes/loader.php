<?php
/**
 * Page Loader Component
 * Include this in your pages to show a loading indicator
 */
?>

<!-- Page Loader -->
<div id="pageLoader" class="page-loader" aria-hidden="true">
  <div class="loader-content">
    <div class="spinner"></div>
    <p>Loading...</p>
  </div>
</div>

<script>
  // Show loader when page starts loading
  window.addEventListener('beforeunload', function() {
    const loader = document.getElementById('pageLoader');
    if (loader) {
      loader.classList.add('show');
      loader.setAttribute('aria-hidden', 'false');
    }
  });

  // Hide loader when page fully loads
  window.addEventListener('load', function() {
    const loader = document.getElementById('pageLoader');
    if (loader) {
      setTimeout(() => {
        loader.classList.remove('show');
        loader.setAttribute('aria-hidden', 'true');
      }, 300);
    }
  });

  // Helper function to show loader during fetch operations
  window.showLoader = function() {
    const loader = document.getElementById('pageLoader');
    if (loader) {
      loader.classList.add('show');
      loader.setAttribute('aria-hidden', 'false');
    }
  };

  window.hideLoader = function() {
    const loader = document.getElementById('pageLoader');
    if (loader) {
      loader.classList.remove('show');
      loader.setAttribute('aria-hidden', 'true');
    }
  };
</script>
