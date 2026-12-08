<?php

session_start();

require_once __DIR__ . '/../vendor/autoload.php';
Dotenv\Dotenv::createImmutable(__DIR__ . '/../')->safeLoad();

require '../config/db.php';
require '../config/recaptcha.php';
require_once '../config/format.php';

const SIGNUP_PAGE = 'signup-resident-portal.php';

// Send the user back with an error and keep what they typed (never the password)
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

// Tidy every field first (spaces, capitalisation, digits only...), then validate the tidy value
$first_name = clean_name($_POST['first_name'] ?? '');
$last_name = clean_name($_POST['last_name'] ?? '');
$contact_number = clean_phone($_POST['contactNumber'] ?? '');
$email = clean_email($_POST['email'] ?? '');
$password = (string) ($_POST['password'] ?? '');

$old = [
    'first_name' => $first_name,
    'last_name' => $last_name,
    'contactNumber' => $contact_number,
    'email' => $email,
];

// reCAPTCHA verification
if (!verify_recaptcha($_POST['g-recaptcha-response'] ?? null, $_ENV['RECAPTCHA_SECRET_KEY'] ?? '')) {
    back_with_error('Captcha verification failed. Please try again.', $old);
}

// Field validation (the browser checks too, but never trust the browser)
if ($first_name === '' || $last_name === '' || $contact_number === '' || $email === '' || $password === '') {
    back_with_error('Please fill in all fields.', $old);
}
if ($err = name_error($first_name, 'First name')) {
    back_with_error($err, $old);
}
if ($err = name_error($last_name, 'Last name')) {
    back_with_error($err, $old);
}
if ($err = phone_error($contact_number)) {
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
    // Duplicate check (one query for both fields)
    $stmt = $pdo->prepare('SELECT email, contact_number FROM resident WHERE email = ? OR contact_number = ?');
    $stmt->execute([$email, $contact_number]);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        if (strtolower($row['email']) === $email) {
            back_with_error('Email already exists.', $old);
        }
        if ($row['contact_number'] === $contact_number) {
            back_with_error('Contact number already in use.', $old);
        }
    }

    // Insert the new resident
    $stmt = $pdo->prepare('INSERT INTO resident (first_name, last_name, contact_number, email, pass) VALUES (?, ?, ?, ?, ?)');
    $stmt->execute([$first_name, $last_name, $contact_number, $email, password_hash($password, PASSWORD_DEFAULT)]);
} catch (PDOException $e) {
    // 23000 = unique key violation (two people registering the same email/number at once)
    if ($e->getCode() === '23000') {
        back_with_error('Email or contact number is already in use.', $old);
    }
    error_log('Resident signup DB error: ' . $e->getMessage());
    back_with_error('Something went wrong while creating your account. Please try again.', $old);
}

unset($_SESSION['old']);
$_SESSION['success'] = 'Your account has been created. You can now Login.';
header('Location: ' . SIGNUP_PAGE);
exit;