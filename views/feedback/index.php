<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../models/Feedback.php';
requireLogin();

if (isAdmin()) {
    header('Location: /views/admin/feedback.php');
    exit;
}

$feedback = new Feedback();
$message = '';
$error = '';
$userId = (int) $_SESSION['user']['id'];
$reviewImages = [
    'Standard Room' => 'https://images.pexels.com/photos/90317/pexels-photo-90317.jpeg?auto=compress&cs=tinysrgb&w=1260',
    'Standard Double' => 'https://images.unsplash.com/photo-1611892440504-42a792e24d32?w=1200&auto=format&fit=crop&q=80',
    'Deluxe Ocean View' => 'https://images.unsplash.com/photo-1582719478250-c89cae4dc85b?w=1200&auto=format&fit=crop&q=80',
    'Executive Suite' => 'https://images.unsplash.com/photo-1578898886225-c7c894047899?w=1200&auto=format&fit=crop&q=80',
    'Presidential Suite' => 'https://images.unsplash.com/photo-1590490360182-c33d57733427?w=1200&auto=format&fit=crop&q=80',
];
$fallbackImage = $reviewImages['Standard Room'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrfToken();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $rating = (int) ($_POST['rating'] ?? 0);
    $reservationId = (int) ($_POST['reservation_id'] ?? 0);
    $title = trim($_POST['title'] ?? '');
    $comment = trim($_POST['comment'] ?? '');
    if ($rating < 1 || $rating > 5 || $comment === '') {
        $error = 'Choose a rating from 1 to 5 and enter a comment.';
    } elseif ($feedback->create($userId, $reservationId, $rating, $title, $comment)) {
        $message = 'Thank you. Your review is awaiting moderation.';
    } else {
        $error = 'This reservation is not eligible or already has a review.';
    }
}

$eligible = $feedback->getEligibleReservations($userId);
$submitted = $feedback->getUserReviews($userId);
$approved = $feedback->getApproved();
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Reviews | LuxeStay</title>
    <link rel="stylesheet" href="/public/css/style.css">
    <link rel="stylesheet" href="/public/css/customer.css">
</head>
<body class="customer-ui">
<?php require __DIR__ . '/../partials/site-header.php'; ?>
<main class="welcome reviews-page">
    <p class="eyebrow">YOUR LUXESTAY EXPERIENCE</p>
    <h1>Reviews &amp; Feedback</h1>
    <p>Share your experience from completed stays at LuxeStay.</p>
    <?php if ($message): ?><p class="success"><?= htmlspecialchars($message) ?></p><?php endif; ?>
    <?php if ($error): ?><p class="error"><?= htmlspecialchars($error) ?></p><?php endif; ?>

    <section class="review-section">
        <div class="section-heading">
            <div><p class="eyebrow">ELIGIBLE STAYS</p><h2>Share your experience</h2></div>
            <p>Reviews are available after a confirmed, paid stay has been completed.</p>
        </div>
        <?php if ($eligible): ?>
            <div class="review-stay-grid">
                <?php foreach ($eligible as $item): ?>
                    <?php $stayImage = trim((string) ($item['image'] ?? '')) ?: ($reviewImages[$item['room_type']] ?? $fallbackImage); ?>
                    <article class="review-stay-card">
                        <img src="<?= htmlspecialchars($stayImage, ENT_QUOTES) ?>" alt="<?= htmlspecialchars($item['room_type']) ?> room" onerror="this.onerror=null;this.src='<?= htmlspecialchars($fallbackImage, ENT_QUOTES) ?>';">
                        <div class="review-card-body">
                            <p class="eyebrow">COMPLETED STAY</p>
                            <h3><?= htmlspecialchars($item['room_type']) ?> · Room <?= htmlspecialchars($item['room_number']) ?></h3>
                            <p><?= htmlspecialchars(date('M d, Y', strtotime($item['check_in']))) ?> – <?= htmlspecialchars(date('M d, Y', strtotime($item['check_out']))) ?></p>
                            <form method="post" class="review-form">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken(), ENT_QUOTES) ?>">
                                <input type="hidden" name="reservation_id" value="<?= (int) $item['id'] ?>">
                                <label>Rating<select name="rating" required><option value="">Choose rating</option><?php for ($i = 1; $i <= 5; $i++): ?><option value="<?= $i ?>"><?= str_repeat('★', $i) ?> (<?= $i ?>/5)</option><?php endfor; ?></select></label>
                                <label>Title<input name="title" maxlength="150"></label>
                                <label>Comment<textarea name="comment" minlength="3" required></textarea></label>
                                <button type="submit">Write Review</button>
                            </form>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <p class="empty-state">You don't have any eligible stays to review yet.<br><small>You can review a room after completing a paid reservation for that room.</small></p>
        <?php endif; ?>
    </section>

    <section class="review-section">
        <p class="eyebrow">MY REVIEWS</p>
        <h2>Your Submitted Reviews</h2>
        <?php if ($submitted): ?>
            <div class="cards">
                <?php foreach ($submitted as $review): ?>
                    <article class="submitted-review">
                        <strong><?= htmlspecialchars($review['room_type']) ?> · Room <?= htmlspecialchars($review['room_number']) ?></strong>
                        <p class="rating-stars"><?= str_repeat('★', (int) $review['rating']) ?><span><?= str_repeat('☆', 5 - (int) $review['rating']) ?></span></p>
                        <h3><?= htmlspecialchars($review['title'] ?? '') ?></h3>
                        <p><?= nl2br(htmlspecialchars($review['comment'])) ?></p>
                        <p>Submitted <?= htmlspecialchars(date('M d, Y', strtotime($review['created_at']))) ?></p>
                        <p><strong>Status:</strong> <span class="review-status status-<?= htmlspecialchars($review['status']) ?>"><?= htmlspecialchars(['pending' => 'Pending', 'approved' => 'Published', 'rejected' => 'Rejected'][$review['status']] ?? ucfirst($review['status'])) ?></span></p>
                        <small><?= $review['status'] === 'pending' ? 'Your review is awaiting admin approval.' : ($review['status'] === 'approved' ? 'Your review is published.' : 'Your review was not approved.') ?></small>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php else: ?><p class="empty-state">No reviews submitted yet.</p><?php endif; ?>
    </section>

    <?php if ($approved): ?>
        <section class="review-section public-reviews">
            <p class="eyebrow">LUXESTAY GUESTS</p><h2>What guests are saying</h2>
            <div class="cards">
                <?php foreach ($approved as $review): ?>
                    <article><strong><?= htmlspecialchars($review['room_type']) ?> · Room <?= htmlspecialchars($review['room_number']) ?></strong><p class="rating-stars"><?= str_repeat('★', (int) $review['rating']) ?><span><?= str_repeat('☆', 5 - (int) $review['rating']) ?></span></p><h3><?= htmlspecialchars($review['title'] ?? '') ?></h3><p><?= nl2br(htmlspecialchars($review['comment'])) ?></p><small>By <?= htmlspecialchars($review['name']) ?></small></article>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>
</main>
</body>
</html>
