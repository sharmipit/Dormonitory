<?php
require_once '../config/session.php';
dorm_session('resident');
include('../config/db.php');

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

$resident_id = (int) $_SESSION['id'];
$perPage = 5;

try {
    // Total = every key generated + every entry/exit logged for this resident
    $count = $pdo->prepare('
        SELECT (SELECT COUNT(*) FROM resident_qr  WHERE resident_id = :a)
             + (SELECT COUNT(*) FROM resident_log WHERE resident_id = :b)');
    $count->execute(['a' => $resident_id, 'b' => $resident_id]);
    $total = (int) $count->fetchColumn();

    $totalPages = max(1, (int) ceil($total / $perPage));
    $page = min(max(1, (int) ($_GET['page'] ?? 1)), $totalPages);
    $offset = ($page - 1) * $perPage;

    // Key generations and gate movements, newest first, in one list
    $stmt = $pdo->prepare("
        SELECT * FROM (
            SELECT 'key' AS kind,
                   qr_id AS ref_id,
                   created_at AS ts,
                   CASE WHEN status = 'Revoked' THEN 'Revoked'
                        WHEN expires_at <= NOW() THEN 'Expired'
                        ELSE 'Active' END AS state,
                   DATE_FORMAT(created_at, '%b %d, %Y') AS date_fmt,
                   DATE_FORMAT(created_at, '%h:%i %p') AS time_fmt,
                   DATE_FORMAT(expires_at, '%b %d, %Y %h:%i %p') AS expires_fmt,
                   NULL AS room_number
            FROM resident_qr
            WHERE resident_id = :r1
            UNION ALL
            SELECT rl.log_type, NULL, rl.log_time, 'Recorded',
                   DATE_FORMAT(rl.log_time, '%b %d, %Y'),
                   DATE_FORMAT(rl.log_time, '%h:%i %p'),
                   NULL,
                   rm.room_number
            FROM resident_log rl
            LEFT JOIN room rm ON rm.room_id = rl.room_id
            WHERE rl.resident_id = :r2
        ) t
        ORDER BY ts DESC
        LIMIT :lim OFFSET :off");
    $stmt->bindValue(':r1', $resident_id, PDO::PARAM_INT);
    $stmt->bindValue(':r2', $resident_id, PDO::PARAM_INT);
    $stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
    $stmt->execute();

    $items = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $kind = $row['kind'] === 'key' ? 'key' : ($row['kind'] === 'inside' ? 'entry' : 'exit');
        $items[] = [
            'kind'    => $kind,
            'state'   => $row['state'],
            'date'    => $row['date_fmt'],
            'time'    => $row['time_fmt'],
            'expires' => $row['expires_fmt'],
            'room'    => $row['room_number'],
            'ref'     => $kind === 'key' ? 'KEY-' . str_pad((string) $row['ref_id'], 6, '0', STR_PAD_LEFT) : null,
        ];
    }
} catch (PDOException $e) {
    error_log('key-transactions error: ' . $e->getMessage());
    respond(500, ['success' => false, 'message' => 'Could not load transactions.']);
}

respond(200, [
    'success'     => true,
    'page'        => $page,
    'per_page'    => $perPage,
    'total'       => $total,
    'total_pages' => $totalPages,
    'items'       => $items,
]);
