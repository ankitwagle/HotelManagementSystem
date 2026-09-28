<?php

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/controllers/AuthController.php';

if (isLoggedIn()) {
    header('Location: /index.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrfToken();

    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } elseif ($password === '') {
        $error = 'Please enter your password.';
    } else {
        $result = (new AuthController())->login($email, $password);

        if ($result['success']) {
            $role = $_SESSION['user']['role'] ?? 'guest';

            if (in_array($role, ['admin', 'ceo'], true)) {
                header('Location: /views/admin/index.php');
            } else {
                header('Location: /index.php');
            }

            exit;
        }

        $error = $result['message'] ?? 'Invalid email or password.';
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>Login | LuxeStay</title>

    <link
        rel="stylesheet"
        href="public/css/auth.css"
    >

</head>

<body>

<div class="auth-container">

    <div class="auth-card">

        <a class="auth-brand" href="/index.php">
            <span class="logo-icon">✦</span>
            Luxe<span>Stay</span>
        </a>

        <div
            class="site-location"
            style="display:block; width:100%; margin:-18px 0 28px; text-align:center; font-family:Arial, Helvetica, sans-serif; font-size:13px; font-weight:600; line-height:1.4; color:#75684f;"
        >
            Budhanilkantha, Kathmandu, Nepal
        </div>

        <h1>Welcome Back</h1>

        <p>
            Sign in to manage your LuxeStay account.
        </p>

        <?php
        $success = $_SESSION['auth_success_message'] ?? '';
        unset($_SESSION['auth_success_message']);
        ?>

        <?php if ($success !== ''): ?>

            <div class="success">
                <?= htmlspecialchars($success) ?>
            </div>

        <?php endif; ?>

        <?php if (!empty($error)): ?>

            <div class="error">
                <?= htmlspecialchars($error) ?>
            </div>

        <?php endif; ?>


        <form method="POST" action="">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars(csrfToken(), ENT_QUOTES) ?>"
            >

            <label for="email">
                Email Address
            </label>

            <input
                id="email"
                type="email"
                name="email"
                placeholder="you@example.com"
                value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
                autocomplete="email"
                required
            >


            <label for="password">
                Password
            </label>

            <input
                id="password"
                type="password"
                name="password"
                placeholder="Your password"
                autocomplete="current-password"
                required
            >


            <label class="checkbox">

                <input
                    type="checkbox"
                    name="remember"
                >

                <span>
                    Remember me
                </span>

            </label>


            <button type="submit">
                Sign In →
            </button>

        </form>


        <p class="bottom-link">

            <a href="/views/auth/forgot-password.php">
                Forgot Password?
            </a>

        </p>


        <p class="bottom-link">

            Don't have an account?

            <a href="/register.php">
                Create one →
            </a>

        </p>

    </div>

</div>

</body>

</html>