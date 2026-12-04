<?php
session_start();
require __DIR__ . '/../config/db.php';

const MAX_ATTEMPTS = 5;            // wrong guesses allowed per code
const NEW_PASSWORD_WINDOW = 600;   // after a correct code, 10 minutes to choose a new password

// Nobody asked for a code in this session -> start at the beginning
if (empty($_SESSION['reset_email'])) {
    header('Location: forgot-password.php');
    exit;
}

/** Drops the current attempt but keeps the email so the forgot-password form is pre-filled. */
function restart_reset(string $message): void
{
    unset($_SESSION['reset_table'], $_SESSION['reset_expires'], $_SESSION['reset_attempts'], $_SESSION['reset_verified']);
    $_SESSION['error'] = $message;
    header('Location: forgot-password.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (time() > (int) ($_SESSION['reset_expires'] ?? 0)) {
        restart_reset('That code has expired. Please request a new one.');
    }

    // Count every guess: a 6-digit code must not be brute-forceable
    $_SESSION['reset_attempts'] = (int) ($_SESSION['reset_attempts'] ?? 0) + 1;
    if ($_SESSION['reset_attempts'] > MAX_ATTEMPTS) {
        restart_reset('Too many incorrect attempts. Please request a new code.');
    }

    $code = trim((string) ($_POST['code'] ?? ''));
    $table = $_SESSION['reset_table'] ?? null;
    $valid = false;

    if (preg_match('/^\d{6}$/', $code) && in_array($table, ['resident', 'admin'], true)) {
        try {
            $stmt = $pdo->prepare("SELECT 1 FROM {$table} WHERE email = ? AND reset_code = ? LIMIT 1");
            $stmt->execute([$_SESSION['reset_email'], $code]);
            $valid = (bool) $stmt->fetchColumn();
        } catch (PDOException $e) {
            error_log('Reset confirmation DB error: ' . $e->getMessage());
            $_SESSION['error'] = 'Something went wrong on our side. Please try again.';
            header('Location: reset-confirmation.php');
            exit;
        }
    }

    if ($valid) {
        $_SESSION['reset_verified'] = true;
        $_SESSION['reset_attempts'] = 0;
        $_SESSION['reset_expires'] = time() + NEW_PASSWORD_WINDOW;
        header('Location: new-password.php');
        exit;
    }

    $left = MAX_ATTEMPTS - $_SESSION['reset_attempts'];
    $_SESSION['error'] = $left > 0
        ? "Invalid or expired code. {$left} attempt(s) left."
        : 'Invalid or expired code. Please request a new one.';
    header('Location: reset-confirmation.php');
    exit;
}
?>

<!doctype html>
<html lang="en">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Reset Confirmation | Dormonitory</title>
    <link rel="icon" type="image/png" href="/Dormonitory/assets/img/favicon.ico">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="../assets/css/auth/reset-confirmation.css" />
</head>

<body>
    <main class="landing-container verification-page">
        <section class="hero-left signup-visual">
            <div class="pattern-overlay"></div>
            <div class="join-container">
                <img src="../assets/img/brandmark-box.png" alt="Join Community" class="brandmark-box-img">
                <div class="join-content">
                    <h2 class="join-title">Don't Worry!</h2>
                    <p class="join-text">We'll help you get back into your account in no time. Your security is our top
                        priority.</p>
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
                <h2 class="auth-title">Enter Verification Code</h2>
                <p class="auth-subtitle">Verify your account with the 6-digit code we just sent via email. The code
                    expires in 5 minutes.</p>

                <?php if (isset($_SESSION['success'])): ?>
                    <div class="alert alert-success text-center">
                        <?= htmlspecialchars($_SESSION['success']);
                        unset($_SESSION['success']); ?>
                    </div>
                <?php endif; ?>

                <?php if (isset($_SESSION['error'])): ?>
                    <div class="alert alert-danger text-center">
                        <?= htmlspecialchars($_SESSION['error']);
                        unset($_SESSION['error']); ?>
                    </div>
                <?php endif; ?>

                <form action="reset-confirmation.php" method="POST" class="needs-validation" id="otp-form" novalidate>
                    <input type="hidden" name="code" id="full-code">
                    <div class="otp-container mb-3">
                        <input type="text" class="otp-input" maxlength="1" pattern="\d*" required inputmode="numeric" autocomplete="one-time-code" aria-label="Digit 1">
                        <input type="text" class="otp-input" maxlength="1" pattern="\d*" required inputmode="numeric" aria-label="Digit 2">
                        <input type="text" class="otp-input" maxlength="1" pattern="\d*" required inputmode="numeric" aria-label="Digit 3">
                        <input type="text" class="otp-input" maxlength="1" pattern="\d*" required inputmode="numeric" aria-label="Digit 4">
                        <input type="text" class="otp-input" maxlength="1" pattern="\d*" required inputmode="numeric" aria-label="Digit 5">
                        <input type="text" class="otp-input" maxlength="1" pattern="\d*" required inputmode="numeric" aria-label="Digit 6">
                    </div>

                    <p class="resend-text mb-2">
                        Didn’t receive the code? <a href="forgot-password.php" class="forgot-link">Resend</a>
                    </p>

                    <div id="otp-error" class="invalid-feedback text-center mb-3">
                        Enter all 6 digits.
                    </div>

                    <button type="submit" class="btn-auth-primary w-100">
                        Verify
                    </button>
                </form>
            </div>
        </section>
    </main>

    <script>
        (() => {
            'use strict'
            const form = document.getElementById('otp-form');
            const inputs = document.querySelectorAll('.otp-input');
            const errorMsg = document.getElementById('otp-error');

            // 1. Handle Auto-focus and Backspacing
            inputs.forEach((input, index) => {
                input.addEventListener('input', (e) => {
                    // Only allow numbers
                    if (e.inputType === "insertText" && !/^\d+$/.test(e.data)) {
                        input.value = "";
                        return;
                    }

                    if (input.value.length === 1 && index < inputs.length - 1) {
                        inputs[index + 1].focus();
                    }

                    // Clear error states as user types
                    input.classList.remove('is-invalid');
                    if (Array.from(inputs).every(i => i.value.length === 1)) {
                        errorMsg.style.display = 'none';
                    }
                });

                input.addEventListener('keydown', (e) => {
                    if (e.key === 'Backspace' && !input.value && index > 0) {
                        inputs[index - 1].focus();
                    }
                });

                // Pasting the whole code fills every box
                input.addEventListener('paste', (e) => {
                    const digits = (e.clipboardData || window.clipboardData).getData('text').replace(/\D/g, '').slice(0, inputs.length);
                    if (!digits) return;
                    e.preventDefault();
                    digits.split('').forEach((d, i) => { inputs[i].value = d; inputs[i].classList.remove('is-invalid'); });
                    inputs[Math.min(digits.length, inputs.length - 1)].focus();
                    if (digits.length === inputs.length) errorMsg.style.display = 'none';
                });
            });

            // 2. Form Submission Validation
            form.addEventListener('submit', (event) => {
                const hiddenInput = document.getElementById('full-code');

                let combinedCode = "";
                inputs.forEach(input => {
                    combinedCode += input.value;
                });

                hiddenInput.value = combinedCode;

                const allFilled = combinedCode.length === 6;

                if (!allFilled) {
                    event.preventDefault();
                    event.stopPropagation();

                    errorMsg.style.display = 'block';

                    inputs.forEach(input => {
                        if (input.value.length === 0) {
                            input.classList.add('is-invalid');
                        }
                    });
                } else {
                    errorMsg.style.display = 'none';
                }

                form.classList.add('was-validated');
            }, false);
        })()
    </script>
</body>

</html>
