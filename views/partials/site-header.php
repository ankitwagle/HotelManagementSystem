<?php
$currentPath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '';

function navIsActive(string $href): bool {
    global $currentPath;
    $target = parse_url($href, PHP_URL_PATH) ?: $href;
    if ($target === '/index.php') {
        return $currentPath === '/' || $currentPath === '/index.php';
    }
    return $currentPath === $target || str_starts_with($currentPath, rtrim($target, '/') . '/');
}
?>
<header class="site-header">
    <div class="logo">
        <a href="/index.php" aria-label="LuxeStay home">
            <span class="logo-icon">✦</span>
            Luxe<span>Stay</span>
        </a>
        <div class="site-location">Budhanilkantha, Kathmandu, Nepal</div>
    </div>

    <nav class="site-nav" aria-label="Primary navigation">
        <?php if (isCEO()): ?>
            <a class="<?= navIsActive('/index.php') ? 'active' : '' ?>" href="/index.php">Home</a>
            <a class="<?= navIsActive('/views/admin/index.php') ? 'active' : '' ?>" href="/views/admin/index.php">Dashboard</a>
            <a class="<?= navIsActive('/views/admin/customers.php') ? 'active' : '' ?>" href="/views/admin/customers.php">Guests</a>
            <a class="<?= navIsActive('/views/admin/rooms.php') || navIsActive('/views/admin/room-management.php') ? 'active' : '' ?>" href="/views/admin/rooms.php">Rooms</a>
            <a class="<?= navIsActive('/views/admin/reports.php') ? 'active' : '' ?>" href="/views/admin/reports.php">Report</a>
            <a class="<?= navIsActive('/views/admin/feedback.php') ? 'active' : '' ?>" href="/views/admin/feedback.php">Reviews</a>
            <a class="<?= navIsActive('/views/customers/profile.php') ? 'active' : '' ?>" href="/views/customers/profile.php">Profile</a>
            <a class="nav-cta site-nav-cta" href="/logout.php">Logout</a>
        <?php elseif (isOperationalAdmin()): ?>
            <a class="<?= navIsActive('/index.php') ? 'active' : '' ?>" href="/index.php">Home</a>
            <a class="<?= navIsActive('/views/admin/index.php') ? 'active' : '' ?>" href="/views/admin/index.php">Dashboard</a>
            <a class="<?= navIsActive('/views/admin/reservations.php') ? 'active' : '' ?>" href="/views/admin/reservations.php">Reservations</a>
            <a class="<?= navIsActive('/views/admin/customers.php') ? 'active' : '' ?>" href="/views/admin/customers.php">Guests</a>
            <a class="<?= navIsActive('/views/admin/rooms.php') || navIsActive('/views/admin/room-management.php') ? 'active' : '' ?>" href="/views/admin/rooms.php">Rooms</a>
            <a class="<?= navIsActive('/views/admin/payments.php') ? 'active' : '' ?>" href="/views/admin/payments.php">Payments</a>
            <a class="<?= navIsActive('/views/admin/reports.php') ? 'active' : '' ?>" href="/views/admin/reports.php">Reports</a>
            <a class="<?= navIsActive('/views/notifications/index.php') ? 'active' : '' ?>" href="/views/notifications/index.php">Notifications<?php require __DIR__ . '/notification-badge.php'; ?></a>
            <a class="<?= navIsActive('/views/admin/feedback.php') ? 'active' : '' ?>" href="/views/admin/feedback.php">Reviews</a>
            <a class="<?= navIsActive('/views/customers/profile.php') ? 'active' : '' ?>" href="/views/customers/profile.php">Profile</a>
            <a class="nav-cta site-nav-cta" href="/logout.php">Logout</a>
        <?php elseif (isLoggedIn()): ?>
            <a class="<?= navIsActive('/index.php') ? 'active' : '' ?>" href="/index.php">Home</a>
            <a class="<?= navIsActive('/views/rooms/index.php') ? 'active' : '' ?>" href="/views/rooms/index.php">Rooms</a>
            <a class="<?= navIsActive('/views/reservations/index.php') ? 'active' : '' ?>" href="/views/reservations/index.php">My Reservations</a>
            <a class="<?= navIsActive('/views/payments/index.php') ? 'active' : '' ?>" href="/views/payments/index.php">Payments</a>
            <a class="<?= navIsActive('/views/notifications/index.php') ? 'active' : '' ?>" href="/views/notifications/index.php">Notifications<?php require __DIR__ . '/notification-badge.php'; ?></a>
            <a class="<?= navIsActive('/views/feedback/index.php') ? 'active' : '' ?>" href="/views/feedback/index.php">Reviews</a>
            <a class="<?= navIsActive('/views/customers/profile.php') ? 'active' : '' ?>" href="/views/customers/profile.php">Profile</a>
            <a class="nav-cta site-nav-cta" href="/logout.php">Logout</a>
        <?php else: ?>
            <a class="<?= navIsActive('/index.php') ? 'active' : '' ?>" href="/index.php">Home</a>
            <a class="<?= navIsActive('/views/rooms/index.php') ? 'active' : '' ?>" href="/views/rooms/index.php">Rooms</a>
            <a class="nav-cta site-nav-cta" href="/login.php">Login</a>
        <?php endif; ?>
    </nav>
</header>
