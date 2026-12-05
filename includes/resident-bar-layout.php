<?php
require_once __DIR__ . '/../config/session.php';
dorm_session('resident');

$display_name = $_SESSION['firstname'] ?? 'Resident';
?>

<div class="navbar" id="navbar">
  <div class="navbar-left">
    <button class="hamburger" id="hamburger" aria-label="Toggle sidebar">
      <span></span><span></span><span></span>
    </button>
    <span class="navbar-title"></span>
  </div>

  <div class="navbar-right">
    <div class="nav-avatar" id="profile-trigger" style="cursor: pointer;">
      <img src="/Dormonitory/assets/img/cute-duck-for-good-luck.jpeg" alt="Profile" />
    </div>

    <div class="profile-modal" id="profile-modal">
      <div class="modal-header">
        <small>Signed in as</small>
        <h4 id="user-name-display"><?php echo htmlspecialchars($display_name); ?></h4>
        <span class="access-tag">Resident Access</span>
      </div>
      <div class="modal-divider"></div>
      <a href="/Dormonitory/resident/resident-profile.php" class="modal-btn btn-profile">
        <i class="bi bi-person"></i> My Profile
      </a>

      <a href="#" class="modal-btn btn-signout">
        <i class="bi bi-box-arrow-right"></i> Sign Out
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
      <li><a href="/Dormonitory/resident/home.php"><i class="bi bi-house"></i><span>Home</span></a></li>
      <li><a href="/Dormonitory/resident/resident-profile.php"><i class="bi bi-person"></i><span>My Profile</span></a></li>
      <li><a href="/Dormonitory/resident/digital-key.php"><i class="bi bi-key"></i><span>Digital Key</span></a></li>
      <li><a href="/Dormonitory/resident/invite-visitor.php"><i class="bi bi-person-plus"></i><span>Invite Visitor</span></a></li>
    </ul>
  </nav>
  <div class="sidebar-bottom">
    <div class="divider-bottom"></div>
    <a href="#" class="signout-btn">
      <i class="bi bi-box-arrow-right"></i><span>Sign Out</span>
    </a>
  </div>
</aside>

<!-- Sign-out confirmation. sidebar-navbar.js moves it to <body> so the shell's CSS reset cannot touch it.
     logout.php?portal=resident ends only the resident session, then returns to the landing page. -->
<div class="dm-overlay" id="signout-modal" role="alertdialog" aria-modal="true" aria-labelledby="signout-title" aria-hidden="true">
  <div class="dm-modal">
    <div class="dm-scroll dm-center">
      <div class="dm-badge is-bad"><i class="bi bi-box-arrow-right"></i></div>
      <h3 class="dm-title" id="signout-title">Confirm Sign Out</h3>
      <p class="dm-text">Are you sure you want to sign out of your account?</p>
      <div class="dm-actions">
        <button type="button" class="dm-btn is-ghost" id="cancel-signout" data-dm-close>Cancel</button>
        <a href="/Dormonitory/auth/logout.php?portal=resident" class="dm-btn is-danger">Sign Out</a>
      </div>
    </div>
  </div>
</div>
