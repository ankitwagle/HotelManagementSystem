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


<?php require __DIR__ . '/../partials/site-header.php'; ?>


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
                $imageSets = [
                    'standard room' => [
                        'https://images.pexels.com/photos/90317/pexels-photo-90317.jpeg?auto=compress&cs=tinysrgb&w=1260',
                        'https://images.unsplash.com/photo-1566665797739-1674de7a421a?w=1200&auto=format&fit=crop&q=80',
                        'https://images.unsplash.com/photo-1590490360182-c33d57733427?w=1200&auto=format&fit=crop&q=80',
                    ],
                    'standard double' => [
                        'https://images.unsplash.com/photo-1611892440504-42a792e24d32?w=1200&auto=format&fit=crop&q=80',
                        'https://images.unsplash.com/photo-1587985064135-0366536eab42?w=1200&auto=format&fit=crop&q=80',
                        'https://images.unsplash.com/photo-1595576508898-0ad5c879a061?w=1200&auto=format&fit=crop&q=80',
                    ],
                    'deluxe ocean view' => [
                        'https://images.unsplash.com/photo-1582719478250-c89cae4dc85b?w=1200&auto=format&fit=crop&q=80',
                        'https://images.unsplash.com/photo-1566073771259-6a8506099945?w=1200&auto=format&fit=crop&q=80',
                        'https://images.unsplash.com/photo-1578683010236-d716f9a3f461?w=1200&auto=format&fit=crop&q=80',
                    ],
                    'executive suite' => [
                        'https://images.unsplash.com/photo-1578898886225-c7c894047899?w=1200&auto=format&fit=crop&q=80',
                        'https://images.unsplash.com/photo-1584132967334-10e028bd69f7?w=1200&auto=format&fit=crop&q=80',
                        'https://images.unsplash.com/photo-1600607687920-4e2a09cf159d?w=1200&auto=format&fit=crop&q=80',
                    ],
                    'presidential suite' => [
                        'https://images.unsplash.com/photo-1590490360182-c33d57733427?w=1200&auto=format&fit=crop&q=80',
                        'https://images.unsplash.com/photo-1600607687939-ce8a6c25118c?w=1200&auto=format&fit=crop&q=80',
                        'https://images.unsplash.com/photo-1600566753086-00f18fb6b3ea?w=1200&auto=format&fit=crop&q=80',
                    ],
                ];
                $images = $imageSets[$roomTypeKey] ?? ['https://images.unsplash.com/photo-1618773928121-c32242e63f39?w=1200&auto=format&fit=crop&q=80'];
                if ($image !== '') {
                    array_unshift($images, preg_match('#^https?://#i', $image) ? $image : '/' . ltrim($image, '/'));
                }
                $images = array_values(array_unique($images));
                $fallbackImage = $images[0];
                $approvedReviewsStmt->execute([$roomType]);
                $roomReviews = $approvedReviewsStmt->fetchAll(PDO::FETCH_ASSOC);
                ?>
                <article class="room-card" id="room-type-<?= htmlspecialchars(urlencode($roomType), ENT_QUOTES) ?>">
                    <div class="room-image room-slider" data-slider>
                        <div class="room-slider-track">
                            <?php foreach ($images as $imageIndex => $sliderImage): ?>
                                <img class="room-slide<?= $imageIndex === 0 ? ' is-active' : '' ?>" src="<?= htmlspecialchars($sliderImage, ENT_QUOTES) ?>" alt="<?= htmlspecialchars($roomType) ?> room image <?= $imageIndex + 1 ?>" loading="lazy" onerror="this.style.display='none';">
                            <?php endforeach; ?>
                        </div>
                        <?php if (count($images) > 1): ?>
                            <button type="button" class="room-slider-btn room-slider-prev" aria-label="Previous <?= htmlspecialchars($roomType) ?> image">‹</button>
                            <button type="button" class="room-slider-btn room-slider-next" aria-label="Next <?= htmlspecialchars($roomType) ?> image">›</button>
                            <div class="room-slider-dots" aria-label="<?= htmlspecialchars($roomType) ?> images">
                                <?php foreach ($images as $imageIndex => $_): ?>
                                    <button type="button" class="room-slider-dot<?= $imageIndex === 0 ? ' is-active' : '' ?>" data-slide="<?= $imageIndex ?>" aria-label="Show image <?= $imageIndex + 1 ?>"></button>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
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
                            <div class="room-actions"><a class="room-action room-reserve-button" href="/reservation.php?room_type=<?= urlencode($room['room_type']) ?>">Reserve This Room Type <span>→</span></a></div>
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



<style>
.room-image.room-slider{position:relative;overflow:hidden;height:320px;background:#e9e6df}
.room-slider-track{height:100%;display:flex;transition:transform .35s ease}
.room-slide{min-width:100%;width:100%;height:100%;object-fit:cover;display:block}
.room-slider-btn{position:absolute;top:50%;transform:translateY(-50%);width:38px;height:38px;border:0;border-radius:50%;background:rgba(16,29,47,.72);color:#fff;font-size:28px;line-height:1;cursor:pointer;z-index:3}
.room-slider-prev{left:14px}.room-slider-next{right:14px}
.room-slider-dots{position:absolute;left:50%;bottom:14px;transform:translateX(-50%);display:flex;gap:7px;z-index:3}
.room-slider-dot{width:8px;height:8px;padding:0;border:1px solid #fff;border-radius:50%;background:rgba(255,255,255,.55);cursor:pointer}.room-slider-dot.is-active{background:#fff}
.room-actions{display:flex;gap:10px;flex-wrap:wrap;margin-top:16px}.room-actions .room-action{margin-top:0;flex:1;min-width:190px;text-align:center}
</style>
<script>
document.querySelectorAll('[data-slider]').forEach(function(slider){
    const track=slider.querySelector('.room-slider-track');
    const slides=slider.querySelectorAll('.room-slide');
    const dots=slider.querySelectorAll('.room-slider-dot');
    let index=0;
    function show(next){
        if(!slides.length)return;
        index=(next+slides.length)%slides.length;
        track.style.transform='translateX(-'+(index*100)+'%)';
        slides.forEach((el,i)=>el.classList.toggle('is-active',i===index));
        dots.forEach((el,i)=>el.classList.toggle('is-active',i===index));
    }
    const prev=slider.querySelector('.room-slider-prev'), next=slider.querySelector('.room-slider-next');
    if(prev)prev.addEventListener('click',()=>show(index-1));
    if(next)next.addEventListener('click',()=>show(index+1));
    dots.forEach((dot,i)=>dot.addEventListener('click',()=>show(i)));
});
</script>
</body>

</html>