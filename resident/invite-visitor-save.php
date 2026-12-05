<?php
require_once '../config/session.php';
dorm_session('resident');
include('../config/db.php');
require_once '../config/qr.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respond(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body);
    exit();
}

if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true || !isset($_SESSION['id'])) {
    respond(401, ['success' => false, 'message' => 'Your session has expired. Please log in again.']);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respond(405, ['success' => false, 'message' => 'Method not allowed.']);
}

$resident_id = (int) $_SESSION['id'];
$visitor_name = trim((string) ($_POST['visitor_name'] ?? ''));
$contact_number = trim((string) ($_POST['contact_number'] ?? ''));

if ($visitor_name === '' || $contact_number === '') {
    respond(422, ['success' => false, 'message' => 'All fields are required.']);
}
if (!preg_match('/^[\p{L}\p{M}][\p{L}\p{M}\s.\'-]*$/u', $visitor_name) || mb_strlen($visitor_name) > 100) {
    respond(422, ['success' => false, 'message' => "Please enter a valid visitor name (letters, spaces, apostrophes, periods and hyphens only)."]);
}
if (!preg_match('/^09\d{9}$/', $contact_number)) {
    respond(422, ['success' => false, 'message' => 'Enter an 11-digit contact number starting with 09.']);
}

try {
    $qr_token = bin2hex(random_bytes(32));

    // CURDATE() comes from MySQL (+08:00), so the visit date always matches the database clock
    $stmt = $pdo->prepare("
        INSERT INTO visitor_log (resident_id, visitor_name, contact_number, qr_token, visit_date)
        VALUES (?, ?, ?, ?, CURDATE())");
    $stmt->execute([$resident_id, $visitor_name, $contact_number, $qr_token]);
    $logId = (int) $pdo->lastInsertId();

    $q = $pdo->prepare('SELECT GREATEST(0, 1800 - TIMESTAMPDIFF(SECOND, created_at, NOW())) FROM visitor_log WHERE log_id = ?');
    $q->execute([$logId]);
    $remaining = (int) $q->fetchColumn();
} catch (Throwable $e) {
    error_log('invite-visitor-save error: ' . $e->getMessage());
    respond(500, ['success' => false, 'message' => 'Could not create the pass right now. Please try again.']);
}

respond(200, [
    'success'      => true,
    'visitor_name' => $visitor_name,
    'qr_url'       => qr_url($qr_token),
    'expires_in'   => $remaining,
]);
