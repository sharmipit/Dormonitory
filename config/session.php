<?php
/**
 * Separate PHP sessions per portal.
 *
 * A browser keeps ONE cookie per cookie name. Before, admins and residents shared the same
 * cookie (PHPSESSID), so signing in as one silently signed out the other. Now each portal
 * has its own cookie, so an admin and a resident can be signed in side by side in the same
 * browser. (The default PHPSESSID session is still used by the login / signup / password
 * reset pages for their one-time form messages.)
 *
 * Usage:
 *   require_once __DIR__ . '/../config/session.php';
 *   require_admin();      // admin pages  (require_admin(true) answers with JSON 401)
 *   require_resident();   // resident pages
 *   dorm_session('admin') // only to open a portal session without guarding (e.g. login scripts)
 */

const DORM_SESSION_NAMES = [
    'admin'    => 'DORM_ADMIN',
    'resident' => 'DORM_RESIDENT',
];

/** Opens (or switches to) the session that belongs to a portal. */
function dorm_session(string $scope): void
{
    if (!isset(DORM_SESSION_NAMES[$scope])) {
        throw new InvalidArgumentException("Unknown session scope: $scope");
    }
    $name = DORM_SESSION_NAMES[$scope];

    if (session_status() === PHP_SESSION_ACTIVE) {
        if (session_name() === $name) {
            return;
        }
        session_write_close(); // leave the current (e.g. default) session before switching
    }

    session_name($name);
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function dorm_unauthorized(bool $json, string $loginPage): void
{
    if ($json) {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        $msg = 'Your session has expired. Please log in again.';
        echo json_encode(['success' => false, 'error' => $msg, 'message' => $msg]);
        exit;
    }
    header('Location: ' . $loginPage);
    exit;
}

/** Stops the request unless a management user is signed in. */
function require_admin(bool $json = false): void
{
    dorm_session('admin');
    if (empty($_SESSION['loggedin']) || empty($_SESSION['admin_id'])) {
        dorm_unauthorized($json, '/Dormonitory/auth/login-management-access.php');
    }
}

/** Stops the request unless a resident is signed in. */
function require_resident(bool $json = false): void
{
    dorm_session('resident');
    if (empty($_SESSION['loggedin']) || empty($_SESSION['id'])) {
        dorm_unauthorized($json, '/Dormonitory/auth/login-resident-portal.php');
    }
}
