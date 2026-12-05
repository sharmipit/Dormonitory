const pageTitles = {
  "home.php": "Resident Web Portal",
  "digital-key.php": "Digital Key",
  "invite-visitor.php": "Invite Visitor",
  "resident-profile.php": "Resident Profile",
  "dashboard.php": "Admin Web Portal",
  "resident-management.php": "Resident Management",
  "room-management.php": "Room Management",
  "visitor-management.php": "Visitor Log",
  "announcements.php": "Announcements",
  "security-center.php": "Security Center",
  "admin-profile.php": "Admin Profile",
};

const isAdmin = window.location.pathname.includes("/admin/");
const sidebarFile = isAdmin
  ? "/Dormonitory/includes/admin-bar-layout.php"
  : "/Dormonitory/includes/resident-bar-layout.php";

fetch(sidebarFile)
  .then((res) => res.text())
  .then((html) => {
    document.getElementById("sidebar-navbar").innerHTML = html;

    // --- 1. SIDEBAR TOGGLE (hamburger button AND logo click) ---
    const btn = document.getElementById("hamburger");
    const sidebar = document.getElementById("sidebar");
    const brand = sidebar ? sidebar.querySelector(".brand") : null;

    const toggleSidebar = () => {
      sidebar.classList.toggle("closed");
      document.body.classList.toggle("sidebar-closed");
    };

    if (btn && sidebar) btn.onclick = toggleSidebar;

    if (brand && sidebar) {
      brand.onclick = toggleSidebar;
      brand.setAttribute("role", "button");
      brand.setAttribute("tabindex", "0");
      brand.setAttribute("aria-label", "Toggle sidebar");
      brand.onkeydown = (e) => {
        if (e.key === "Enter" || e.key === " ") {
          e.preventDefault();
          toggleSidebar();
        }
      };
    }

    // --- 2. PROFILE DROPDOWN LOGIC ---
    const profileTrigger = document.getElementById("profile-trigger");
    const profileModal = document.getElementById("profile-modal");

    if (profileTrigger && profileModal) {
      profileTrigger.onclick = (e) => {
        e.stopPropagation();
        profileModal.classList.toggle("active");
      };
    }

    // --- 3. SIGN OUT MODAL ---
    // The dialog lives in <body> (not inside #sidebar-navbar) so it uses the shared modal
    // styles, and modals.js handles closing (Cancel, backdrop click, Escape).
    const signoutModal = document.getElementById("signout-modal");
    if (signoutModal) document.body.appendChild(signoutModal);

    document.querySelectorAll(".signout-btn, .btn-signout").forEach((el) => {
      el.onclick = (e) => {
        e.preventDefault();
        if (profileModal) profileModal.classList.remove("active");
        if (signoutModal) {
          if (window.DM) window.DM.open(signoutModal, document.getElementById("cancel-signout"));
          else signoutModal.classList.add("open");
        }
      };
    });

    // --- 4. CLICK OUTSIDE TO CLOSE THE PROFILE DROPDOWN ---
    document.addEventListener("click", (e) => {
      if (
        profileModal &&
        !profileModal.contains(e.target) &&
        e.target !== profileTrigger &&
        !profileTrigger.contains(e.target)
      ) {
        profileModal.classList.remove("active");
      }
    });

    // --- 5. PAGE TITLE & ACTIVE LINK LOGIC ---
    const pathParts = window.location.pathname.split("/");
    const currentPage = pathParts[pathParts.length - 1] || "dashboard.php";

    const pageTitle = pageTitles[currentPage] ?? "Dormonitory";

    const titleElement = document.querySelector(".navbar-title");
    if (titleElement) {
      titleElement.textContent = pageTitle;
    }

    const navLinks = document.querySelectorAll("nav a");
    navLinks.forEach((link) => {
      const href = link.getAttribute("href");
      if (href) {
        const linkPage = href.split("/").pop();
        if (linkPage === currentPage) {
          link.parentElement.classList.add("active");
        }
      }
    });
  })
  .catch((err) => console.error("Error loading sidebar:", err));
