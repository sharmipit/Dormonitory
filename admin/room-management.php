<?php
ini_set('display_errors', 0);
error_reporting(E_ALL);
require_once '../config/db.php';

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

    $resStmt = $pdo->prepare("SELECT first_name, last_name FROM resident WHERE room_id = ?");
    $resStmt->execute([$roomId]);

    echo json_encode(['room' => $room, 'residents' => $resStmt->fetchAll(PDO::FETCH_ASSOC)]);
  } catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Server error']);
    error_log($e->getMessage());
  }
  exit;
}

/* =========================
   ADD ROOM
========================= */
$addError = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add_room') {
  $room_number = trim($_POST['room_number']);
  $room_type = trim($_POST['room_type']);
  $capacity = (int) $_POST['max_capacity'];

  try {
    $check = $pdo->prepare("SELECT COUNT(*) FROM room WHERE room_number = ?");
    $check->execute([$room_number]);

    if ($check->fetchColumn() > 0) {
      $addError = "Room already exists.";
    } else {
      $pdo->prepare("INSERT INTO room (room_number, room_type, max_capacity) VALUES (?, ?, ?)")
        ->execute([$room_number, $room_type, $capacity]);
      header("Location: " . $_SERVER['PHP_SELF']);
      exit;
    }
  } catch (PDOException $e) {
    $addError = "Database error.";
    error_log($e->getMessage());
  }
}

/* =========================
   DELETE ROOM
========================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_room') {
  ob_clean();
  header('Content-Type: application/json');
  try {
    $id = (int) $_POST['room_id'];
    $resCheck = $pdo->prepare("SELECT COUNT(*) FROM resident WHERE room_id = ?");
    $resCheck->execute([$id]);

    if ((int) $resCheck->fetchColumn() > 0) {
      echo json_encode(['error' => 'Cannot remove this room while residents are still assigned. Please reassign them first.']);
    } else {
      $pdo->prepare("DELETE FROM room WHERE room_id = ?")->execute([$id]);
      echo json_encode(['success' => true]);
    }
  } catch (Throwable $e) {
    error_log($e->getMessage());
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
?>

<!doctype html>
<html lang="en">

<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Room Management | Dormonitory</title>

  <link rel="icon" type="image/png" href="/Dormonitory/assets/img/favicon.ico">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" />
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;800&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="/Dormonitory/assets/css/sidebar-navbar-styles.css" />
  <link rel="stylesheet" href="/Dormonitory/assets/css/admin/room-management.css" />
</head>

<body>
  <!-- Sidebar and navbar injected here via JS -->
  <div id="sidebar-navbar"></div>
  <script src="/Dormonitory/assets/js/sidebar-navbar.js"></script>

  <div class="layout">
    <div class="main">

      <button class="add-res-btn" onclick="openModal('addModal')" style="margin-bottom: 20px;">
        <i class="bi bi-plus-lg"></i> Add Room
      </button>

      <!-- SEARCH BAR -->
      <div class="ann-wrap">
        <div class="ann-topbar">
          <div class="search">
            <i class="bi bi-search"></i>
            <input type="text" id="roomSearch" placeholder="Search room number or type..." />
          </div>
        </div>

        <!-- ROOMS GRID -->
        <div class="room-grid" id="roomGrid">

          <div id="noRoomsFound"
            style="grid-column: 1 / -1; text-align:center; padding:50px 20px; color:#9e9a9a; display:none;">
            No rooms found.
          </div>

          <?php if (empty($rooms)): ?>
            <div style="grid-column: 1 / -1; text-align:center; padding:50px 20px; color:#9e9a9a;">
              No rooms available yet.
            </div>
          <?php else: ?>

            <?php foreach ($rooms as $r):
              $occupied = $r['occupied'];
              $cap = $r['max_capacity'];
              $percent = ($cap > 0) ? ($occupied / $cap) * 100 : 0;
              $full = $occupied >= $cap;
              ?>

              <div class="room-card room-item" data-room="<?php echo strtolower($r['room_number']); ?>"
                data-type="<?php echo strtolower($r['room_type']); ?>">

                <div class="room-icon">
                  <i class="bi bi-door-open"></i>
                </div>

                <div class="room-meta">
                  <h3>Room <?php echo htmlspecialchars($r['room_number']); ?></h3>
                  <p><?php echo htmlspecialchars($r['room_type']); ?></p>
                </div>

                <div class="room-occupancy-text">
                  <?php echo $occupied; ?>/<?php echo $cap; ?> occupied
                </div>

                <div class="progress-bar">
                  <div class="progress-fill <?php echo $full ? 'full' : ''; ?>" style="width: <?php echo $percent; ?>%">
                  </div>
                </div>

                <div class="room-actions">
                  <button class="btn-view" onclick="viewRoom(<?php echo $r['room_id']; ?>)">
                    View
                  </button>

                  <button class="btn-remove"
                    onclick="openDeleteModal(<?= $r['room_id'] ?>, '<?= htmlspecialchars($r['room_number']) ?>')">
                    Remove
                  </button>
                </div>

              </div>

            <?php endforeach; ?>

          <?php endif; ?>

        </div>
      </div>
    </div>

    <!-- ADD MODAL -->
    <div class="modal-overlay" id="addModal">
      <div class="modal-box">
        <h2><i class="bi bi-plus-lg" style="color:var(--accent);margin-right:8px;"></i>Add Room</h2>

        <?php if ($addError): ?>
          <div style="font-size:0.82rem; color:#dc2626; background:#fff5f5; border:1px solid #fecaca;
                  border-radius:8px; padding:8px 12px; margin-bottom:4px;">
            <?= htmlspecialchars($addError) ?>
          </div>
        <?php endif; ?>

        <form method="POST">
          <input type="hidden" name="action" value="add_room">

          <label>Room Number</label>
          <input name="room_number" required value="<?= $addError ? htmlspecialchars($_POST['room_number']) : '' ?>">

          <label>Room Type</label>
          <select name="room_type" id="room_type_select" onchange="handleRoomTypeChange(this)">
            <option value="Single" <?= ($addError && ($_POST['room_type'] ?? '') === 'Single') ? 'selected' : '' ?>>Single
            </option>
            <option value="Shared" <?= ($addError && ($_POST['room_type'] ?? '') === 'Shared') ? 'selected' : '' ?>>Shared
            </option>
          </select>

          <label>Capacity</label>
          <input type="number" name="max_capacity" id="capacity_input" min="1" required
            value="<?= $addError ? (int) $_POST['max_capacity'] : '1' ?>">

          <div class="modal-actions">
            <button type="button" class="btn-cancel" onclick="closeModal('addModal')">Cancel</button>
            <button class="btn-save">Save</button>
          </div>
        </form>
      </div>
    </div>

    <!-- VIEW MODAL -->
    <div class="modal-overlay" id="viewModal">
      <div class="modal-box">
        <h2>
          <i class="bi bi-door-open" style="color:var(--accent);margin-right:8px;"></i>
          Room Residents
        </h2>

        <!-- Header -->
        <div class="view-header">
          <div class="view-avatar">
            <i class="bi bi-house-door"></i>
          </div>
          <div class="view-title">
            <strong id="view_room_name">Room —</strong>
            <small id="view_room_type">—</small>
          </div>
        </div>

        <!-- TABLE -->
        <table class="modal-table">
          <thead>
            <tr>
              <th>Resident Name</th>
            </tr>
          </thead>
          <tbody id="residentTableBody">
            <tr>
              <td style="text-align:center; color:#9e9a9a;">No residents</td>
            </tr>
          </tbody>
        </table>

        <div class="modal-actions">
          <button class="btn-cancel" onclick="closeModal('viewModal')">Close</button>
        </div>
      </div>
    </div>

    <!-- DELETE MODAL -->
    <div class="modal-overlay" id="deleteModal">
      <div class="confirm-box">
        <div class="confirm-icon" style="font-size:2.4rem; color:#dc2626; margin-bottom:12px;">
          <i class="bi bi-trash"></i>
        </div>
        <h2 style="font-size:1.1rem; font-weight:700; margin-bottom:8px; color:var(--text-primary);">Remove Room</h2>

        <!-- Error message (shown dynamically) -->
        <div id="deleteErrorBox" style="display:none; font-size:0.82rem; color:#dc2626; background:#fff5f5;
          border:1px solid #fecaca; border-radius:8px; padding:8px 12px; margin-bottom:12px;"></div>

        <p id="delete_room_msg" style="font-size:0.88rem; color:var(--text-secondary); margin-bottom:22px;">
          Are you sure you want to remove this room? This action cannot be undone.
        </p>

        <input type="hidden" id="delete_room_id" value="">

        <div class="modal-actions" style="justify-content:center;">
          <button type="button" class="btn-cancel" onclick="closeModal('deleteModal')">Cancel</button>
          <button type="button" class="btn-delete-confirm" onclick="submitDeleteRoom()">Yes, Remove</button>
        </div>
      </div>
    </div>

    <script>
      /* =========================
             SEARCH FUNCTION
          ========================= */
      const searchInput = document.getElementById('roomSearch');
      const noRoomsFound = document.getElementById('noRoomsFound');

      searchInput.addEventListener('input', function () {
        const value = this.value.toLowerCase().trim();
        const rooms = document.querySelectorAll('.room-item');

        let visibleCount = 0;

        rooms.forEach(room => {
          const roomNumber = room.dataset.room;
          const roomType = room.dataset.type;

          const match =
            roomNumber.includes(value) ||
            roomType.includes(value);

          room.style.display = match ? "flex" : "none";

          if (match) visibleCount++;
        });

        // show / hide fallback text
        noRoomsFound.style.display = visibleCount === 0 ? "block" : "none";
      });


      function openModal(id) {
        document.getElementById(id).classList.add('active');
      }

      function closeModal(id) {
        document.getElementById(id).classList.remove('active');
      }

      function openDeleteModal(roomId, roomNumber) {
        document.getElementById('delete_room_id').value = roomId;
        document.getElementById('delete_room_msg').textContent =
          `Are you sure you want to remove Room ${roomNumber}? This action cannot be undone.`;

        // Clear any previous error
        const errBox = document.getElementById('deleteErrorBox');
        errBox.style.display = 'none';
        errBox.textContent = '';

        openModal('deleteModal');
      }

      function submitDeleteRoom() {
        const roomId = document.getElementById('delete_room_id').value;
        const errBox = document.getElementById('deleteErrorBox');

        const formData = new FormData();
        formData.append('action', 'delete_room');
        formData.append('room_id', roomId);

        fetch(window.location.pathname, { method: 'POST', body: formData })
          .then(res => res.json())
          .then(data => {
            if (data.error) {
              // Show error inside modal — stay open
              errBox.textContent = data.error;
              errBox.style.display = 'block';
            } else {
              // Success — close modal and reload
              closeModal('deleteModal');
              window.location.reload();
            }
          })
          .catch(() => {
            errBox.textContent = 'Something went wrong. Please try again.';
            errBox.style.display = 'block';
          });
      }

      function handleRoomTypeChange(select) {
        const capacityInput = document.getElementById('capacity_input');
        if (select.value === 'Single') {
          capacityInput.value = 1;
          capacityInput.readOnly = true;
          capacityInput.style.background = '#f9fafb';
          capacityInput.style.cursor = 'not-allowed';
        } else {
          capacityInput.readOnly = false;
          capacityInput.style.background = '';
          capacityInput.style.cursor = '';
          if (capacityInput.value <= 1) capacityInput.value = 2;
        }
      }

      function viewRoom(id) {
        fetch("?ajax_view=1&id=" + encodeURIComponent(id))
          .then(res => res.json())
          .then(data => {
            if (data.error) {
              alert(data.error);
              return;
            }

            document.getElementById('view_room_name').textContent = "Room " + data.room.room_number;
            document.getElementById('view_room_type').textContent = data.room.room_type;

            const tbody = document.getElementById('residentTableBody');

            if (!data.residents.length) {
              tbody.innerHTML = `<tr><td style="text-align:center; color:#9e9a9a;">No residents</td></tr>`;
            } else {
              tbody.innerHTML = data.residents
                .map(r => `<tr><td>${r.first_name} ${r.last_name}</td></tr>`)
                .join('');
            }

            openModal('viewModal');
          })
          .catch(() => {
            alert("Failed to load room data.");
          });
      }

      // Auto-open modals on server-side error
      <?php if ($addError): ?>
        openModal('addModal');
      <?php endif; ?>

      // Init capacity field on page load
      handleRoomTypeChange(document.getElementById('room_type_select'));
    </script>
</body>

</html>