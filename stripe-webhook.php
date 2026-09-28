<?php

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/models/Payment.php';
require_once __DIR__ . '/models/Booking.php';

$stripeClient = null;

$stripeConfig = require __DIR__ . '/config/stripe.php';

$payload = @file_get_contents('php://input');

$sigHeader = $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '';

$webhookSecret =
    $stripeConfig['webhook_secret'] ?? '';

/*
|--------------------------------------------------------------------------
| BASIC VALIDATION
|--------------------------------------------------------------------------
*/

if ($payload === false || $payload === '') {
    http_response_code(400);
    exit('Empty webhook payload.');
}

if ($webhookSecret === '') {
    http_response_code(500);
    exit('Stripe webhook secret is not configured.');
}

/*
|--------------------------------------------------------------------------
| VERIFY STRIPE WEBHOOK
|--------------------------------------------------------------------------
*/

try {

    /*
     * Verify that the webhook really came from Stripe.
     */
    $event = \Stripe\Webhook::constructEvent(
        $payload,
        $sigHeader,
        $webhookSecret
    );

} catch (\UnexpectedValueException $e) {

    http_response_code(400);
    exit('Invalid webhook payload.');

} catch (\Stripe\Exception\SignatureVerificationException $e) {

    http_response_code(400);
    exit('Invalid webhook signature.');

} catch (Exception $e) {

    http_response_code(400);
    exit('Webhook verification failed.');
}


/*
|--------------------------------------------------------------------------
| HANDLE CHECKOUT SESSION COMPLETED
|--------------------------------------------------------------------------
*/

$stripe = new \Stripe\StripeClient($stripeConfig['secret_key'] ?? '');

if ($event->type === 'checkout.session.completed') {

    $session = $event->data->object;

    /*
     * Stripe must report that the payment is actually paid.
     */
    if (($session->payment_status ?? '') !== 'paid') {

        http_response_code(200);

        exit('Payment not completed.');
    }


    /*
     * Get reservation/user information
     * from Stripe metadata.
     */
    $reservationId = (int) (
        $session->metadata->reservation_id ?? 0
    );

    $userId = (int) (
        $session->metadata->user_id ?? 0
    );


    if ($reservationId <= 0 || $userId <= 0) {

        http_response_code(400);

        exit('Missing payment metadata.');
    }


    /*
     * Stripe Checkout Session ID.
     *
     * This is stored as the payment transaction reference.
     */
    $transactionReference =
        (string) $session->id;


    /*
     * Stripe stores money in cents.
     */
    $amount =
        ((int) ($session->amount_total ?? 0)) / 100;


    if ($amount <= 0) {

        http_response_code(400);

        exit('Invalid payment amount.');
    }


    /*
    |--------------------------------------------------------------------------
    | DATABASE PROCESSING
    |--------------------------------------------------------------------------
    */

    try {

        // Ensures older installations have the bookings table before
        // the first successful payment is recorded.
        $bookingModel = new Booking();
        $paymentModel =
            new Payment();


        /*
         * Get the reservation.
         *
         * Your existing Payment model already provides this.
         */
        $reservation =
            $paymentModel->getWebhookReservation(
                $reservationId
            );


        if (!$reservation) {

            http_response_code(400);

            exit('Reservation not found.');
        }


        /*
         * Make sure this payment belongs
         * to the correct customer.
         */
        if (
            (int) $reservation['user_id']
            !==
            $userId
        ) {

            http_response_code(400);

            exit('Payment ownership mismatch.');
        }


        /*
         * Verify the amount received from Stripe.
         */
        $expectedAmount =
            round(
                (float) $reservation['expected_amount'],
                2
            );


        if (
            abs(
                $amount -
                $expectedAmount
            ) > 0.01
        ) {

            http_response_code(400);

            exit('Payment amount mismatch.');
        }


        /*
        |--------------------------------------------------------------------------
        | STEP 1: CHECK EXISTING PAYMENT
        |--------------------------------------------------------------------------
        |
        | Stripe can send the same webhook multiple times.
        |
        | IMPORTANT:
        |
        | We DO NOT immediately exit if the payment already exists.
        |
        | Why?
        |
        | Because the payment might have been recorded successfully,
        | while booking creation failed.
        |
        | We therefore continue to the booking check.
        |
        |--------------------------------------------------------------------------
        */

        $existingPayment =
            $paymentModel->getPaymentByReservation(
                $reservationId
            );


        $paymentId = 0;


        if ($existingPayment) {

            $existingReference =
                (string) (
                    $existingPayment[
                        'transaction_reference'
                    ] ?? ''
                );


            $existingStatus =
                strtolower(
                    trim(
                        (string) (
                            $existingPayment['status']
                            ?? ''
                        )
                    )
                );


            /*
             * If another Stripe transaction/reference
             * is already associated with this reservation,
             * don't create another payment.
             */
            if (
                $existingReference !== ''
                &&
                $existingReference !==
                $transactionReference
            ) {

                /*
                 * If the existing payment is already paid,
                 * do not create another payment.
                 */
                if ($existingStatus === 'paid') {

                    $paymentId =
                        (int) $existingPayment['id'];

                } else {

                    http_response_code(400);

                    exit(
                        'Another payment already exists for this reservation.'
                    );
                }
            }

            /*
             * Existing payment is already the same
             * Stripe payment.
             */
            elseif (
                $existingReference ===
                $transactionReference
            ) {

                $paymentId =
                    (int) $existingPayment['id'];
            }

            /*
             * Existing payment is paid.
             */
            elseif ($existingStatus === 'paid') {

                $paymentId =
                    (int) $existingPayment['id'];
            }

        }


        /*
        |--------------------------------------------------------------------------
        | ENFORCE THE 10-MINUTE PAYMENT DEADLINE
        |--------------------------------------------------------------------------
        |
        | Stripe can deliver a signed webhook after the customer's browser
        | has already left the payment page. The server must therefore apply
        | the same deadline independently of the browser.
        */

        $deadline = !empty($reservation['payment_deadline_at'])
            ? strtotime($reservation['payment_deadline_at'])
            : false;

        if (
            ($reservation['status'] ?? '') !== 'confirmed'
            || $deadline === false
            || $deadline <= time()
        ) {
            $paymentIntent = (string) ($session->payment_intent ?? '');

            if ($paymentIntent !== '') {
                try {
                    $stripe->refunds->create(
                        [
                            'payment_intent' => $paymentIntent,
                            'metadata' => [
                                'reservation_id' => (string) $reservationId,
                                'reason' => 'reservation_payment_deadline_expired'
                            ]
                        ],
                        [
                            'idempotency_key' => 'late-payment-refund-' . $transactionReference
                        ]
                    );
                } catch (\Stripe\Exception\ApiErrorException $refundError) {
                    error_log('Late payment refund failed: ' . $refundError->getMessage());
                    http_response_code(500);
                    exit('Late payment refund could not be completed.');
                }
            }

            http_response_code(200);
            exit('Payment arrived after the 10-minute deadline and was refunded.');
        }


        /*
        |--------------------------------------------------------------------------
        | STEP 2: CREATE PAYMENT IF NECESSARY
        |--------------------------------------------------------------------------
        */

        if ($paymentId <= 0) {

            /*
             * Create the payment record only after
             * Stripe's signed webhook confirms payment.
             */
            $paymentId =
                $paymentModel->createPayment(
                    $reservationId,
                    $amount,
                    'Stripe',
                    $transactionReference
                );
        }


        /*
        |--------------------------------------------------------------------------
        | STEP 3: CHECK WHETHER BOOKING ALREADY EXISTS
        |--------------------------------------------------------------------------
        */

        $db =
            Database::connect();


        $bookingStmt =
            $db->prepare("
                SELECT
                    id,
                    booking_reference
                FROM bookings
                WHERE reservation_id = ?
                LIMIT 1
            ");


        $bookingStmt->execute([
            $reservationId
        ]);


        $existingBooking =
            $bookingStmt->fetch(
                PDO::FETCH_ASSOC
            );


        /*
        |--------------------------------------------------------------------------
        | STEP 4: CREATE BOOKING ONLY IF IT DOES NOT EXIST
        |--------------------------------------------------------------------------
        */

        if (!$existingBooking) {

            /*
             * Get the complete reservation information
             * required by the bookings table.
             */
            $reservationStmt =
                $db->prepare("
                    SELECT
                        r.id,
                        r.user_id,
                        r.room_id,
                        r.check_in,
                        r.check_out,
                        r.guests,
                        r.special_requests,
                        r.status,
                        r.payment_deadline_at,
                        rm.price AS price
                    FROM reservations r
                    INNER JOIN rooms rm ON rm.id = r.room_id
                    WHERE r.id = ?
                    LIMIT 1
                ");


            $reservationStmt->execute([
                $reservationId
            ]);


            $bookingReservation =
                $reservationStmt->fetch(
                    PDO::FETCH_ASSOC
                );


            if (!$bookingReservation) {

                http_response_code(500);

                exit(
                    'Reservation could not be loaded for booking.'
                );
            }


            /*
             * Make sure the reservation belongs
             * to the same customer.
             */
            if (
                (int) $bookingReservation['user_id']
                !==
                $userId
            ) {

                http_response_code(400);

                exit(
                    'Booking ownership mismatch.'
                );
            }


            /*
             * Generate booking reference.
             *
             * Example:
             *
             * BK-20260925-A81F2C7D
             */
            $bookingReference =
                'BK-' .
                date('Ymd') .
                '-' .
                strtoupper(
                    bin2hex(
                        random_bytes(4)
                    )
                );


            /*
             * Insert the final booking.
             *
             * IMPORTANT:
             *
             * This happens ONLY after Stripe confirms
             * that the payment is paid.
             */
            $bookingInsert =
                $db->prepare("
                    INSERT INTO bookings
                    (
                        reservation_id,
                        booking_reference,
                        user_id,
                        room_id,
                        check_in,
                        check_out,
                        guests,
                        special_requests,
                        total_amount,
                        status,
                        created_at
                    )
                    VALUES
                    (
                        ?,
                        ?,
                        ?,
                        ?,
                        ?,
                        ?,
                        ?,
                        ?,
                        ?,
                        'confirmed',
                        NOW()
                    )
                ");


            try {

                $bookingInsert->execute([
                    $reservationId,
                    $bookingReference,
                    (int) $bookingReservation['user_id'],
                    (int) $bookingReservation['room_id'],
                    $bookingReservation['check_in'],
                    $bookingReservation['check_out'],
                    (int) $bookingReservation['guests'],
                    $bookingReservation['special_requests'] ?? '',
                    $amount
                ]);

            } catch (PDOException $bookingException) {

                /*
                 * If another webhook request created the booking
                 * at exactly the same time, the UNIQUE
                 * reservation_id constraint protects us.
                 *
                 * Re-check the table before treating it as
                 * a real failure.
                 */
                $checkBooking =
                    $db->prepare("
                        SELECT id
                        FROM bookings
                        WHERE reservation_id = ?
                        LIMIT 1
                    ");

                $checkBooking->execute([
                    $reservationId
                ]);

                $bookingNowExists =
                    $checkBooking->fetchColumn();


                if (!$bookingNowExists) {

                    /*
                     * Tell Stripe to retry.
                     */
                    http_response_code(500);

                    exit(
                        'Booking creation failed.'
                    );
                }
            }
        }


        /*
        |--------------------------------------------------------------------------
        | SUCCESS
        |--------------------------------------------------------------------------
        */

        http_response_code(200);

        echo 'Payment and booking processed successfully.';

        exit;


    } catch (PDOException $e) {

        /*
         * Return an error so Stripe retries the webhook.
         */
        http_response_code(500);

        exit('Database error.');


    } catch (RuntimeException $e) {

        /*
         * Your existing late-payment handling.
         *
         * If the reservation payment deadline has expired,
         * attempt an automatic Stripe refund.
         */
        $paymentIntent =
            (string) (
                $session->payment_intent ?? ''
            );


        if ($paymentIntent === '') {

            http_response_code(500);

            exit(
                'Late payment requires manual review.'
            );
        }


        try {

            $stripe =
                new \Stripe\StripeClient(
                    $stripeConfig['secret_key']
                );


            $stripe->refunds->create(
                [
                    'payment_intent' =>
                        $paymentIntent,

                    'metadata' => [
                        'reservation_id' =>
                            (string) $reservationId,

                        'reason' =>
                            'reservation_payment_deadline_expired'
                    ]
                ],
                [
                    'idempotency_key' =>
                        'late-payment-refund-' .
                        $transactionReference
                ]
            );


            http_response_code(200);

            exit(
                'Late payment refunded.'
            );


        } catch (Exception $refundException) {

            http_response_code(500);

            exit(
                'Late payment refund requires retry.'
            );
        }
    }
}


/*
|--------------------------------------------------------------------------
| OTHER STRIPE EVENTS
|--------------------------------------------------------------------------
|
| We don't need to process them yet.
|
|--------------------------------------------------------------------------
*/

http_response_code(200);

echo 'Event received.';