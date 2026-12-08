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

// Same breakpoint as sidebar-navbar-styles.css: below it the sidebar becomes a dropdown list of routes
const mobileQuery = window.matchMedia("(max-width: 900px)");

fetch(sidebarFile)
  .then((res) => res.text())
  .then((html) => {
    document.getElementById("sidebar-navbar").innerHTML = html;

    // --- 1. MENU TOGGLE (hamburger button AND logo click) ---
    // Desktop: the sidebar slides away (.closed).  Small screens: the route list drops down (.open).
    const btn = document.getElementById("hamburger");
    const sidebar = document.getElementById("sidebar");
    const brand = sidebar ? sidebar.querySelector(".brand") : null;
    const icon = btn ? btn.querySelector("i") : null;

    // The icon is always the hamburger; make sure it is, whatever the markup says
    if (icon) icon.className = "bi bi-list";

    // Dimmed layer behind the dropdown (small screens only; CSS hides it on desktop)
    const backdrop = document.createElement("div");
    backdrop.className = "dm-nav-backdrop";
    document.body.appendChild(backdrop);

    const isMobile = () => mobileQuery.matches;

    // Keeps the "toggled" colour and the ARIA state in step with the menu
    function syncToggle() {
      if (!btn || !sidebar) return;
      const mobile = isMobile();
      const open = mobile ? sidebar.classList.contains("open") : !sidebar.classList.contains("closed");
      // "Toggled" = the menu is in the state that is NOT its default for this screen size
      // (small screens: open; desktop: hidden)
      const toggled = mobile ? open : !open;

      btn.classList.toggle("is-active", toggled);
      btn.setAttribute("aria-expanded", String(open));
      btn.setAttribute("aria-label", open ? "Close menu" : "Open menu");
      backdrop.classList.toggle("show", mobile && open);
    }

    // Makes the hamburger icon lift and spring back (restarts the animation on every click)
    function popIcon() {
      if (!btn) return;
      btn.classList.remove("pop");
      void btn.offsetWidth; // force a reflow so the animation can replay
      btn.classList.add("pop");
    }
    if (btn) btn.addEventListener("animationend", () => btn.classList.remove("pop"));

    function closeMobileMenu() {
      if (sidebar && sidebar.classList.contains("open")) {
        sidebar.classList.remove("open");
        syncToggle();
      }
    }

    const toggleSidebar = () => {
      if (!sidebar) return;
      if (isMobile()) {
        sidebar.classList.toggle("open");
      } else {
        sidebar.classList.toggle("closed");
        document.body.classList.toggle("sidebar-closed");
      }
      popIcon();
      syncToggle();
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

    // Tapping the dimmed area, pressing Escape, picking a route or resizing all close the dropdown
    backdrop.addEventListener("click", closeMobileMenu);
    document.addEventListener("keydown", (e) => {
      if (e.key === "Escape") closeMobileMenu();
    });
    if (sidebar) {
      sidebar.querySelectorAll("nav a").forEach((link) => link.addEventListener("click", closeMobileMenu));
    }

    const onBreakpointChange = () => {
      if (sidebar) sidebar.classList.remove("open");
      syncToggle();
    };
    if (mobileQuery.addEventListener) mobileQuery.addEventListener("change", onBreakpointChange);
    else if (mobileQuery.addListener) mobileQuery.addListener(onBreakpointChange);

    syncToggle();

    // --- 2. PROFILE DROPDOWN LOGIC ---
    const profileTrigger = document.getElementById("profile-trigger");
    const profileModal = document.getElementById("profile-modal");

    if (profileTrigger && profileModal) {
      profileTrigger.onclick = (e) => {
        e.stopPropagation();
        closeMobileMenu();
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
        closeMobileMenu();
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