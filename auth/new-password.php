<?php
session_start();
require __DIR__ . '/../config/db.php';

/** Forget everything about the reset flow. */
function clear_reset_session(): void
{
    unset(
        $_SESSION['reset_email'], $_SESSION['reset_table'], $_SESSION['reset_expires'],
        $_SESSION['reset_attempts'], $_SESSION['reset_verified'], $_SESSION['reset_last_sent']
    );
}

// Block access unless the code was verified, is still inside its time window, and the table is valid
$table = $_SESSION['reset_table'] ?? null;
if (
    empty($_SESSION['reset_verified']) ||
    empty($_SESSION['reset_email']) ||
    !in_array($table, ['resident', 'admin'], true)
) {
    header('Location: forgot-password.php');
    exit;
}
if (time() > (int) ($_SESSION['reset_expires'] ?? 0)) {
    clear_reset_session();
    $_SESSION['error'] = 'Your reset session expired. Please request a new code.';
    header('Location: forgot-password.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $new_password = (string) ($_POST['new_password'] ?? '');
    $confirm = (string) ($_POST['confirm_password'] ?? '');

    // The browser checks these too, but the server must never trust the browser
    if (strlen($new_password) < 8) {
        $_SESSION['error'] = 'Password must be at least 8 characters.';
        header('Location: new-password.php');
        exit;
    }
    if (strlen($new_password) > 72) {
        $_SESSION['error'] = 'Password must be 72 characters or fewer.';
        header('Location: new-password.php');
        exit;
    }
    if ($new_password !== $confirm) {
        $_SESSION['error'] = 'Passwords do not match.';
        header('Location: new-password.php');
        exit;
    }

    try {
        $stmt = $pdo->prepare("UPDATE {$table} SET pass = ?, reset_code = NULL WHERE email = ?");
        $stmt->execute([password_hash($new_password, PASSWORD_DEFAULT), $_SESSION['reset_email']]);
    } catch (PDOException $e) {
        error_log('New password DB error: ' . $e->getMessage());
        $_SESSION['error'] = 'Something went wrong while saving your password. Please try again.';
        header('Location: new-password.php');
        exit;
    }

    // Send the user to the login page of the portal they reset (and show the success message there)
    $loginPage = $table === 'admin' ? 'login-management-access.php' : 'login-resident-portal.php';

    clear_reset_session();
    session_regenerate_id(true);

    $_SESSION['success'] = 'Password reset successful. You can now log in.';
    header('Location: ' . $loginPage);
    exit;
}
?>

<!doctype html>
<html lang="en">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>New Password | Dormonitory</title>
    <link rel="icon" type="image/png" href="/Dormonitory/assets/img/favicon.ico">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="../assets/css/auth/new-password.css" />
</head>

<body>
    <main class="landing-container new-password-page">
        <section class="hero-left signup-visual">
            <div class="pattern-overlay"></div>
            <div class="join-container">
                <img src="../assets/img/brandmark-box.png" alt="Join Community" class="brandmark-box-img">
                <div class="join-content">
                    <h2 class="join-title">Secure Your Account</h2>
                    <p class="join-text">Create a new strong password to ensure your account stays safe.</p>
                </div>
            </div>
        </section>

        <section class="hero-right">
            <div class="back-nav-fixed">
                <a href="forgot-password.php" class="btn-go-back">
                    <i class="bi bi-arrow-left"></i> Go Back
                </a>
            </div>

            <div class="login-box">
                <h2 class="auth-title">New Password</h2>
                <p class="auth-subtitle">Set a strong password to protect your account.</p>

                <?php if (isset($_SESSION['error'])): ?>
                    <div class="alert alert-danger">
                        <?= htmlspecialchars($_SESSION['error']);
                        unset($_SESSION['error']); ?>
                    </div>
                <?php endif; ?>

                <form action="new-password.php" method="POST" class="needs-validation" novalidate>

                    <div class="mb-3">
                        <label for="password" class="form-label">New Password</label>
                        <div class="input-group-custom">
                            <i class="bi bi-lock"></i>
                            <input type="password" class="form-control" id="password" name="new_password"
                                placeholder="At least 8 characters" minlength="8" maxlength="72" autocomplete="new-password" required>
                        </div>
                        <div class="invalid-feedback">Use at least 8 characters.</div>
                    </div>

                    <div class="mb-4">
                        <label for="confirmPassword" class="form-label">Confirm Password</label>
                        <div class="input-group-custom">
                            <i class="bi bi-lock"></i>
                            <input type="password" class="form-control" id="confirmPassword" name="confirm_password"
                                placeholder="Confirm new password" maxlength="72" autocomplete="new-password" required>
                        </div>
                        <div id="confirmFeedback" class="invalid-feedback">Confirm your password.</div>
                    </div>

                    <button type="submit" class="btn-auth-primary w-100">
                        <span>Update Password</span>
                        <i class="bi bi-check-circle ms-2"></i>
                    </button>
                </form>
            </div>
        </section>
    </main>

    <script src="../assets/js/password-toggle.js"></script>
    <script>
        (() => {
            'use strict'
            const form = document.querySelector('.needs-validation');
            const p1 = document.getElementById('password');
            const p2 = document.getElementById('confirmPassword');
            const feedback = document.getElementById('confirmFeedback');

            // Form submission and "passwords match" validation
            form.addEventListener('submit', (event) => {

                p2.setCustomValidity("");

                if (p2.value === "") {
                    feedback.textContent = "Please confirm your password.";
                } else if (p1.value !== p2.value) {
                    feedback.textContent = "Passwords do not match.";
                    p2.setCustomValidity("No Match");
                }

                if (!form.checkValidity()) {
                    event.preventDefault();
                    event.stopPropagation();
                }

                form.classList.add('was-validated');
            }, false);

            // Clear the mismatch error as soon as the user edits either field
            p1.addEventListener('input', () => p2.setCustomValidity(""));
            p2.addEventListener('input', () => p2.setCustomValidity(""));
        })()
    </script>
</body>

</html>
