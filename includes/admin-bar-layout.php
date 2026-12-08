<?php
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/schema.php';
require_once __DIR__ . '/../config/format.php';
dorm_session('admin');

$adminId = (int) ($_SESSION['admin_id'] ?? 0);

// Show only the first word of the first name and the last word of the last name ("Jose Juan De Rizal" -> "Jose Rizal").
// Read from the database so a name edited on the profile page shows up straight away.
$display_name = short_name($_SESSION['firstname'] ?? '', '', 'Admin User');
try {
    $nameStmt = $pdo->prepare('SELECT first_name, last_name FROM admin WHERE admin_id = ? LIMIT 1');
    $nameStmt->execute([$adminId]);
    if ($row = $nameStmt->fetch(PDO::FETCH_ASSOC)) {
        $display_name = short_name($row['first_name'], $row['last_name'], 'Admin User');
    }
} catch (PDOException $e) {
    error_log('admin-bar-layout name error: ' . $e->getMessage());
}

$avatar = profile_picture_for($pdo, 'admin', $adminId);
?>

<div class="navbar" id="navbar">
  <div class="navbar-left">
    <button type="button" class="hamburger" id="hamburger" aria-label="Close menu" aria-controls="sidebar" aria-expanded="true">
      <i class="bi bi-layout-sidebar-inset" aria-hidden="true"></i>
    </button>
    <span class="navbar-title"></span>
  </div>
  <div class="navbar-right">
    <div class="nav-avatar" id="profile-trigger">
      <img src="<?= htmlspecialchars($avatar, ENT_QUOTES, 'UTF-8') ?>" alt="Profile" referrerpolicy="no-referrer"
        onerror="this.onerror=null;this.src='<?= DEFAULT_AVATAR ?>'" />
    </div>

    <div class="profile-modal" id="profile-modal">
      <div class="modal-header">
        <small>Signed in as</small>
        <h4 id="user-name-display" style="overflow-wrap:anywhere;"><?= htmlspecialchars($display_name, ENT_QUOTES, 'UTF-8') ?></h4>
        <span class="access-tag">Admin Access</span>
      </div>

      <div class="modal-divider"></div>

      <a href="/Dormonitory/admin/admin-profile.php" class="modal-btn btn-profile">
        <i class="bi bi-person"></i>
        My Profile
      </a>

      <a href="#" class="modal-btn btn-signout">
        <i class="bi bi-box-arrow-right"></i>
        Sign Out
      </a>
    </div>
  </div>
</div>

<aside class="sidebar" id="sidebar">
  <div class="brand">
    <img src="/Dormonitory/assets/img/secondary-logo.png" alt="Brand" />
  </div>
  <div class="divider"></div>

  <nav>
    <ul>
      <li class="nav-section" role="presentation">Main Navigation</li>
      <li>
        <a href="/Dormonitory/admin/dashboard.php">
          <i class="bi bi-grid-1x2"></i><span>Dashboard</span>
        </a>
      </li>
      <li>
        <a href="/Dormonitory/admin/resident-management.php">
          <i class="bi bi-people"></i><span>Residents</span>
        </a>
      </li>
      <li>
        <a href="/Dormonitory/admin/room-management.php">
          <i class="bi bi-door-open"></i><span>Rooms</span>
        </a>
      </li>
      <li>
        <a href="/Dormonitory/admin/visitor-management.php">
          <i class="bi bi-person-badge"></i><span>Visitor Log</span>
        </a>
      </li>

      <li class="nav-section" role="presentation">Communication &amp; Security</li>
      <li>
        <a href="/Dormonitory/admin/announcements.php">
          <i class="bi bi-megaphone"></i><span>Announcements</span>
        </a>
      </li>
      <li>
        <a href="/Dormonitory/admin/security-center.php">
          <i class="bi bi-shield-exclamation"></i><span>Security Center</span>
        </a>
      </li>

      <li class="nav-section" role="presentation">Account</li>
      <li>
        <a href="/Dormonitory/admin/admin-profile.php">
          <i class="bi bi-person"></i><span>My Profile</span>
        </a>
      </li>
    </ul>
  </nav>

  <div class="sidebar-bottom">
    <div class="divider-bottom"></div>
    <a href="#" class="signout-btn">
      <i class="bi bi-box-arrow-right"></i>
      <span>Sign Out</span>
    </a>
  </div>
</aside>

<!-- Sign-out confirmation. sidebar-navbar.js moves it to <body> so the shell's CSS reset cannot touch it.
     logout.php?portal=admin ends only the admin session, then returns to the landing page. -->
<div class="dm-overlay" id="signout-modal" role="alertdialog" aria-modal="true" aria-labelledby="signout-title" aria-hidden="true">
  <div class="dm-modal">
    <div class="dm-scroll dm-center">
      <div class="dm-badge is-bad"><i class="bi bi-box-arrow-right"></i></div>
      <h3 class="dm-title" id="signout-title">Confirm Sign Out</h3>
      <p class="dm-text">Are you sure you want to sign out of your account?</p>
      <div class="dm-actions">
        <button type="button" class="dm-btn is-ghost" id="cancel-signout" data-dm-close>Cancel</button>
        <a href="/Dormonitory/auth/logout.php?portal=admin" class="dm-btn is-danger">Sign Out</a>
      </div>
    </div>
  </div>
</div>