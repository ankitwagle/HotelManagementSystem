<?php
/*
 * LuxeStay global header.
 * CEO: exact 9-item executive navigation.
 * Guest: exact 8-item customer navigation.
 * Normal admin: operational administration navigation.
 */
$currentPath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '';
?>
<header class="site-header">
    <div class="logo">
        <a href="/index.php" aria-label="LuxeStay home">
            <span class="logo-icon">✦</span>
            Luxe<span>Stay</span>
        </a>
    </div>

    <nav aria-label="Primary navigation">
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
        <?php elseif (isOperationalAdmin()): ?>
            <a href="/index.php">Home</a>
            <a href="/views/admin/index.php">Dashboard</a>
            <a href="/views/admin/reservations.php">Reservations</a>
            <a href="/views/admin/customers.php">Guests</a>
            <a href="/views/admin/rooms.php">Rooms</a>
            <a href="/views/admin/payments.php">Payments</a>
            <a href="/views/admin/reports.php">Reports</a>
            <a href="/views/notifications/index.php">Notifications</a>
            <a href="/views/admin/feedback.php">Reviews</a>
            <a href="/views/customers/profile.php">Profile</a>
            <a class="nav-cta" href="/logout.php">Logout</a>
        <?php else: ?>
            <a href="/index.php">Home</a>
            <a href="/views/rooms/index.php">Rooms</a>
            <a href="/views/reservations/index.php">My Reservations</a>
            <a href="/views/payments/index.php">Payments</a>
            <a href="/views/notifications/index.php">Notifications<?php require __DIR__ . '/notification-badge.php'; ?></a>
            <a href="/views/feedback/index.php">Reviews</a>
            <a href="/views/customers/profile.php">Profile</a>
            <a href="/logout.php">Logout</a>
        <?php endif; ?>
    </nav>
</header>
