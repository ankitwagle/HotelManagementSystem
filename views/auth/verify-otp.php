<?php

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../controllers/AuthController.php';
require_once __DIR__ . '/../../controllers/OtpController.php';

$pendingUser = $_SESSION['pending_login_user'] ?? null;

if (!is_array($pendingUser) || empty($pendingUser['id'])) {
    header('Location: /login.php');
    exit;
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrfToken();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (isset($_POST['resend_login_otp'])) {
        $otpResult = (new OtpController())->sendLoginOtp(
            (int) $pendingUser['id'],
            $pendingUser['email'],
            $pendingUser['name'],
            true
        );

        if ($otpResult['success']) {
            $success = 'A new verification code has been sent.';
        } else {
            $error = $otpResult['message'];
        }
    } else {
        $otpCode = trim($_POST['otp_code'] ?? '');

        if (!preg_match('/^[0-9]{6}$/', $otpCode)) {

            $error = 'Please enter a valid 6-digit OTP.';

        } else {

            $verified = (new OtpController())->verifyLoginOtp(
                (int) $pendingUser['id'],
                $otpCode
            );

            if (!$verified) {

                $error = 'Invalid or expired verification code.';

            } else {

                unset($_SESSION['pending_login_user']);

                (new AuthController())->completeLogin($pendingUser);

                header('Location: /index.php');
                exit;
            }
        }
    }
}

$loginOtpLastSent = (int) ($_SESSION['login_otp_last_sent'] ?? 0);
$loginResendRemaining = max(
    0,
    60 - (time() - $loginOtpLastSent)
);

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verify Login | LuxeStay</title>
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

        <h1>Verify Your Login</h1>

        <p>Enter the 6-digit code sent to your registered email address.</p>

        <?php if ($success !== ''): ?>
            <div class="success">
                <?= htmlspecialchars($success) ?>
            </div>
        <?php endif; ?>

        <?php if ($error !== ''): ?>
            <div class="error">
                <?= htmlspecialchars($error) ?>
            </div>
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

            <button type="submit">Verify Login</button>

        </form>

        <form method="POST" action="">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken(), ENT_QUOTES) ?>">
            <input type="hidden" name="resend_login_otp" value="1">
            <button
                id="resend-login-otp"
                type="submit"
                <?= $loginResendRemaining > 0 ? 'disabled' : '' ?>
            >
                Resend OTP<?= $loginResendRemaining > 0
                    ? ' in ' . $loginResendRemaining . 's'
                    : '' ?>
            </button>
        </form>

        <p class="bottom-link">
            <a href="/login.php">Return to Login</a>
        </p>

    </div>

</div>

<script>
    (function () {
        const button = document.getElementById('resend-login-otp');
        let remaining = <?= (int) $loginResendRemaining ?>;

        if (!button || remaining <= 0) {
            return;
        }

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
