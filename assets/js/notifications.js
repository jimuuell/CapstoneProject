/* notifications.js
   Polls get_notifications.php, renders dropdown and shows small toast under bell
*/
(function () {
  const API_BASE = window.NOTIF_BASE || "/CapstoneProject/api";
  const bell = document.getElementById("notifBell");
  const countEl = document.getElementById("notifCount");
  const dropdown = document.getElementById("notifDropdown");
  if (!bell || !countEl || !dropdown) return;

  let lastSeenId = 0;
  let currentTab = "general";
  let lastFetched = [];
  const SEEN_STORAGE_KEY = "notif_seen_ids_v1";
  const seenNotificationIds = loadSeenIds();
  let pendingSeenIds = [];

  async function fetchNotes() {
    try {
      const res = await fetch(API_BASE + "/get_notifications.php", {
        credentials: "same-origin",
      });
      if (!res.ok) return;
      const json = await res.json();
      const unread = Number(json.unread || 0);
      countEl.textContent = unread;
      countEl.style.display = unread ? "inline-block" : "none";
      lastFetched = json.notifications || [];
      renderDropdown(lastFetched);
      // do not show popup/toast; notifications are visible in the dropdown
      return json;
    } catch (e) {
      console.error("notif fetch", e);
    }
  }

  function renderDropdown(items) {
    // render into .notif-list inside the card
    const listContainer = dropdown.querySelector(".notif-list");
    if (!listContainer) return;
    listContainer.innerHTML = "";

    // filter items by currentTab
    const filtered = (items || []).filter((n) => {
      const t = (n.type || "").toLowerCase();
      const txt = ((n.title || "") + " " + (n.body || "")).toLowerCase();
      // General tab should show ALL notification types
      if (currentTab === "general") return true;
      if (currentTab === "reschedules")
        return (
          t.includes("resched") ||
          t.includes("reschedule") ||
          txt.includes("resched") ||
          txt.includes("reschedule")
        );
      if (currentTab === "cancelled")
        return t.includes("cancel") || txt.includes("cancel");
      return true;
    });

    if (filtered.length === 0) {
      listContainer.innerHTML =
        '<div class="notif-item empty">No notifications</div>';
      return;
    }

    filtered.forEach((n) => {
      const div = document.createElement("div");
      const isNew =
        Number(n.is_read) === 0 && !seenNotificationIds.has(Number(n.id));
      div.className = "notif-item" + (isNew ? " new-highlight" : "");

      const isRejectedCancellation = isRejectedCancellationType(n.type);
      const rejectionReason = getRejectionReason(n);

      const dotColor = getDotColor(n.type);
      div.innerHTML =
        '<div class="dot ' +
        dotColor +
        '" aria-hidden="true"></div>' +
        '<div class="notif-body">' +
        '<div class="title">' +
        escapeHtml(n.title) +
        "</div>" +
        (n.body ? '<div class="meta">' + escapeHtml(n.body) + "</div>" : "") +
        (isRejectedCancellation
          ? '<div class="expand-hint">Expand to show reason</div>'
          : "") +
        (isRejectedCancellation
          ? '<div class="reject-reason">Reason: ' +
            escapeHtml(rejectionReason) +
            "</div>"
          : "") +
        (n.created_at
          ? '<div class="time">' + escapeHtml(n.created_at) + "</div>"
          : "") +
        "</div>";

      div.addEventListener("click", function () {
        markReadAndGo(n, div);
      });
      listContainer.appendChild(div);
    });
  }

  function loadSeenIds() {
    try {
      const raw = localStorage.getItem(SEEN_STORAGE_KEY);
      if (!raw) return new Set();
      const parsed = JSON.parse(raw);
      if (!Array.isArray(parsed)) return new Set();
      return new Set(
        parsed.map((v) => Number(v)).filter((v) => Number.isFinite(v)),
      );
    } catch (e) {
      return new Set();
    }
  }

  function saveSeenIds() {
    try {
      localStorage.setItem(
        SEEN_STORAGE_KEY,
        JSON.stringify(Array.from(seenNotificationIds)),
      );
    } catch (e) {
      // ignore storage errors
    }
  }

  function collectUnseenIds(items) {
    return Array.from(
      new Set(
        (items || [])
          .filter((n) => Number(n.is_read) === 0)
          .map((n) => Number(n.id))
          .filter((id) => Number.isFinite(id)),
      ),
    );
  }

  function markPendingAsSeen() {
    const idsToMark = Array.from(
      new Set(
        (pendingSeenIds || [])
          .map((id) => Number(id))
          .filter((id) => Number.isFinite(id)),
      ),
    );
    const currentUnread = Number(countEl.textContent || 0);
    if (!idsToMark.length && currentUnread <= 0) return;

    // Mark all unread notifications as read so badge stays in sync even when
    // there are more unread rows than the limited dropdown payload.
    fetch(API_BASE + "/mark_read.php", {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ all: true, ids: idsToMark }),
    })
      .then(() => {
        idsToMark.forEach((id) => seenNotificationIds.add(id));
        saveSeenIds();
        // Refresh notifications to update unread count
        fetchNotes();
      })
      .catch((err) => {
        console.error("Error marking notifications as read:", err);
        fetchNotes();
      });

    pendingSeenIds = [];
  }

  function isRejectedCancellationType(type) {
    const t = String(type || "").toLowerCase();
    return (
      t === "schedule_cancellation_rejected" ||
      t === "appointment_cancellation_rejected"
    );
  }

  function getRejectionReason(notification) {
    const data = notification && notification.data ? notification.data : null;
    const value =
      data && typeof data.rejection_reason === "string"
        ? data.rejection_reason.trim()
        : "";
    return value || "No reason provided.";
  }

  function getDotColor(type) {
    const t = (type || "").toLowerCase();
    if (t.includes("cancel")) return "red";
    if (t.includes("resched") || t.includes("reschedule")) return "green";
    return "blue";
  }

  function markReadAndGo(notification, itemEl) {
    const id = notification.id;
    const url = notification.url;
    const wasUnread = Number(notification && notification.is_read) === 0;

    if (Number.isFinite(Number(id))) {
      seenNotificationIds.add(Number(id));
      saveSeenIds();
    }

    const syncReadUi = function () {
      if (!wasUnread) return;
      notification.is_read = 1;
      if (itemEl) itemEl.classList.remove("unread");
      updateUnreadCount(-1);
    };

    fetch(API_BASE + "/mark_read.php", {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ ids: [id] }),
    })
      .then(() => {
        syncReadUi();
        handleNotificationClick(notification, url, itemEl);
      })
      .catch(() => {
        syncReadUi();
        handleNotificationClick(notification, url, itemEl);
      });
  }

  function handleNotificationClick(notification, url, itemEl) {
    const isRejectedCancellation = isRejectedCancellationType(
      notification && notification.type,
    );

    if (isRejectedCancellation) {
      toggleRejectedReason(itemEl);
      return;
    }

    if (url) {
      const resolved = resolveUrl(url);
      location.href = resolved;
      return;
    }
    fetchNotes();
  }

  function toggleRejectedReason(itemEl) {
    if (!itemEl) return;
    itemEl.classList.toggle("expanded");
  }

  function updateUnreadCount(delta) {
    const current = Number(countEl.textContent || 0);
    const next = Math.max(0, current + delta);
    countEl.textContent = String(next);
    countEl.style.display = next ? "inline-block" : "none";
  }

  function resolveUrl(url) {
    try {
      if (!url) return url;
      // absolute http(s)
      if (/^https?:\/\//i.test(url)) return url;
      // if already includes APP_BASE, return as-is
      if (window.APP_BASE && url.indexOf(window.APP_BASE) === 0) return url;
      // if url starts with '/', prefix APP_BASE if available
      if (url.charAt(0) === "/") {
        if (window.APP_BASE) return window.APP_BASE + url;
        return url; // no app base known, use as-is
      }
      // relative path: just return as-is (browser will resolve relative to current page)
      return url;
    } catch (e) {
      return url;
    }
  }

  function showToast(title, msg) {
    const t = document.createElement("div");
    t.className = "notif-toast";
    t.innerHTML =
      "<strong>" +
      escapeHtml(title) +
      "</strong>" +
      (msg ? "<div>" + escapeHtml(msg) + "</div>" : "");
    document.body.appendChild(t);
    const rect = bell.getBoundingClientRect();
    t.style.position = "absolute";
    t.style.left = Math.max(8, rect.right - 320) + "px";
    t.style.top = rect.bottom + 8 + "px";
    setTimeout(() => t.classList.add("visible"), 20);
    setTimeout(() => {
      t.classList.remove("visible");
      setTimeout(() => t.remove(), 250);
    }, 4000);
  }

  // Toggle dropdown using CSS class; close when clicking outside
  bell.addEventListener("click", function (e) {
    e.stopPropagation();
    const open = dropdown.classList.contains("open");
    if (open) {
      markPendingAsSeen();
      dropdown.classList.remove("open");
      dropdown.setAttribute("aria-hidden", "true");
    } else {
      dropdown.classList.add("open");
      dropdown.setAttribute("aria-hidden", "false");
      // When opening, only fetch latest notifications.
      // Keep unread count accurate by marking as read only on item click.
      fetchNotes().then((json) => {
        const items = (json && json.notifications) || [];
        pendingSeenIds = collectUnseenIds(items);
        if (!dropdown.classList.contains("open")) {
          markPendingAsSeen();
        }
      });
    }
  });

  // tab handling
  const tabs = document.querySelectorAll(".notif-tab");
  tabs.forEach((t) => {
    t.addEventListener("click", function () {
      tabs.forEach((x) => x.classList.remove("active"));
      t.classList.add("active");
      currentTab = t.dataset.tab;
      // re-fetch current items from server (or re-render from last payload)
      fetchNotes();
    });
  });

  // Close dropdown when clicking outside
  document.addEventListener("click", function (e) {
    if (!dropdown.classList.contains("open")) return;
    const inside = dropdown.contains(e.target) || bell.contains(e.target);
    if (!inside) {
      markPendingAsSeen();
      dropdown.classList.remove("open");
      dropdown.setAttribute("aria-hidden", "true");
    }
  });

  // small helper
  function escapeHtml(s) {
    return String(s || "").replace(/[&<>'"]/g, function (c) {
      return {
        "&": "&amp;",
        "<": "&lt;",
        ">": "&gt;",
        '"': "&quot;",
        "'": "&#39;",
      }[c];
    });
  }

  // initial fetch and polling
  fetchNotes();
  setInterval(fetchNotes, 15000);
})();
