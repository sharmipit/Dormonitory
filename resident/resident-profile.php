<?php
require_once '../config/session.php';
require_resident();
include('../config/db.php');
require_once '../config/schema.php';

$search_id = (int) $_SESSION['id'];
$firstName = $lastName = $email = $contact = $roomNumber = "";
$formError = '';
$saved = isset($_GET['success']);

try {
    $stmt = $pdo->prepare("
        SELECT r.first_name, r.last_name, r.email, r.contact_number, ro.room_number
        FROM resident r
        LEFT JOIN room ro ON ro.room_id = r.room_id
        WHERE r.resident_id = :id");
    $stmt->execute(['id' => $search_id]);
    $resData = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($resData) {
        $firstName = $resData['first_name'];
        $lastName = $resData['last_name'];
        $email = $resData['email'];
        $contact = (string) ($resData['contact_number'] ?? '');
        $roomNumber = (string) ($resData['room_number'] ?? '');
    }
} catch (PDOException $e) {
    error_log($e->getMessage());
}

// Google account picture, or the faceless default avatar when there is none
$avatar = profile_picture_for($pdo, 'resident', $search_id);

// What the edit form shows (saved values, or what was typed when validation failed)
$formFirst = $firstName;
$formLast = $lastName;
$formContact = $contact;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    $newFirstName = trim((string) ($_POST['first_name'] ?? ''));
    $newLastName = trim((string) ($_POST['last_name'] ?? ''));
    $newContact = trim((string) ($_POST['contact_number'] ?? ''));
    $formFirst = $newFirstName;
    $formLast = $newLastName;
    $formContact = $newContact;

    $namePattern = '/^[\p{L}\p{M}][\p{L}\p{M}\s.\'-]*$/u';
    if ($newFirstName === '' || $newLastName === '' || $newContact === '') {
        $formError = 'Please fill in all fields.';
    } elseif (!preg_match($namePattern, $newFirstName) || !preg_match($namePattern, $newLastName)) {
        $formError = 'Names can only contain letters, spaces, apostrophes, periods and hyphens.';
    } elseif (mb_strlen($newFirstName) > 100 || mb_strlen($newLastName) > 100) {
        $formError = 'Names must be 100 characters or fewer.';
    } elseif (!preg_match('/^09\d{9}$/', $newContact)) {
        $formError = 'Enter an 11-digit contact number starting with 09.';
    } else {
        try {
            $dup = $pdo->prepare("SELECT COUNT(*) FROM resident WHERE contact_number = ? AND resident_id != ?");
            $dup->execute([$newContact, $search_id]);
            if ((int) $dup->fetchColumn() > 0) {
                $formError = 'That contact number is already in use by another resident.';
            } else {
                $stmt = $pdo->prepare("UPDATE resident SET first_name = :fname, last_name = :lname, contact_number = :contact WHERE resident_id = :id");
                $stmt->execute(['fname' => $newFirstName, 'lname' => $newLastName, 'contact' => $newContact, 'id' => $search_id]);

                $_SESSION['firstname'] = $newFirstName;
                header("Location: resident-profile.php?success=1");
                exit();
            }
        } catch (PDOException $e) {
            error_log($e->getMessage());
            $formError = $e->getCode() === '23000'
                ? 'That contact number is already in use by another resident.'
                : 'Something went wrong while saving. Please try again.';
        }
    }
}

$roomLabel = $roomNumber !== '' ? 'ROOM ' . $roomNumber : 'NO ROOM ASSIGNED';
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile | Dormonitory</title>
    <link rel="icon" type="image/png" href="/Dormonitory/assets/img/favicon.ico">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="/Dormonitory/assets/css/sidebar-navbar-styles.css" />
    <link rel="stylesheet" href="/Dormonitory/assets/css/components.css" />
    <link rel="stylesheet" href="/Dormonitory/assets/css/resident/resident-profile.css" />
</head>

<body>

    <div id="sidebar-navbar"></div>

    <!-- Same .layout > .main frame as every other page, so the scrollbar sits inside the page -->
    <div class="layout">
        <div class="main">
            <div class="profile-container">
                <div class="profile-card">
                    <div class="profile-cover"></div>
                    <div class="profile-content">
                        <div class="profile-avatar-wrapper">
                            <img src="<?= htmlspecialchars($avatar, ENT_QUOTES, 'UTF-8') ?>" alt="Avatar"
                                class="profile-avatar-big" referrerpolicy="no-referrer"
                                onerror="this.onerror=null;this.src='<?= DEFAULT_AVATAR ?>'">
                        </div>

                        <div class="profile-info-header">
                            <h2><?php echo htmlspecialchars($firstName . " " . $lastName); ?></h2>
                            <span class="status-badge">RESIDENT • <?php echo htmlspecialchars($roomLabel); ?></span>
                        </div>

                        <div class="info-grid">
                            <div class="info-group">
                                <label><i class="bi bi-person"></i> First Name</label>
                                <p><?php echo htmlspecialchars($firstName ?: '—'); ?></p>
                            </div>
                            <div class="info-group">
                                <label><i class="bi bi-person"></i> Last Name</label>
                                <p><?php echo htmlspecialchars($lastName ?: '—'); ?></p>
                            </div>
                            <div class="info-group">
                                <label><i class="bi bi-telephone"></i> Contact</label>
                                <p><?php echo htmlspecialchars($contact !== '' ? $contact : '—'); ?></p>
                            </div>
                            <div class="info-group">
                                <label><i class="bi bi-envelope"></i> Email</label>
                                <p><?php echo htmlspecialchars($email ?: '—'); ?></p>
                            </div>
                        </div>

                        <div class="profile-actions">
                            <button type="button" class="edit-btn" id="open-edit-modal">
                                <i class="bi bi-pencil-square"></i> Edit Profile
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- EDIT PROFILE -->
    <div class="dm-overlay <?= $formError ? 'open' : '' ?>" id="editModal" role="dialog" aria-modal="true" aria-labelledby="editTitle" aria-hidden="<?= $formError ? 'false' : 'true' ?>">
        <div class="dm-modal">
            <div class="dm-scroll">
                <div class="dm-head">
                    <div class="dm-badge"><i class="bi bi-person-gear"></i></div>
                    <div>
                        <h3 class="dm-title" id="editTitle">Edit Profile</h3>
                        <p class="dm-sub">Update your details below</p>
                    </div>
                    <button type="button" class="dm-x" data-dm-close aria-label="Close">&times;</button>
                </div>

                <div class="dm-alert <?= $formError ? 'visible' : '' ?>" id="editError" role="alert"><?= htmlspecialchars($formError) ?></div>

                <form id="profile-edit-form" novalidate>
                    <div class="dm-field">
                        <label for="input-first-name">First Name</label>
                        <input type="text" id="input-first-name" maxlength="100" autocomplete="given-name"
                            value="<?= htmlspecialchars($formFirst) ?>" required data-dm-focus>
                    </div>
                    <div class="dm-field">
                        <label for="input-last-name">Last Name</label>
                        <input type="text" id="input-last-name" maxlength="100" autocomplete="family-name"
                            value="<?= htmlspecialchars($formLast) ?>" required>
                    </div>
                    <div class="dm-field">
                        <label for="input-contact">Contact Number</label>
                        <input type="tel" id="input-contact" maxlength="11" inputmode="numeric" placeholder="09XXXXXXXXX"
                            autocomplete="tel" value="<?= htmlspecialchars($formContact) ?>" required>
                    </div>
                    <div class="dm-actions">
                        <button type="button" class="dm-btn is-ghost" data-dm-close>Cancel</button>
                        <button type="submit" class="dm-btn is-primary">Save Changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- CONFIRM CHANGES -->
    <div class="dm-overlay" id="confirmModal" role="alertdialog" aria-modal="true" aria-labelledby="confirmTitle" aria-hidden="true">
        <div class="dm-modal">
            <div class="dm-scroll dm-center">
                <div class="dm-badge"><i class="bi bi-question-lg"></i></div>
                <h3 class="dm-title" id="confirmTitle">Save Changes?</h3>
                <p class="dm-text">Are you sure you want to update your profile details?</p>
                <form method="POST" action="">
                    <input type="hidden" name="first_name" id="hidden-first-name">
                    <input type="hidden" name="last_name" id="hidden-last-name">
                    <input type="hidden" name="contact_number" id="hidden-contact">
                    <div class="dm-actions">
                        <button type="button" class="dm-btn is-ghost" id="back-to-edit">Go Back</button>
                        <button type="submit" name="update_profile" class="dm-btn is-primary">Confirm</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- SAVED -->
    <div class="dm-overlay <?= $saved ? 'open' : '' ?>" id="savedModal" role="alertdialog" aria-modal="true" aria-labelledby="savedTitle" aria-hidden="<?= $saved ? 'false' : 'true' ?>">
        <div class="dm-modal">
            <div class="dm-scroll dm-center">
                <div class="dm-badge is-ok"><i class="bi bi-check-circle-fill"></i></div>
                <h3 class="dm-title" id="savedTitle">Profile Updated</h3>
                <p class="dm-text">Your profile details have been saved.</p>
                <div class="dm-actions">
                    <button type="button" class="dm-btn is-primary" data-dm-close>Close</button>
                </div>
            </div>
        </div>
    </div>

    <script src="/Dormonitory/assets/js/modals.js"></script>
    <script src="/Dormonitory/assets/js/sidebar-navbar.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const first = document.getElementById('input-first-name');
            const last = document.getElementById('input-last-name');
            const contact = document.getElementById('input-contact');
            const errorBox = document.getElementById('editError');
            const namePattern = /^[\p{L}\p{M}][\p{L}\p{M}\s.'-]*$/u;

            // Drop ?success=1 so a refresh does not show the "saved" dialog again
            if (location.search.includes('success=')) history.replaceState(null, '', location.pathname);

            // Contact number: digits only
            contact.addEventListener('input', () => { contact.value = contact.value.replace(/\D/g, ''); });

            document.getElementById('open-edit-modal').addEventListener('click', () => {
                errorBox.classList.remove('visible');
                DM.open('editModal');
            });

            // Step 1: validate, then ask for confirmation
            document.getElementById('profile-edit-form').addEventListener('submit', (e) => {
                e.preventDefault();
                const f = first.value.trim();
                const l = last.value.trim();
                const c = contact.value.trim();
                let msg = '';
                if (!f || !l || !c) msg = 'Please fill in all fields.';
                else if (!namePattern.test(f) || !namePattern.test(l)) msg = 'Names can only contain letters, spaces, apostrophes, periods and hyphens.';
                else if (!/^09\d{9}$/.test(c)) msg = 'Enter an 11-digit contact number starting with 09.';
                if (msg) {
                    errorBox.textContent = msg;
                    errorBox.classList.add('visible');
                    return;
                }
                errorBox.classList.remove('visible');
                document.getElementById('hidden-first-name').value = f;
                document.getElementById('hidden-last-name').value = l;
                document.getElementById('hidden-contact').value = c;
                DM.close('editModal');
                DM.open('confirmModal');
            });

            // Step 2: back to the form, or submit for real
            document.getElementById('back-to-edit').addEventListener('click', () => {
                DM.close('confirmModal');
                DM.open('editModal');
            });
        });
    </script>
</body>

</html>