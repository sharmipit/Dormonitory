<?php
// ─── Guard + DB connection ───────────────────────────────────
ini_set('display_errors', 0); // never show database details in the browser
ini_set('log_errors', 1);
error_reporting(E_ALL);
require_once '../config/session.php';
require_admin();
require_once '../config/db.php';

/** HTML-escape helper */
function e($v): string
{
  return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}

/** Link to another page of the list, keeping the search */
function page_url(int $p, string $search): string
{
  return '?' . http_build_query(['page' => $p, 'search' => $search]);
}

// ─── SEARCH + PAGINATION ─────────────────────────────────────
// Filters visitor logs by visitor name, contact, or resident name
$perPage = 8;
$page = max(1, (int) ($_GET['page'] ?? 1));
$search = trim((string) ($_GET['search'] ?? ''));
$searchLike = "%$search%";

$totalRows = 0;
$totalPages = 1;
$visitors = [];
$loadError = false;

try {
  // Count total matching rows for pagination
  $countStmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM visitor_log vl
    LEFT JOIN resident r ON r.resident_id = vl.resident_id
    WHERE vl.visitor_name LIKE ?
       OR vl.contact_number LIKE ?
       OR CONCAT(r.first_name,' ',r.last_name) LIKE ?
  ");
  $countStmt->execute([$searchLike, $searchLike, $searchLike]);
  $totalRows = (int) $countStmt->fetchColumn();

  $totalPages = max(1, (int) ceil($totalRows / $perPage));
  $page = min($page, $totalPages);
  $offset = ($page - 1) * $perPage;

  // Fetch paginated visitor logs with their visited resident
  $stmt = $pdo->prepare("
  SELECT 
    vl.log_id,
    vl.visitor_name,
    vl.contact_number,
    vl.visit_date,
    vl.created_at,
    vl.qr_token,
    vl.resident_id,
    CONCAT(r.first_name,' ',r.last_name) AS resident_name
  FROM visitor_log vl
  LEFT JOIN resident r ON r.resident_id = vl.resident_id
  WHERE vl.visitor_name LIKE ?
     OR vl.contact_number LIKE ?
     OR CONCAT(r.first_name,' ',r.last_name) LIKE ?
  ORDER BY vl.created_at DESC
  LIMIT ? OFFSET ?
");
  $stmt->bindValue(1, $searchLike);
  $stmt->bindValue(2, $searchLike);
  $stmt->bindValue(3, $searchLike);
  $stmt->bindValue(4, $perPage, PDO::PARAM_INT);
  $stmt->bindValue(5, $offset, PDO::PARAM_INT);
  $stmt->execute();
  $visitors = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $ex) {
  error_log('Visitor log error: ' . $ex->getMessage());
  $loadError = true;
}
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
  <link rel="stylesheet" href="/Dormonitory/assets/css/components.css" />
  <link rel="stylesheet" href="/Dormonitory/assets/css/shared-ui.css" />
  <link rel="stylesheet" href="/Dormonitory/assets/css/admin/visitor-management.css" />
</head>

<body>
  <!-- Sidebar and navbar injected here via JS -->
  <div id="sidebar-navbar"></div>

  <div class="layout pg-vis">
    <div class="main">

      <div class="card">

        <!-- SEARCH -->
        <div class="top-bar">
          <form method="GET" class="search">
            <i class="bi bi-search"></i>
            <input type="text" name="search" placeholder="Search visitor, resident, contact..."
              value="<?= e($search) ?>" />
          </form>
        </div>

        <!-- TABLE -->
        <table class="visitor-table">
          <thead>
            <tr>
              <th>Visitor</th>
              <th>Resident Visiting</th>
              <th>Contact Number</th>
              <th>Visit Date</th>
            </tr>
          </thead>

          <tbody>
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
                    <div class="dm-empty-icon"><i class="bi <?= $search !== '' ? 'bi-search' : 'bi-person-badge' ?>"></i></div>
                    <?php if ($search !== ''): ?>
                      <strong>No matching visitors</strong>
                      <p>Nothing matched "<?= e($search) ?>". Try a visitor, resident or contact number.</p>
                    <?php else: ?>
                      <strong>No visitors yet</strong>
                      <p>Visitor passes created by residents will be listed here.</p>
                    <?php endif; ?>
                  </div>
                </td>
              </tr>
            <?php else: ?>
              <?php foreach ($visitors as $v): ?>
                <tr>
                  <td>
                    <div class="user">
                      <div class="ui-avatar"><i class="bi bi-person-fill"></i></div>
                      <div class="user-info" title="<?= e($v['visitor_name']) ?>">
                        <?= e($v['visitor_name']) ?>
                        <small>LOG ID: <?= e($v['log_id']) ?></small>
                      </div>
                    </div>
                  </td>

                  <td title="<?= e($v['resident_name'] ?? '—') ?>"><?= e($v['resident_name'] ?? '—') ?></td>
                  <td title="<?= e($v['contact_number'] ?? '—') ?>"><?= e($v['contact_number'] ?? '—') ?></td>
                  <td title="<?= e($v['visit_date'] ?? '—') ?>"><?= e($v['visit_date'] ?? '—') ?></td>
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
              onclick="window.location='<?= e(page_url($page - 1, $search)) ?>'">
              <i class="bi bi-chevron-left"></i> Back
            </button>
            <span class="ui-pg-label">Page <?= $page ?></span>
            <button type="button" class="ui-pg-btn" <?= $page >= $totalPages ? 'disabled' : '' ?>
              onclick="window.location='<?= e(page_url($page + 1, $search)) ?>'">
              Next <i class="bi bi-chevron-right"></i>
            </button>
          </div>
        </div>

      </div>
    </div>
  </div>

  <script src="/Dormonitory/assets/js/sidebar-navbar.js"></script>
</body>

</html>
