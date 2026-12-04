<?php

$dry = in_array('--dry-run', $argv ?? []);
$pages = [
 'index.html' => 'index.css',
 'auth/login.html' => 'auth/login.css',
 'auth/signup.html' => 'auth/signup.css',
 'auth/login-resident-portal.php' => 'auth/login-resident-portal.css',
 'auth/login-management-access.php' => 'auth/login-management-access.css',
 'auth/signup-resident-portal.php' => 'auth/signup-resident-portal.css',
 'auth/signup-management-access.php' => 'auth/signup-management-access.css',
 'auth/forgot-password.php' => 'auth/forgot-password.css',
 'auth/reset-confirmation.php' => 'auth/reset-confirmation.css',
 'auth/new-password.php' => 'auth/new-password.css',
 'resident/home.php' => 'resident/home.css',
 'resident/digital-key.php' => 'resident/digital-key.css',
 'resident/invite-visitor.php' => 'resident/invite-visitor.css',
 'resident/resident-profile.php' => 'resident/resident-profile.css',
 'admin/dashboard.php' => 'admin/dashboard.css',
 'admin/resident-management.php' => 'admin/resident-management.css',
 'admin/visitor-management.php' => 'admin/visitor-management.css',
 'admin/room-management.php' => 'admin/room-management.css',
 'admin/announcements.php' => 'admin/announcements.css',
 'admin/security-center.php' => 'admin/security-center.css',
 'admin/admin-profile.php' => 'admin/admin-profile.css',
];
$old = '(?:auth-styles|admin-styles|resident-styles|profile-styles|index|sidebar-navbar-styles)\.css';
$linkRe  = '~[ \t]*<link\b(?=[^>]*rel=["\']stylesheet["\'])(?=[^>]*href=["\'][^"\']*?' . $old . '(?:\?[^"\']*)?["\'])[^>]*>[ \t]*\r?\n?~is';
$hrefRe  = '~href=["\']([^"\']*?)(' . $old . ')~i';
$styleRe = '~[ \t]*<style\b[^>]*>.*?</style>[ \t]*\r?\n?~is';

foreach ($pages as $rel => $css) {
    if (!is_file($rel)) { echo "skip (not found): $rel\n"; continue; }
    $src = file_get_contents($rel);
    $prefix = preg_match($hrefRe, $src, $m) ? $m[1] : (strpos($rel, '/') === false ? 'assets/css/' : '../assets/css/');
    $out = preg_replace($linkRe, '', $src);
    $out = preg_replace($styleRe, '', $out);
    if (strpos($out, $css) !== false) { echo "already updated: $rel\n"; continue; }
    $tags = [];
    if (preg_match('~^(admin|resident)/~', $rel)) $tags[] = "  <link rel=\"stylesheet\" href=\"{$prefix}sidebar-navbar-styles.css\" />";
    $tags[] = "  <link rel=\"stylesheet\" href=\"{$prefix}{$css}\" />";
    $out = preg_replace('~(\s*)</head>~i', "\n" . implode("\n", $tags) . "\n</head>", $out, 1);
    if ($dry) { echo "would update: $rel\n"; continue; }
    $bk = "_css_backup/$rel";
    if (!is_dir(dirname($bk))) mkdir(dirname($bk), 0777, true);
    copy($rel, $bk);
    file_put_contents($rel, $out);
    echo "updated: $rel\n";
}
