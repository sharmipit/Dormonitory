<?php
// ─── Guard + DB connection ───────────────────────────────────
ini_set('display_errors', 0); // never show database details in the browser
ini_set('log_errors', 1);
error_reporting(E_ALL);
date_default_timezone_set('Asia/Manila'); // same clock as the database session (+08:00)
require_once '../config/session.php';
require_admin();
require_once '../config/db.php';
require_once '../config/schema.php';
require_once '../config/format.php';

// Adds resident.archived_at the first time this page loads (nothing happens if it already exists)
$archiveReady = ensure_archive_column($pdo);

/** HTML-escape helper */
function e($v): string
{
  return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}

/**
 * "3 days ago", "2 months ago"... for the Last Movement column.
 * A bare clock time is misleading for residents who have not moved in days or months,
 * so the column shows the date plus this relative hint.
 */
function time_ago(string $timestamp): string
{
  $tz = new DateTimeZone('Asia/Manila');
  $then = new DateTime($timestamp, $tz);
  $now = new DateTime('now', $tz);
  $seconds = max(0, $now->getTimestamp() - $then->getTimestamp());

  if ($seconds < 60) {
    return 'Just now';
  }
  if ($seconds < 3600) {
    $m = intdiv($seconds, 60);
    return $m . ' min' . ($m > 1 ? 's' : '') . ' ago';
  }

  $days = (int) (clone $then)->setTime(0, 0)->diff((clone $now)->setTime(0, 0))->days;
  if ($days === 0) {
    $h = intdiv($seconds, 3600);
    return $h . ' hr' . ($h > 1 ? 's' : '') . ' ago';
  }
  if ($days === 1) {
    return 'Yesterday';
  }
  if ($days < 7) {
    return $days . ' days ago';
  }

  $iv = $then->diff($now);
  if ($iv->y > 0) {
    return $iv->y . ' year' . ($iv->y > 1 ? 's' : '') . ' ago';
  }
  if ($iv->m > 0) {
    return $iv->m . ' month' . ($iv->m > 1 ? 's' : '') . ' ago';
  }
  $w = intdiv($days, 7);
  return $w . ' week' . ($w > 1 ? 's' : '') . ' ago';
}

/** The status filters the list understands (anything else falls back to "active") */
const STATUS_FILTERS = ['active', 'inside', 'outside', 'archived'];

function current_status_filter(): string
{
  $s = (string) ($_GET['status'] ?? 'active');
  return in_array($s, STATUS_FILTERS, true) ? $s : 'active';
}

/** Redirect back to the same page + search/filter state */
function back_to_list(): void
{
  $query = http_build_query([
    'page' => max(1, (int) ($_GET['page'] ?? 1)),
    'search' => clean_search($_GET['search'] ?? ''),
    'status' => current_status_filter(),
  ]);
  header("Location: " . $_SERVER['PHP_SELF'] . "?" . $query);
  exit;
}

// ─── Handle ARCHIVE / RESTORE ────────────────────────────────
// Admins never delete or edit a resident's data. Archiving is reversible:
// it frees the room, revokes active digital keys and keeps every record and log.
if ($archiveReady && $_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['archive', 'restore'], true)) {
  $id = (int) ($_POST['resident_id'] ?? 0);
  try {
    $nameStmt = $pdo->prepare("SELECT first_name, last_name FROM resident WHERE resident_id = ?");
    $nameStmt->execute([$id]);
    $who = $nameStmt->fetch(PDO::FETCH_ASSOC);

    $pdo->beginTransaction();
    if ($_POST['action'] === 'archive') {
      $pdo->prepare("UPDATE resident SET archived_at = NOW(), room_id = NULL WHERE resident_id = ? AND archived_at IS NULL")
        ->execute([$id]);
      $pdo->prepare("UPDATE resident_qr SET status = 'Revoked' WHERE resident_id = ? AND status = 'Active'")
        ->execute([$id]);
    } else {
      $pdo->prepare("UPDATE resident SET archived_at = NULL WHERE resident_id = ? AND archived_at IS NOT NULL")
        ->execute([$id]);
    }
    $pdo->commit();

    if ($who) {
      $_SESSION['res_flash'] = ['type' => $_POST['action'], 'name' => $who['first_name'] . ' ' . $who['last_name']];
    }
  } catch (PDOException $ex) {
    if ($pdo->inTransaction())
      $pdo->rollBack();
    error_log('Resident archive error: ' . $ex->getMessage());
  }
  back_to_list();
}

// ─── Handle ASSIGN ROOM ──────────────────────────────────────
// Assigns or unassigns a room to a resident; checks capacity before assigning
$assignError = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'assign_room') {
  $id = (int) $_POST['resident_id'];
  $roomId = ($_POST['room_id'] ?? '') === '' ? null : (int) $_POST['room_id'];

  try {
    $currentStmt = $pdo->prepare("SELECT room_id, archived_at FROM resident WHERE resident_id = ?");
    $currentStmt->execute([$id]);
    $current = $currentStmt->fetch(PDO::FETCH_ASSOC);

    if (!$current) {
      $assignError = 'Resident not found.';
    } elseif ($current['archived_at'] !== null) {
      $assignError = 'Archived residents cannot be assigned a room. Restore the resident first.';
    } else {
      $currentRoomNormalized = $current['room_id'] === null ? null : (int) $current['room_id'];

      // Check capacity only if assigning a new/different room
      if ($roomId !== null && $currentRoomNormalized !== $roomId) {
        $capStmt = $pdo->prepare("
          SELECT r.max_capacity, COUNT(res.resident_id) AS occupied
          FROM room r
          LEFT JOIN resident res ON res.room_id = r.room_id
          WHERE r.room_id = ?
          GROUP BY r.room_id
        ");
        $capStmt->execute([$roomId]);
        $capRow = $capStmt->fetch(PDO::FETCH_ASSOC);

        if (!$capRow) {
          $assignError = 'Room not found.';
        } elseif ((int) $capRow['occupied'] >= (int) $capRow['max_capacity']) {
          $assignError = 'That room is already at full capacity.';
        }
      }

      if (!$assignError) {
        if ($currentRoomNormalized !== $roomId) {
          $pdo->prepare("UPDATE resident SET room_id = ? WHERE resident_id = ?")->execute([$roomId, $id]);

          // Remember what happened so the next page load can show a success dialog
          $infoStmt = $pdo->prepare("
            SELECT first_name, last_name,
                   (SELECT room_number FROM room WHERE room_id = ?) AS room_number
            FROM resident WHERE resident_id = ?");
          $infoStmt->execute([$roomId, $id]);
          $info = $infoStmt->fetch(PDO::FETCH_ASSOC);
          if ($info) {
            $_SESSION['res_flash'] = [
              'type' => $roomId === null ? 'unassign' : 'assign',
              'name' => $info['first_name'] . ' ' . $info['last_name'],
              'room' => (string) ($info['room_number'] ?? ''),
            ];
          }
        }
        back_to_list();
      }
    }
  } catch (PDOException $ex) {
    error_log('Assign room error: ' . $ex->getMessage());
    $assignError = 'Something went wrong while assigning the room. Please try again.';
  }
}

// ─── Fetch rooms for the assign modal ────────────────────────
$rooms = [];
try {
  $rooms = $pdo->query("
    SELECT r.room_id, r.room_number, r.room_type, r.max_capacity,
           COUNT(res.resident_id) AS occupied
    FROM room r
    LEFT JOIN resident res ON res.room_id = r.room_id
    GROUP BY r.room_id
    ORDER BY r.room_number ASC
  ")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $ex) {
  error_log('Rooms fetch error: ' . $ex->getMessage());
}

// ─── Pagination, search and status filter ────────────────────
$perPage = 8;
$page = max(1, (int) ($_GET['page'] ?? 1));
$search = clean_search($_GET['search'] ?? '');
$searchLike = '%' . like_escape($search) . '%';
$status = current_status_filter();
$totalRows = 0;
$totalPages = 1;
$residents = [];

// Built from a fixed whitelist, never from user text
$statusWhere = [
  'active' => 't.archived_at IS NULL',
  'inside' => "t.archived_at IS NULL AND t.current_status = 'inside'",
  'outside' => "t.archived_at IS NULL AND t.current_status = 'outside'",
  'archived' => 't.archived_at IS NOT NULL',
][$status];

// One inner query gives every resident their current status, so the filter works on it
$inner = "
  SELECT
    r.resident_id,
    r.first_name,
    r.last_name,
    CONCAT(r.first_name, ' ', r.last_name) AS full_name,
    r.contact_number,
    r.email,
    r.room_id AS assigned_room_id,
    r.archived_at,
    COALESCE(
      (SELECT rl.log_type FROM resident_log rl
       WHERE rl.resident_id = r.resident_id ORDER BY rl.log_time DESC LIMIT 1),
      'outside'
    ) AS current_status,
    (SELECT rl.log_time FROM resident_log rl
     WHERE rl.resident_id = r.resident_id ORDER BY rl.log_time DESC LIMIT 1) AS last_movement,
    (SELECT rm2.room_number FROM room rm2 WHERE rm2.room_id = r.room_id) AS room_number
  FROM resident r
  WHERE CONCAT(r.first_name, ' ', r.last_name) LIKE ?
     OR CAST(r.resident_id AS CHAR) LIKE ?";

$loadError = !$archiveReady;

try {
  if (!$archiveReady) {
    throw new PDOException('archived_at column is missing');
  }
  $countStmt = $pdo->prepare("SELECT COUNT(*) FROM ($inner) t WHERE $statusWhere");
  $countStmt->execute([$searchLike, $searchLike]);
  $totalRows = (int) $countStmt->fetchColumn();
  $totalPages = max(1, (int) ceil($totalRows / $perPage));
  $page = min($page, $totalPages);
  $offset = ($page - 1) * $perPage;

  $stmt = $pdo->prepare("SELECT * FROM ($inner) t WHERE $statusWhere ORDER BY t.resident_id ASC LIMIT ? OFFSET ?");
  $stmt->bindValue(1, $searchLike);
  $stmt->bindValue(2, $searchLike);
  $stmt->bindValue(3, $perPage, PDO::PARAM_INT);
  $stmt->bindValue(4, $offset, PDO::PARAM_INT);
  $stmt->execute();
  $residents = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $ex) {
  error_log('Residents fetch error: ' . $ex->getMessage());
  $residents = [];
  $loadError = true;
}

/** Link to another page of the list, keeping the search and the filter */
function page_url(int $p, string $search, string $status): string
{
  return '?' . http_build_query(['page' => $p, 'search' => $search, 'status' => $status]);
}

// One-time success message after archive / restore / room assignment (a refresh will not show it again)
$flash = $_SESSION['res_flash'] ?? null;
unset($_SESSION['res_flash']);

$flashName = (string) ($flash['name'] ?? '');
$flashRoom = (string) ($flash['room'] ?? '');
[$doneTitle, $doneText] = match ($flash['type'] ?? '') {
  'restore' => ['Resident Restored', "{$flashName} is back on the active list. Assign a room when they are ready."],
  'assign' => ['Room Assigned', "{$flashName} has been assigned to Room {$flashRoom}."],
  'unassign' => ['Room Unassigned', "{$flashName} no longer has a room assigned."],
  default => ['Resident Archived', "{$flashName} has been archived. You can restore them any time from the Archived filter."],
};

// Wording for the empty state
$emptyIcon = 'bi-people';
$emptyTitle = 'No residents yet';
$emptyText = 'Residents appear here once they create an account.';
if ($loadError) {
  $emptyIcon = 'bi-exclamation-triangle';
  $emptyTitle = $archiveReady ? 'Could not load residents' : 'Database update needed';
  $emptyText = $archiveReady
    ? 'Something went wrong on our side. Please refresh the page.'
    : 'The resident table is missing the archived_at column and it could not be added automatically. Run migration-archive.sql in phpMyAdmin, then refresh.';
} elseif ($search !== '') {
  $emptyIcon = 'bi-search';
  $emptyTitle = 'No matching residents';
  $emptyText = 'Nothing matched "' . $search . '"' . ($status !== 'active' ? ' in this filter' : '') . '. Try a different name or ID.';
} elseif ($status === 'archived') {
  $emptyIcon = 'bi-archive';
  $emptyTitle = 'No archived residents';
  $emptyText = 'Residents you archive will be kept here.';
} elseif ($status === 'inside' || $status === 'outside') {
  $emptyIcon = 'bi-door-open';
  $emptyTitle = 'Nobody is ' . $status . ' right now';
  $emptyText = 'Try another status filter.';
}
?>
<!doctype html>
<html lang="en">

<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Resident Management | Dormonitory</title>

  <link rel="icon" href="/Dormonitory/assets/img/favicon.ico" type="image/x-icon">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" />
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="/Dormonitory/assets/css/sidebar-navbar-styles.css" />
  <link rel="stylesheet" href="/Dormonitory/assets/css/components.css" />
  <link rel="stylesheet" href="/Dormonitory/assets/css/shared-ui.css" />
  <link rel="stylesheet" href="/Dormonitory/assets/css/admin/resident-management.css" />
</head>

<body>
  <!-- Sidebar and navbar injected here via JS -->
  <div id="sidebar-navbar"></div>

  <div class="layout pg-res">
    <div class="main">
      <div class="card">

        <!-- Top Bar: search + status filter (one GET form, so each keeps the other) -->
        <div class="top-bar">
          <form method="GET" action="" class="search-form" id="filterForm">
            <div class="search">
              <i class="bi bi-search"></i>
              <input type="text" name="search" id="searchInput" data-rule="search" placeholder="Search by name or ID..."
                value="<?= e($search) ?>" autocomplete="off" aria-label="Search residents" />
            </div>

            <select name="status" id="statusFilter" class="ui-select" data-ui="filter" aria-label="Filter by status">
              <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>All Active</option>
              <option value="inside" <?= $status === 'inside' ? 'selected' : '' ?>>Inside</option>
              <option value="outside" <?= $status === 'outside' ? 'selected' : '' ?>>Outside</option>
              <option value="archived" <?= $status === 'archived' ? 'selected' : '' ?>>Archived</option>
            </select>
          </form>
        </div>

        <!-- Residents Table -->
        <table>
          <thead>
            <tr>
              <th>Resident</th>
              <th>Room</th>
              <th>Contact Number</th>
              <th>Status</th>
              <th>Last Movement</th>
              <th>Action</th>
            </tr>
          </thead>
          <tbody id="residentBody">
            <?php if (empty($residents)): ?>
              <tr>
                <td colspan="6">
                  <div class="dm-empty">
                    <div class="dm-empty-icon"><i class="bi <?= e($emptyIcon) ?>"></i></div>
                    <strong><?= e($emptyTitle) ?></strong>
                    <p><?= e($emptyText) ?></p>
                  </div>
                </td>
              </tr>
            <?php else: ?>
              <?php foreach ($residents as $r):
                $isArchived = $r['archived_at'] !== null;
                $live = strtolower($r['current_status']) === 'inside' ? 'inside' : 'outside';
                $state = $isArchived ? 'archived' : $live;
                $statusClass = 'resident-' . $state;
                $statusLabel = strtoupper($state);
                // Last movement: show the DATE (and how long ago), not a bare clock time
                $hasMove = !empty($r['last_movement']);
                $moveDate = $hasMove ? date('M d, Y', strtotime($r['last_movement'])) : '';
                $moveAgo = $hasMove ? time_ago($r['last_movement']) : '';
                $fullTime = $hasMove ? date('M d, Y h:i A', strtotime($r['last_movement'])) : 'No movement yet';
                $archivedOn = $isArchived ? date('M d, Y h:i A', strtotime($r['archived_at'])) : '';
                $room = $r['room_number'] ?? '—';
                // One JSON blob per row; the script below reads it, so names with quotes never break anything
                $payload = [
                  'id' => (int) $r['resident_id'],
                  'fullName' => $r['full_name'],
                  'fname' => $r['first_name'],
                  'lname' => $r['last_name'],
                  'contact' => $r['contact_number'] ?? '',
                  'email' => $r['email'] ?? '',
                  'status' => $state,
                  'archived' => $isArchived,
                  'archivedOn' => $archivedOn,
                  'room' => $room,
                  'roomId' => $r['assigned_room_id'] !== null ? (int) $r['assigned_room_id'] : null,
                  'movement' => $hasMove ? $fullTime . ' (' . $moveAgo . ')' : $fullTime,
                ];
                ?>
                <tr class="clickable-row" data-r="<?= e(json_encode($payload)) ?>">
                  <td>
                    <div class="user">
                      <div class="ui-avatar"><i class="bi bi-person-fill"></i></div>
                      <div class="user-info" title="<?= e($r['full_name']) ?>">
                        <?= e($r['full_name']) ?>
                        <small>ID: <?= e($r['resident_id']) ?></small>
                      </div>
                    </div>
                  </td>
                  <td title="<?= e($room) ?>"><?= e($room) ?></td>
                  <td title="<?= e($r['contact_number']) ?>"><?= e($r['contact_number']) ?></td>
                  <td><span class="resident-status <?= e($statusClass) ?>"><?= e($statusLabel) ?></span></td>
                  <td title="<?= e($fullTime) ?>">
                    <?php if ($hasMove): ?>
                      <div class="movement">
                        <span class="movement-date"><?= e($moveDate) ?></span>
                        <span class="movement-ago"><?= e($moveAgo) ?></span>
                      </div>
                    <?php else: ?>
                      <div class="movement">
                        <span class="movement-date is-none">No movement yet</span>
                      </div>
                    <?php endif; ?>
                  </td>
                  <td class="actions">
                    <div class="actions-wrap">
                    <?php if ($isArchived): ?>
                      <i class="bi bi-door-open is-disabled" title="Restore this resident to assign a room"></i>
                    <?php elseif (empty($rooms)): ?>
                      <i class="bi bi-door-open is-disabled" title="No rooms available"></i>
                    <?php else: ?>
                      <i class="bi bi-door-open assign-btn" title="Assign Room" data-action="assign"></i>
                    <?php endif; ?>
                    <i class="bi bi-eye view-btn" title="View Details" data-action="view"></i>
                    <?php if ($isArchived): ?>
                      <i class="bi bi-arrow-counterclockwise restore-btn" title="Restore" data-action="restore"></i>
                    <?php else: ?>
                      <i class="bi bi-archive archive-btn" title="Archive" data-action="archive"></i>
                    <?php endif; ?>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>

        <!-- Footer: row count and pagination controls -->
        <div class="ui-foot">
          <span class="ui-count">Showing <?= count($residents) ?> of <?= $totalRows ?></span>
          <div class="ui-pager">
            <button type="button" class="ui-pg-btn" <?= $page <= 1 ? 'disabled' : '' ?>
              onclick="window.location='<?= e(page_url($page - 1, $search, $status)) ?>'">
              <i class="bi bi-chevron-left"></i> Back
            </button>
            <span class="ui-pg-label">Page <?= $page ?></span>
            <button type="button" class="ui-pg-btn" <?= $page >= $totalPages ? 'disabled' : '' ?>
              onclick="window.location='<?= e(page_url($page + 1, $search, $status)) ?>'">
              Next <i class="bi bi-chevron-right"></i>
            </button>
          </div>
        </div>

      </div><!-- /.card -->
    </div><!-- /.main -->
  </div><!-- /.layout -->


  <!-- VIEW DETAILS MODAL (read only) -->
  <div class="dm-overlay" id="viewModal" role="dialog" aria-modal="true" aria-labelledby="view_name" aria-hidden="true">
    <div class="dm-modal">
      <div class="dm-scroll">
        <div class="dm-head">
          <div class="dm-badge"><i class="bi bi-person-lines-fill"></i></div>
          <div>
            <h3 class="dm-title" id="view_name">—</h3>
            <p class="dm-sub" id="view_id_label">ID: —</p>
          </div>
          <button type="button" class="dm-x" data-dm-close aria-label="Close">&times;</button>
        </div>
        <dl class="dm-rows">
          <div class="dm-row"><dt>First Name</dt><dd id="view_fname">—</dd></div>
          <div class="dm-row"><dt>Last Name</dt><dd id="view_lname">—</dd></div>
          <div class="dm-row"><dt>Contact Number</dt><dd id="view_contact">—</dd></div>
          <div class="dm-row"><dt>Email</dt><dd id="view_email">—</dd></div>
          <div class="dm-row"><dt>Room</dt><dd id="view_room">—</dd></div>
          <div class="dm-row"><dt>Status</dt><dd id="view_status">—</dd></div>
          <div class="dm-row"><dt>Last Movement</dt><dd id="view_movement">—</dd></div>
          <div class="dm-row" id="view_archived_row" style="display:none"><dt>Archived On</dt><dd id="view_archived_on">—</dd></div>
        </dl>
        <div class="dm-actions">
          <button type="button" class="dm-btn is-primary" data-dm-close>Close</button>
        </div>
      </div>
    </div>
  </div>

  <!-- ARCHIVE / RESTORE MODAL (one dialog, the script sets the wording) -->
  <div class="dm-overlay" id="archiveModal" role="alertdialog" aria-modal="true" aria-labelledby="archiveTitle" aria-hidden="true">
    <div class="dm-modal">
      <div class="dm-scroll dm-center">
        <div class="dm-badge is-warn"><i class="bi bi-archive" id="archive_icon"></i></div>
        <h3 class="dm-title" id="archiveTitle">Archive Resident</h3>
        <p class="dm-text" id="archive_msg"></p>
        <form method="POST" action="">
          <input type="hidden" name="action" id="archive_action" value="archive" />
          <input type="hidden" name="resident_id" id="archive_id" />
          <div class="dm-actions">
            <button type="button" class="dm-btn is-ghost" data-dm-close>Cancel</button>
            <button type="submit" class="dm-btn is-primary" id="archive_submit">Yes, Archive</button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <!-- DONE: shown once after a resident is archived, restored or assigned a room (PHP adds .open) -->
  <div class="dm-overlay <?= $flash ? 'open' : '' ?>" id="doneModal" role="alertdialog" aria-modal="true" aria-labelledby="doneTitle" aria-hidden="<?= $flash ? 'false' : 'true' ?>">
    <div class="dm-modal">
      <div class="dm-scroll dm-center">
        <div class="dm-badge is-ok"><i class="bi bi-check-circle-fill"></i></div>
        <h3 class="dm-title" id="doneTitle"><?= e($doneTitle) ?></h3>
        <p class="dm-text"><?= e($doneText) ?></p>
        <div class="dm-actions">
          <button type="button" class="dm-btn is-primary" data-dm-close>Close</button>
        </div>
      </div>
    </div>
  </div>

  <!-- ASSIGN ROOM MODAL (stays open on an error: PHP adds .open) -->
  <div class="dm-overlay <?= $assignError ? 'open' : '' ?>" id="assignModal" role="dialog" aria-modal="true" aria-labelledby="assignTitle" aria-hidden="<?= $assignError ? 'false' : 'true' ?>">
    <div class="dm-modal">
      <div class="dm-scroll">
        <div class="dm-head">
          <div class="dm-badge"><i class="bi bi-door-open"></i></div>
          <div>
            <h3 class="dm-title" id="assignTitle">Assign Room</h3>
            <p class="dm-sub">Choose a room for this resident</p>
          </div>
          <button type="button" class="dm-x" data-dm-close aria-label="Close">&times;</button>
        </div>

        <div class="dm-alert <?= $assignError ? 'visible' : '' ?>" id="assign_error_msg" role="alert"><?= e($assignError) ?></div>

        <form method="POST" action="" id="assignForm">
          <input type="hidden" name="action" value="assign_room" />
          <input type="hidden" name="resident_id" id="assign_resident_id"
            value="<?= $assignError ? (int) $_POST['resident_id'] : '' ?>" />

          <div class="dm-field">
            <label for="assign_name_display">Resident</label>
            <input type="text" id="assign_name_display" disabled />
          </div>

          <div class="dm-field">
            <label for="assign_room_select">Room</label>
            <select name="room_id" id="assign_room_select" class="ui-select">
              <option value="">— Remove Assignment</option>
              <?php foreach ($rooms as $rm):
                $occupied = (int) $rm['occupied'];
                $capacity = (int) $rm['max_capacity'];
                $label = 'Room ' . $rm['room_number'] . ' — ' . $rm['room_type'] . ' (' . $occupied . '/' . $capacity . ')';
                ?>
                <option value="<?= (int) $rm['room_id'] ?>" data-occupied="<?= $occupied ?>" data-capacity="<?= $capacity ?>"
                  <?= ($assignError && (int) ($_POST['room_id'] ?? 0) === (int) $rm['room_id']) ? 'selected' : '' ?>>
                  <?= e($label) ?>
                </option>
              <?php endforeach; ?>
            </select>
            <p class="dm-hint">Full rooms are disabled. Occupancy shown as current / max.</p>
          </div>

          <div class="dm-actions">
            <button type="button" class="dm-btn is-ghost" data-dm-close>Cancel</button>
            <button type="submit" class="dm-btn is-primary">Confirm</button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <script src="/Dormonitory/assets/js/modals.js"></script>
  <script src="/Dormonitory/assets/js/input-rules.js"></script>
  <script src="/Dormonitory/assets/js/dm-select.js"></script>
  <script src="/Dormonitory/assets/js/sidebar-navbar.js"></script>

  <script>
    const $ = (id) => document.getElementById(id);

    // ── Row clicks: icons act, anywhere else opens the details ──
    $('residentBody').addEventListener('click', (e) => {
      const tr = e.target.closest('tr.clickable-row');
      if (!tr) return;
      const d = JSON.parse(tr.dataset.r);
      const act = e.target.closest('[data-action]');
      if (!act) return openView(d);
      if (act.dataset.action === 'assign') openAssign(d);
      if (act.dataset.action === 'view') openView(d);
      if (act.dataset.action === 'archive') openArchive(d, 'archive');
      if (act.dataset.action === 'restore') openArchive(d, 'restore');
    });

    // ── View Details Modal (read only) ─────────────────────
    const STATUS_BADGE = {
      inside: { cls: 'is-ok', text: 'Inside' },
      outside: { cls: 'is-bad', text: 'Outside' },
      archived: { cls: 'is-muted', text: 'Archived' },
    };

    function openView(d) {
      $('view_name').textContent = d.fullName;
      $('view_id_label').textContent = 'ID: ' + d.id;
      $('view_fname').textContent = d.fname;
      $('view_lname').textContent = d.lname;
      $('view_contact').textContent = d.contact || '—';
      $('view_email').textContent = d.email || '—';
      $('view_room').textContent = d.room;
      $('view_movement').textContent = d.movement;

      const info = STATUS_BADGE[d.status] || STATUS_BADGE.outside;
      const badge = document.createElement('span');
      badge.className = 'ui-badge ' + info.cls;
      badge.textContent = info.text;
      $('view_status').replaceChildren(badge);

      $('view_archived_row').style.display = d.archived ? '' : 'none';
      $('view_archived_on').textContent = d.archivedOn || '—';
      DM.open('viewModal');
    }

    // ── Archive / Restore Modal ────────────────────────────
    function openArchive(d, action) {
      const archiving = action === 'archive';
      $('archive_action').value = action;
      $('archive_id').value = d.id;
      $('archiveTitle').textContent = archiving ? 'Archive Resident' : 'Restore Resident';
      $('archive_icon').className = 'bi ' + (archiving ? 'bi-archive' : 'bi-arrow-counterclockwise');
      $('archive_submit').textContent = archiving ? 'Yes, Archive' : 'Yes, Restore';
      $('archive_msg').textContent = archiving
        ? `Archive "${d.fullName}"? Their room will be freed and their active digital keys revoked. Their records and history are kept, and you can restore them at any time.`
        : `Restore "${d.fullName}"? They will return to the active list without a room, so you will need to assign one again.`;
      DM.open('archiveModal');
    }

    // ── Assign Room Modal: full rooms are disabled except the resident's current one ──
    function openAssign(d) {
      $('assign_resident_id').value = d.id;
      $('assign_name_display').value = d.fullName;
      $('assign_error_msg').classList.remove('visible');

      const select = $('assign_room_select');
      Array.from(select.options).forEach((opt) => {
        if (!opt.value) return; // "Remove Assignment"
        const full = parseInt(opt.dataset.occupied) >= parseInt(opt.dataset.capacity);
        const isCurrent = d.roomId !== null && parseInt(opt.value) === d.roomId;
        opt.textContent = opt.textContent.replace(' · Full', '');
        opt.disabled = full && !isCurrent;
        if (opt.disabled) opt.textContent += ' · Full';
      });

      select.value = d.roomId !== null ? String(d.roomId) : '';
      if (d.roomId !== null && select.value !== String(d.roomId)) select.value = '';
      DMSelect.refresh(select);
      DM.open('assignModal');
    }

    // ── Filter + debounced search ──────────────────────────
    // The status filter submits right away; typing submits 500ms after the user stops
    $('statusFilter').addEventListener('change', (e) => e.target.form.submit());

    const searchInput = $('searchInput');
    let debounceTimer;
    searchInput.addEventListener('input', function () {
      clearTimeout(debounceTimer);
      debounceTimer = setTimeout(() => { this.closest('form').submit(); }, 500);
    });
  </script>
</body>

</html>