<?php

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/controllers/ReservationController.php';

requireLogin();

$error = '';
$success = '';

$db = Database::connect();

/*
|--------------------------------------------------------------------------
| Get Room Types
|--------------------------------------------------------------------------
|
| We show room TYPES to customers.
| The system automatically assigns a physical room.
|
*/

$rooms = $db->query("
    SELECT
        room_type,
        MIN(price) AS price,
        MIN(capacity) AS capacity
    FROM rooms
    WHERE status = 'available'
    GROUP BY room_type
    ORDER BY MIN(price) ASC
")->fetchAll(PDO::FETCH_ASSOC);


/*
|--------------------------------------------------------------------------
| Selected Room Type
|--------------------------------------------------------------------------
*/

$roomType = trim(
    $_GET['room_type'] ?? ''
);

if ($roomType === '' && !empty($_GET['room_id'])) {
    $legacyRoom = $db->prepare(
        'SELECT room_type FROM rooms WHERE id = ? LIMIT 1'
    );
    $legacyRoom->execute([(int) $_GET['room_id']]);
    $roomType = (string) ($legacyRoom->fetchColumn() ?: '');
}


/*
|--------------------------------------------------------------------------
| Validate Selected Room Type
|--------------------------------------------------------------------------
*/

$selectedRoom = null;

foreach ($rooms as $room) {

    if ($room['room_type'] === $roomType) {
        $selectedRoom = $room;
        break;
    }
}

if ($roomType !== '' && !$selectedRoom) {
    $error = 'Please select a valid room type.';
}


/*
|--------------------------------------------------------------------------
| Handle Reservation
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verifyCsrfToken();

    if ($error === '') {

    $checkIn = trim($_POST['check_in'] ?? '');
    $checkOut = trim($_POST['check_out'] ?? '');
    $guests = (int) ($_POST['guests'] ?? 1);
    $specialRequests = trim(
        $_POST['special_requests'] ?? ''
    );

    // Enforce the selected room type's capacity before attempting allocation.
    $selectedCapacity = (int) ($selectedRoom['capacity'] ?? 0);

    if ($selectedCapacity < 1 || $guests < 1 || $guests > $selectedCapacity) {
        $error = 'This room type allows a maximum of ' . $selectedCapacity . ' guest' .
            ($selectedCapacity === 1 ? '' : 's') . '. Please enter a valid number of guests.';
    }

    $controller = new ReservationController();

    $result = $controller->create(
        (int) $_SESSION['user']['id'],
        $roomType,
        $checkIn,
        $checkOut,
        $guests,
        $specialRequests
    );

    if ($result['success']) {
        header(
            'Location: /views/reservations/cancel.php?id=' .
            (int) $result['id']
        );
        exit;
    } else {
        $error = $result['message'];
    }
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

    <title>
        Make a Reservation | <?= htmlspecialchars(APP_NAME) ?>
    </title>

    <link rel="stylesheet" href="/public/css/style.css">
    <link rel="stylesheet" href="/public/css/customer.css">

</head>

<body class="customer-ui reservation-page">

<?php require __DIR__ . '/views/partials/site-header.php'; ?>

<main class="reservation-shell">
    <section class="reservation-panel" aria-labelledby="reservation-title">
        <div class="reservation-heading">
            <div>
                <p class="eyebrow">LUXESTAY RESERVATIONS</p>
                <h1 id="reservation-title">Make your <em>reservation.</em></h1>
                <p class="reservation-intro">Choose your dates and guests below. Your room will be assigned automatically after availability is confirmed.</p>
            </div>
            <?php if ($selectedRoom): ?>
                <div class="reservation-room-summary">
                    <span class="reservation-summary-label">SELECTED ROOM</span>
                    <strong><?= htmlspecialchars($selectedRoom['room_type']) ?></strong>
                    <span>$<?= number_format((float) $selectedRoom['price'], 2) ?> <small>/ night</small></span>
                    <span>Up to <?= (int) $selectedRoom['capacity'] ?> guests</span>
                </div>
            <?php endif; ?>
        </div>

        <?php if ($error): ?>
            <div class="error reservation-message" role="alert">
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="success reservation-message">
                <?= htmlspecialchars($success) ?>
                <br><br>
                <a href="/index.php">Return to Homepage →</a>
            </div>
        <?php else: ?>
            <form method="POST" class="reservation-form">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken(), ENT_QUOTES) ?>">

                <div class="reservation-form-section">
                    <div class="reservation-section-heading">
                        <span>01</span>
                        <div><strong>Stay details</strong><small>Select your room and dates</small></div>
                    </div>

                    <div class="reservation-field full-width">
                        <label for="room_type">Room Type</label>
                        <div class="reservation-readonly">
                            <span><?= htmlspecialchars($roomType ?: 'No room selected') ?></span>
                            <span class="reservation-selected-mark">Selected</span>
                        </div>
                        <input type="hidden" id="room_type" name="room_type" value="<?= htmlspecialchars($roomType, ENT_QUOTES) ?>">
                    </div>

                    <div class="reservation-fields-grid">
                        <div class="reservation-field">
                            <label for="check_in">Check-in Date</label>
                            <input id="check_in" type="date" name="check_in" min="<?= date('Y-m-d') ?>" required>
                            <small>Arrival date</small>
                        </div>
                        <div class="reservation-field">
                            <label for="check_out">Check-out Date</label>
                            <input id="check_out" type="date" name="check_out" min="<?= date('Y-m-d', strtotime('+1 day')) ?>" required>
                            <small>Departure date</small>
                        </div>
                    </div>
                </div>

                <div class="reservation-form-section">
                    <div class="reservation-section-heading">
                        <span>02</span>
                        <div><strong>Guests & requests</strong><small>Tell us what you need</small></div>
                    </div>

                    <div class="reservation-fields-grid">
                        <div class="reservation-field">
                            <label for="guests">Number of Guests</label>
                            <input id="guests" type="number" name="guests" min="1" max="<?= (int) ($selectedRoom['capacity'] ?? 1) ?>" value="<?= max(1, min((int) ($_POST['guests'] ?? 1), (int) ($selectedRoom['capacity'] ?? 1))) ?>" required>
                            <small>Maximum <?= (int) ($selectedRoom['capacity'] ?? 1) ?> guests</small>
                        </div>
                        <div class="reservation-field reservation-field-wide">
                            <label for="special_requests">Special Requests <span>Optional</span></label>
                            <textarea id="special_requests" name="special_requests" placeholder="Airport pickup, dietary needs, late arrival, or anything else..."></textarea>
                        </div>
                    </div>
                </div>

                <div class="reservation-form-footer">
                    <div class="reservation-security"><span>✓</span><div><strong>Secure reservation</strong><small>Your booking details are protected.</small></div></div>
                    <button type="submit" class="reservation-submit">Confirm Reservation <span>→</span></button>
                </div>
            </form>
        <?php endif; ?>

        <div class="reservation-back"><a href="/views/rooms/index.php">← Back to Rooms</a></div>
    </section>
</main>

</body>

</html>