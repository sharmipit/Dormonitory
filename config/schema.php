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
