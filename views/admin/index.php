<?php

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/*
|--------------------------------------------------------------------------
| Admin Access
|--------------------------------------------------------------------------
*/

if (!isset($_SESSION['user'])) {
    header('Location: /login.php');
    exit;
}

if (!in_array(($_SESSION['user']['role'] ?? ''), ['admin', 'ceo'], true)) {
    http_response_code(403);
    exit('Access denied. Admin access required.');
}

/*
|--------------------------------------------------------------------------
| Database
|--------------------------------------------------------------------------
*/

$db = Database::connect();
$isCeoDashboard = isCEO();
$ceoRefundedAmount = 0.0;
$ceoPendingReviews = 0;
$ceoApprovedReviews = 0;
$ceoRejectedReviews = 0;
$ceoAverageRating = 0.0;
$ceoAdministratorCount = 0;
$ceoOccupancyRatio = 0.0;
$ceoTrendLabels = [];
$ceoTrendReservations = [];
$ceoRevenueLabels = [];
$ceoPaidRevenue = [];
$ceoRefundedRevenue = [];
$ceoRoomLabels = ['Available', 'Reserved', 'Occupied'];
$ceoRoomValues = [0, 0, 0];
$ceoStatusLabels = [];
$ceoStatusValues = [];
$ceoRatingLabels = [];
$ceoRatingValues = [];

if ($isCeoDashboard) {
    $ceoRefundedAmount = (float) $db->query("
        SELECT COALESCE(SUM(refund_amount), 0)
        FROM payments
        WHERE LOWER(status) = 'refunded'
    ")->fetchColumn();
    $reviewMetrics = $db->query("
        SELECT
            COALESCE(SUM(status = 'pending'), 0) AS pending_reviews,
            COALESCE(SUM(status = 'approved'), 0) AS approved_reviews,
            COALESCE(SUM(status = 'rejected'), 0) AS rejected_reviews,
            COALESCE(AVG(rating), 0) AS average_rating
        FROM feedback
    ")->fetch(PDO::FETCH_ASSOC);
    $ceoPendingReviews = (int) ($reviewMetrics['pending_reviews'] ?? 0);
    $ceoApprovedReviews = (int) ($reviewMetrics['approved_reviews'] ?? 0);
    $ceoRejectedReviews = (int) ($reviewMetrics['rejected_reviews'] ?? 0);
    $ceoAverageRating = (float) ($reviewMetrics['average_rating'] ?? 0);
    $ceoAdministratorCount = (int) $db->query("
        SELECT COUNT(*) FROM users WHERE role = 'admin' AND deleted_at IS NULL
    ")->fetchColumn();
    $ceoRoomTotals = $db->query("
        SELECT COUNT(*) AS total_rooms,
               COALESCE(SUM(status = 'available'), 0) AS available_rooms
        FROM rooms
    ")->fetch(PDO::FETCH_ASSOC);
    $ceoOccupiedRooms = (int) $db->query("
        SELECT COUNT(DISTINCT room_id)
        FROM reservations
        WHERE check_in <= CURDATE()
          AND check_out > CURDATE()
          AND LOWER(status) IN ('confirmed', 'approved')
    ")->fetchColumn();
    $ceoOccupancyRatio = (int) ($ceoRoomTotals['total_rooms'] ?? 0) > 0
        ? ($ceoOccupiedRooms / (int) $ceoRoomTotals['total_rooms']) * 100
        : 0;

    $ceoRoomValues = [
        (int) ($ceoRoomTotals['available_rooms'] ?? 0),
        (int) $db->query("
            SELECT COUNT(DISTINCT room_id)
            FROM reservations
            WHERE check_out > CURDATE()
              AND LOWER(status) IN ('pending', 'approved', 'confirmed')
        ")->fetchColumn(),
        $ceoOccupiedRooms
    ];

    try {
        $trendRows = $db->query("
            SELECT DATE(created_at) AS activity_date, COUNT(*) AS total
            FROM reservations
            WHERE DATE(created_at) >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
            GROUP BY DATE(created_at)
            ORDER BY activity_date ASC
        ")->fetchAll(PDO::FETCH_ASSOC);
        $trendByDate = [];
        foreach ($trendRows as $row) {
            $trendByDate[$row['activity_date']] = (int) $row['total'];
        }
        for ($i = 6; $i >= 0; $i--) {
            $date = date('Y-m-d', strtotime("-{$i} days"));
            $ceoTrendLabels[] = date('M j', strtotime($date));
            $ceoTrendReservations[] = $trendByDate[$date] ?? 0;
        }

        $revenueRows = $db->query("
            SELECT DATE(paid_at) AS activity_date,
                   COALESCE(SUM(CASE WHEN LOWER(status) = 'paid' THEN amount ELSE 0 END), 0) AS paid_total,
                   COALESCE(SUM(CASE WHEN LOWER(status) = 'refunded' THEN refund_amount ELSE 0 END), 0) AS refunded_total
            FROM payments
            WHERE paid_at IS NOT NULL
              AND DATE(paid_at) >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
            GROUP BY DATE(paid_at)
            ORDER BY activity_date ASC
        ")->fetchAll(PDO::FETCH_ASSOC);
        $revenueByDate = [];
        foreach ($revenueRows as $row) {
            $revenueByDate[$row['activity_date']] = $row;
        }
        for ($i = 6; $i >= 0; $i--) {
            $date = date('Y-m-d', strtotime("-{$i} days"));
            $ceoRevenueLabels[] = date('M j', strtotime($date));
            $ceoPaidRevenue[] = (float) ($revenueByDate[$date]['paid_total'] ?? 0);
            $ceoRefundedRevenue[] = (float) ($revenueByDate[$date]['refunded_total'] ?? 0);
        }

        $statusRows = $db->query("
            SELECT LOWER(status) AS reservation_status, COUNT(*) AS total
            FROM reservations
            GROUP BY LOWER(status)
            ORDER BY total DESC
        ")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($statusRows as $row) {
            $ceoStatusLabels[] = ucwords(str_replace('_', ' ', $row['reservation_status']));
            $ceoStatusValues[] = (int) $row['total'];
        }

        $ratingRows = $db->query("
            SELECT rating, COUNT(*) AS total
            FROM feedback
            GROUP BY rating
            ORDER BY rating ASC
        ")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($ratingRows as $row) {
            $ceoRatingLabels[] = $row['rating'] . ' stars';
            $ceoRatingValues[] = (int) $row['total'];
        }
    } catch (PDOException $e) {
        $ceoTrendLabels = [];
        $ceoTrendReservations = [];
        $ceoRevenueLabels = [];
        $ceoPaidRevenue = [];
        $ceoRefundedRevenue = [];
        $ceoStatusLabels = [];
        $ceoStatusValues = [];
        $ceoRatingLabels = [];
        $ceoRatingValues = [];
    }
}

/*
|--------------------------------------------------------------------------
| Basic Dashboard Statistics
|--------------------------------------------------------------------------
*/

$totalUsers = (int) $db
    ->query("
        SELECT COUNT(*)
        FROM users
        WHERE role = 'guest'
    ")
    ->fetchColumn();

$totalRooms = (int) $db
    ->query("
        SELECT COUNT(*)
        FROM rooms
    ")
    ->fetchColumn();

$totalReservations = (int) $db
    ->query("
        SELECT COUNT(*)
        FROM reservations
    ")
    ->fetchColumn();

$cancelledReservations = (int) $db
    ->query("
        SELECT COUNT(*)
        FROM reservations
        WHERE LOWER(status) = 'cancelled'
    ")
    ->fetchColumn();

$pendingReservations = (int) $db
    ->query("
        SELECT COUNT(*)
        FROM reservations
        WHERE LOWER(status) = 'pending'
    ")
    ->fetchColumn();

$todayReservations = (int) $db
    ->query("
        SELECT COUNT(*)
        FROM reservations
        WHERE DATE(created_at) = CURDATE()
    ")
    ->fetchColumn();

/*
|--------------------------------------------------------------------------
| Payment Statistics
|--------------------------------------------------------------------------
*/

$todayRevenue = 0;
$totalPaidRevenue = 0;
$totalPayments = 0;
$paidPayments = 0;
$pendingPayments = 0;
$refundRequests = 0;

try {

    $todayRevenue = (float) $db
        ->query("
            SELECT COALESCE(SUM(amount), 0)
            FROM payments
            WHERE LOWER(status) = 'paid'
            AND DATE(paid_at) = CURDATE()
        ")
        ->fetchColumn();

    $totalPaidRevenue = (float) $db
        ->query("
            SELECT COALESCE(SUM(amount), 0)
            FROM payments
            WHERE LOWER(status) = 'paid'
        ")
        ->fetchColumn();

    $totalPayments = (int) $db
        ->query("
            SELECT COUNT(*)
            FROM payments
        ")
        ->fetchColumn();

    $paidPayments = (int) $db
        ->query("
            SELECT COUNT(*)
            FROM payments
            WHERE LOWER(status) = 'paid'
        ")
        ->fetchColumn();

    $pendingPayments = (int) $db
        ->query("
            SELECT COUNT(*)
            FROM payments
            WHERE LOWER(status) IN ('pending', 'unpaid')
        ")
        ->fetchColumn();

    $refundRequests = (int) $db
        ->query("
            SELECT COUNT(*)
            FROM reservations
            WHERE LOWER(status) = 'cancel_requested'
        ")
        ->fetchColumn();

} catch (PDOException $e) {

    $todayRevenue = 0;
    $totalPaidRevenue = 0;
    $totalPayments = 0;
    $paidPayments = 0;
    $pendingPayments = 0;
    $refundRequests = 0;
}

/*
|--------------------------------------------------------------------------
| Check-in / Check-out Statistics
|--------------------------------------------------------------------------
*/

$checkInsToday = (int) $db
    ->query("
        SELECT COUNT(*)
        FROM reservations
        WHERE check_in = CURDATE()
        AND LOWER(status) IN ('approved', 'confirmed')
    ")
    ->fetchColumn();

$checkOutsToday = (int) $db
    ->query("
        SELECT COUNT(*)
        FROM reservations
        WHERE check_out = CURDATE()
        AND LOWER(status) IN ('approved', 'confirmed')
    ")
    ->fetchColumn();

$occupiedRooms = (int) $db
    ->query("
        SELECT COUNT(DISTINCT room_id)
        FROM reservations
        WHERE check_in <= CURDATE()
        AND check_out > CURDATE()
        AND LOWER(status) IN ('approved', 'confirmed')
    ")
    ->fetchColumn();

$availableRooms = (int) $db
    ->query("
        SELECT COUNT(*)
        FROM rooms
        WHERE LOWER(status) = 'available'
    ")
    ->fetchColumn();

$reservedRooms = (int) $db
    ->query("
        SELECT COUNT(DISTINCT room_id)
        FROM reservations
        WHERE check_out > CURDATE()
          AND LOWER(status) IN ('pending', 'approved', 'confirmed')
    ")
    ->fetchColumn();

$occupancy = $totalRooms > 0
    ? round(($occupiedRooms / $totalRooms) * 100)
    : 0;

/*
|--------------------------------------------------------------------------
| Feedback Statistics
|--------------------------------------------------------------------------
*/

$feedbackCount = 0;

try {

    $feedbackCount = (int) $db
        ->query("
            SELECT COUNT(*)
            FROM feedback
        ")
        ->fetchColumn();

} catch (PDOException $e) {

    $feedbackCount = 0;
}

/*
|--------------------------------------------------------------------------
| Payment Revenue Chart Data
|--------------------------------------------------------------------------
*/

$chartDaily = [];

try {
    $chartStmt = $db->query("
        SELECT
            DATE(paid_at) AS payment_date,
            COALESCE(SUM(amount), 0) AS revenue
        FROM payments
        WHERE LOWER(status) = 'paid'
          AND paid_at IS NOT NULL
        GROUP BY DATE(paid_at)
        ORDER BY payment_date ASC
    ");

    foreach ($chartStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $chartDaily[$row['payment_date']] = (float) $row['revenue'];
    }
} catch (PDOException $e) {
    $chartDaily = [];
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
    Admin Dashboard |
    <?= htmlspecialchars(APP_NAME) ?>
</title>

<link
    rel="stylesheet"
    href="/public/css/style.css"
>

<link
    rel="stylesheet"
    href="/public/css/admin.css"
>
<link rel="stylesheet" href="/public/css/ceo-polish.css?v=1">

<script
    src="https://cdn.jsdelivr.net/npm/chart.js"
></script>

<style>

    .admin-dashboard {
        max-width: 1250px;
        margin: 0 auto;
        padding: 45px 25px 80px;
    }

    .admin-header {
        margin-bottom: 40px;
    }

    /*
    |--------------------------------------------------------------------------
    | Payment Analytics
    |--------------------------------------------------------------------------
    */

    .payment-analytics {
        margin-bottom: 35px;
    }

    .payment-analytics-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 20px;
        margin-bottom: 20px;
    }

    .payment-analytics-header h2 {
        margin-bottom: 8px;
    }

    .payment-analytics-header p {
        margin-bottom: 0;
        color: #64748b;
    }

    .payment-chart-card {
        background: #ffffff;
        border: 1px solid #e5e7eb;
        border-radius: 16px;
        padding: 28px;
        box-shadow:
            0 8px 25px rgba(15, 23, 42, 0.06);
    }

    .chart-wrapper {
        position: relative;
        height: 390px;
        margin-top: 25px;
    }

    /*
    |--------------------------------------------------------------------------
    | Payment Overview Button
    |--------------------------------------------------------------------------
    */

    .overview-toggle {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 11px 18px;
        border: 0;
        border-radius: 9px;
        background: #14213d;
        color: #ffffff;
        font-weight: 700;
        cursor: pointer;
        transition:
            background 0.2s ease,
            transform 0.2s ease;
    }

    .overview-toggle:hover {
        background: #0f172a;
        transform: translateY(-1px);
    }

    .overview-toggle .arrow {
        transition: transform 0.25s ease;
    }

    .overview-toggle.active .arrow {
        transform: rotate(180deg);
    }

    /*
    |--------------------------------------------------------------------------
    | Payment Overview
    |--------------------------------------------------------------------------
    */

    .payment-overview {
        display: none;
        margin-top: 20px;
        animation: fadeIn 0.25s ease;
    }

    .payment-overview.show {
        display: block;
    }

    .payment-summary {
        display: grid;
        grid-template-columns:
            repeat(4, minmax(0, 1fr));
        gap: 16px;
    }

    .summary-box {
        background: #ffffff;
        border: 1px solid #e5e7eb;
        border-radius: 13px;
        padding: 20px;
        box-shadow:
            0 5px 18px rgba(15, 23, 42, 0.04);
    }

    .summary-box strong {
        display: block;
        margin-top: 8px;
        font-size: 24px;
        color: #14213d;
    }

    .summary-box.pending {
        border-top: 4px solid #d97706;
    }

    .summary-box.paid {
        border-top: 4px solid #198754;
    }

    .summary-box.revenue {
        border-top: 4px solid #8b6f3d;
    }

    .summary-box.total {
        border-top: 4px solid #14213d;
    }

    /*
    |--------------------------------------------------------------------------
    | Hotel Performance
    |--------------------------------------------------------------------------
    */

    .stats-grid {
        display: grid;
        grid-template-columns:
            repeat(4, minmax(0, 1fr));
        gap: 18px;
        margin-bottom: 35px;
    }

    .stat-card {
        background: #ffffff;
        border: 1px solid #e5e7eb;
        border-radius: 14px;
        padding: 22px;
        box-shadow:
            0 6px 20px rgba(15, 23, 42, 0.05);
    }

    .stat-card h2 {
        margin: 8px 0;
        font-size: 28px;
        color: #14213d;
    }

    .stat-card p {
        color: #64748b;
        margin-bottom: 0;
    }

    .stat-link {
        display: inline-block;
        margin-top: 12px;
        font-weight: 700;
        text-decoration: none;
    }

    .payment-highlight {
        border-top: 4px solid #198754;
    }

    .pending-highlight {
        border-top: 4px solid #d97706;
    }

    .revenue-highlight {
        border-top: 4px solid #8b6f3d;
    }

    /*
    |--------------------------------------------------------------------------
    | Room Availability
    |--------------------------------------------------------------------------
    */

    .room-overview {
        margin-top: 45px;
        margin-bottom: 45px;
    }

    .room-overview-header {
        display: flex;
        justify-content: space-between;
        align-items: flex-end;
        gap: 20px;
        margin-bottom: 20px;
    }

    .room-overview-header h2 {
        margin: 0 0 8px;
    }

    .room-overview-header p {
        margin: 0;
        color: #64748b;
    }

    .room-table-card {
        background: #ffffff;
        border: 1px solid #e5e7eb;
        border-radius: 16px;
        overflow: hidden;
        box-shadow:
            0 8px 25px rgba(15, 23, 42, 0.06);
    }

    .room-table-wrapper {
        overflow-x: auto;
        width: 100%;
    }

    .room-table {
        width: 100%;
        border-collapse: collapse;
        min-width: 1000px;
    }

    .room-table th {
        background: #f8fafc;
        padding: 14px;
        text-align: left;
        font-size: 11px;
        text-transform: uppercase;
        letter-spacing: 0.8px;
        color: #64748b;
        border-bottom: 1px solid #e5e7eb;
    }

    .room-table td {
        padding: 16px 14px;
        border-bottom: 1px solid #edf0f3;
        font-size: 13px;
        vertical-align: middle;
    }

    .room-table tr:last-child td {
        border-bottom: none;
    }

    .room-table tbody tr:hover {
        background: #fafafa;
    }

    .room-number {
        font-weight: 700;
        color: #14213d;
    }

    .guest-name {
        font-weight: 600;
    }

    .availability-status {
        display: inline-block;
        padding: 6px 11px;
        border-radius: 20px;
        font-size: 11px;
        font-weight: 700;
        white-space: nowrap;
    }

    .availability-occupied {
        background: #f8d7da;
        color: #842029;
    }

    .availability-reserved {
        background: #fff3cd;
        color: #856404;
    }

    .availability-available {
        background: #d1e7dd;
        color: #0f5132;
    }

    .availability-maintenance {
        background: #e2e3e5;
        color: #41464b;
    }

    .reservation-details {
        color: #64748b;
        font-size: 12px;
        line-height: 1.6;
    }

    .manage-rooms-btn {
        display: inline-block;
        padding: 11px 18px;
        background: #14213d;
        color: #ffffff;
        text-decoration: none;
        border-radius: 9px;
        font-weight: 700;
    }

    .manage-rooms-btn:hover {
        background: #0f172a;
    }

    .empty-room-data {
        text-align: center;
        padding: 40px;
        color: #64748b;
    }

    /*
    |--------------------------------------------------------------------------
    | Management
    |--------------------------------------------------------------------------
    */

    .management-section {
        margin-top: 40px;
    }

    /*
    |--------------------------------------------------------------------------
    | Animation
    |--------------------------------------------------------------------------
    */

    @keyframes fadeIn {

        from {
            opacity: 0;
            transform: translateY(-5px);
        }

        to {
            opacity: 1;
            transform: translateY(0);
        }

    }

    /*
    |--------------------------------------------------------------------------
    | Responsive
    |--------------------------------------------------------------------------
    */

    @media (max-width: 1000px) {

        .stats-grid {
            grid-template-columns:
                repeat(2, minmax(0, 1fr));
        }

        .payment-summary {
            grid-template-columns:
                repeat(2, minmax(0, 1fr));
        }

    }

    @media (max-width: 650px) {

        .admin-dashboard {
            padding-left: 15px;
            padding-right: 15px;
        }

        .stats-grid,
        .payment-summary {
            grid-template-columns: 1fr;
        }

        .payment-analytics-header,
        .room-overview-header {
            flex-direction: column;
            align-items: flex-start;
        }

        .chart-wrapper {
            height: 300px;
        }

    }

    .revenue-range-control {
        display: flex;
        align-items: center;
        gap: 10px;
        font-size: 12px;
        font-weight: 800;
        color: #64748b;
        text-transform: uppercase;
        letter-spacing: .08em;
    }

    .revenue-range-control select {
        min-width: 155px;
        padding: 11px 36px 11px 13px;
        border: 1px solid #d7dce3;
        border-radius: 9px;
        background: #fff;
        color: #102a4c;
        font-weight: 700;
        cursor: pointer;
    }

</style>

</head>

<body class="admin-ui">

<?php require __DIR__ . '/../partials/site-header.php'; ?>

<main class="admin-dashboard<?= $isCeoDashboard ? ' ceo-dashboard' : '' ?>">


<!-- ADMIN HEADER -->

<section class="admin-header">

    <p class="eyebrow">
        <?= $isCeoDashboard ? 'LUXESTAY MANAGEMENT' : 'LUXESTAY ADMINISTRATION' ?>
    </p>

    <h1>
        <?= $isCeoDashboard ? 'CEO Dashboard' : 'Admin Dashboard' ?>
    </h1>

    <p>
        Welcome,
        <?= htmlspecialchars(
            $_SESSION['user']['name']
            ?? 'Administrator'
        ) ?>.
    </p>

    <p>
        <?= date('l, F j, Y') ?>
    </p>

</section>

<?php if ($isCeoDashboard): ?>
<section class="welcome ceo-overview">
    <p class="eyebrow">EXECUTIVE OVERVIEW</p>
    <h2>Business performance at a glance</h2>
    <div class="stat-grid ceo-kpi-grid">
        <article><span>Total Guests</span><strong><?= $totalUsers ?></strong><small>Registered customer accounts</small></article>
        <article><span>Total Rooms</span><strong><?= $totalRooms ?></strong><small>Hotel room inventory</small></article>
        <article><span>Total Reservations</span><strong><?= $totalReservations ?></strong><small>All reservation records</small></article>
        <article><span>Confirmed Reservations</span><strong><?= (int) $db->query("SELECT COUNT(*) FROM reservations WHERE LOWER(status) IN ('confirmed','approved')")->fetchColumn() ?></strong><small>Approved stays</small></article>
        <article><span>Paid Revenue</span><strong>$<?= number_format($totalPaidRevenue, 2) ?></strong><small>Recorded successful payments</small></article>
        <article><span>Refunded Amount</span><strong>$<?= number_format($ceoRefundedAmount, 2) ?></strong><small>Recorded refunds</small></article>
        <article><span>Active Administrators</span><strong><?= $ceoAdministratorCount ?></strong><small>Operational staff accounts</small></article>
        <article><span>Pending Reviews</span><strong><?= $ceoPendingReviews ?></strong><small>Awaiting moderation</small></article>
    </div>
</section>
<?php endif; ?>

<?php if ($isCeoDashboard): ?>
<section class="ceo-analytics">
    <div class="section-heading">
        <div>
            <p class="eyebrow">EXECUTIVE ANALYTICS</p>
            <h2>Business performance overview</h2>
            <p>Read-only trends and distributions from the hotel&rsquo;s live data.</p>
        </div>
    </div>
    <div class="ceo-chart-grid">
        <article class="payment-chart-card ceo-chart-card ceo-chart-wide">
            <h3>Reservation Trends</h3>
            <div class="ceo-chart-wrapper"><canvas id="ceoReservationTrendChart"></canvas></div>
        </article>
        <article class="payment-chart-card ceo-chart-card ceo-chart-wide">
            <h3>Revenue Overview</h3>
            <div class="ceo-chart-wrapper"><canvas id="ceoRevenueChart"></canvas></div>
        </article>
        <article class="payment-chart-card ceo-chart-card">
            <h3>Room / Occupancy Overview</h3>
            <div class="ceo-chart-wrapper"><canvas id="ceoRoomChart"></canvas></div>
        </article>
        <article class="payment-chart-card ceo-chart-card">
            <h3>Reservation Status</h3>
            <div class="ceo-chart-wrapper"><canvas id="ceoStatusChart"></canvas></div>
        </article>
        <article class="payment-chart-card ceo-chart-card">
            <h3>Review Ratings</h3>
            <div class="ceo-chart-wrapper"><canvas id="ceoRatingChart"></canvas></div>
        </article>
    </div>
</section>
<?php endif; ?>


<!-- PAYMENT ANALYTICS -->

<?php if (!$isCeoDashboard): ?>
<section class="payment-analytics">

    <div class="payment-analytics-header">

        <div>

            <p class="eyebrow">
                PAYMENT ANALYTICS
            </p>

            <h2>
                Customer Payment Revenue
            </h2>

            <p>
                Revenue from successfully completed payments. Use the range selector to change the period.
            </p>

        </div>

        <label class="revenue-range-control" for="revenueRange">
            <span>Chart range</span>
            <select id="revenueRange">
                <option value="7">Last 7 Days</option>
                <option value="30">Last 30 Days</option>
                <option value="this_month">This Month</option>
                <option value="last_month">Last Month</option>
                <option value="90">Last 3 Months</option>
                <option value="180">Last 6 Months</option>
                <option value="this_year">This Year</option>
                <option value="last_year">Last Year</option>
                <option value="365">Last 365 Days</option>
                <option value="all">All Time</option>
            </select>
        </label>

    </div>


<article class="payment-chart-card">

    <div class="revenue-card-header">

        <div>

            <p class="revenue-title">
                Performance Overview
            </p>

            <div class="revenue-main">

                <h2>$0.00</h2>

                <span class="revenue-label" id="revenueRangeLabel">
                    Revenue - Last 7 Days
                </span>

            </div>

        </div>

        <div class="date-badge" id="revenueDateBadge">
            Last 7 Days
        </div>

    </div>


    <div class="chart-wrapper">

        <canvas
            id="paymentRevenueChart"
        ></canvas>

    </div>


    <div class="revenue-footer">

        <span id="revenueFooterLabel">Daily Revenue</span>
        <strong id="revenueFooterDates"></strong>

    </div>

</article>



</section>
<?php endif; ?>


<?php if (!$isCeoDashboard): ?>
<!-- HOTEL PERFORMANCE -->

<section class="welcome">

    <p class="eyebrow">
        TODAY'S OVERVIEW
    </p>

    <h2>
        Hotel Performance
    </h2>

    <div class="stats-grid">


        <article class="stat-card">

            <p class="eyebrow">
                TODAY'S BOOKINGS
            </p>

            <h2>
                <?= number_format(
                    $todayReservations
                ) ?>
            </h2>

            <p>
                New reservations today.
            </p>

        </article>


        <article class="stat-card">

            <p class="eyebrow">
                TOTAL RESERVATIONS
            </p>

            <h2>
                <?= number_format(
                    $totalReservations
                ) ?>
            </h2>

            <p>
                All reservations.
            </p>

            <?php if (!$isCeoDashboard): ?>
            <a
                class="stat-link"
                href="/views/admin/reservations.php"
            >
                Manage Reservations →
            </a>
            <?php endif; ?>

        </article>


        <article class="stat-card">

            <p class="eyebrow">
                PENDING RESERVATIONS
            </p>

            <h2>
                <?= number_format(
                    $pendingReservations
                ) ?>
            </h2>

            <p>
                Reservations requiring attention.
            </p>

            <?php if (!$isCeoDashboard): ?>
            <a
                class="stat-link"
                href="/views/admin/reservations.php"
            >
                Review Pending →
            </a>
            <?php endif; ?>

        </article>


        <article class="stat-card revenue-highlight">

            <p class="eyebrow">
                TODAY'S REVENUE
            </p>

            <h2>
                $<?= number_format(
                    $todayRevenue,
                    2
                ) ?>
            </h2>

            <p>
                Actual successful payments received today.
            </p>

            <?php if (!$isCeoDashboard): ?>
            <a
                class="stat-link"
                href="/views/admin/payments.php"
            >
                View Payments →
            </a>
            <?php endif; ?>

        </article>


        <article class="stat-card">

            <p class="eyebrow">
                CUSTOMERS
            </p>

            <h2>
                <?= number_format(
                    $totalUsers
                ) ?>
            </h2>

            <p>
                Registered customers.
            </p>

            <a
                class="stat-link"
                href="/views/admin/customers.php"
            >
                Manage Customers →
            </a>

        </article>


        <article class="stat-card">

            <p class="eyebrow">
                AVAILABLE ROOMS
            </p>

            <h2>
                <?= number_format(
                    max(
                        0,
                        $totalRooms - $occupiedRooms
                    )
                ) ?>
            </h2>

            <p>
                Currently available.
            </p>

            <a
                class="stat-link"
                href="/views/admin/rooms.php"
            >
                Manage Rooms →
            </a>

        </article>


        <article class="stat-card">

            <p class="eyebrow">
                CHECK-INS TODAY
            </p>

            <h2>
                <?= number_format(
                    $checkInsToday
                ) ?>
            </h2>

            <p>
                Guests arriving today.
            </p>

        </article>


        <article class="stat-card">

            <p class="eyebrow">
                CHECK-OUTS TODAY
            </p>

            <h2>
                <?= number_format(
                    $checkOutsToday
                ) ?>
            </h2>

            <p>
                Guests departing today.
            </p>

        </article>


        <article class="stat-card">

            <p class="eyebrow">
                OCCUPIED ROOMS
            </p>

            <h2>
                <?= number_format(
                    $occupiedRooms
                ) ?>
            </h2>

            <p>
                Rooms occupied today.
            </p>

        </article>


        <article class="stat-card">

            <p class="eyebrow">
                OCCUPANCY
            </p>

            <h2>
                <?= $occupancy ?>%
            </h2>

            <p>
                Current room occupancy.
            </p>

        </article>


        <article class="stat-card pending-highlight">

            <p class="eyebrow">
                PENDING PAYMENTS
            </p>

            <h2>
                <?= number_format(
                    $pendingPayments
                ) ?>
            </h2>

            <p>
                Payments requiring attention.
            </p>

            <?php if (!$isCeoDashboard): ?>
            <a
                class="stat-link"
                href="/views/admin/payments.php"
            >
                Review Payments →
            </a>
            <?php endif; ?>

        </article>


        <article class="stat-card payment-highlight">

            <p class="eyebrow">
                COMPLETED PAYMENTS
            </p>

            <h2>
                <?= number_format(
                    $paidPayments
                ) ?>
            </h2>

            <p>
                Successfully completed customer payments.
            </p>

            <?php if (!$isCeoDashboard): ?>
            <a
                class="stat-link"
                href="/views/admin/payments.php"
            >
                View Payment Records →
            </a>
            <?php endif; ?>

        </article>


        <article class="stat-card">

            <p class="eyebrow">
                REFUND REQUESTS
            </p>

            <h2>
                <?= number_format(
                    $refundRequests
                ) ?>
            </h2>

            <p>
                Refund records requiring attention.
            </p>

            <?php if (!$isCeoDashboard): ?>
            <a
                class="stat-link"
                href="/views/admin/payments.php"
            >
                Manage Payments →
            </a>
            <?php endif; ?>

        </article>


        <article class="stat-card">

            <p class="eyebrow">
                FEEDBACK
            </p>

            <h2>
                <?= number_format(
                    $feedbackCount
                ) ?>
            </h2>

            <p>
                Customer feedback and reviews.
            </p>
            <a class="stat-link" href="/views/admin/feedback.php">
                Moderate Reviews →
            </a>

        </article>

    </div>

</section>
<?php endif; ?>


<!-- MANAGEMENT -->

<section class="welcome ceo-quick-links">
    <div class="section-heading">
        <div>
            <p class="eyebrow">QUICK LINKS</p>
            <h2>Executive Workspace</h2>
            <p>Jump directly to the read-only oversight and administrator areas available to the CEO.</p>
        </div>
    </div>
    <div class="ceo-quick-link-grid">
        <a class="ceo-quick-link" href="/views/admin/customers.php"><span>Guests</span><small>Customer directory and account overview</small><b>Open →</b></a>
        <a class="ceo-quick-link" href="/views/admin/rooms.php"><span>Rooms</span><small>Room inventory and current availability</small><b>Open →</b></a>
        <a class="ceo-quick-link" href="/views/admin/reports.php"><span>Reports</span><small>Executive reports and business summaries</small><b>Open →</b></a>
        <a class="ceo-quick-link" href="/views/admin/administrators.php"><span>Administrators</span><small>Create and manage operational staff</small><b>Open →</b></a>
        <a class="ceo-quick-link" href="/views/admin/feedback.php"><span>Reviews</span><small>Review moderation and customer sentiment</small><b>Open →</b></a>
        <a class="ceo-quick-link" href="/views/notifications/index.php"><span>Notifications</span><small>View CEO account notifications</small><b>Open →</b></a>
    </div>
</section>


</main>


<footer>

<div>

    <strong>
        LuxeStay
    </strong>

    <p>
        Hotel Management Administration System.
    </p>

</div>

</footer>


<script>

<?php if ($isCeoDashboard): ?>
const ceoChartOptions = {
    responsive: true,
    maintainAspectRatio: false,
    interaction: { intersect: false, mode: 'index' },
    plugins: { legend: { position: 'bottom' }, tooltip: { enabled: true } },
    scales: { y: { beginAtZero: true } }
};

const ceoChart = (id, config) => {
    const canvas = document.getElementById(id);
    if (canvas) {
        new Chart(canvas, config);
    }
};

ceoChart('ceoReservationTrendChart', {
    type: 'line',
    data: {
        labels: <?= json_encode($ceoTrendLabels, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>,
        datasets: [{
            label: 'Reservations',
            data: <?= json_encode($ceoTrendReservations) ?>,
            borderColor: '#9b7418',
            backgroundColor: 'rgba(155, 116, 24, .16)',
            borderWidth: 3,
            tension: .35,
            fill: true
        }]
    },
    options: ceoChartOptions
});

ceoChart('ceoRevenueChart', {
    type: 'line',
    data: {
        labels: <?= json_encode($ceoRevenueLabels, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>,
        datasets: [
            {
                label: 'Paid Revenue',
                data: <?= json_encode($ceoPaidRevenue) ?>,
                borderColor: '#176b3a',
                backgroundColor: 'rgba(23, 107, 58, .12)',
                borderWidth: 3,
                tension: .35
            },
            {
                label: 'Refunded Amount',
                data: <?= json_encode($ceoRefundedRevenue) ?>,
                borderColor: '#b42318',
                backgroundColor: 'rgba(180, 35, 24, .10)',
                borderWidth: 3,
                tension: .35
            }
        ]
    },
    options: ceoChartOptions
});

ceoChart('ceoRoomChart', {
    type: 'doughnut',
    data: {
        labels: <?= json_encode($ceoRoomLabels) ?>,
        datasets: [{
            data: <?= json_encode($ceoRoomValues) ?>,
            backgroundColor: ['#176b3a', '#9b7418', '#102a4c'],
            borderWidth: 0
        }]
    },
    options: { ...ceoChartOptions, scales: {} }
});

ceoChart('ceoStatusChart', {
    type: 'doughnut',
    data: {
        labels: <?= json_encode($ceoStatusLabels) ?>,
        datasets: [{
            data: <?= json_encode($ceoStatusValues) ?>,
            backgroundColor: ['#9b7418', '#102a4c', '#b42318', '#64748b', '#176b3a'],
            borderWidth: 0
        }]
    },
    options: { ...ceoChartOptions, scales: {} }
});

ceoChart('ceoRatingChart', {
    type: 'bar',
    data: {
        labels: <?= json_encode($ceoRatingLabels) ?>,
        datasets: [{
            label: 'Reviews',
            data: <?= json_encode($ceoRatingValues) ?>,
            backgroundColor: '#9b7418',
            borderRadius: 6
        }]
    },
    options: ceoChartOptions
});
<?php endif; ?>

const revenueDailyData = <?= json_encode($chartDaily, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
const revenueRange = document.getElementById('revenueRange');
const revenueCanvas = document.getElementById('paymentRevenueChart');
const revenueMainValue = document.querySelector('.revenue-main h2');
const revenueRangeLabel = document.getElementById('revenueRangeLabel');
const revenueDateBadge = document.getElementById('revenueDateBadge');
const revenueFooterDates = document.getElementById('revenueFooterDates');
let paymentRevenueChart = null;

const formatMoney = value => '$' + Number(value || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const formatDate = date => date.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
const isoDate = date => {
    const y = date.getFullYear();
    const m = String(date.getMonth() + 1).padStart(2, '0');
    const d = String(date.getDate()).padStart(2, '0');
    return `${y}-${m}-${d}`;
};

function getRange(option) {
    const today = new Date();
    today.setHours(0, 0, 0, 0);
    let start = new Date(today);
    let end = new Date(today);
    let label = 'Last 7 Days';
    let footerLabel = 'Daily Revenue';

    if (option === '7') { start.setDate(start.getDate() - 6); label = 'Last 7 Days'; }
    else if (option === '30') { start.setDate(start.getDate() - 29); label = 'Last 30 Days'; }
    else if (option === 'this_month') { start = new Date(today.getFullYear(), today.getMonth(), 1); label = 'This Month'; }
    else if (option === 'last_month') { start = new Date(today.getFullYear(), today.getMonth() - 1, 1); end = new Date(today.getFullYear(), today.getMonth(), 0); label = 'Last Month'; }
    else if (option === '90') { start.setDate(start.getDate() - 89); label = 'Last 3 Months'; }
    else if (option === '180') { start.setDate(start.getDate() - 179); label = 'Last 6 Months'; }
    else if (option === 'this_year') { start = new Date(today.getFullYear(), 0, 1); label = 'This Year'; }
    else if (option === 'last_year') { start = new Date(today.getFullYear() - 1, 0, 1); end = new Date(today.getFullYear() - 1, 11, 31); label = 'Last Year'; }
    else if (option === '365') { start.setDate(start.getDate() - 364); label = 'Last 365 Days'; }
    else if (option === 'all') {
        const keys = Object.keys(revenueDailyData).sort();
        if (keys.length) {
            start = new Date(keys[0] + 'T00:00:00');
        }
        label = 'All Time';
    }

    return { start, end, label, footerLabel };
}

function buildChart(option) {
    if (!revenueCanvas) return;
    const range = getRange(option);
    const daily = [];
    const cursor = new Date(range.start);
    while (cursor <= range.end) {
        const key = isoDate(cursor);
        daily.push({ date: new Date(cursor), value: Number(revenueDailyData[key] || 0) });
        cursor.setDate(cursor.getDate() + 1);
    }

    let points = daily;
    if (option === 'this_year' || option === 'last_year' || option === 'all' || option === '180') {
        const monthly = {};
        daily.forEach(point => {
            const key = `${point.date.getFullYear()}-${String(point.date.getMonth() + 1).padStart(2, '0')}`;
            monthly[key] = (monthly[key] || 0) + point.value;
        });
        points = Object.keys(monthly).sort().map(key => ({ date: new Date(key + '-01T00:00:00'), value: monthly[key] }));
        range.footerLabel = 'Monthly Revenue';
    }

    const labels = points.map(point => range.footerLabel === 'Monthly Revenue'
        ? point.date.toLocaleDateString('en-US', { month: 'short', year: 'numeric' })
        : point.date.toLocaleDateString('en-US', { month: 'short', day: 'numeric' }));
    const values = points.map(point => point.value);
    const total = values.reduce((sum, value) => sum + value, 0);

    revenueMainValue.textContent = formatMoney(total);
    revenueRangeLabel.textContent = `Revenue - ${range.label}`;
    revenueDateBadge.textContent = range.label;
    revenueFooterDates.textContent = daily.length
        ? `${formatDate(daily[0].date)} - ${formatDate(daily[daily.length - 1].date)}`
        : 'No payment data';
    document.getElementById('revenueFooterLabel').textContent = range.footerLabel;

    if (paymentRevenueChart) paymentRevenueChart.destroy();
    paymentRevenueChart = new Chart(revenueCanvas, {
        type: 'line',
        data: {
            labels,
            datasets: [{
                label: 'Paid Revenue',
                data: values,
                borderWidth: 3,
                tension: 0.35,
                fill: true,
                pointRadius: points.length > 60 ? 1.5 : 4,
                pointHoverRadius: 7
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            interaction: { intersect: false, mode: 'index' },
            plugins: {
                legend: { display: true },
                tooltip: { callbacks: { label: context => ' Revenue: ' + formatMoney(context.parsed.y) } }
            },
            scales: { y: { beginAtZero: true, ticks: { callback: value => formatMoney(value).replace('.00', '') } } }
        }
    });
}

if (revenueRange) {
    revenueRange.addEventListener('change', () => buildChart(revenueRange.value));
    buildChart(revenueRange.value);
}
</script>

</body>

</html>