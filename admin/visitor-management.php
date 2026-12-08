<?php
// ─── Guard + DB connection ───────────────────────────────────
ini_set('display_errors', 0); // never show database details in the browser
ini_set('log_errors', 1);
error_reporting(E_ALL);
require_once '../config/session.php';
require_admin();
require_once '../config/db.php';
require_once '../config/format.php';

/** HTML-escape helper */
function e($v): string
{
  return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}

/** Accepts only a real calendar date written as YYYY-MM-DD, otherwise null */
function valid_date($v): ?string
{
  if (!is_string($v) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
    return null;
  }
  $d = DateTime::createFromFormat('!Y-m-d', $v);
  return ($d && $d->format('Y-m-d') === $v) ? $v : null;
}

/** Link to another page of the list, keeping the search and the date filter */
function page_url(int $p, string $search, ?string $from, ?string $to): string
{
  $q = ['page' => $p, 'search' => $search];
  if ($from !== null && $to !== null) {
    $q['from'] = $from;
    $q['to'] = $to;
  }
  return '?' . http_build_query($q);
}

$loadError = false;

// ─── Calendar limits ─────────────────────────────────────────
// The calendar can only pick days from the very first visitor up to today (MySQL's clock, like the rest of the system).
$today = date('Y-m-d');
$minDate = $today;
try {
  $today = (string) $pdo->query('SELECT CURDATE()')->fetchColumn();
  $first = $pdo->query('SELECT MIN(visit_date) FROM visitor_log')->fetchColumn();
  if ($first) {
    $minDate = (string) $first;
  } else {
    $minDate = $today;
  }
  if ($minDate > $today) {
    $minDate = $today;
  }
} catch (PDOException $ex) {
  error_log('Visitor log bounds error: ' . $ex->getMessage());
  $loadError = true;
}

// ─── Search, date filter and pagination ──────────────────────
$perPage = 8;
$page = max(1, (int) ($_GET['page'] ?? 1));
$search = clean_search($_GET['search'] ?? '');
$searchLike = '%' . like_escape($search) . '%';

// Date filter constraint logic (the server never trusts the URL, even though the calendar already limits it):
//  - both ends must be real dates, one end alone is completed with the limit on the other side
//  - ends are clamped into [first visitor day, today]; a reversed range is swapped
$from = valid_date($_GET['from'] ?? null);
$to = valid_date($_GET['to'] ?? null);
if ($from !== null || $to !== null) {
  $from = $from ?? $minDate;
  $to = $to ?? $today;
  if ($from > $to) {
    [$from, $to] = [$to, $from];
  }
  $from = min(max($from, $minDate), $today);
  $to = min(max($to, $minDate), $today);
}

$totalRows = 0;
$totalPages = 1;
$visitors = [];

if (!$loadError) {
  try {
    $where = "(vl.visitor_name LIKE ? OR vl.contact_number LIKE ? OR CONCAT(r.first_name,' ',r.last_name) LIKE ?)";
    $params = [$searchLike, $searchLike, $searchLike];
    if ($from !== null && $to !== null) {
      $where .= ' AND vl.visit_date BETWEEN ? AND ?';
      $params[] = $from;
      $params[] = $to;
    }

    // Count total matching rows for pagination
    $countStmt = $pdo->prepare("
      SELECT COUNT(*)
      FROM visitor_log vl
      LEFT JOIN resident r ON r.resident_id = vl.resident_id
      WHERE $where
    ");
    $countStmt->execute($params);
    $totalRows = (int) $countStmt->fetchColumn();

    $totalPages = max(1, (int) ceil($totalRows / $perPage));
    $page = min($page, $totalPages);
    $offset = ($page - 1) * $perPage;

    // Fetch paginated visitor logs with their visited resident (the pass QR token is never sent to the page)
    $stmt = $pdo->prepare("
      SELECT
        vl.log_id,
        vl.visitor_name,
        vl.contact_number,
        DATE_FORMAT(vl.visit_date, '%b %d, %Y') AS visit_date_fmt,
        DATE_FORMAT(vl.created_at, '%b %d, %Y') AS created_date,
        DATE_FORMAT(vl.created_at, '%h:%i %p') AS created_time,
        DATE_FORMAT(DATE_ADD(vl.created_at, INTERVAL 30 MINUTE), '%b %d, %Y %h:%i %p') AS valid_until,
        (DATE_ADD(vl.created_at, INTERVAL 30 MINUTE) > NOW()) AS is_active,
        CONCAT(r.first_name, ' ', r.last_name) AS resident_name,
        rm.room_number
      FROM visitor_log vl
      LEFT JOIN resident r ON r.resident_id = vl.resident_id
      LEFT JOIN room rm ON rm.room_id = r.room_id
      WHERE $where
      ORDER BY vl.created_at DESC, vl.log_id DESC
      LIMIT ? OFFSET ?
    ");
    $i = 1;
    foreach ($params as $value) {
      $stmt->bindValue($i++, $value);
    }
    $stmt->bindValue($i++, $perPage, PDO::PARAM_INT);
    $stmt->bindValue($i, $offset, PDO::PARAM_INT);
    $stmt->execute();
    $visitors = $stmt->fetchAll(PDO::FETCH_ASSOC);
  } catch (PDOException $ex) {
    error_log('Visitor log error: ' . $ex->getMessage());
    $loadError = true;
    $visitors = [];
  }
}

$hasDates = $from !== null && $to !== null;
$filtered = $search !== '' || $hasDates;

// Changes the version number in the CSS/JS links so browsers never keep an old copy of the files
$assetVersion = '3';
?>

<!doctype html>
<html lang="en">

<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Visitor Log | Dormonitory</title>

  <link rel="icon" type="image/png" href="/Dormonitory/assets/img/favicon.ico">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" />
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="/Dormonitory/assets/css/sidebar-navbar-styles.css" />
  <link rel="stylesheet" href="/Dormonitory/assets/css/components.css?v=<?= $assetVersion ?>" />
  <link rel="stylesheet" href="/Dormonitory/assets/css/shared-ui.css?v=<?= $assetVersion ?>" />
  <link rel="stylesheet" href="/Dormonitory/assets/css/calendar.css" />
  <link rel="stylesheet" href="/Dormonitory/assets/css/admin/visitor-management.css?v=<?= $assetVersion ?>" />

  <!-- Search + calendar sit side by side, packed to the left (written here so it can never be served from an old cached file) -->
  <style>
    .pg-vis .top-bar { display: flex !important; justify-content: flex-start !important; align-items: center; gap: 12px; flex-wrap: wrap; }
    .pg-vis .top-bar .search-form { display: flex !important; flex: 0 1 auto !important; justify-content: flex-start !important; align-items: center; flex-wrap: wrap; gap: 12px; margin: 0 auto 0 0 !important; width: auto !important; max-width: 100%; }
    .pg-vis .top-bar .search-form .dm-cal-field { flex: 0 0 auto; margin: 0 !important; }
    @media (max-width: 768px) {
      .pg-vis .top-bar { flex-direction: column; align-items: stretch; }
      .pg-vis .top-bar .search-form { flex-direction: column; align-items: stretch; width: 100% !important; margin: 0 !important; }
      .pg-vis .top-bar .search-form .search { width: 100%; }
    }
  </style>
</head>

<body>
  <!-- Sidebar and navbar injected here via JS -->
  <div id="sidebar-navbar"></div>

  <div class="layout pg-vis">
    <div class="main">

      <div class="card">

        <!-- Search + date filter (one GET form, so each keeps the other) -->
        <div class="top-bar">
          <form method="GET" action="" class="search-form" id="filterForm">
            <div class="search">
              <i class="bi bi-search"></i>
              <input type="text" name="search" data-rule="search" placeholder="Search visitor, resident, contact..."
                value="<?= e($search) ?>" autocomplete="off" aria-label="Search visitors" />
            </div>

            <div class="dm-cal-field" data-dm-cal data-min="<?= e($minDate) ?>" data-max="<?= e($today) ?>">
              <button type="button" class="dm-cal-trigger">
                <i class="bi bi-calendar3"></i>
                <span class="dm-cal-label">All dates</span>
              </button>
              <button type="button" class="dm-cal-clear" aria-label="Clear dates"><i class="bi bi-x-lg"></i></button>
              <input type="hidden" name="from" data-cal-from value="<?= $hasDates ? e($from) : '' ?>">
              <input type="hidden" name="to" data-cal-to value="<?= $hasDates ? e($to) : '' ?>">
            </div>
          </form>
        </div>

        <!-- TABLE (click a row to see everything about that visit) -->
        <table class="visitor-table">
          <thead>
            <tr>
              <th>Visitor</th>
              <th>Resident Visiting</th>
              <th>Contact Number</th>
              <th>Visit Date</th>
            </tr>
          </thead>

          <tbody id="visitorBody">
            <?php if ($loadError): ?>
              <tr>
                <td colspan="4">
                  <div class="dm-empty">
                    <div class="dm-empty-icon"><i class="bi bi-exclamation-triangle"></i></div>
                    <strong>Could not load visitors</strong>
                    <p>Something went wrong on our side. Please refresh the page.</p>
                  </div>
                </td>
              </tr>
            <?php elseif (empty($visitors)): ?>
              <tr>
                <td colspan="4">
                  <div class="dm-empty">
                    <div class="dm-empty-icon"><i class="bi <?= $filtered ? 'bi-search' : 'bi-person-badge' ?>"></i></div>
                    <?php if ($filtered): ?>
                      <strong>No matching visitors</strong>
                      <p>No visit matched your <?= $search !== '' && $hasDates ? 'search and dates' : ($search !== '' ? 'search' : 'dates') ?>. Try a different name, contact number or date range.</p>
                    <?php else: ?>
                      <strong>No visitors yet</strong>
                      <p>Visitor passes created by residents will be listed here.</p>
                    <?php endif; ?>
                  </div>
                </td>
              </tr>
            <?php else: ?>
              <?php foreach ($visitors as $v):
                $resident = trim((string) ($v['resident_name'] ?? ''));
                // One JSON blob per row; the script below reads it, so names with quotes never break anything
                $payload = [
                  'id' => (int) $v['log_id'],
                  'name' => $v['visitor_name'],
                  'contact' => $v['contact_number'] ?? '',
                  'resident' => $resident,
                  'room' => $v['room_number'] ?? '',
                  'visitDate' => $v['visit_date_fmt'],
                  'createdDate' => $v['created_date'],
                  'createdTime' => $v['created_time'],
                  'validUntil' => $v['valid_until'],
                  'active' => (bool) $v['is_active'],
                ];
                ?>
                <tr class="clickable-row" tabindex="0" role="button" aria-label="View details of <?= e($v['visitor_name']) ?>"
                  data-v="<?= e(json_encode($payload)) ?>">
                  <td>
                    <div class="user">
                      <div class="ui-avatar"><i class="bi bi-person-fill"></i></div>
                      <div class="user-info" title="<?= e($v['visitor_name']) ?>">
                        <?= e($v['visitor_name']) ?>
                        <small>LOG ID: <?= e($v['log_id']) ?></small>
                      </div>
                    </div>
                  </td>

                  <td title="<?= e($resident !== '' ? $resident : '—') ?>"><?= e($resident !== '' ? $resident : '—') ?></td>
                  <td title="<?= e($v['contact_number'] ?? '—') ?>"><?= e($v['contact_number'] ?? '—') ?></td>
                  <td title="<?= e($v['visit_date_fmt']) ?>"><?= e($v['visit_date_fmt']) ?></td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>

        <!-- FOOTER: row count and pagination controls -->
        <div class="ui-foot">
          <span class="ui-count">Showing <?= count($visitors) ?> of <?= $totalRows ?></span>
          <div class="ui-pager">
            <button type="button" class="ui-pg-btn" <?= $page <= 1 ? 'disabled' : '' ?>
              onclick="window.location='<?= e(page_url($page - 1, $search, $from, $to)) ?>'">
              <i class="bi bi-chevron-left"></i> Back
            </button>
            <span class="ui-pg-label">Page <?= $page ?></span>
            <button type="button" class="ui-pg-btn" <?= $page >= $totalPages ? 'disabled' : '' ?>
              onclick="window.location='<?= e(page_url($page + 1, $search, $from, $to)) ?>'">
              Next <i class="bi bi-chevron-right"></i>
            </button>
          </div>
        </div>

      </div>
    </div>
  </div>

  <!-- VISITOR DETAILS MODAL (read only) -->
  <div class="dm-overlay" id="visitorModal" role="dialog" aria-modal="true" aria-labelledby="vm_name" aria-hidden="true">
    <div class="dm-modal">
      <div class="dm-scroll">
        <div class="dm-head">
          <div class="dm-badge"><i class="bi bi-person-badge-fill"></i></div>
          <div>
            <h3 class="dm-title" id="vm_name">Visitor</h3>
            <p class="dm-sub" id="vm_sub">LOG ID: —</p>
          </div>
          <button type="button" class="dm-x" data-dm-close aria-label="Close">&times;</button>
        </div>
        <dl class="dm-rows">
          <div class="dm-row"><dt>Visitor</dt><dd id="vm_visitor">—</dd></div>
          <div class="dm-row"><dt>Contact Number</dt><dd id="vm_contact">—</dd></div>
          <div class="dm-row"><dt>Resident Visiting</dt><dd id="vm_resident">—</dd></div>
          <div class="dm-row"><dt>Resident's Room</dt><dd id="vm_room">—</dd></div>
          <div class="dm-row"><dt>Visit Date</dt><dd id="vm_date">—</dd></div>
          <div class="dm-row"><dt>Pass Created</dt><dd id="vm_created">—</dd></div>
          <div class="dm-row"><dt>Valid Until</dt><dd id="vm_valid">—</dd></div>
          <div class="dm-row"><dt>Pass Status</dt><dd id="vm_status">—</dd></div>
        </dl>
        <div class="dm-actions">
          <button type="button" class="dm-btn is-primary" data-dm-close>Close</button>
        </div>
      </div>
    </div>
  </div>

  <script src="/Dormonitory/assets/js/modals.js?v=<?= $assetVersion ?>"></script>
  <script src="/Dormonitory/assets/js/input-rules.js"></script>
  <script src="/Dormonitory/assets/js/dm-calendar.js"></script>
  <script src="/Dormonitory/assets/js/sidebar-navbar.js"></script>
  <script>
    const $ = (id) => document.getElementById(id);
    const dash = (v) => (v && String(v).trim() ? v : '—');

    function openVisitor(d) {
      $('vm_name').textContent = d.name;
      $('vm_sub').textContent = 'LOG ID: ' + d.id;
      $('vm_visitor').textContent = d.name;
      $('vm_contact').textContent = dash(d.contact);
      $('vm_resident').textContent = dash(d.resident);
      $('vm_room').textContent = d.room ? 'Room ' + d.room : '—';
      $('vm_date').textContent = d.visitDate;
      $('vm_created').textContent = d.createdDate + ' at ' + d.createdTime;
      $('vm_valid').textContent = d.validUntil;

      // Same badge look as the rest of the system (status is computed when the page loads)
      const badge = document.createElement('span');
      badge.className = 'ui-badge ' + (d.active ? 'is-ok' : 'is-muted');
      badge.textContent = d.active ? 'Active' : 'Expired';
      $('vm_status').replaceChildren(badge);

      DM.open('visitorModal');
    }

    // Clicking (or pressing Enter / Space on) anywhere in a row opens its details
    const body = $('visitorBody');
    body.addEventListener('click', (e) => {
      const tr = e.target.closest('tr.clickable-row');
      if (tr) openVisitor(JSON.parse(tr.dataset.v));
    });
    body.addEventListener('keydown', (e) => {
      if (e.key !== 'Enter' && e.key !== ' ') return;
      const tr = e.target.closest('tr.clickable-row');
      if (!tr) return;
      e.preventDefault();
      openVisitor(JSON.parse(tr.dataset.v));
    });
  </script>
</body>

</html>