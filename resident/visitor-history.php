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

$resident_id = (int) $_SESSION['id'];
$perPage = 5;

try {
    $count = $pdo->prepare('SELECT COUNT(*) FROM visitor_log WHERE resident_id = ?');
    $count->execute([$resident_id]);
    $total = (int) $count->fetchColumn();

    $totalPages = max(1, (int) ceil($total / $perPage));
    $page = min(max(1, (int) ($_GET['page'] ?? 1)), $totalPages);
    $offset = ($page - 1) * $perPage;

    // A pass is valid for 30 minutes after it was created
    $stmt = $pdo->prepare("
        SELECT log_id, visitor_name, contact_number, qr_token,
               DATE_FORMAT(visit_date, '%b %d, %Y') AS visit_date_fmt,
               DATE_FORMAT(created_at, '%b %d, %Y') AS created_date,
               DATE_FORMAT(created_at, '%h:%i %p') AS created_time,
               DATE_FORMAT(DATE_ADD(created_at, INTERVAL 30 MINUTE), '%b %d, %Y %h:%i %p') AS valid_until,
               (DATE_ADD(created_at, INTERVAL 30 MINUTE) > NOW()) AS is_active,
               GREATEST(0, 1800 - TIMESTAMPDIFF(SECOND, created_at, NOW())) AS remaining
        FROM visitor_log
        WHERE resident_id = :r
        ORDER BY created_at DESC, log_id DESC
        LIMIT :lim OFFSET :off");
    $stmt->bindValue(':r', $resident_id, PDO::PARAM_INT);
    $stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
    $stmt->execute();

    $items = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $active = (bool) $row['is_active'];
        $items[] = [
            'id'          => (int) $row['log_id'],
            'name'        => $row['visitor_name'],
            'contact'     => $row['contact_number'],
            'visit_date'  => $row['visit_date_fmt'],
            'date'        => $row['created_date'],
            'time'        => $row['created_time'],
            'valid_until' => $row['valid_until'],
            'state'       => $active ? 'Active' : 'Expired',
            'remaining'   => (int) $row['remaining'],
            'qr_url'      => qr_url($row['qr_token']),
        ];
    }
} catch (PDOException $e) {
    error_log('visitor-history error: ' . $e->getMessage());
    respond(500, ['success' => false, 'message' => 'Could not load visitors.']);
}

respond(200, [
    'success'     => true,
    'page'        => $page,
    'per_page'    => $perPage,
    'total'       => $total,
    'total_pages' => $totalPages,
    'items'       => $items,
]);
