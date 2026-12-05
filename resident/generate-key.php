<?php
require_once '../config/session.php';
dorm_session('resident');
include('../config/db.php');
require_once '../config/qr.php';
require_once '../config/key-limit.php';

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

// Creating a key changes data, so only POST is accepted
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respond(405, ['success' => false, 'message' => 'Method not allowed.']);
}

$resident_id = (int) $_SESSION['id'];

try {
    // Check the limit, revoke the old key and create the new one together, or not at all
    $pdo->beginTransaction();

    // Lock this resident's row so two quick clicks can't both slip past the daily limit
    $lock = $pdo->prepare('SELECT resident_id FROM resident WHERE resident_id = ? FOR UPDATE');
    $lock->execute([$resident_id]);

    $usage = key_usage_today($pdo, $resident_id);
    if ($usage['left'] <= 0) {
        $pdo->rollBack();
        respond(429, [
            'success'       => false,
            'limit_reached' => true,
            'message'       => "You've used all {$usage['limit']} digital keys for today. You can generate a new one again at 12:00 AM.",
            'quota'         => $usage,
        ]);
    }

    $revoke = $pdo->prepare("UPDATE resident_qr SET status = 'Revoked' WHERE resident_id = ? AND status = 'Active'");
    $revoke->execute([$resident_id]);

    $token = bin2hex(random_bytes(32));

    // MySQL handles the time so timezones can't disagree with the database
    $stmt = $pdo->prepare("
        INSERT INTO resident_qr (resident_id, qr_code, status, expires_at, created_at)
        VALUES (?, ?, 'Active', DATE_ADD(NOW(), INTERVAL 24 HOUR), NOW())");
    $stmt->execute([$resident_id, $token]);
    $qrId = (int) $pdo->lastInsertId();

    $pdo->commit();

    $q = $pdo->prepare('SELECT TIMESTAMPDIFF(SECOND, NOW(), expires_at) FROM resident_qr WHERE qr_id = ?');
    $q->execute([$qrId]);
    $remaining = max(0, (int) $q->fetchColumn());

    $usage = key_usage_today($pdo, $resident_id);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('generate-key error: ' . $e->getMessage());
    respond(500, ['success' => false, 'message' => 'Could not generate a key right now. Please try again.']);
}

respond(200, [
    'success'    => true,
    'qr_url'     => qr_url($token),
    'expires_in' => $remaining,
    'quota'      => $usage,
]);
