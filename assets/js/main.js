// RESIDENT HOME PAGE
// Uses the shared modal helper (modals.js): DM.open / DM.close, [data-dm-close].

document.addEventListener("DOMContentLoaded", () => {
  const MODAL_ID = "universalModal";
  const container = document.getElementById("modalContainer");
  const $ = (id) => document.getElementById(id);

  // Replace the dialog content with a cloned <template>
  function render(templateId) {
    container.replaceChildren($(templateId).content.cloneNode(true));
  }

  /* ---------- Announcements ---------- */
  document.querySelectorAll(".announcement-btn").forEach((btn) => {
    btn.addEventListener("click", (e) => {
      e.stopPropagation();
      render("announcementTemplate");
      $("modalTitle").textContent = btn.dataset.title;
      $("modalDescription").textContent = btn.dataset.content;
      $("modalImg").src = btn.dataset.img;
      $("modalCategory").textContent = btn.dataset.category;
      $("modalDate").textContent = btn.dataset.date;
      DM.open(MODAL_ID);
    });
  });
  // The whole card is clickable, not just "Read More"
  document.querySelectorAll(".announcement-item").forEach((card) => {
    card.addEventListener("click", () => card.querySelector(".announcement-btn")?.click());
  });

  /* ---------- Announcement filters + empty state ---------- */
  const filterButtons = document.querySelectorAll(".btn-filter");
  const announcementItems = document.querySelectorAll(".announcement-item");
  const announcementGrid = document.querySelector(".announcement-grid");
  const announcementEmpty = $("announcementEmpty");

  filterButtons.forEach((button) => {
    button.addEventListener("click", () => {
      filterButtons.forEach((b) => b.classList.remove("active"));
      button.classList.add("active");

      const filterValue = button.textContent.trim().toUpperCase();
      let visible = 0;
      announcementItems.forEach((item) => {
        const show = filterValue === "ALL" || item.dataset.category === filterValue;
        item.style.display = show ? "" : "none";
        if (show) visible++;
      });
      announcementGrid.hidden = visible === 0;
      announcementEmpty.hidden = visible !== 0;
    });
  });
  if (announcementItems.length === 0) {
    announcementGrid.hidden = true;
    announcementEmpty.hidden = false;
  }

  /* ---------- Activities ---------- */
  const activityItems = document.querySelectorAll(".activities-card .activity-item");
  if (activityItems.length === 0) $("activityEmpty").hidden = false;

  function emptyState(icon, title, text) {
    const box = document.createElement("div");
    box.className = "dm-empty is-compact";
    box.innerHTML = `<div class="dm-empty-icon"><i class="bi ${icon}"></i></div><strong>${title}</strong><p>${text}</p>`;
    return box;
  }

  function openViewAll() {
    render("viewAllTemplate");
    const listBody = $("fullActivityList");

    if (activityItems.length === 0) {
      listBody.appendChild(emptyState("bi-clock-history", "No activity yet", "Your entries, exits and guest passes will appear here."));
    } else {
      activityItems.forEach((item) => {
        const clone = item.cloneNode(true);
        clone.addEventListener("click", () => openActivityDetail(item, true));
        listBody.appendChild(clone);
      });
    }
    DM.open(MODAL_ID);
  }

  function openActivityDetail(item, fromList) {
    render("activityDetailTemplate");

    const title = item.querySelector("h3").textContent.trim();
    const fullEl = item.querySelector(".full-text");
    const text = (fullEl ? fullEl.textContent : item.querySelector("p").textContent).replace(/\s+/g, " ").trim();

    // The guest-pass row stores different things in the same data-* fields, so relabel them
    const labels = container.querySelectorAll(".dm-row dt");
    const names = title.toLowerCase().includes("guest")
      ? ["Guest Name", "Validity", "Access Level"]
      : ["Device", "Method", "Status"];
    names.forEach((n, i) => { if (labels[i]) labels[i].textContent = n; });

    $("detailTitle").textContent = title;
    $("detailFullDescription").textContent = text;
    $("detailTime").textContent = item.querySelector(".time").textContent;
    $("detailIcon").replaceChildren(...[...item.querySelector(".icon-box").childNodes].map((n) => n.cloneNode(true)));
    $("detailLocation").textContent = item.dataset.location || "Unknown";
    $("detailDevice").textContent = item.dataset.device || "N/A";
    $("detailMethod").textContent = item.dataset.method || "N/A";
    $("detailStatus").textContent = item.dataset.status || "Authorized";

    const back = $("backToActivities");
    back.hidden = !fromList;
    back.onclick = openViewAll;

    DM.open(MODAL_ID);
  }

  const viewAllBtn = document.querySelector(".view-all");
  if (viewAllBtn) {
    viewAllBtn.addEventListener("click", (e) => {
      e.preventDefault();
      openViewAll();
    });
  }
  activityItems.forEach((item) => item.addEventListener("click", () => openActivityDetail(item, false)));
});
