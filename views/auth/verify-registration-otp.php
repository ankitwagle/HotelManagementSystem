<?php

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../controllers/AuthController.php';
require_once __DIR__ . '/../../controllers/OtpController.php';

if (isLoggedIn()) {
    header('Location: /index.php');
    exit;
}

$otpController = new OtpController();
$pendingRegistration = $otpController->getPendingRegistration();

if (!$pendingRegistration || empty($pendingRegistration['email'])) {
    header('Location: /register.php');
    exit;
}

$error = '';
$success = $_SESSION['registration_otp_message'] ?? '';
unset($_SESSION['registration_otp_message']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrfToken();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['resend_registration_otp'])) {
        $result = $otpController->sendRegistrationOtp(
            $pendingRegistration,
            true
        );

        if ($result['success']) {
            $success = 'A new verification code has been sent to your email.';
        } else {
            $error = $result['message'];
        }
    } else {
        $otpCode = trim($_POST['otp_code'] ?? '');

        if (!preg_match('/^[0-9]{6}$/', $otpCode)) {
            $error = 'Please enter a valid 6-digit OTP.';
        } elseif (!$otpController->verifyRegistrationOtp(
            $pendingRegistration['email'],
            $otpCode
        )) {
            $error = 'Invalid or expired verification code.';
        } else {
            // The email may have been registered elsewhere while this OTP was pending.
            $authController = new AuthController();
            $result = $authController->registerVerified(
                $pendingRegistration['name'],
                $pendingRegistration['email'],
                $pendingRegistration['phone'],
                $pendingRegistration['address'],
                $pendingRegistration['password_hash'],
                $pendingRegistration['gender'] ?? null
            );

            if ($result['success']) {
                $otpController->clearRegistrationSession();
                header('Location: /index.php');
                exit;
            }

            $error = $result['message'];
        }
    }
}

$resendLastSent = (int) ($_SESSION['registration_otp_last_sent'] ?? 0);
$resendRemaining = max(
    0,
    60 - (time() - $resendLastSent)
);

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verify Registration | LuxeStay</title>
    <link rel="stylesheet" href="../../public/css/auth.css">
</head>
<body>
<div class="auth-container">
    <div class="auth-card">
        <a class="auth-brand" href="/index.php">
            <span class="logo-icon">✦</span>
            Luxe<span>Stay</span>
        </a>
        <div class="site-location">Budhanilkantha, Kathmandu, Nepal</div>

        <h1>Verify Your Email</h1>
        <p>
            Enter the 6-digit code sent to
            <strong><?= htmlspecialchars($pendingRegistration['email']) ?></strong>
            to complete your registration.
        </p>

        <?php if ($success !== ''): ?>
            <div class="success"><?= htmlspecialchars($success) ?></div>
        <?php endif; ?>

        <?php if ($error !== ''): ?>
            <div class="error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form method="POST" action="">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken(), ENT_QUOTES) ?>">
            <label for="otp_code">Verification Code</label>
            <input
                id="otp_code"
                type="text"
                name="otp_code"
                inputmode="numeric"
                autocomplete="one-time-code"
                pattern="[0-9]{6}"
                maxlength="6"
                required
                autofocus
            >
            <button type="submit">Verify & Create Account</button>
        </form>

        <form method="POST" action="">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken(), ENT_QUOTES) ?>">
            <input type="hidden" name="resend_registration_otp" value="1">
            <button
                id="resend-registration-otp"
                type="submit"
                <?= $resendRemaining > 0 ? 'disabled' : '' ?>
            >
                Resend OTP<?= $resendRemaining > 0 ? ' in ' . $resendRemaining . 's' : '' ?>
            </button>
        </form>

        <p class="bottom-link">
            <a href="/register.php">Return to Registration</a>
        </p>
    </div>
</div>

<script>
(function () {
    const button = document.getElementById('resend-registration-otp');
    let remaining = <?= (int) $resendRemaining ?>;

    if (!button || remaining <= 0) return;

    const update = function () {
        if (remaining <= 0) {
            button.disabled = false;
            button.textContent = 'Resend OTP';
            return;
        }

        button.disabled = true;
        button.textContent = 'Resend OTP in ' + remaining + 's';
        remaining--;
        window.setTimeout(update, 1000);
    };

    update();
}());
</script>
</body>
</html>
