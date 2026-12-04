<?php

session_start();
require_once __DIR__ . '/../vendor/autoload.php';

Dotenv\Dotenv::createImmutable(__DIR__ . '/../')->safeLoad();

$siteKey = $_ENV['RECAPTCHA_SITE_KEY'] ?? '';

// One-time messages from the validate script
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
    <title>Resident Registration | Dormonitory</title>
    <link rel="icon" type="image/png" href="/Dormonitory/assets/img/favicon.ico">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="../assets/css/auth/signup-resident-portal.css" />
</head>

<body>
    <main class="landing-container">
        <section class="hero-left signup-visual">
            <div class="pattern-overlay"></div>

            <div class="join-container">
                <img src="../assets/img/brandmark-box.png" alt="Join Community" class="brandmark-box-img">

                <div class="join-content">
                    <h2 class="join-title">Join the Community!</h2>
                    <p class="join-text">Connect with fellow residents, manage your stay, and stay updated with
                        everything happening in your dormitory.</p>
                </div>
            </div>
        </section>

        <section class="hero-right">
            <div class="back-nav-fixed">
                <a href="signup.html" class="btn-go-back">
                    <i class="bi bi-arrow-left"></i> Go Back
                </a>
            </div>

            <div class="login-box">
                <div class="portal-badge">
                    <div class="badge-icon-box">
                        <i class="bi bi-person-fill"></i>
                    </div>
                    <span>Resident Registration</span>
                </div>

                <h2 class="auth-title">Join Us!</h2>
                <p class="auth-subtitle">Create your resident account to start your digital dormitory journey.</p>

                <?php if ($error): ?>
                    <div class="alert alert-danger" role="alert"><?= htmlspecialchars($error) ?></div>
                <?php endif; ?>

                <?php if ($success): ?>
                    <div class="alert alert-success" role="alert"><?= htmlspecialchars($success) ?></div>
                <?php endif; ?>

                <form action="resident-signup_validate.php" method="POST" class="needs-validation" data-busy-text="Creating account..." novalidate>
                    <div class="field-row mb-3">
                        <div class="field-col">
                        <label for="first_name" class="form-label">First Name</label>
                    <div class="input-group-custom">
                        <i class="bi bi-person"></i>
                        <input type="text" class="form-control" id="first_name" name="first_name" placeholder="e.g., Juan" autocomplete="given-name" maxlength="100" value="<?= old($old, 'first_name') ?>" required>
                    </div>
                    <div class="invalid-feedback">First name is required.</div>
                        </div>
                        <div class="field-col">
                        <label for="last_name" class="form-label">Last Name</label>
                    <div class="input-group-custom">
                        <i class="bi bi-person"></i>
                        <input type="text" class="form-control" id="last_name" name="last_name" placeholder="e.g., Dela Cruz" autocomplete="family-name" maxlength="100" value="<?= old($old, 'last_name') ?>" required>
                    </div>
                    <div class="invalid-feedback">Last name is required.</div>
                        </div>
                    </div>
                    <div class="mb-3">
                    <label for="email" class="form-label">Email Address</label>
                    <div class="input-group-custom">
                        <i class="bi bi-envelope"></i>
                        <input type="email" class="form-control" id="email" name="email" placeholder="username@gmail.com" autocomplete="email" maxlength="100" value="<?= old($old, 'email') ?>" required>
                    </div>
                    <div class="invalid-feedback">Enter a valid email address.</div>
                    </div>
                    <div class="field-row mb-3">
                        <div class="field-col">
                        <label for="contactNumber" class="form-label">Contact Number</label>
                    <div class="input-group-custom">
                        <i class="bi bi-telephone"></i>
                        <input type="text" class="form-control" id="contactNumber" name="contactNumber" placeholder="09XXXXXXXXX" pattern="09[0-9]{9}" maxlength="11" inputmode="numeric" autocomplete="tel" value="<?= old($old, 'contactNumber') ?>" required>
                    </div>
                    <div class="invalid-feedback">Use 11 digits starting with 09.</div>
                        </div>
                        <div class="field-col">
                        <label for="password" class="form-label">Password</label>
                    <div class="input-group-custom">
                        <i class="bi bi-lock"></i>
                        <input type="password" class="form-control" id="password" name="password" placeholder="Min. 8 characters" minlength="8" maxlength="72" autocomplete="new-password" required>
                    </div>
                    <div class="invalid-feedback">Use at least 8 characters.</div>
                        </div>
                    </div>

                    <button type="submit" class="btn-auth-primary w-100">Create My Account</button>

                    <div class="auth-divider">
                        <span>or Sign Up with</span>
                    </div>

                    <a href="../googleAuth/google-login.php?portal=resident&amp;mode=signup" class="btn-google-auth w-100">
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
                    Already have an account? <a href="login-resident-portal.php" class="fw-bold">Sign In</a>
                </div>
            </div>
        </section>
    </main>

    <script>
        // Contact number: digits only
        const contactInput = document.getElementById('contactNumber');
        if (contactInput) {
            contactInput.addEventListener('input', (e) => {
                e.target.value = e.target.value.replace(/\D/g, '');
            });
        }
    </script>
    <script src="../assets/js/password-toggle.js"></script>
    <script src="../assets/js/auth-captcha-modal.js"></script>
    <script src="https://www.google.com/recaptcha/api.js?render=explicit" async defer></script>
</body>

</html>