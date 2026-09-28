<?php

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../controllers/ReservationController.php';
require_once __DIR__ . '/../../models/Reservation.php';

requireLogin();

(new Reservation())->expireStaleReservations();

$userId =
    (int) ($_SESSION['user']['id'] ?? 0);

$reservationId =
    isset($_GET['id'])
        ? (int) $_GET['id']
        : 0;

$message = (string) ($_GET['message'] ?? '');
$messageType = 'success';

/*
|--------------------------------------------------------------------------
| Cancel Reservation
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrfToken();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $reservationId =
        (int) ($_POST['reservation_id'] ?? 0);

    if ($reservationId > 0) {

        $reservationController =
            new ReservationController();

        $result =
            $reservationController->requestCancellation(
                $reservationId,
            $userId,
            trim($_POST['cancellation_reason'] ?? ''),
            trim($_POST['cancellation_remark'] ?? '')
        );

        if ($result['success']) {

            header(
                'Location: /views/reservations/cancel.php?id=' .
                $reservationId . '&message=' . urlencode($result['message'])
            );

            exit;

        } else {

            $message =
                $result['message']
                ?? 'Unable to cancel reservation.';

            $messageType = 'error';
        }
    }
}


/*
|--------------------------------------------------------------------------
| Get Reservation Details
|--------------------------------------------------------------------------
*/

$reservation = null;

if ($reservationId > 0) {

    $db = Database::connect();

    $stmt = $db->prepare("
        SELECT
            r.*,
            rm.room_type AS room_name,
            rm.price
        FROM reservations r

        INNER JOIN rooms rm
            ON r.room_id = rm.id

        WHERE r.id = ?
          AND r.user_id = ?

        LIMIT 1
    ");

    $stmt->execute([
        $reservationId,
        $userId
    ]);

    $reservation =
        $stmt->fetch(PDO::FETCH_ASSOC);
}


/*
|--------------------------------------------------------------------------
| Invalid Reservation
|--------------------------------------------------------------------------
*/

if (!$reservation) {

    header(
        'Location: /views/reservations/index.php'
    );

    exit;
}

$paymentStmt = $db->prepare("
    SELECT id
    FROM payments
    WHERE reservation_id = ?
      AND LOWER(TRIM(status)) = 'paid'
    ORDER BY id DESC
    LIMIT 1
");

$paymentStmt->execute([
    $reservationId
]);

$hasPaidPayment = (bool) $paymentStmt->fetchColumn();

$refundStmt = $db->prepare("
    SELECT amount, service_charge, refund_amount, refund_reference, refunded_at
    FROM payments
    WHERE reservation_id = ?
      AND LOWER(TRIM(status)) = 'refunded'
    ORDER BY id DESC
    LIMIT 1
");
$refundStmt->execute([$reservationId]);
$refundDetails = $refundStmt->fetch(PDO::FETCH_ASSOC) ?: null;

if ($reservation['status'] !== 'cancel_requested'
    && $messageType === 'success') {
    $message = '';
}

$deadlineTimestamp = !empty($reservation['payment_deadline_at'])
    ? strtotime($reservation['payment_deadline_at'])
    : 0;
$deadlineRemaining = max(0, $deadlineTimestamp - time());
$hasPaymentDeadline = !empty($reservation['payment_deadline_at']);
$isDeadlineExpired = !$hasPaymentDeadline || $deadlineRemaining <= 0;
$isCancellationAllowed = !empty($reservation['check_in']) && $reservation['check_in'] > date('Y-m-d');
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
    Reservation Details | <?= htmlspecialchars(APP_NAME) ?>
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

    .reservation-message {
        max-width: 900px;
        margin: 20px auto;
        padding: 15px;
        border-radius: 8px;
        font-weight: 600;
    }

    .reservation-message.error {
        background: #fef2f2;
        border: 1px solid #fecaca;
        color: #991b1b;
    }

    .reservation-message.success {
        background: #ecfdf3;
        border: 1px solid #bbf7d0;
        color: #166534;
    }

    .cancel-button {
        padding: 12px 20px;
        border: none;
        border-radius: 8px;
        background: #dc2626;
        color: #ffffff;
        font-weight: 700;
        cursor: pointer;
        font-size: 15px;
    }

    .cancel-button:hover {
        background: #b91c1c;
    }

    .status-panel {
        max-width: 900px;
        margin: 0 auto 28px;
        padding: 22px 26px;
        border-radius: 12px;
        border: 1px solid;
        text-align: left;
    }

    .status-panel h2 {
        margin: 0 0 6px;
    }

    .status-panel p {
        margin: 0;
    }

    .status-panel.pending {
        background: #fff8e6;
        border-color: #f1d48a;
        color: #765b12;
    }

    .status-panel.confirmed {
        background: #ecfdf3;
        border-color: #bbf7d0;
        color: #166534;
    }

    .status-panel.cancelled {
        background: #fef2f2;
        border-color: #fecaca;
        color: #991b1b;
    }

    .status-panel.cancel-requested {
        background: #fff8e6;
        border-color: #f1d48a;
        color: #765b12;
    }

    .payment-button {
        display: inline-block;
        padding: 13px 22px;
        border: 0;
        border-radius: 8px;
        background: #b9954b;
        color: #ffffff;
        font-weight: 700;
        cursor: pointer;
        font-size: 15px;
    }

    .payment-button:hover {
        background: #987735;
    }

</style>

</head>

<body class="customer-ui">

<?php require __DIR__ . '/../partials/site-header.php'; ?>


<main>


<section class="welcome">

    <p class="eyebrow">
        LUXESTAY RESERVATION
    </p>

    <h1>
        Reservation #<?= (int) $reservation['id'] ?>
    </h1>

    <p>
        Here are the complete details of your reservation.
    </p>

</section>

<?php if ($reservation['status'] === 'pending' && $isCancellationAllowed): ?>

    <div class="status-panel pending">

        <h2>Waiting for Admin Approval</h2>

        <p>
            Your reservation has been created successfully and is waiting
            for administrator approval. Payment will become available after
            your reservation is approved.
        </p>

    </div>

<?php elseif ($reservation['status'] === 'confirmed' && !$hasPaidPayment): ?>

    <?php if ($isDeadlineExpired): ?>
        <div class="status-panel cancelled">
            <h2>Payment Deadline Expired</h2>
            <p>
                The 10-minute payment deadline for this reservation has expired. This reservation has been cancelled and the room has become available again.
            </p>
        </div>
    <?php else: ?>
        <div class="status-panel confirmed">
            <h2>Reservation Confirmed — Awaiting Payment</h2>
            <p>
                You have 10 minutes to complete payment for this reservation. If payment is not completed before the deadline, the reservation will be cancelled and the room will become available again.
            </p>
            <p style="margin-top: 10px; font-weight: 700; color: #b45309;" id="payment-timer-container">
                ⏱ Payment deadline: <span id="payment-countdown">Calculating...</span>
            </p>
        </div>
    <?php endif; ?>

<?php elseif ($reservation['status'] === 'confirmed' && $hasPaidPayment): ?>

    <div class="status-panel confirmed">
        <h2>Payment Completed</h2>
        <p>Your reservation is confirmed and payment has been completed.</p>
    </div>

<?php elseif (in_array($reservation['status'], ['pending', 'confirmed', 'approved'], true) && !$isCancellationAllowed): ?>

            <div class="status-panel cancelled">
                <h2>Cancellation Unavailable</h2>
                <p>This reservation can only be cancelled before the booked check-in date. The cancellation window has now closed.</p>
            </div>

        <?php elseif ($reservation['status'] === 'expired'): ?>

    <div class="status-panel cancelled">
        <h2>Reservation Expired</h2>
        <p>
            This reservation has expired because payment was not completed within the 10-minute deadline. The room hold has been released and made available again.
        </p>
    </div>

<?php elseif ($reservation['status'] === 'cancelled'): ?>

    <div class="status-panel cancelled">

        <h2>Reservation Cancelled</h2>

        <p>
            This reservation is no longer active and cannot be paid.
        </p>

    </div>

<?php elseif ($reservation['status'] === 'cancel_requested'): ?>

    <div class="status-panel cancel-requested">
        <h2>Cancellation Requested</h2>
        <p>Waiting for Admin Approval</p>
    </div>

<?php endif; ?>


<?php if ($message !== ''): ?>

    <div
        class="reservation-message <?= htmlspecialchars($messageType) ?>"
    >

        <?= htmlspecialchars($message) ?>

    </div>

<?php endif; ?>


<section class="welcome">

    <div class="cards">


        <article>

            <p class="eyebrow">
                ROOM
            </p>

            <h2>
                <?= htmlspecialchars(
                    $reservation['room_name'] ?? 'Room'
                ) ?>
            </h2>

            <p>

                <strong>
                    Price:
                </strong>

                $<?= htmlspecialchars(
                    number_format(
                        (float) $reservation['price'],
                        2
                    )
                ) ?>

                / night

            </p>

        </article>


        <article>

            <p class="eyebrow">
                STAY DETAILS
            </p>

            <p>

                <strong>
                    Check-in:
                </strong>

                <?= htmlspecialchars(
                    $reservation['check_in']
                ) ?>

            </p>

            <p>

                <strong>
                    Check-out:
                </strong>

                <?= htmlspecialchars(
                    $reservation['check_out']
                ) ?>

            </p>

            <p>

                <strong>
                    Guests:
                </strong>

                <?= (int) $reservation['guests'] ?>

            </p>

        </article>


        <article>

            <p class="eyebrow">
                RESERVATION STATUS
            </p>

            <h2>
                <?= htmlspecialchars(
                    ucfirst($reservation['status'])
                ) ?>
            </h2>

            <p>

                <strong>
                    Booked On:
                </strong>

                <?= htmlspecialchars(
                    $reservation['created_at']
                ) ?>

            </p>

        </article>


        <?php if (!empty($reservation['special_requests'])): ?>

            <article>

                <p class="eyebrow">
                    SPECIAL REQUESTS
                </p>

                <p>

                    <?= htmlspecialchars(
                        $reservation['special_requests']
                    ) ?>

                </p>

            </article>

        <?php endif; ?>


    </div>


    <div class="hero-buttons">

        <a href="/views/reservations/index.php">
            ← Back to My Reservations
        </a>


        <?php if ($reservation['status'] === 'pending'): ?>

            <form
                method="POST"
                style="display: inline;"
                onsubmit="
                    return confirm(
                        'Are you sure you want to cancel this reservation?'
                    );
                "
            >
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken(), ENT_QUOTES) ?>">

                <input
                    type="hidden"
                    name="reservation_id"
                    value="<?= (int) $reservation['id'] ?>"
                >

                <label for="cancellation_reason">Cancellation reason</label>
                <select id="cancellation_reason" name="cancellation_reason" required>
                    <option value="">Select a reason</option>
                    <option value="Change of plans">Change of plans</option>
                    <option value="Travel disruption">Travel disruption</option>
                    <option value="Found another accommodation">Found another accommodation</option>
                    <option value="Other">Other</option>
                </select>

                <label for="cancellation_remark">Additional remark (optional)</label>
                <textarea id="cancellation_remark" name="cancellation_remark" rows="3"></textarea>

                <button
                    type="submit"
                    class="cancel-button"
                >
                    Request Cancellation
                </button>

            </form>

        <?php elseif ($reservation['status'] === 'confirmed' && $isCancellationAllowed): ?>

            <?php if (!$hasPaidPayment): ?>

                <?php if (!$isDeadlineExpired): ?>
                    <form
                        method="POST"
                        action="/views/payments/index.php"
                        style="display: inline;"
                    >
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken(), ENT_QUOTES) ?>">

                        <input
                            type="hidden"
                            name="action"
                            value="start_payment"
                        >

                        <input
                            type="hidden"
                            name="reservation_id"
                            value="<?= (int) $reservation['id'] ?>"
                        >

                        <button
                            type="submit"
                            class="payment-button"
                        >
                            Proceed to Payment →
                        </button>

                    </form>
                <?php else: ?>
                    <p style="color: #b91c1c; font-weight: 600;">
                        Payment deadline expired. This reservation can no longer be paid.
                    </p>
                <?php endif; ?>

            <?php else: ?>

                <p>
                    Payment has already been completed for this reservation.
                </p>

            <?php endif; ?>

            <form
                method="POST"
                style="display: inline;"
                onsubmit="
                    return confirm(
                        'Are you sure you want to cancel this reservation?'
                    );
                "
            >
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken(), ENT_QUOTES) ?>">

                <input
                    type="hidden"
                    name="reservation_id"
                    value="<?= (int) $reservation['id'] ?>"
                >

                <label for="cancellation_reason_confirmed">Cancellation reason</label>
                <select id="cancellation_reason_confirmed" name="cancellation_reason" required>
                    <option value="">Select a reason</option>
                    <option value="Change of plans">Change of plans</option>
                    <option value="Travel disruption">Travel disruption</option>
                    <option value="Found another accommodation">Found another accommodation</option>
                    <option value="Other">Other</option>
                </select>

                <label for="cancellation_remark_confirmed">Additional remark (optional)</label>
                <textarea id="cancellation_remark_confirmed" name="cancellation_remark" rows="3"></textarea>

                <button
                    type="submit"
                    class="cancel-button"
                >
                    Request Cancellation
                </button>

            </form>

        <?php elseif ($reservation['status'] === 'expired'): ?>

            <p style="color: #b91c1c; font-weight: 600;">
                This reservation has expired because payment was not completed within the 10-minute deadline.
            </p>

        <?php elseif ($reservation['status'] === 'cancelled'): ?>

            <p>
                This reservation has already been cancelled.
            </p>

            <?php if ($refundDetails): ?>
                <article>
                    <p class="eyebrow">REFUND DETAILS</p>
                    <p><strong>Original Payment:</strong> $<?= number_format((float) $refundDetails['amount'], 2) ?></p>
                    <p><strong>Service Charge (10%):</strong> $<?= number_format((float) $refundDetails['service_charge'], 2) ?></p>
                    <p><strong>Refund Amount:</strong> $<?= number_format((float) $refundDetails['refund_amount'], 2) ?></p>
                    <p><strong>Refund Reference:</strong> <?= htmlspecialchars($refundDetails['refund_reference']) ?></p>
                    <p><strong>Refund Date:</strong> <?= htmlspecialchars($refundDetails['refunded_at']) ?></p>
                </article>
            <?php endif; ?>

        <?php elseif ($reservation['status'] === 'cancel_requested'): ?>

            <p>Cancellation Request Submitted. Waiting for Admin Approval.</p>

        <?php endif; ?>


    </div>

</section>


</main>


<footer>

<div>

    <strong>
        LuxeStay
    </strong>

    <p>
        Excellence in hospitality and refined comfort.
    </p>

</div>

</footer>

<?php if (!empty($deadlineRemaining) && $deadlineRemaining > 0 && !$hasPaidPayment && ($reservation['status'] ?? '') === 'confirmed'): ?>
<script>
(function() {
    let remaining = <?= (int) $deadlineRemaining ?>;
    const countdownEl = document.getElementById('payment-countdown');
    if (!countdownEl) return;

    function updateTimer() {
        if (remaining <= 0) {
            countdownEl.textContent = 'Expired (00:00)';
            const paymentBtn = document.querySelector('.payment-button');
            if (paymentBtn) {
                paymentBtn.disabled = true;
                paymentBtn.textContent = 'Payment Deadline Expired';
                paymentBtn.style.opacity = '0.5';
                paymentBtn.style.cursor = 'not-allowed';
            }
            return;
        }
        const m = Math.floor(remaining / 60);
        const s = remaining % 60;
        countdownEl.textContent = String(m).padStart(2, '0') + ':' + String(s).padStart(2, '0');
        remaining--;
        setTimeout(updateTimer, 1000);
    }
    updateTimer();
})();
</script>
<?php endif; ?>

</body>

</html>