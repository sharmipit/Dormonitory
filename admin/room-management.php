<?php
ini_set('display_errors', 0);
ini_set('log_errors', 1);
error_reporting(E_ALL);
ob_start(); // lets the JSON handlers below discard any stray output with ob_clean()

require_once '../config/session.php';

// AJAX handlers answer with JSON (401 instead of a redirect when the session is gone)
$isAjax = isset($_GET['ajax_view']) || (($_POST['action'] ?? '') === 'delete_room');
require_admin($isAjax);
require_once '../config/db.php';
require_once '../config/format.php';

function e($v): string
{
  return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}

/* =========================
   AJAX: VIEW ROOM
========================= */
if (isset($_GET['ajax_view'])) {
  ob_clean();
  header('Content-Type: application/json; charset=utf-8');
  try {
    $roomId = (int) ($_GET['id'] ?? 0);
    if ($roomId <= 0) {
      echo json_encode(['error' => 'Invalid room ID']);
      exit;
    }

    $roomStmt = $pdo->prepare("SELECT room_number, room_type FROM room WHERE room_id = ?");
    $roomStmt->execute([$roomId]);
    $room = $roomStmt->fetch(PDO::FETCH_ASSOC);

    if (!$room) {
      echo json_encode(['error' => 'Room not found']);
      exit;
    }

    $resStmt = $pdo->prepare("SELECT first_name, last_name FROM resident WHERE room_id = ? ORDER BY first_name, last_name");
    $resStmt->execute([$roomId]);

    echo json_encode(['room' => $room, 'residents' => $resStmt->fetchAll(PDO::FETCH_ASSOC)]);
  } catch (Throwable $ex) {
    http_response_code(500);
    echo json_encode(['error' => 'Server error']);
    error_log($ex->getMessage());
  }
  exit;
}

/* =========================
   ADD ROOM
========================= */
$addError = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add_room') {
  // Tidy first (spaces, upper case), then check: letters, numbers, spaces and hyphens only
  $room_number = clean_room($_POST['room_number'] ?? '');
  $room_type = trim((string) ($_POST['room_type'] ?? ''));
  $capacity = (int) ($_POST['max_capacity'] ?? 0);

  if ($err = room_error($room_number)) {
    $addError = $err;
  } elseif (!in_array($room_type, ['Single', 'Shared'], true)) {
    $addError = 'Choose a valid room type.';
  } elseif ($room_type === 'Single') {
    $capacity = 1; // a single room always holds one resident
  } elseif ($capacity < 2 || $capacity > 50) {
    $addError = 'A shared room needs a capacity between 2 and 50.';
  }

  if (!$addError) {
    try {
      $check = $pdo->prepare("SELECT COUNT(*) FROM room WHERE room_number = ?");
      $check->execute([$room_number]);

      if ($check->fetchColumn() > 0) {
        $addError = "Room already exists.";
      } else {
        $pdo->prepare("INSERT INTO room (room_number, room_type, max_capacity) VALUES (?, ?, ?)")
          ->execute([$room_number, $room_type, $capacity]);

        // Shown once after the redirect as a success dialog
        $_SESSION['room_flash'] = ['type' => 'added', 'name' => $room_number, 'capacity' => $capacity, 'kind' => $room_type];
        header("Location: " . $_SERVER['PHP_SELF']);
        exit;
      }
    } catch (PDOException $ex) {
      $addError = "Database error.";
      error_log($ex->getMessage());
    }
  }
}

/* =========================
   DELETE ROOM
========================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_room') {
  ob_clean();
  header('Content-Type: application/json; charset=utf-8');
  try {
    $id = (int) $_POST['room_id'];
    $resCheck = $pdo->prepare("SELECT COUNT(*) FROM resident WHERE room_id = ?");
    $resCheck->execute([$id]);

    if ((int) $resCheck->fetchColumn() > 0) {
      echo json_encode(['error' => 'Cannot remove this room while residents are still assigned. Please reassign them first.']);
    } else {
      $nameStmt = $pdo->prepare("SELECT room_number FROM room WHERE room_id = ?");
      $nameStmt->execute([$id]);
      $removedNumber = $nameStmt->fetchColumn();

      $pdo->prepare("DELETE FROM room WHERE room_id = ?")->execute([$id]);

      // The page reloads right after this, and shows the success dialog once
      if ($removedNumber !== false) {
        $_SESSION['room_flash'] = ['type' => 'removed', 'name' => (string) $removedNumber];
      }
      echo json_encode(['success' => true]);
    }
  } catch (Throwable $ex) {
    error_log($ex->getMessage());
    echo json_encode(['error' => 'Database error.']);
  }
  exit;
}

/* =========================
   FETCH ROOMS
========================= */
$stmt = $pdo->query("
  SELECT 
    r.room_id,
    r.room_number,
    r.room_type,
    r.max_capacity,
    COUNT(res.resident_id) AS occupied
  FROM room r
  LEFT JOIN resident res ON res.room_id = r.room_id
  GROUP BY r.room_id
  ORDER BY 
    (COUNT(res.resident_id) >= r.max_capacity) ASC,
    CAST(r.room_number AS UNSIGNED) ASC
");
$rooms = $stmt->fetchAll(PDO::FETCH_ASSOC);

// One-time success message after adding or removing a room (a refresh will not show it again)
$flash = $_SESSION['room_flash'] ?? null;
unset($_SESSION['room_flash']);

$flashName = (string) ($flash['name'] ?? '');
if (($flash['type'] ?? '') === 'removed') {
  $doneTitle = 'Room Removed';
  $doneText = "Room {$flashName} has been removed.";
} else {
  $doneTitle = 'Room Added';
  $doneText = "Room {$flashName} has been added. You can now assign residents to it.";
}
?>

<!doctype html>
<html lang="en">

<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Room Management | Dormonitory</title>

  <link rel="icon" type="image/png" href="/Dormonitory/assets/img/favicon.ico">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" />
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="/Dormonitory/assets/css/sidebar-navbar-styles.css" />
  <link rel="stylesheet" href="/Dormonitory/assets/css/components.css" />
  <link rel="stylesheet" href="/Dormonitory/assets/css/shared-ui.css" />
  <link rel="stylesheet" href="/Dormonitory/assets/css/admin/room-management.css" />
</head>

<body>
  <!-- Sidebar and navbar injected here via JS -->
  <div id="sidebar-navbar"></div>

  <div class="layout pg-rooms">
    <div class="main">

      <button type="button" class="add-res-btn" onclick="DM.open('addModal')">
        <i class="bi bi-plus-lg"></i> Add Room
      </button>

      <div class="ann-wrap">
        <div class="ann-topbar">
          <div class="search">
            <i class="bi bi-search"></i>
            <input type="text" id="roomSearch" data-rule="search" placeholder="Search room number or type..." aria-label="Search rooms" />
          </div>
        </div>

        <!-- ROOMS GRID -->
        <div class="room-grid" id="roomGrid">
          <?php foreach ($rooms as $r):
            $occupied = (int) $r['occupied'];
            $cap = (int) $r['max_capacity'];
            $percent = ($cap > 0) ? min(100, ($occupied / $cap) * 100) : 0;
            $full = $occupied >= $cap;
            ?>
            <div class="room-card room-item" data-room="<?= e(strtolower($r['room_number'])) ?>"
              data-type="<?= e(strtolower($r['room_type'])) ?>">

              <div class="room-icon"><i class="bi bi-door-open"></i></div>

              <div class="room-meta">
                <h3>Room <?= e($r['room_number']) ?></h3>
                <p><?= e($r['room_type']) ?></p>
              </div>

              <div class="room-occupancy-text"><?= $occupied ?>/<?= $cap ?> occupied</div>

              <div class="progress-bar">
                <div class="progress-fill <?= $full ? 'full' : '' ?>" style="width: <?= $percent ?>%"></div>
              </div>

              <div class="room-actions">
                <button type="button" class="btn-view" data-id="<?= (int) $r['room_id'] ?>">View</button>
                <button type="button" class="btn-remove" data-id="<?= (int) $r['room_id'] ?>"
                  data-number="<?= e($r['room_number']) ?>">Remove</button>
              </div>
            </div>
          <?php endforeach; ?>

          <!-- No rooms at all -->
          <div class="dm-empty room-empty" <?= empty($rooms) ? '' : 'hidden' ?>>
            <div class="dm-empty-icon"><i class="bi bi-door-open"></i></div>
            <strong>No rooms yet</strong>
            <p>Add your first room to start assigning residents.</p>
          </div>

          <!-- Search matched nothing (shown by the script) -->
          <div class="dm-empty room-empty" id="noRoomsFound" hidden>
            <div class="dm-empty-icon"><i class="bi bi-search"></i></div>
            <strong>No rooms found</strong>
            <p>No room matches your search. Try a different number or type.</p>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- ADD MODAL (stays open on a validation error: PHP adds .open) -->
  <div class="dm-overlay <?= $addError ? 'open' : '' ?>" id="addModal" role="dialog" aria-modal="true" aria-labelledby="addTitle" aria-hidden="<?= $addError ? 'false' : 'true' ?>">
    <div class="dm-modal">
      <div class="dm-scroll">
        <div class="dm-head">
          <div class="dm-badge"><i class="bi bi-plus-lg"></i></div>
          <div>
            <h3 class="dm-title" id="addTitle">Add Room</h3>
            <p class="dm-sub">Create a new room for residents</p>
          </div>
          <button type="button" class="dm-x" data-dm-close aria-label="Close">&times;</button>
        </div>

        <div class="dm-alert <?= $addError ? 'visible' : '' ?>" role="alert"><?= e($addError) ?></div>

        <form method="POST">
          <input type="hidden" name="action" value="add_room">

          <div class="dm-field">
            <label for="room_number_input">Room Number</label>
            <input name="room_number" id="room_number_input" data-rule="room" maxlength="20" required data-dm-focus
              value="<?= $addError ? e(clean_room($_POST['room_number'] ?? '')) : '' ?>">
            <p class="dm-hint">Letters, numbers, spaces and hyphens only (up to 20 characters).</p>
          </div>

          <div class="dm-field">
            <label for="room_type_select">Room Type</label>
            <select name="room_type" id="room_type_select" class="ui-select">
              <option value="Single" <?= ($addError && ($_POST['room_type'] ?? '') === 'Single') ? 'selected' : '' ?>>Single</option>
              <option value="Shared" <?= ($addError && ($_POST['room_type'] ?? '') === 'Shared') ? 'selected' : '' ?>>Shared</option>
            </select>
          </div>

          <div class="dm-field">
            <label for="capacity_input">Capacity</label>
            <input type="number" name="max_capacity" id="capacity_input" min="1" max="50" required
              value="<?= $addError ? (int) ($_POST['max_capacity'] ?? 1) : '1' ?>">
            <p class="dm-hint">A single room always holds 1 resident.</p>
          </div>

          <div class="dm-actions">
            <button type="button" class="dm-btn is-ghost" data-dm-close>Cancel</button>
            <button type="submit" class="dm-btn is-primary">Save</button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <!-- VIEW MODAL -->
  <div class="dm-overlay" id="viewModal" role="dialog" aria-modal="true" aria-labelledby="view_room_name" aria-hidden="true">
    <div class="dm-modal">
      <div class="dm-scroll">
        <div class="dm-head">
          <div class="dm-badge"><i class="bi bi-door-open"></i></div>
          <div>
            <h3 class="dm-title" id="view_room_name">Room —</h3>
            <p class="dm-sub" id="view_room_type">—</p>
          </div>
          <button type="button" class="dm-x" data-dm-close aria-label="Close">&times;</button>
        </div>

        <div id="residentList"></div>

        <div class="dm-actions">
          <button type="button" class="dm-btn is-primary" data-dm-close>Close</button>
        </div>
      </div>
    </div>
  </div>

  <!-- DELETE MODAL -->
  <div class="dm-overlay" id="deleteModal" role="alertdialog" aria-modal="true" aria-labelledby="deleteTitle" aria-hidden="true">
    <div class="dm-modal">
      <div class="dm-scroll dm-center">
        <div class="dm-badge is-bad"><i class="bi bi-trash"></i></div>
        <h3 class="dm-title" id="deleteTitle">Remove Room</h3>
        <div class="dm-alert" id="deleteErrorBox" role="alert"></div>
        <p class="dm-text" id="delete_room_msg">Are you sure you want to remove this room? This action cannot be undone.</p>
        <input type="hidden" id="delete_room_id" value="">
        <div class="dm-actions">
          <button type="button" class="dm-btn is-ghost" data-dm-close>Cancel</button>
          <button type="button" class="dm-btn is-danger" id="confirmDelete">Yes, Remove</button>
        </div>
      </div>
    </div>
  </div>

  <!-- DONE: shown once after a room is added or removed (PHP adds .open) -->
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

  <script src="/Dormonitory/assets/js/modals.js"></script>
  <script src="/Dormonitory/assets/js/input-rules.js"></script>
  <script src="/Dormonitory/assets/js/dm-select.js"></script>
  <script src="/Dormonitory/assets/js/sidebar-navbar.js"></script>
  <script>
    const $ = (id) => document.getElementById(id);

    /* ---------- Search ---------- */
    const noRoomsFound = $('noRoomsFound');
    const totalRooms = document.querySelectorAll('.room-item').length;

    $('roomSearch').addEventListener('input', function () {
      const value = this.value.toLowerCase().trim();
      let visible = 0;
      document.querySelectorAll('.room-item').forEach((room) => {
        const match = room.dataset.room.includes(value) || room.dataset.type.includes(value);
        room.style.display = match ? 'flex' : 'none';
        if (match) visible++;
      });
      // Only show "no match" when rooms exist (the "no rooms yet" state covers the empty case)
      noRoomsFound.hidden = !(totalRooms > 0 && visible === 0);
    });

    /* ---------- Card buttons ---------- */
    $('roomGrid').addEventListener('click', (e) => {
      const view = e.target.closest('.btn-view');
      const remove = e.target.closest('.btn-remove');
      if (view) viewRoom(view.dataset.id);
      if (remove) openDeleteModal(remove.dataset.id, remove.dataset.number);
    });

    /* ---------- Delete ---------- */
    const errBox = $('deleteErrorBox');
    function openDeleteModal(roomId, roomNumber) {
      $('delete_room_id').value = roomId;
      $('delete_room_msg').textContent = `Are you sure you want to remove Room ${roomNumber}? This action cannot be undone.`;
      errBox.classList.remove('visible');
      errBox.textContent = '';
      DM.open('deleteModal');
    }

    $('confirmDelete').addEventListener('click', () => {
      const btn = $('confirmDelete');
      const formData = new FormData();
      formData.append('action', 'delete_room');
      formData.append('room_id', $('delete_room_id').value);
      btn.disabled = true;

      fetch(window.location.pathname, { method: 'POST', body: formData })
        .then((res) => res.json())
        .then((data) => {
          if (data.error) {
            // Show the reason inside the dialog and keep it open
            errBox.textContent = data.error;
            errBox.classList.add('visible');
          } else {
            // The reloaded page shows the "Room Removed" success dialog
            DM.close('deleteModal');
            window.location.reload();
          }
        })
        .catch(() => {
          errBox.textContent = 'Something went wrong. Please try again.';
          errBox.classList.add('visible');
        })
        .finally(() => { btn.disabled = false; });
    });

    /* ---------- Add: single rooms hold exactly one resident ---------- */
    function handleRoomTypeChange(select) {
      const capacityInput = $('capacity_input');
      if (select.value === 'Single') {
        capacityInput.value = 1;
        capacityInput.readOnly = true;
      } else {
        capacityInput.readOnly = false;
        if (Number(capacityInput.value) <= 1) capacityInput.value = 2;
      }
    }
    // The dropdown fires a normal "change" event on the real select
    $('room_type_select').addEventListener('change', (e) => handleRoomTypeChange(e.target));
    handleRoomTypeChange($('room_type_select'));

    /* ---------- View room ---------- */
    function viewRoom(id) {
      fetch('?ajax_view=1&id=' + encodeURIComponent(id))
        .then((res) => res.json())
        .then((data) => {
          if (data.error) {
            alert(data.error);
            return;
          }

          $('view_room_name').textContent = 'Room ' + data.room.room_number;
          $('view_room_type').textContent = data.room.room_type;

          const box = $('residentList');
          box.replaceChildren();

          if (!data.residents.length) {
            box.innerHTML = '<div class="dm-empty is-compact"><div class="dm-empty-icon"><i class="bi bi-person-x"></i></div><strong>No residents</strong><p>Nobody is assigned to this room yet.</p></div>';
          } else {
            const ul = document.createElement('ul');
            ul.className = 'dm-list';
            data.residents.forEach((r) => {
              const li = document.createElement('li');
              const av = document.createElement('div');
              av.className = 'dm-avatar';
              av.innerHTML = '<i class="bi bi-person-fill"></i>';
              const name = document.createElement('span');
              name.textContent = r.first_name + ' ' + r.last_name; // textContent: names can never inject HTML
              li.append(av, name);
              ul.appendChild(li);
            });
            box.appendChild(ul);
          }

          DM.open('viewModal');
        })
        .catch(() => alert('Failed to load room data.'));
    }
  </script>
</body>

</html>