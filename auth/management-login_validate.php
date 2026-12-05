<?php

session_start(); // default session: only carries one-time form messages

require_once __DIR__ . '/../vendor/autoload.php';
Dotenv\Dotenv::createImmutable(__DIR__ . '/../')->safeLoad();

require '../config/db.php';
require '../config/recaptcha.php';
require_once '../config/session.php';

const LOGIN_PAGE = 'login-management-access.php';

function back_with_error(string $message): void
{
    $_SESSION['error'] = $message;
    header('Location: ' . LOGIN_PAGE);
    exit;
}

// Only accept form posts
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . LOGIN_PAGE);
    exit;
}

// reCAPTCHA verification
if (!verify_recaptcha($_POST['g-recaptcha-response'] ?? null, $_ENV['RECAPTCHA_SECRET_KEY'] ?? '')) {
    back_with_error('Captcha verification failed. Please try again.');
}

$email = strtolower(trim((string) ($_POST['email'] ?? '')));
$password = (string) ($_POST['password'] ?? '');

if ($email === '' || $password === '') {
    back_with_error('Please fill in all fields.');
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    back_with_error('Please enter a valid email address.');
}

try {
    $stmt = $pdo->prepare('SELECT admin_id, email, first_name, pass FROM admin WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    $admin = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('Management login DB error: ' . $e->getMessage());
    back_with_error('Something went wrong on our side. Please try again.');
}

if (!$admin) {
    password_verify($password, password_hash('timing-padding', PASSWORD_DEFAULT));
    back_with_error('Invalid email or password.');
}

if (!password_verify($password, $admin['pass'])) {
    back_with_error('Invalid email or password.');
}

if (password_needs_rehash($admin['pass'], PASSWORD_DEFAULT)) {
    try {
        $pdo->prepare('UPDATE admin SET pass = ? WHERE admin_id = ?')
            ->execute([password_hash($password, PASSWORD_DEFAULT), $admin['admin_id']]);
    } catch (PDOException $e) {
        error_log('Rehash failed: ' . $e->getMessage());
    }
}

// Clear leftover form messages, then switch to the admin session (its own cookie, so a
// signed-in resident in the same browser is not affected). New id = no session fixation.
unset($_SESSION['error'], $_SESSION['success'], $_SESSION['old']);
dorm_session('admin');
session_regenerate_id(true);
$_SESSION = [
    'loggedin'  => true,
    'admin_id'  => $admin['admin_id'],
    'email'     => $admin['email'],
    'firstname' => $admin['first_name'],
];

header('Location: ../admin/dashboard.php');
exit;
