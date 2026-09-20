<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../models/Feedback.php';
requireAdmin();

$feedback = new Feedback();
$statusFilter = $_GET['status'] ?? '';
$search = trim($_GET['search'] ?? '');
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($feedback->setStatus((int) ($_POST['id'] ?? 0), $_POST['status'] ?? '')) {
        $message = 'Review status updated.';
    } else {
        $message = 'The review status could not be updated.';
    }
}

$reviews = $feedback->getAll($statusFilter, $search);
$summary = $feedback->getSummary();
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Review Moderation | LuxeStay</title>
    <link rel="stylesheet" href="/public/css/style.css">
    <link rel="stylesheet" href="/public/css/admin.css">
</head>
<body class="admin-ui">
<header class="site-header">
    <div class="logo"><a href="/index.php"><span class="logo-icon">✦</span> Luxe<span>Stay</span></a></div>
    <nav>
        <?php if (isCEO()): ?>
        <a href="/index.php">Home</a>
        <a href="/views/admin/index.php">Dashboard</a>
        <a href="/views/admin/customers.php">Guests</a>
        <a href="/views/admin/rooms.php">Rooms</a>
        <a href="/views/admin/reports.php">Reports</a>
        <a href="/views/admin/administrators.php">Administrators</a>
        <a href="/views/notifications/index.php">Notifications</a>
        <a href="/views/admin/feedback.php">Reviews</a>
        <a href="/views/customers/profile.php">Profile</a>
        <a class="nav-cta" href="/logout.php">Logout</a>
        <?php else: ?>
        <a href="/index.php">Home</a>
        <a href="/views/admin/index.php">Dashboard</a>
        <a href="/views/admin/rooms.php">Rooms</a>
        <?php if (isOperationalAdmin()): ?>
            <a href="/views/admin/reservations.php">Reservations</a>
            <a href="/views/admin/payments.php">Payments</a>
        <?php endif; ?>
        <a href="/views/admin/reports.php">Reports</a>
        <a href="/views/notifications/index.php">Notifications</a>
        <a href="/views/customers/profile.php">Profile</a>
        <a class="active" href="/views/admin/feedback.php">Reviews</a>
        <?php if (isCEO()): ?><a href="/views/admin/administrators.php">Administrators</a><?php endif; ?>
        <a class="nav-cta" href="/logout.php">Logout</a>
        <?php endif; ?>
    </nav>
</header>
<main class="admin-page review-admin-page">
    <div class="page-heading">
        <div><p class="eyebrow">GUEST EXPERIENCE</p><h1>Review Moderation</h1><p>Review, approve, and manage customer feedback.</p></div>
    </div>
    <?php if ($message): ?><p class="message"><?= htmlspecialchars($message) ?></p><?php endif; ?>
    <section class="cards admin-summary-cards">
        <article><span>Total Reviews</span><strong><?= (int) ($summary['total_reviews'] ?? 0) ?></strong></article>
        <article><span>Pending</span><strong><?= (int) ($summary['pending_reviews'] ?? 0) ?></strong></article>
        <article><span>Published</span><strong><?= (int) ($summary['approved_reviews'] ?? 0) ?></strong></article>
        <article><span>Rejected</span><strong><?= (int) ($summary['rejected_reviews'] ?? 0) ?></strong></article>
        <article><span>Average Rating</span><strong><?= number_format((float) ($summary['average_rating'] ?? 0), 1) ?>/5</strong></article>
    </section>
    <section class="filter-card review-filter-card">
        <form method="get">
            <label>Search customer or room<input name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Search reviews..."></label>
            <label>Status<select name="status"><option value="">All Reviews</option><?php foreach (['pending', 'approved', 'rejected'] as $option): ?><option value="<?= $option ?>" <?= $statusFilter === $option ? 'selected' : '' ?>><?= ucfirst($option) ?></option><?php endforeach; ?></select></label>
            <button type="submit">Filter Reviews</button>
        </form>
    </section>
    <section class="table-container review-table-card">
        <div class="review-list-heading">
            <div>
                <p class="eyebrow">CUSTOMER FEEDBACK</p>
                <h2>Customer Reviews</h2>
            </div>
            <strong><?= count($reviews) ?> <?= count($reviews) === 1 ? 'Review' : 'Reviews' ?></strong>
        </div>
        <div class="table-wrapper">
            <table>
                <thead><tr><th>Customer</th><th>Room</th><th>Reservation</th><th>Rating</th><th>Review</th><th>Submitted</th><th>Status</th><th>Actions</th></tr></thead>
                <tbody>
                <?php foreach ($reviews as $review): ?>
                    <tr>
                        <td><strong><?= htmlspecialchars($review['name'] ?? 'Unknown customer') ?></strong><br><small><?= htmlspecialchars($review['email'] ?? '') ?></small></td>
                        <td><?= htmlspecialchars($review['room_type'] ?? 'Unknown') ?><br><small>Room <?= htmlspecialchars($review['room_number'] ?? '-') ?></small></td>
                        <td>#<?= (int) $review['reservation_id'] ?><br><small><?= htmlspecialchars($review['check_in'] ?? '-') ?> – <?= htmlspecialchars($review['check_out'] ?? '-') ?></small></td>
                        <td class="rating-stars"><?= str_repeat('★', (int) $review['rating']) ?><span><?= str_repeat('☆', 5 - (int) $review['rating']) ?></span></td>
                        <td class="review-content"><strong><?= htmlspecialchars($review['title'] ?? '') ?></strong><br><?= nl2br(htmlspecialchars($review['comment'] ?? '')) ?></td>
                        <td><?= htmlspecialchars($review['created_at'] ?? '-') ?></td>
                        <td><span class="review-status status-<?= htmlspecialchars($review['status']) ?>"><?= htmlspecialchars(ucfirst($review['status'])) ?></span></td>
                        <td>
                            <?php if ($review['status'] === 'pending'): ?>
                                <form method="post" class="moderation-actions">
                                    <input type="hidden" name="id" value="<?= (int) $review['id'] ?>">
                                    <button type="submit" name="status" value="approved">Approve</button>
                                    <button type="submit" name="status" value="rejected" class="moderation-reject">Reject</button>
                                </form>
                            <?php else: ?>
                                <form method="post" class="moderation-form">
                                    <input type="hidden" name="id" value="<?= (int) $review['id'] ?>">
                                    <select name="status"><option value="approved" <?= $review['status'] === 'approved' ? 'selected' : '' ?>>Approved</option><option value="rejected" <?= $review['status'] === 'rejected' ? 'selected' : '' ?>>Rejected</option><option value="pending">Pending</option></select>
                                    <button type="submit">Save</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if (!$reviews): ?><p class="empty-state">No reviews match the selected filters.</p><?php endif; ?>
    </section>
</main>
</body>
</html>
