<?php
session_start();

require __DIR__ . '/../vendor/autoload.php';
Dotenv\Dotenv::createImmutable(__DIR__ . '/../')->safeLoad();
require __DIR__ . '/../config/db.php';

use PHPMailer\PHPMailer\PHPMailer;

const RESET_CODE_TTL = 300;   // code is valid for 5 minutes
const RESEND_COOLDOWN = 60;   // seconds between requests

function back_with_error(string $message): void
{
    $_SESSION['error'] = $message;
    header('Location: forgot-password.php');
    exit;
}

/** Sends the 6-digit code. SMTP login comes from .env, never from the source code. */
function send_reset_email(string $to, int $code): void
{
    $smtpUser = $_ENV['SMTP_USERNAME'] ?? '';
    $smtpPass = $_ENV['SMTP_PASSWORD'] ?? '';
    if ($smtpUser === '' || $smtpPass === '') {
        throw new RuntimeException('SMTP_USERNAME / SMTP_PASSWORD are missing in .env');
    }

    $mail = new PHPMailer(true);
    $mail->isSMTP();
    $mail->Host = $_ENV['SMTP_HOST'] ?? 'smtp.gmail.com';
    $mail->SMTPAuth = true;
    $mail->Username = $smtpUser;
    $mail->Password = $smtpPass;
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port = (int) ($_ENV['SMTP_PORT'] ?? 587);
    $mail->CharSet = 'UTF-8';
    $mail->Timeout = 15;

    $mail->setFrom($_ENV['SMTP_FROM'] ?? $smtpUser, 'Dormonitory');
    $mail->addAddress($to);

    $minutes = RESET_CODE_TTL / 60;
    $mail->isHTML(true);
    $mail->Subject = 'Password Reset Code';
    $mail->Body = "<p>Hello,</p><p>Your Dormonitory password reset code is:</p>"
        . "<h2 style=\"letter-spacing:4px\">{$code}</h2>"
        . "<p>It expires in {$minutes} minutes. If you didn't ask for this, you can ignore this email.</p>";
    $mail->AltBody = "Your Dormonitory password reset code is: {$code}\n\nIt expires in {$minutes} minutes.";
    $mail->send();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) {
        back_with_error('Please enter a valid email address.');
    }

    // Simple cooldown so nobody can spam someone's inbox
    $wait = RESEND_COOLDOWN - (time() - (int) ($_SESSION['reset_last_sent'] ?? 0));
    if ($wait > 0) {
        back_with_error("Please wait {$wait} second(s) before requesting another code.");
    }
    $_SESSION['reset_last_sent'] = time();

    // Find which table the email belongs to (fixed list, never user input)
    $table = null;
    try {
        foreach (['resident', 'admin'] as $candidate) {
            $stmt = $pdo->prepare("SELECT 1 FROM {$candidate} WHERE email = ? LIMIT 1");
            $stmt->execute([$email]);
            if ($stmt->fetchColumn()) {
                $table = $candidate;
                break;
            }
        }
    } catch (PDOException $e) {
        error_log('Forgot password lookup error: ' . $e->getMessage());
        unset($_SESSION['reset_last_sent']);
        back_with_error('Something went wrong on our side. Please try again.');
    }

    // Start a fresh reset attempt. Expiry and wrong-guess counting live in the session.
    $_SESSION['reset_email'] = $email;
    $_SESSION['reset_table'] = $table;
    $_SESSION['reset_expires'] = time() + RESET_CODE_TTL;
    $_SESSION['reset_attempts'] = 0;
    unset($_SESSION['reset_verified']);

    if ($table !== null) {
        try {
            $code = random_int(100000, 999999);
            $pdo->prepare("UPDATE {$table} SET reset_code = ? WHERE email = ?")->execute([$code, $email]);
            send_reset_email($email, $code);
        } catch (Throwable $e) {
            error_log('Forgot password mail error: ' . $e->getMessage());
            unset($_SESSION['reset_last_sent'], $_SESSION['reset_table'], $_SESSION['reset_expires']);
            back_with_error('We could not send the email right now. Please try again in a moment.');
        }
    }

    // Same answer whether or not the email is registered, so this form can't be used
    // to find out which emails have accounts.
    $_SESSION['success'] = 'If that email is registered, a 6-digit code has been sent to it.';
    header('Location: reset-confirmation.php');
    exit;
}

$prefill = htmlspecialchars((string) ($_SESSION['reset_email'] ?? ''), ENT_QUOTES, 'UTF-8');
?>

<!doctype html>
<html lang="en">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Forgot Password | Dormonitory</title>
    <link rel="icon" type="image/png" href="/Dormonitory/assets/img/favicon.ico">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="../assets/css/auth/forgot-password.css" />
</head>

<body>
    <main class="landing-container forgot-password-page">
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
                <a href="login.html" class="btn-go-back">
                    <i class="bi bi-arrow-left"></i> Go Back
                </a>
            </div>

            <div class="login-box">
                <h2 class="auth-title">Reset Password</h2>
                <p class="auth-subtitle">Enter your email and we'll send you a code to reset your password.</p>

                <?php
                if (isset($_SESSION['success'])) {
                    echo '<div class="alert alert-success text-center">' . htmlspecialchars($_SESSION['success']) . '</div>';
                    unset($_SESSION['success']);
                }

                if (isset($_SESSION['error'])) {
                    echo '<div class="alert alert-danger text-center">' . htmlspecialchars($_SESSION['error']) . '</div>';
                    unset($_SESSION['error']);
                }
                ?>

                <form action="forgot-password.php" method="POST" class="needs-validation" novalidate>
                    <div class="mb-3">
                        <label for="email" class="form-label">Email Address</label>

                        <div class="input-group-custom">
                            <i class="bi bi-envelope"></i>
                            <input type="email" class="form-control" id="email" name="email"
                                placeholder="username@gmail.com" autocomplete="email" maxlength="100"
                                value="<?= $prefill ?>" required>
                        </div>

                        <div class="invalid-feedback">
                            Enter a valid email address.
                        </div>
                    </div>

                    <button type="submit" class="btn-auth-primary w-100 d-flex align-items-center justify-content-center gap-2">
                        <span>Send Reset Code</span>
                        <i class="bi bi-send"></i>
                    </button>
                </form>
            </div>
        </section>
    </main>

    <script>
        (() => {
            'use strict'
            const forms = document.querySelectorAll('.needs-validation')
            Array.from(forms).forEach(form => {
                form.addEventListener('submit', event => {
                    if (!form.checkValidity()) {
                        event.preventDefault()
                        event.stopPropagation()
                    }
                    form.classList.add('was-validated')
                }, false)
            })
        })()
    </script>

</body>

</html>
