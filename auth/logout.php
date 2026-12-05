<?php
// Ends ONLY the session of the portal that is signing out (?portal=admin|resident),
// so an admin signing out does not sign a resident out of the same browser (and vice versa).
require_once __DIR__ . '/../config/session.php';

$scope = ($_GET['portal'] ?? '') === 'admin' ? 'admin' : 'resident';
dorm_session($scope);

$_SESSION = [];

if (ini_get('session.use_cookies')) {
    $p = session_get_cookie_params();
    setcookie(session_name(), '', [
        'expires'  => time() - 42000,
        'path'     => $p['path'],
        'domain'   => $p['domain'],
        'secure'   => $p['secure'],
        'httponly' => $p['httponly'],
        'samesite' => 'Lax',
    ]);
}

session_destroy();

header('Cache-Control: no-store, no-cache, must-revalidate');
header('Location: /Dormonitory/index.html');
exit;
