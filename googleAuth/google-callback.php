<?php
require_once __DIR__ . '/../vendor/autoload.php';

session_start(); // default session: holds the OAuth state and one-time form messages
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/schema.php';
Dotenv\Dotenv::createImmutable(__DIR__ . '/../')->safeLoad();

// What google-login.php remembered about this attempt
$oauth = $_SESSION['google_oauth'] ?? null;
unset($_SESSION['google_oauth']);

$portal = ($oauth['portal'] ?? 'resident') === 'management' ? 'management' : 'resident';
$mode = ($oauth['mode'] ?? 'login') === 'signup' ? 'signup' : 'login';

$pages = [
    'resident'   => ['login' => 'login-resident-portal.php',   'signup' => 'signup-resident-portal.php'],
    'management' => ['login' => 'login-management-access.php', 'signup' => 'signup-management-access.php'],
];
$errorPage = '../auth/' . $pages[$portal][$mode];

function google_fail(string $message, string $page): void
{
    $_SESSION['error'] = $message;
    header('Location: ' . $page);
    exit();
}

if (!$oauth) {
    google_fail('Your Google sign-in session expired. Please try again.', $errorPage);
}
if (isset($_GET['error'])) {
    google_fail('Google sign-in was cancelled.', $errorPage);
}
if (
    empty($_GET['code']) || !is_string($_GET['code']) ||
    empty($_GET['state']) || !is_string($_GET['state']) ||
    !hash_equals((string) $oauth['state'], $_GET['state'])
) {
    google_fail('Invalid login attempt. Please try again.', $errorPage);
}

try {
    $client = new Google\Client();
    $client->setClientId($_ENV['GOOGLE_CLIENT_ID'] ?? '');
    $client->setClientSecret($_ENV['GOOGLE_CLIENT_SECRET'] ?? '');
    $client->setRedirectUri($_ENV['GOOGLE_REDIRECT'] ?? '');

    $token = $client->fetchAccessTokenWithAuthCode($_GET['code']);
    if (isset($token['error'])) {
        throw new RuntimeException($token['error_description'] ?? $token['error']);
    }
    $client->setAccessToken($token);

    $userInfo = (new Google\Service\Oauth2($client))->userinfo->get();
} catch (Throwable $e) {
    error_log('Google login error: ' . $e->getMessage());
    google_fail('Google login failed. Please try again.', $errorPage);
}

$email = strtolower((string) $userInfo->email);
if ($email === '' || !$userInfo->verifiedEmail) {
    google_fail('Your Google email address is not verified.', $errorPage);
}

// Look the email up in the table that matches the portal the user came from
try {
    if ($portal === 'management') {
        $stmt = $pdo->prepare('SELECT admin_id AS id, email, first_name FROM admin WHERE email = ? LIMIT 1');
    } else {
        $stmt = $pdo->prepare('SELECT resident_id AS id, email, first_name FROM resident WHERE email = ? LIMIT 1');
    }
    $stmt->execute([$email]);
    $account = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('Google login DB error: ' . $e->getMessage());
    google_fail('Something went wrong on our side. Please try again.', $errorPage);
}

if (!$account) {
    if ($mode === 'signup') {
        // No account yet: bring the user back to the sign-up form with the Google details
        // already filled in, so they only need to add the rest (and a password).
        $_SESSION['old'] = [
            'first_name' => mb_substr(trim((string) ($userInfo->givenName ?? '')), 0, 100),
            'last_name'  => mb_substr(trim((string) ($userInfo->familyName ?? '')), 0, 100),
            'email'      => $email,
        ];
        $_SESSION['success'] = 'Google confirmed your email. Please complete the form below to create your account.';
        header('Location: ' . $errorPage);
        exit();
    }
    $who = $portal === 'management' ? 'management' : 'resident';
    google_fail("No $who account found for this Google email. Please sign up first.", $errorPage);
}

// Keep the Google profile picture in sync. Google's generic "default user" image counts as no
// picture, so those users see the faceless default avatar instead. A failure here never blocks login.
$picture = trim((string) ($userInfo->picture ?? ''));
if ($picture === '' || str_contains($picture, '/default-user')) {
    $picture = null;
} else {
    $picture = preg_replace('/=s\d+(-c)?$/', '=s256-c', $picture);
}
$pictureTable = $portal === 'management' ? 'admin' : 'resident';
$pictureIdCol = $portal === 'management' ? 'admin_id' : 'resident_id';
try {
    if (ensure_profile_picture_column($pdo, $pictureTable)) {
        $pdo->prepare("UPDATE {$pictureTable} SET profile_picture = ? WHERE {$pictureIdCol} = ?")
            ->execute([$picture, $account['id']]);
    }
} catch (PDOException $e) {
    error_log('Google picture save failed: ' . $e->getMessage());
}

// Success: clear leftover form messages, then open the portal's own session with a fresh id.
// Each portal has its own cookie, so a signed-in user of the other portal is not affected.
unset($_SESSION['error'], $_SESSION['success'], $_SESSION['old']);
if ($portal === 'management') {
    dorm_session('admin');
    session_regenerate_id(true);
    $_SESSION = [
        'loggedin'  => true,
        'admin_id'  => $account['id'],
        'email'     => $account['email'],
        'firstname' => $account['first_name'],
    ];
    header('Location: ../admin/dashboard.php');
} else {
    dorm_session('resident');
    session_regenerate_id(true);
    $_SESSION = [
        'loggedin'  => true,
        'id'        => $account['id'],
        'email'     => $account['email'],
        'firstname' => $account['first_name'],
    ];
    header('Location: ../resident/home.php');
}
exit();