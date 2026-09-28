<?php

require_once __DIR__ . '/../../config/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

requireLogin();

$sessionId = trim($_GET['session_id'] ?? '');
$userId = (int) ($_SESSION['user']['id'] ?? 0);

if ($sessionId === '' || $userId <= 0) {
    header('Location: /views/payments/index.php');
    exit;
}

require_once __DIR__ . '/../../controllers/PaymentController.php';

$confirmation = (new PaymentController())->confirmCheckoutSession(
    $sessionId,
    $userId
);

if ($confirmation['success'] && !empty($confirmation['payment_id'])) {
    header(
        'Location: /views/payments/receipt.php?payment_id=' .
        (int) $confirmation['payment_id']
    );
    exit;
}

$confirmationMessage = $confirmation['message']
    ?? 'Unable to confirm the payment.';

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta
    name="viewport"
    content="width=device-width, initial-scale=1.0"
>

<title>
    Payment Processing | <?= htmlspecialchars(APP_NAME) ?>
</title>

<link
    rel="stylesheet"
    href="/public/css/style.css"
>

<link
    rel="stylesheet"
    href="/public/css/customer.css"
>
<style>

.success-container {
    max-width: 650px;
    margin: 70px auto;
    padding: 35px;
}

.success-card {
    background: #ffffff;
    border: 1px solid #e5e7eb;
    border-radius: 16px;
    padding: 40px;
    text-align: center;
    box-shadow:
        0 10px 30px
        rgba(15, 23, 42, 0.08);
}

.success-icon {
    font-size: 60px;
    margin-bottom: 15px;
}

.success-card h1 {
    margin-bottom: 15px;
}

.success-card p {
    color: #6b7280;
    line-height: 1.6;
}

.payment-note {
    margin-top: 25px;
    padding: 15px;
    border-radius: 10px;
    background: #f8fafc;
    border: 1px solid #e5e7eb;
}

.payment-button {
    display: inline-block;
    margin-top: 25px;
    padding: 13px 22px;
    border-radius: 9px;
    background: #14213d;
    color: #ffffff;
    text-decoration: none;
    font-weight: 700;
}

.payment-button:hover {
    background: #0f172a;
}

</style>

</head>

<body class="customer-ui">

<?php require __DIR__ . '/../partials/site-header.php'; ?>


<main class="success-container">

<section class="success-card">

    <div class="success-icon">
        💳
    </div>

    <p class="eyebrow">
        STRIPE PAYMENT
    </p>

    <h1>
        Payment Confirmation
    </h1>

    <p>
        Stripe returned you to LuxeStay, but the payment could not be recorded automatically.
    </p>

    <div class="payment-note">
        <strong><?= htmlspecialchars($confirmationMessage) ?></strong>
        <p>
            If your Stripe dashboard shows the payment as successful, refresh this page once or open My Payments.
        </p>
    </div>

    <a
        href="/views/payments/index.php"
        class="payment-button"
    >
        View My Payments
    </a>

</section>

</main>


<footer>

<div>

    <strong>
        LuxeStay
    </strong>

    <p>
        Secure hotel reservation payments.
    </p>

</div>

</footer>

</body>

</html>