<?php
require_once '../config/session.php';
require_admin();
include('../config/db.php');
require_once '../config/schema.php';

$search_id = $_SESSION['admin_id'];
$firstName = $lastName = $email = "";
$formError = '';
$saved = isset($_GET['success']);

try {
    $stmt = $pdo->prepare("SELECT first_name, last_name, email FROM admin WHERE admin_id = :id");
    $stmt->execute(['id' => $search_id]);
    $adminData = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($adminData) {
        $firstName = $adminData['first_name'];
        $lastName = $adminData['last_name'];
        $email = $adminData['email'];
    }
} catch (PDOException $e) {
    error_log("Database Error: " . $e->getMessage());
}

// Google account picture, or the faceless default avatar when there is none
$avatar = profile_picture_for($pdo, 'admin', (int) $search_id);

// What the edit form shows (the saved values, or what was typed when validation failed)
$formFirst = $firstName;
$formLast = $lastName;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    $newFirstName = trim((string) ($_POST['first_name'] ?? ''));
    $newLastName = trim((string) ($_POST['last_name'] ?? ''));
    $formFirst = $newFirstName;
    $formLast = $newLastName;

    $namePattern = '/^[\p{L}\p{M}][\p{L}\p{M}\s.\'-]*$/u';
    if ($newFirstName === '' || $newLastName === '') {
        $formError = 'First and last name are required.';
    } elseif (!preg_match($namePattern, $newFirstName) || !preg_match($namePattern, $newLastName)) {
        $formError = 'Names can only contain letters, spaces, apostrophes, periods and hyphens.';
    } elseif (mb_strlen($newFirstName) > 100 || mb_strlen($newLastName) > 100) {
        $formError = 'Names must be 100 characters or fewer.';
    } else {
        try {
            $stmt = $pdo->prepare("UPDATE admin SET first_name = :fname, last_name = :lname WHERE admin_id = :id");
            $stmt->execute(['fname' => $newFirstName, 'lname' => $newLastName, 'id' => $search_id]);

            $_SESSION['firstname'] = $newFirstName;
            header("Location: admin-profile.php?success=1");
            exit();
        } catch (PDOException $e) {
            error_log("Update Error: " . $e->getMessage());
            $formError = 'Something went wrong while saving. Please try again.';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Profile | Dormonitory</title>
    <link rel="icon" type="image/png" href="/Dormonitory/assets/img/favicon.ico">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="/Dormonitory/assets/css/sidebar-navbar-styles.css" />
    <link rel="stylesheet" href="/Dormonitory/assets/css/components.css" />
    <link rel="stylesheet" href="/Dormonitory/assets/css/admin/admin-profile.css" />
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
                            <img src="<?= htmlspecialchars($avatar, ENT_QUOTES, 'UTF-8') ?>" alt="Admin Avatar"
                                class="profile-avatar-big" referrerpolicy="no-referrer"
                                onerror="this.onerror=null;this.src='<?= DEFAULT_AVATAR ?>'">
                        </div>

                        <div class="profile-info-header">
                            <h2><?php echo htmlspecialchars($firstName . " " . $lastName); ?></h2>
                            <span class="status-badge">SYSTEM ADMINISTRATOR</span>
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
                            <div class="info-group full-width">
                                <label><i class="bi bi-envelope"></i> Email Address</label>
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
                        <p class="dm-sub">Update your name details below</p>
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
                        <label for="input-email">Email Address</label>
                        <input type="email" id="input-email" value="<?= htmlspecialchars($email) ?>" readonly>
                        <p class="dm-hint">Your email address cannot be changed.</p>
                    </div>

                    <div class="dm-actions">
                        <button type="button" class="dm-btn is-ghost" data-dm-close>Cancel</button>
                        <button type="submit" class="dm-btn is-primary">Update</button>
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
                <p class="dm-text">Are you sure you want to update your profile information?</p>
                <form method="POST" action="">
                    <input type="hidden" name="first_name" id="hidden-first-name">
                    <input type="hidden" name="last_name" id="hidden-last-name">
                    <div class="dm-actions">
                        <button type="button" class="dm-btn is-ghost" id="back-to-edit">Go Back</button>
                        <button type="submit" name="update_profile" class="dm-btn is-primary">Yes, Save</button>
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
                <p class="dm-text">Your profile information has been saved.</p>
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
            const errorBox = document.getElementById('editError');
            const namePattern = /^[\p{L}\p{M}][\p{L}\p{M}\s.'-]*$/u;

            // Drop ?success=1 so a refresh does not show the "saved" dialog again
            if (location.search.includes('success=')) history.replaceState(null, '', location.pathname);

            document.getElementById('open-edit-modal').addEventListener('click', () => {
                errorBox.classList.remove('visible');
                DM.open('editModal');
            });

            // Step 1: validate, then ask for confirmation
            document.getElementById('profile-edit-form').addEventListener('submit', (e) => {
                e.preventDefault();
                const f = first.value.trim();
                const l = last.value.trim();
                let msg = '';
                if (!f || !l) msg = 'First and last name are required.';
                else if (!namePattern.test(f) || !namePattern.test(l)) msg = 'Names can only contain letters, spaces, apostrophes, periods and hyphens.';
                if (msg) {
                    errorBox.textContent = msg;
                    errorBox.classList.add('visible');
                    return;
                }
                errorBox.classList.remove('visible');
                document.getElementById('hidden-first-name').value = f;
                document.getElementById('hidden-last-name').value = l;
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