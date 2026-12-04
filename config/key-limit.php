<?php

const KEY_DAILY_LIMIT = 5;

/**
 * How many keys the resident has generated today (revoked and expired ones count too),
 * how many are left, and how many seconds until the counter resets at midnight.
 * "Today" and the reset time both come from MySQL's clock, like the rest of the key code.
 */

function key_usage_today(PDO $pdo, int $residentId): array
{
    $stmt = $pdo->prepare("
        SELECT COUNT(*) AS used,
               TIMESTAMPDIFF(SECOND, NOW(), DATE_ADD(CURDATE(), INTERVAL 1 DAY)) AS resets_in
        FROM resident_qr
        WHERE resident_id = ? AND created_at >= CURDATE()");
    $stmt->execute([$residentId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    $used = (int) ($row['used'] ?? 0);
    return [
        'limit'     => KEY_DAILY_LIMIT,
        'used'      => $used,
        'left'      => max(0, KEY_DAILY_LIMIT - $used),
        'resets_in' => max(0, (int) ($row['resets_in'] ?? 0)),
    ];
}