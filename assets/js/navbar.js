// Navbar toggle for mobile: injects a three-bar hamburger at the end of <header>
// and toggles the mobile nav dropdown. Lightweight, dependency-free.
(function () {
  function qs(sel, root) {
    return (root || document).querySelector(sel);
  }
  function qsa(sel, root) {
    return Array.from((root || document).querySelectorAll(sel));
  }
  function onReady(fn) {
    if (document.readyState !== "loading") fn();
    else document.addEventListener("DOMContentLoaded", fn);
  }

  onReady(function () {
    var header = document.querySelector("header");
    if (!header) return;
    var nav = qs("nav", header);
    if (!nav) return;

    // compute an asset-friendly path for the menu icon by inspecting this script's src
    var iconSrc = (function () {
      try {
        var scriptEl = document.currentScript;
        if (!scriptEl) {
          var scripts = document.getElementsByTagName("script");
          for (var i = 0; i < scripts.length; i++) {
            var s = scripts[i];
            if (s.src && /assets\/js\/navbar\.js(\?|$)/.test(s.src)) {
              scriptEl = s;
              break;
            }
          }
        }
        if (scriptEl && scriptEl.src) {
          return (
            scriptEl.src.replace(/\/assets\/js\/navbar\.js(\?.*)?$/, "") +
            "/assets/icons/menu.png"
          );
        }
      } catch (e) {}
      // fallback to previous absolute-ish path (may need adjustment)
      return "/CapstoneProject/assets/icons/menu.png";
    })();

    // Defensive: ensure closed on load
    header.classList.remove("nav-open");

    // create toggle if missing
    var toggle = qs(".nav-toggle", header);
    if (!toggle) {
      toggle = document.createElement("button");
      toggle.type = "button";
      toggle.className = "nav-toggle";
      toggle.setAttribute("aria-label", "Toggle navigation");
      toggle.setAttribute("aria-expanded", "false");
      // use stock image for the menu icon instead of CSS-drawn bars
      toggle.innerHTML =
        '<img class="nav-toggle-icon" src="' +
        iconSrc +
        '" alt="Menu">' +
        '<span class="sr-only" style="position:absolute;left:-9999px;top:auto;width:1px;height:1px;overflow:hidden;">Toggle navigation</span>';
    } else {
      // ensure it has the icon image
      if (!qs(".nav-toggle-icon", toggle)) {
        toggle.innerHTML =
          '<img class="nav-toggle-icon" src="' +
          iconSrc +
          '" alt="Menu">' +
          '<span class="sr-only" style="position:absolute;left:-9999px;top:auto;width:1px;height:1px;overflow:hidden;">Toggle navigation</span>';
      }
      toggle.setAttribute("aria-expanded", "false");
    }

    // ensure there is a right-side container to hold toggle + notif so they stay aligned to the right
    var rightControls = qs(".header-right-controls", header);
    if (!rightControls) {
      rightControls = document.createElement("div");
      rightControls.className = "header-right-controls";
      // append the wrapper at the end of the header so it's placed on the right
      header.appendChild(rightControls);
    }
    // attach toggle into the right-controls wrapper
    if (!rightControls.contains(toggle)) rightControls.appendChild(toggle);

    // move notification bell (if included inside nav or header) into the right-controls wrapper
    var notif = qs(".notif-container", header) || qs(".notif-container", nav);
    if (notif && !rightControls.contains(notif)) {
      rightControls.appendChild(notif);
      // ensure visible inline and aligned
      notif.style.display = notif.style.display || "inline-flex";
      notif.style.alignItems = notif.style.alignItems || "center";
      notif.style.marginLeft = notif.style.marginLeft || "6px";
    }

    // ensure nav has id for aria-controls
    if (!nav.id) nav.id = "site-nav";
    toggle.setAttribute("aria-controls", nav.id);

    // Focus trap helpers
    var prevFocused = null;
    var focusableSelector =
      'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';
    var keydownHandler = null;
    var mainEl = document.querySelector("main");
    var footerEl = document.querySelector("footer");

    function getFocusable(container) {
      return Array.from(container.querySelectorAll(focusableSelector)).filter(
        function (el) {
          return el.offsetParent !== null;
        }
      );
    }

    function openNav() {
      header.classList.add("nav-open");
      toggle.setAttribute("aria-expanded", "true");
      try {
        document.documentElement.style.overflow = "hidden";
        document.body.style.overflow = "hidden";
      } catch (e) {}

      // hide main content from assistive tech while menu is open
      if (mainEl) mainEl.setAttribute("aria-hidden", "true");
      if (footerEl) footerEl.setAttribute("aria-hidden", "true");

      // focus management: trap focus inside nav
      prevFocused = document.activeElement;
      var focusables = getFocusable(nav);
      if (focusables.length) focusables[0].focus();

      keydownHandler = function (e) {
        if (e.key === "Tab") {
          var nodes = getFocusable(nav);
          if (!nodes.length) {
            e.preventDefault();
            return;
          }
          var first = nodes[0];
          var last = nodes[nodes.length - 1];
          if (!e.shiftKey && document.activeElement === last) {
            e.preventDefault();
            first.focus();
          } else if (e.shiftKey && document.activeElement === first) {
            e.preventDefault();
            last.focus();
          }
        }
        if (e.key === "Escape") {
          closeNav();
        }
      };
      document.addEventListener("keydown", keydownHandler);
    }

    function closeNav() {
      header.classList.remove("nav-open");
      toggle.setAttribute("aria-expanded", "false");
      try {
        document.documentElement.style.overflow = "";
        document.body.style.overflow = "";
      } catch (e) {}

      if (mainEl) mainEl.removeAttribute("aria-hidden");
      if (footerEl) footerEl.removeAttribute("aria-hidden");

      if (keydownHandler)
        document.removeEventListener("keydown", keydownHandler);
      keydownHandler = null;
      if (prevFocused && typeof prevFocused.focus === "function")
        prevFocused.focus();
      else toggle.focus();
      prevFocused = null;
    }

    toggle.addEventListener("click", function (e) {
      if (header.classList.contains("nav-open")) closeNav();
      else openNav();
    });
    toggle.addEventListener("keydown", function (e) {
      if (e.key === "Enter" || e.key === " ") {
        e.preventDefault();
        toggle.click();
      }
    });

    // close on outside click
    document.addEventListener("click", function (e) {
      if (!header.classList.contains("nav-open")) return;
      if (header.contains(e.target)) return;
      closeNav();
    });

    // close on Esc
    document.addEventListener("keydown", function (e) {
      if (e.key === "Escape") {
        if (header.classList.contains("nav-open")) closeNav();
      }
    });

    // close when link clicked
    qsa("nav a", nav).forEach(function (a) {
      a.addEventListener("click", function () {
        if (header.classList.contains("nav-open")) closeNav();
      });
    });

    // keep menu closed when resizing to desktop
    var mq = window.matchMedia("(min-width: 901px)");
    function onMQ(e) {
      if (e.matches) {
        header.classList.remove("nav-open");
        toggle.setAttribute("aria-expanded", "false");
        try {
          document.documentElement.style.overflow = "";
          document.body.style.overflow = "";
        } catch (e) {}
      }
    }
    if (mq.addEventListener) mq.addEventListener("change", onMQ);
    else if (mq.addListener) mq.addListener(onMQ);
  });
})();
