<?php

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/stripe.php';
require_once __DIR__ . '/../models/Payment.php';
require_once __DIR__ . '/../models/Reservation.php';
require_once __DIR__ . '/../models/Booking.php';

require_once __DIR__ . '/../vendor/autoload.php';

use Stripe\StripeClient;

class PaymentController
{
    private Payment $paymentModel;
    private StripeClient $stripe;

    public function __construct()
    {
        $this->paymentModel = new Payment();

        $stripeConfig = require __DIR__ . '/../config/stripe.php';

        if (
            empty($stripeConfig['secret_key']) ||
            !str_starts_with(
                $stripeConfig['secret_key'],
                'sk_test_'
            )
        ) {
            throw new Exception(
                'Stripe test secret key is not configured correctly.'
            );
        }

        $this->stripe = new StripeClient(
            $stripeConfig['secret_key']
        );
    }


    /*
    |--------------------------------------------------------------------------
    | Get reservation for payment
    |--------------------------------------------------------------------------
    */

    public function getReservationForPayment(
        int $reservationId,
        int $userId
    ): array {

        (new Reservation())->expireStaleReservations();

        if ($reservationId <= 0) {
            return [
                'success' => false,
                'message' => 'Invalid reservation.'
            ];
        }

        if ($userId <= 0) {
            return [
                'success' => false,
                'message' => 'Invalid user.'
            ];
        }

        $reservation =
            $this->paymentModel->getReservationForPayment(
                $reservationId,
                $userId
            );

        if (!$reservation) {
            return [
                'success' => false,
                'message' =>
                    'This reservation is no longer available for payment. The 10-minute payment deadline may have expired, or the reservation may no longer be confirmed.'
            ];
        }

        $deadline = trim(
            (string)($reservation['payment_deadline_at'] ?? '')
        );

        if ($deadline === '') {
            return [
                'success' => false,
                'message' => 'This reservation does not have an active 10-minute payment window.'
            ];
        }

        try {
            $deadlineTimestamp = (new DateTime($deadline))->getTimestamp();
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => 'The payment deadline could not be verified.'
            ];
        }

        if ($deadlineTimestamp <= time()) {
            return [
                'success' => false,
                'message' => 'The 10-minute payment deadline has expired. Payment cannot be started.'
            ];
        }

        return [
            'success' => true,
            'reservation' => $reservation
        ];
    }


    /*
    |--------------------------------------------------------------------------
    | Get existing payment
    |--------------------------------------------------------------------------
    */

    public function getPaymentByReservation(
        int $reservationId
    ): ?array {

        if ($reservationId <= 0) {
            return null;
        }

        return $this->paymentModel
            ->getPaymentByReservation($reservationId);
    }


    /*
    |--------------------------------------------------------------------------
    | Create Stripe Checkout Session
    |--------------------------------------------------------------------------
    */

    public function createCheckoutSession(
        int $reservationId,
        int $userId
    ): array {

        $reservationResult =
            $this->getReservationForPayment(
                $reservationId,
                $userId
            );

        if (!$reservationResult['success']) {
            return $reservationResult;
        }

        $reservation =
            $reservationResult['reservation'];


        /*
        |--------------------------------------------------------------------------
        | Prevent payment if already paid
        |--------------------------------------------------------------------------
        */

        $existingPayment =
            $this->paymentModel
                ->getPaymentByReservation(
                    $reservationId
                );

        if ($existingPayment) {

            $status = strtolower(
                trim(
                    (string)(
                        $existingPayment['status'] ?? ''
                    )
                )
            );

            if ($status === 'paid') {

                return [
                    'success' => false,
                    'message' =>
                        'This reservation has already been paid.'
                ];
            }
        }


        /*
        |--------------------------------------------------------------------------
        | Calculate number of nights
        |--------------------------------------------------------------------------
        */

        try {

            $checkIn = new DateTime(
                $reservation['check_in']
            );

            $checkOut = new DateTime(
                $reservation['check_out']
            );

            $nights =
                $checkIn->diff($checkOut)->days;

        } catch (Exception $e) {

            return [
                'success' => false,
                'message' =>
                    'Invalid reservation dates.'
            ];
        }


        if ($nights < 1) {
            $nights = 1;
        }


        /*
        |--------------------------------------------------------------------------
        | Calculate total
        |--------------------------------------------------------------------------
        */

        $pricePerNight =
            (float)$reservation['price'];

        $totalAmount =
            $nights * $pricePerNight;


        if ($totalAmount <= 0) {

            return [
                'success' => false,
                'message' =>
                    'Invalid payment amount.'
            ];
        }


        /*
        |--------------------------------------------------------------------------
        | Stripe uses the smallest currency unit.
        |
        | Example:
        | $100.00 = 10000 cents
        |--------------------------------------------------------------------------
        */

        $amountInCents =
            (int)round($totalAmount * 100);


        /*
        |--------------------------------------------------------------------------
        | Create Stripe Checkout Session
        |--------------------------------------------------------------------------
        */

        try {

            $checkoutSession =
                $this->stripe
                    ->checkout
                    ->sessions
                    ->create([

                        'mode' => 'payment',

                        'line_items' => [

                            [
                                'price_data' => [

                                    'currency' => 'usd',

                                    'product_data' => [

                                        'name' =>
                                            'LuxeStay - ' .
                                            $reservation['room_name'],

                                        'description' =>
                                            $nights .
                                            ' night(s) hotel reservation'
                                    ],

                                    'unit_amount' =>
                                        $amountInCents
                                ],

                                'quantity' => 1
                            ]
                        ],


                        /*
                        |--------------------------------------------------------------------------
                        | Customer information
                        |--------------------------------------------------------------------------
                        */

                        'customer_email' =>
                            $reservation['customer_email'],


                        /*
                        |--------------------------------------------------------------------------
                        | Metadata
                        |--------------------------------------------------------------------------
                        |
                        | This lets our webhook identify exactly
                        | which LuxeStay reservation was paid.
                        |--------------------------------------------------------------------------
                        */

                        'metadata' => [

                            'reservation_id' =>
                                (string)$reservationId,

                            'user_id' =>
                                (string)$userId
                        ],


                        /*
                        |--------------------------------------------------------------------------
                        | Stripe → LuxeStay
                        |--------------------------------------------------------------------------
                        */

                        'success_url' =>
                            BASE_URL .
                            '/views/payments/success.php' .
                            '?session_id={CHECKOUT_SESSION_ID}',


                        /*
                        |--------------------------------------------------------------------------
                        | Customer cancels Stripe payment
                        |--------------------------------------------------------------------------
                        */

                        'cancel_url' =>
                            BASE_URL .
                            '/views/payments/index.php'
                    ]);


            return [

                'success' => true,

                'session_id' =>
                    $checkoutSession->id,

                'checkout_url' =>
                    $checkoutSession->url,

                'amount' =>
                    $totalAmount,

                'message' =>
                    'Stripe Checkout session created successfully.'
            ];


        } catch (Exception $e) {

            error_log(
                'Stripe Checkout Error: ' .
                $e->getMessage()
            );

            return [

                'success' => false,

                'message' =>
                    'Unable to start Stripe payment. Please try again.'
            ];
        }
    }


    /**
     * Confirm a Stripe Checkout Session after Stripe redirects the customer
     * back to LuxeStay.
     *
     * The webhook remains the primary server-to-server confirmation path.
     * This method is a safe return-page fallback for local development and
     * any environment where the browser return reaches the app before the
     * webhook has been delivered.
     */
    public function confirmCheckoutSession(
        string $sessionId,
        int $userId
    ): array {
        $sessionId = trim($sessionId);

        if ($sessionId === '' || $userId <= 0) {
            return [
                'success' => false,
                'message' => 'Invalid payment session.'
            ];
        }

        try {
            $session = $this->stripe->checkout->sessions->retrieve(
                $sessionId,
                []
            );

            if (($session->mode ?? '') !== 'payment') {
                return [
                    'success' => false,
                    'message' => 'Invalid Stripe payment session.'
                ];
            }

            if (($session->payment_status ?? '') !== 'paid') {
                return [
                    'success' => false,
                    'message' => 'Stripe has not confirmed this payment yet.'
                ];
            }

            $reservationId = (int) (
                $session->metadata->reservation_id ?? 0
            );

            $metadataUserId = (int) (
                $session->metadata->user_id ?? 0
            );

            if ($reservationId <= 0 || $metadataUserId <= 0) {
                return [
                    'success' => false,
                    'message' => 'Payment session metadata is incomplete.'
                ];
            }

            if ($metadataUserId !== $userId) {
                return [
                    'success' => false,
                    'message' => 'This payment does not belong to the logged-in user.'
                ];
            }

            $reservationModel = new Reservation();
            $reservation = $reservationModel->getById($reservationId);

            if (!$reservation) {
                return [
                    'success' => false,
                    'message' => 'Reservation not found.'
                ];
            }

            if ((int) $reservation['user_id'] !== $userId) {
                return [
                    'success' => false,
                    'message' => 'Reservation ownership mismatch.'
                ];
            }

            $amount = ((int) ($session->amount_total ?? 0)) / 100;

            $checkIn = new DateTime($reservation['check_in']);
            $checkOut = new DateTime($reservation['check_out']);
            $nights = max(1, $checkIn->diff($checkOut)->days);
            $expectedAmount = round(
                $nights * (float) $reservation['room_price'],
                2
            );

            if ($amount <= 0 || abs($amount - $expectedAmount) > 0.01) {
                return [
                    'success' => false,
                    'message' => 'Payment amount does not match the reservation.'
                ];
            }

            /*
             * If the payment was already recorded by the webhook, reuse it.
             * This makes the browser return and webhook idempotent.
             */
            $existingPayment = $this->paymentModel
                ->getPaymentByReservation($reservationId);

            if ($existingPayment) {
                $existingStatus = strtolower(
                    trim((string) ($existingPayment['status'] ?? ''))
                );

                if ($existingStatus === 'paid') {
                    $booking = new Booking();
                    $booking->createFromReservation($reservation, (int) $existingPayment['id']);
                    return [
                        'success' => true,
                        'payment_id' => (int) $existingPayment['id'],
                        'reservation_id' => $reservationId,
                        'message' => 'Payment and booking already confirmed.'
                    ];
                }
            }

            /*
             * The 10-minute payment deadline is a real business rule.
             * A payment completed after the deadline must not be recorded
             * as a valid hotel payment. Refund it immediately instead.
             */
            $deadline = !empty($reservation['payment_deadline_at'])
                ? strtotime($reservation['payment_deadline_at'])
                : null;

            if (
                ($reservation['status'] ?? '') !== 'confirmed' ||
                ($deadline !== null && $deadline <= time())
            ) {
                $paymentIntent = (string) ($session->payment_intent ?? '');

                if ($paymentIntent === '') {
                    return [
                        'success' => false,
                        'message' => 'Payment was received after the reservation deadline and requires manual refund.'
                    ];
                }

                $this->stripe->refunds->create(
                    [
                        'payment_intent' => $paymentIntent,
                        'metadata' => [
                            'reservation_id' => (string) $reservationId,
                            'reason' => 'reservation_payment_deadline_expired'
                        ]
                    ],
                    [
                        'idempotency_key' => 'late-payment-refund-' . $sessionId
                    ]
                );

                return [
                    'success' => false,
                    'message' => 'Payment arrived after the 10-minute deadline and has been refunded.'
                ];
            }

            $paymentId = $this->paymentModel->createPayment(
                $reservationId,
                $amount,
                'Stripe',
                $sessionId
            );

            // A successful payment is the point at which the reservation
            // becomes a permanent booking. The unique reservation key makes
            // this safe if the browser return and webhook race each other.
            (new Booking())->createFromReservation($reservation, $paymentId);

            return [
                'success' => true,
                'payment_id' => $paymentId,
                'reservation_id' => $reservationId,
                'message' => 'Payment confirmed successfully.'
            ];

        } catch (\Stripe\Exception\ApiErrorException $e) {
            error_log('Stripe confirmation error: ' . $e->getMessage());

            return [
                'success' => false,
                'message' => 'Unable to confirm the Stripe payment right now.'
            ];

        } catch (RuntimeException $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];

        } catch (Exception $e) {
            error_log('Payment confirmation error: ' . $e->getMessage());

            return [
                'success' => false,
                'message' => 'Unable to confirm the payment.'
            ];
        }
    }


    /*
    |--------------------------------------------------------------------------
    | Direct payment is disabled
    |--------------------------------------------------------------------------
    |
    | Payments must now go through Stripe Checkout.
    |
    */

    public function processPayment(
        int $reservationId,
        int $userId
    ): array {

        return [

            'success' => false,

            'message' =>
                'Direct payment is disabled. Please use Stripe Checkout.'
        ];
    }


    /*
    |--------------------------------------------------------------------------
    | User payment history
    |--------------------------------------------------------------------------
    */

    public function userPayments(
        int $userId
    ): array {

        if ($userId <= 0) {
            return [];
        }

        return $this->paymentModel
            ->getUserPayments($userId);
    }
}
?>