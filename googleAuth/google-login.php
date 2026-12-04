<?php
require_once __DIR__ . '/../vendor/autoload.php';

session_start();
Dotenv\Dotenv::createImmutable(__DIR__ . '/../')->safeLoad();

// Which portal started this? (?portal=resident|management  &mode=login|signup)
$portal = ($_GET['portal'] ?? 'resident') === 'management' ? 'management' : 'resident';
$mode = ($_GET['mode'] ?? 'login') === 'signup' ? 'signup' : 'login';

$pages = [
    'resident'   => ['login' => 'login-resident-portal.php',   'signup' => 'signup-resident-portal.php'],
    'management' => ['login' => 'login-management-access.php', 'signup' => 'signup-management-access.php'],
];
$errorPage = '../auth/' . $pages[$portal][$mode];

$clientId = $_ENV['GOOGLE_CLIENT_ID'] ?? '';
$clientSecret = $_ENV['GOOGLE_CLIENT_SECRET'] ?? '';
$redirect = $_ENV['GOOGLE_REDIRECT'] ?? '';

// Stop early with a friendly message if the .env keys are missing
if ($clientId === '' || $clientSecret === '' || $redirect === '') {
    error_log('Google login: GOOGLE_CLIENT_ID / GOOGLE_CLIENT_SECRET / GOOGLE_REDIRECT missing in .env');
    $_SESSION['error'] = 'Google sign-in is not available right now. Please use your email and password.';
    header('Location: ' . $errorPage);
    exit();
}

// "state" protects against forged callbacks; the callback checks it matches
$state = bin2hex(random_bytes(16));
$_SESSION['google_oauth'] = ['state' => $state, 'portal' => $portal, 'mode' => $mode];

$client = new Google\Client();
$client->setClientId($clientId);
$client->setClientSecret($clientSecret);
$client->setRedirectUri($redirect);
$client->addScope('email');
$client->addScope('profile');
$client->setState($state);
$client->setPrompt('select_account');

header('Location: ' . $client->createAuthUrl());
exit();
