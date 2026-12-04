<?php

session_start();

require_once __DIR__ . '/../vendor/autoload.php';
Dotenv\Dotenv::createImmutable(__DIR__ . '/../')->safeLoad();

require '../config/db.php';
require '../config/recaptcha.php';

const SIGNUP_PAGE = 'signup-management-access.php';

function back_with_error(string $message, array $old = []): void
{
    $_SESSION['error'] = $message;
    $_SESSION['old'] = $old;
    header('Location: ' . SIGNUP_PAGE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . SIGNUP_PAGE);
    exit;
}

$first_name = trim((string) ($_POST['first_name'] ?? ''));
$last_name = trim((string) ($_POST['last_name'] ?? ''));
$email = strtolower(trim((string) ($_POST['email'] ?? '')));
$password = (string) ($_POST['password'] ?? '');

$old = ['first_name' => $first_name, 'last_name' => $last_name, 'email' => $email];

// reCAPTCHA verification
if (!verify_recaptcha($_POST['g-recaptcha-response'] ?? null, $_ENV['RECAPTCHA_SECRET_KEY'] ?? '')) {
    back_with_error('Captcha verification failed. Please try again.', $old);
}

if ($first_name === '' || $last_name === '' || $email === '' || $password === '') {
    back_with_error('Please fill in all fields.', $old);
}

$namePattern = '/^[\p{L}\p{M}][\p{L}\p{M}\s.\'-]*$/u';
if (!preg_match($namePattern, $first_name) || !preg_match($namePattern, $last_name)) {
    back_with_error('Names can only contain letters, spaces, apostrophes, periods and hyphens.', $old);
}
if (mb_strlen($first_name) > 100 || mb_strlen($last_name) > 100) {
    back_with_error('Names must be 100 characters or fewer.', $old);
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) {
    back_with_error('Please enter a valid email address.', $old);
}
if (strlen($password) < 8) {
    back_with_error('Password must be at least 8 characters.', $old);
}
if (strlen($password) > 72) {
    back_with_error('Password must be 72 characters or fewer.', $old);
}

try {
    $stmt = $pdo->prepare('SELECT 1 FROM admin WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    if ($stmt->fetchColumn()) {
        back_with_error('Email already exists.', $old);
    }

    $stmt = $pdo->prepare('INSERT INTO admin (first_name, last_name, email, pass) VALUES (?, ?, ?, ?)');
    $stmt->execute([$first_name, $last_name, $email, password_hash($password, PASSWORD_DEFAULT)]);
} catch (PDOException $e) {
    if ($e->getCode() === '23000') {
        back_with_error('Email already exists.', $old);
    }
    error_log('Management signup DB error: ' . $e->getMessage());
    back_with_error('Something went wrong while creating your account. Please try again.', $old);
}

unset($_SESSION['old']);
$_SESSION['success'] = 'Your account has been created. You can now Login.';
header('Location: ' . SIGNUP_PAGE);
exit;
