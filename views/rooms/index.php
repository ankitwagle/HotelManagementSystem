<?php

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';

$db = Database::connect();
$roomTypes = $db->query("
    SELECT
        room_type,
        MIN(price) AS price,
        MAX(capacity) AS capacity,
        MAX(description) AS description,
        MAX(image) AS image,
        GROUP_CONCAT(room_number ORDER BY room_number SEPARATOR ', ') AS room_numbers,
        COUNT(*) AS room_count,
        SUM(status = 'available') AS available_count
    FROM rooms
    WHERE status <> 'inactive'
    GROUP BY room_type
    ORDER BY room_type
")->fetchAll(PDO::FETCH_ASSOC);
$approvedReviewsStmt = $db->prepare("
    SELECT f.rating, f.title, f.comment, rm.room_number
    FROM feedback f
    INNER JOIN rooms rm ON rm.id = f.room_id
    WHERE f.status = 'approved'
      AND rm.room_type = ?
    ORDER BY f.created_at DESC
    LIMIT 3
");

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
    Rooms | <?= htmlspecialchars(APP_NAME) ?>
</title>

<link
    rel="stylesheet"
    href="/public/css/style.css"
>

<link
    rel="stylesheet"
    href="/public/css/customer.css"
>
</head>

<body class="luxury-rooms customer-ui">


<header class="site-header">

    <div class="logo">

        <a href="/index.php" aria-label="LuxeStay home">
            <span class="logo-icon">✦</span>
            Luxe<span>Stay</span>
        </a>

    </div>


    <nav>
        <a href="/index.php">Home</a>
        <a class="active" href="/views/rooms/index.php">Rooms</a>

        <?php if (isAdmin()): ?>
            <a href="/views/admin/index.php">Dashboard</a>
            <a class="nav-cta" href="/logout.php">Logout</a>
        <?php elseif (isLoggedIn() && (($_SESSION['user']['role'] ?? '') === 'guest')): ?>
            <a href="/views/reservations/index.php">My Reservations</a>
            <a href="/views/payments/index.php">Payments</a>
            <a href="/views/notifications/index.php">Notifications<?php require __DIR__ . '/../partials/notification-badge.php'; ?></a>
            <a href="/views/feedback/index.php">Reviews</a>
            <a href="/views/customers/profile.php">Profile</a>
            <a class="nav-cta" href="/logout.php">Logout</a>
        <?php else: ?>
            <a class="nav-cta" href="/login.php">Login</a>
        <?php endif; ?>
    </nav>

</header>


<main>


    <!-- ROOMS HERO -->

    <section class="rooms-hero">

        <div>

            <p class="eyebrow">
                LUXESTAY ACCOMMODATION
            </p>

            <h1>
                Choose your <em>room.</em>
            </h1>

            <p>
                <?= isLoggedIn() ? 'Welcome, ' . htmlspecialchars($_SESSION['user']['name']) . '.' : 'Welcome to LuxeStay.' ?>
                Discover a stay designed around comfort,
                calm, and convenience.
            </p>

        </div>

    </section>


    <!-- ROOMS LIST -->

    <section class="rooms-list-section">

        <div class="room-list-heading">

            <div>

                <p class="eyebrow">
                    STAY YOUR WAY
                </p>

                <h2>
                    Find your perfect space
                </h2>

            </div>

            <p>
                All rates are shown per night.
                Select a room to continue to the
                secure reservation process.
            </p>

        </div>


        <div class="cards room-list-grid">
            <?php foreach ($roomTypes as $room): ?>
                <?php
                $image = trim((string) ($room['image'] ?? ''));
                $roomType = (string) $room['room_type'];
                $roomTypeKey = strtolower($roomType);
                $fallbackImage = 'https://images.unsplash.com/photo-1618773928121-c32242e63f39?w=1200&auto=format&fit=crop&q=80';
                if (str_contains($roomTypeKey, 'presidential')) {
                    $fallbackImage = 'https://images.unsplash.com/photo-1590490360182-c33d57733427?w=1200&auto=format&fit=crop&q=80';
                } elseif (str_contains($roomTypeKey, 'executive')) {
                    $fallbackImage = 'https://images.unsplash.com/photo-1578898886225-c7c894047899?w=1200&auto=format&fit=crop&q=80';
                } elseif (str_contains($roomTypeKey, 'deluxe')) {
                    $fallbackImage = 'https://images.unsplash.com/photo-1582719478250-c89cae4dc85b?w=1200&auto=format&fit=crop&q=80';
                } elseif (str_contains($roomTypeKey, 'standard')) {
                    $fallbackImage = 'https://images.pexels.com/photos/90317/pexels-photo-90317.jpeg?auto=compress&cs=tinysrgb&w=1260';
                }
                $imageUrl = $image !== ''
                    ? (preg_match('#^https?://#i', $image) ? $image : '/' . ltrim($image, '/'))
                    : $fallbackImage;
                $approvedReviewsStmt->execute([$roomType]);
                $roomReviews = $approvedReviewsStmt->fetchAll(PDO::FETCH_ASSOC);
                ?>
                <article class="room-card" id="room-type-<?= htmlspecialchars(urlencode($roomType), ENT_QUOTES) ?>">
                    <div class="room-image">
                        <img
                            src="<?= htmlspecialchars($imageUrl, ENT_QUOTES) ?>"
                            alt="<?= htmlspecialchars($roomType) ?>"
                            onerror="this.onerror=null;this.src='<?= htmlspecialchars($fallbackImage, ENT_QUOTES) ?>';"
                            style="width: 100%; height: 100%; object-fit: cover; display: block;"
                        >
                        <span class="room-tag"><?= (int) $room['available_count'] > 0 ? 'AVAILABLE' : 'FULL' ?></span>
                    </div>
                    <div class="room-card-body">
                        <div class="room-card-top">
                            <h2><?= htmlspecialchars($room['room_type']) ?></h2>
                            <span class="room-price">$<?= htmlspecialchars(number_format((float) $room['price'], 2)) ?><small>/ night</small></span>
                        </div>
                        <p><?= htmlspecialchars($room['description'] ?: 'Comfortable accommodation for a memorable stay.') ?></p>
                        <div class="room-meta">
                            <span>Rooms: <?= htmlspecialchars($room['room_numbers']) ?></span>
                            <span>♙ <?= (int) $room['capacity'] ?> guests</span>
                            <span><?= (int) $room['available_count'] ?> of <?= (int) $room['room_count'] ?> available</span>
                        </div>
                        <?php if ((int) $room['available_count'] > 0): ?>
                            <a class="room-action" href="/reservation.php?room_type=<?= urlencode($room['room_type']) ?>">Reserve This Room Type <span>→</span></a>
                        <?php else: ?>
                            <span class="room-action" aria-disabled="true">Currently unavailable</span>
                        <?php endif; ?>
                        <div class="public-room-reviews" id="guest-reviews">
                            <strong>Guest reviews</strong>
                            <?php if ($roomReviews): ?>
                                <?php foreach ($roomReviews as $review): ?>
                                    <blockquote>
                                        <span class="rating-stars"><?= str_repeat('★', (int) $review['rating']) ?><span><?= str_repeat('☆', 5 - (int) $review['rating']) ?></span></span>
                                        <?= htmlspecialchars($review['comment']) ?>
                                        <small>Room <?= htmlspecialchars($review['room_number']) ?></small>
                                    </blockquote>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <p class="review-empty">No approved reviews yet.</p>
                            <?php endif; ?>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>

    </section>

</main>


<!-- FOOTER -->

<footer class="site-footer">

    <div>

        <strong>
            Luxe<span>Stay</span>
        </strong>

        <p>
            Excellence in hospitality and refined comfort
            for the modern traveler.
        </p>

    </div>


    <div>

        <strong>
            Quick Links
        </strong>

        <p>
            <a href="/index.php">
                Home
            </a>
        </p>

        <p>
            <a href="/views/rooms/index.php">
                Rooms
            </a>
        </p>

        <p>
            <a href="/views/reservations/index.php">
                My Reservations
            </a>
        </p>

        <p>
            <a href="/views/payments/index.php">
                Payments
            </a>
        </p>

    </div>


    <div>

        <strong>
            Guest Care
        </strong>

        <p>
            <a href="/views/notifications/index.php">
                Notifications
            </a>
        </p>

        <p>
            <a href="/views/customers/profile.php">
                Profile
            </a>
        </p>

        <p>
            Secure booking & payment
        </p>

    </div>


    <div class="footer-bottom">

        © <?= date('Y') ?> LuxeStay.
        All rights reserved.

    </div>

</footer>


</body>

</html>