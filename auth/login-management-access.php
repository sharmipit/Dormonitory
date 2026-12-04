<?php

session_start();
require_once __DIR__ . '/../vendor/autoload.php';

Dotenv\Dotenv::createImmutable(__DIR__ . '/../')->safeLoad();

$siteKey = $_ENV['RECAPTCHA_SITE_KEY'] ?? '';

// One-time messages from the validate script / password reset
$error = $_SESSION['error'] ?? null;
$success = $_SESSION['success'] ?? null;
$old = $_SESSION['old'] ?? [];
unset($_SESSION['error'], $_SESSION['success'], $_SESSION['old']);

// Safe value for re-filling a field after an error
function old(array $old, string $key): string
{
    return htmlspecialchars($old[$key] ?? '', ENT_QUOTES, 'UTF-8');
}
?>

<!doctype html>
<html lang="en">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Management Login | Dormonitory</title>
    <link rel="icon" type="image/png" href="/Dormonitory/assets/img/favicon.ico">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="../assets/css/auth/login-management-access.css" />
</head>

<body>
    <main class="landing-container">
        <section class="hero-left signup-visual">
            <div class="pattern-overlay" style="background-image: url('../assets/img/translucent-bg.png');"></div>
            <div class="collage-wrapper">
                <img src="../assets/img/community-hands.png" alt="Community" class="col-img img-1">
                <img src="../assets/img/resident-smiling.png" alt="Resident" class="col-img img-2">
                <img src="../assets/img/security-house.png" alt="Security" class="col-img img-3">
                <div class="branding-float">
                    <img src="../assets/img/primary-logo.png" alt="Dormonitory" class="signup-logo">
                    <p class="signup-description">
                        Experience a seamless, secure, and social-first platform designed to elevate your daily living
                        experience.
                    </p>
                </div>
            </div>
        </section>

        <section class="hero-right">
            <div class="back-nav-fixed">
                <a href="login.html" class="btn-go-back">
                    <i class="bi bi-arrow-left"></i> Go Back
                </a>
            </div>

            <div class="login-box">
                <div class="portal-badge">
                    <div class="badge-icon-box">
                        <i class="bi bi-shield-lock-fill"></i>
                    </div>
                    <span>Management Access</span>
                </div>

                <h2 class="auth-title">Welcome!</h2>
                <p class="auth-subtitle">Securely manage your property operations and resident safety.</p>

                <?php if ($error): ?>
                    <div class="alert alert-danger" role="alert"><?= htmlspecialchars($error) ?></div>
                <?php endif; ?>

                <?php if ($success): ?>
                    <div class="alert alert-success" role="alert"><?= htmlspecialchars($success) ?></div>
                <?php endif; ?>

                <form action="management-login_validate.php" method="POST" class="needs-validation" data-busy-text="Logging in..." novalidate>
                    <div class="mb-3">
                    <label for="email" class="form-label">Email Address</label>
                    <div class="input-group-custom">
                        <i class="bi bi-envelope"></i>
                        <input type="email" class="form-control" id="email" name="email" placeholder="username@gmail.com" autocomplete="email" required>
                    </div>
                    <div class="invalid-feedback">Enter a valid admin email.</div>
                    </div>
                    <div class="mb-3">
                    <label for="password" class="form-label">Password</label>
                    <div class="input-group-custom">
                        <i class="bi bi-lock"></i>
                        <input type="password" class="form-control" id="password" name="password" placeholder="Enter your password" autocomplete="current-password" required>
                    </div>
                    <div class="invalid-feedback">Password is required.</div>
                    </div>
                    <div class="text-end mb-3">
                        <a href="forgot-password.php" class="forgot-link">Forgot Password?</a>
                    </div>

                    <button type="submit" class="btn-auth-primary w-100">Login</button>

                    <div class="auth-divider">
                        <span>or Log In with</span>
                    </div>

                    <a href="../googleAuth/google-login.php?portal=management" class="btn-google-auth w-100">
                        <img src="https://www.gstatic.com/images/branding/product/1x/gsa_512dp.png" alt="Google Logo">
                        Continue with Google
                    </a>

                    <!-- reCAPTCHA modal: opens after the fields are valid. It sits INSIDE the form so the
                         captcha token is submitted together with the fields. -->
                    <div class="captcha-modal" id="captchaModal" data-sitekey="<?= htmlspecialchars($siteKey) ?>"
                        role="dialog" aria-modal="true" aria-labelledby="captchaTitle" aria-hidden="true">
                        <div class="captcha-card">
                            <div class="captcha-icon"><i class="bi bi-shield-check"></i></div>
                            <h3 id="captchaTitle">Quick security check</h3>
                            <p>Please confirm you're not a robot to continue.</p>
                            <div class="captcha-widget" id="captchaBox"></div>
                            <div class="captcha-msg" id="captchaMsg" role="alert"></div>
                            <button type="button" class="captcha-cancel" id="captchaCancel">Cancel</button>
                        </div>
                    </div>
                </form>

                <div class="login-redirect">
                    Don't have an account? <a href="signup-management-access.php" class="fw-bold">Sign Up</a>
                </div>
            </div>
        </section>
    </main>

    <script src="../assets/js/password-toggle.js"></script>
    <script src="../assets/js/auth-captcha-modal.js"></script>
    <script src="https://www.google.com/recaptcha/api.js?render=explicit" async defer></script>
</body>

</html>
