<?php
/**
 * Makes sure resident.archived_at exists, adding it once if it is missing.
 * Returns true when the column is ready, false when it could not be created
 * (for example the database user has no ALTER permission); the reason goes to the PHP error log.
 */
function ensure_archive_column(PDO $pdo): bool
{
    static $ready = null;
    if ($ready !== null) {
        return $ready;
    }

    try {
        $check = $pdo->query("
            SELECT COUNT(*)
            FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'resident'
              AND COLUMN_NAME = 'archived_at'");
        if ((int) $check->fetchColumn() > 0) {
            return $ready = true;
        }

        $pdo->exec("ALTER TABLE resident ADD COLUMN archived_at DATETIME NULL DEFAULT NULL");

        // The index only speeds up filtering; the page works without it
        try {
            $pdo->exec("ALTER TABLE resident ADD INDEX idx_resident_archived (archived_at)");
        } catch (PDOException $ignored) {
        }

        return $ready = true;
    } catch (PDOException $ex) {
        error_log('ensure_archive_column failed: ' . $ex->getMessage());
        return $ready = false;
    }
}

/**
 * Makes sure <table>.profile_picture exists ('resident' or 'admin'), adding it once if missing.
 * Returns true when the column is ready, false when it could not be created.
 */
function ensure_profile_picture_column(PDO $pdo, string $table): bool
{
    static $done = [];
    if (!in_array($table, ['resident', 'admin'], true)) {
        return false;
    }
    if (isset($done[$table])) {
        return $done[$table];
    }

    try {
        $check = $pdo->prepare("
            SELECT COUNT(*)
            FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = ?
              AND COLUMN_NAME = 'profile_picture'");
        $check->execute([$table]);
        if ((int) $check->fetchColumn() > 0) {
            return $done[$table] = true;
        }

        $pdo->exec("ALTER TABLE {$table} ADD COLUMN profile_picture VARCHAR(500) NULL DEFAULT NULL");
        return $done[$table] = true;
    } catch (PDOException $ex) {
        error_log('ensure_profile_picture_column failed: ' . $ex->getMessage());
        return $done[$table] = false;
    }
}

/** The faceless avatar shown when a user has no picture */
const DEFAULT_AVATAR = '/Dormonitory/assets/img/default-avatar.svg';

/**
 * Returns a safe picture URL: only https Google picture hosts are accepted,
 * anything else (empty, other hosts, junk) falls back to the default avatar.
 */
function avatar_url(?string $stored): string
{
    $stored = trim((string) $stored);
    if ($stored === '' || strlen($stored) > 500) {
        return DEFAULT_AVATAR;
    }

    $parts = parse_url($stored);
    $host = strtolower((string) ($parts['host'] ?? ''));
    $isGoogle = ($parts['scheme'] ?? '') === 'https'
        && (bool) preg_match('/(^|\.)googleusercontent\.com$/', $host);

    return $isGoogle ? $stored : DEFAULT_AVATAR;
}

/** Looks up a user's picture ('resident' or 'admin') and returns a ready-to-use URL. */
function profile_picture_for(PDO $pdo, string $table, int $id): string
{
    if ($id <= 0 || !ensure_profile_picture_column($pdo, $table)) {
        return DEFAULT_AVATAR;
    }

    $idCol = $table === 'admin' ? 'admin_id' : 'resident_id';
    try {
        $stmt = $pdo->prepare("SELECT profile_picture FROM {$table} WHERE {$idCol} = ? LIMIT 1");
        $stmt->execute([$id]);
        return avatar_url((string) ($stmt->fetchColumn() ?: ''));
    } catch (PDOException $ex) {
        error_log('profile_picture_for failed: ' . $ex->getMessage());
        return DEFAULT_AVATAR;
    }
}