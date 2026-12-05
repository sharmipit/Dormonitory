<?php

session_start(); // default session: only carries one-time form messages

require_once __DIR__ . '/../vendor/autoload.php';
Dotenv\Dotenv::createImmutable(__DIR__ . '/../')->safeLoad();

require '../config/db.php';
require '../config/recaptcha.php';
require_once '../config/session.php';

const LOGIN_PAGE = 'login-resident-portal.php';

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
    $stmt = $pdo->prepare('SELECT resident_id, email, first_name, pass FROM resident WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    $resident = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('Resident login DB error: ' . $e->getMessage());
    back_with_error('Something went wrong on our side. Please try again.');
}

// Same message (and similar timing) whether the email or the password is wrong,
// so nobody can use this form to find out which emails are registered.
if (!$resident) {
    password_verify($password, password_hash('timing-padding', PASSWORD_DEFAULT));
    back_with_error('Invalid email or password.');
}

if (!password_verify($password, $resident['pass'])) {
    back_with_error('Invalid email or password.');
}

// Upgrade old hashes silently when PHP's default algorithm gets stronger
if (password_needs_rehash($resident['pass'], PASSWORD_DEFAULT)) {
    try {
        $pdo->prepare('UPDATE resident SET pass = ? WHERE resident_id = ?')
            ->execute([password_hash($password, PASSWORD_DEFAULT), $resident['resident_id']]);
    } catch (PDOException $e) {
        error_log('Rehash failed: ' . $e->getMessage());
    }
}

// Clear leftover form messages, then switch to the resident session (its own cookie, so a
// signed-in admin in the same browser is not affected). New id = no session fixation.
unset($_SESSION['error'], $_SESSION['success'], $_SESSION['old']);
dorm_session('resident');
session_regenerate_id(true);
$_SESSION = [
    'loggedin'  => true,
    'id'        => $resident['resident_id'],
    'email'     => $resident['email'],
    'firstname' => $resident['first_name'],
];

header('Location: ../resident/home.php');
exit;
