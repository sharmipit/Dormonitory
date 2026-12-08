<?php

session_start();

require_once __DIR__ . '/../vendor/autoload.php';
Dotenv\Dotenv::createImmutable(__DIR__ . '/../')->safeLoad();

require '../config/db.php';
require '../config/recaptcha.php';
require_once '../config/format.php';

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

// Tidy every field first (spaces, capitalisation...), then validate the tidy value
$first_name = clean_name($_POST['first_name'] ?? '');
$last_name = clean_name($_POST['last_name'] ?? '');
$email = clean_email($_POST['email'] ?? '');
$password = (string) ($_POST['password'] ?? '');

$old = ['first_name' => $first_name, 'last_name' => $last_name, 'email' => $email];

// reCAPTCHA verification
if (!verify_recaptcha($_POST['g-recaptcha-response'] ?? null, $_ENV['RECAPTCHA_SECRET_KEY'] ?? '')) {
    back_with_error('Captcha verification failed. Please try again.', $old);
}

if ($first_name === '' || $last_name === '' || $email === '' || $password === '') {
    back_with_error('Please fill in all fields.', $old);
}
if ($err = name_error($first_name, 'First name')) {
    back_with_error($err, $old);
}
if ($err = name_error($last_name, 'Last name')) {
    back_with_error($err, $old);
}
if ($err = email_error($email)) {
    back_with_error($err, $old);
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