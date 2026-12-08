<?php
require_once '../config/session.php';
require_resident();
include('../config/db.php');
require_once '../config/schema.php';
require_once '../config/format.php';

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
    // Same tidy-up + rules as sign-up (config/format.php)
    $newFirstName = clean_name($_POST['first_name'] ?? '');
    $newLastName = clean_name($_POST['last_name'] ?? '');
    $newContact = clean_phone($_POST['contact_number'] ?? '');
    $formFirst = $newFirstName;
    $formLast = $newLastName;
    $formContact = $newContact;

    $formError = name_error($newFirstName, 'First name')
        ?? name_error($newLastName, 'Last name')
        ?? phone_error($newContact)
        ?? '';

    if ($formError === '') {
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
                        <input type="text" id="input-first-name" data-rule="name" maxlength="50" autocomplete="given-name"
                            value="<?= htmlspecialchars($formFirst) ?>" required data-dm-focus>
                    </div>
                    <div class="dm-field">
                        <label for="input-last-name">Last Name</label>
                        <input type="text" id="input-last-name" data-rule="name" maxlength="50" autocomplete="family-name"
                            value="<?= htmlspecialchars($formLast) ?>" required>
                        <p class="dm-hint">Letters only (spaces, apostrophes, periods and hyphens allowed). Up to 4 words and 50 characters each.</p>
                    </div>
                    <div class="dm-field">
                        <label for="input-contact">Contact Number</label>
                        <input type="tel" id="input-contact" data-rule="phone" maxlength="11" inputmode="numeric" placeholder="09XXXXXXXXX"
                            autocomplete="tel" value="<?= htmlspecialchars($formContact) ?>" required>
                        <p class="dm-hint">11 digits starting with 09.</p>
                    </div>
                    <div class="dm-actions">
                        <button type="button" class="dm-btn is-ghost" data-dm-close>Cancel</button>
                        <button type="submit" class="dm-btn is-primary">Save Changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- CONFIRM CHANGES (the title already asks the question, so the icon is a save icon instead of a second "?") -->
    <div class="dm-overlay" id="confirmModal" role="alertdialog" aria-modal="true" aria-labelledby="confirmTitle" aria-hidden="true">
        <div class="dm-modal">
            <div class="dm-scroll dm-center">
                <div class="dm-badge"><i class="bi bi-floppy"></i></div>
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
    <script src="/Dormonitory/assets/js/input-rules.js"></script>
    <script src="/Dormonitory/assets/js/sidebar-navbar.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const first = document.getElementById('input-first-name');
            const last = document.getElementById('input-last-name');
            const contact = document.getElementById('input-contact');
            const errorBox = document.getElementById('editError');

            // Drop ?success=1 so a refresh does not show the "saved" dialog again
            if (location.search.includes('success=')) history.replaceState(null, '', location.pathname);

            document.getElementById('open-edit-modal').addEventListener('click', () => {
                errorBox.classList.remove('visible');
                DM.open('editModal');
            });

            // Step 1: validate (same rules as the server), then ask for confirmation
            document.getElementById('profile-edit-form').addEventListener('submit', (e) => {
                e.preventDefault();
                const f = DMRules.formatName(first.value);
                const l = DMRules.formatName(last.value);
                const c = DMRules.cleanPhone(contact.value);
                first.value = f;
                last.value = l;
                contact.value = c;

                let msg = DMRules.nameError(f, 'First name') || DMRules.nameError(l, 'Last name');
                if (!msg && !c) msg = 'Contact number is required.';
                else if (!msg && !/^09\d{9}$/.test(c)) msg = 'Enter a valid 11-digit contact number starting with 09.';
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