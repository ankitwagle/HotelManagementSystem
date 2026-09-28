<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';

requireOperationalAdmin();
$db = Database::connect();
$message = '';
$error = '';
$statuses = ['available', 'maintenance', 'inactive'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrfToken();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);
    $roomNumber = trim($_POST['room_number'] ?? '');
    $roomType = trim($_POST['room_type'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $imageUrl = trim($_POST['image_url'] ?? '');
    $price = (float) ($_POST['price'] ?? 0);
    $capacity = (int) ($_POST['capacity'] ?? 0);
    $floor = (int) ($_POST['floor'] ?? 0);
    $status = $_POST['status'] ?? 'available';

    if ($roomNumber === '' || $roomType === '' || $price <= 0 || $capacity <= 0 || !in_array($status, $statuses, true)) {
        $error = 'Room number, type, positive price/capacity, and valid status are required.';
    } elseif ($imageUrl !== '' && !filter_var($imageUrl, FILTER_VALIDATE_URL)) {
        $error = 'Image URL must be a valid URL.';
    } else {
        $duplicate = $db->prepare('SELECT id FROM rooms WHERE room_number = ? AND id != ? LIMIT 1');
        $duplicate->execute([$roomNumber, $id]);
        if ($duplicate->fetchColumn()) {
            $error = 'Room number must be unique.';
        } else {
            try {
                if ($action === 'create') {
                    $stmt = $db->prepare('
                        INSERT INTO rooms (room_number, room_type, description, price, capacity, floor, status, image)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                    ');
                    $stmt->execute([$roomNumber, $roomType, $description, $price, $capacity, $floor, $status, $imageUrl !== '' ? $imageUrl : null]);
                    $message = 'Room created.';
                } elseif ($action === 'update' && $id > 0) {
                    $sql = 'UPDATE rooms SET room_number = ?, room_type = ?, description = ?, price = ?, capacity = ?, floor = ?, status = ?';
                    $params = [$roomNumber, $roomType, $description, $price, $capacity, $floor, $status];
                    if ($imageUrl !== '') {
                        $sql .= ', image = ?';
                        $params[] = $imageUrl;
                    }
                    $sql .= ' WHERE id = ?';
                    $params[] = $id;
                    $db->prepare($sql)->execute($params);
                    $message = 'Room updated.';
                }
            } catch (Throwable $e) {
                $error = $e->getMessage();
            }
        }
    }
}

$search = trim($_GET['search'] ?? '');
$filterType = trim($_GET['room_type'] ?? '');
$filterStatus = $_GET['filter_status'] ?? '';
$where = [];
$params = [];
if ($search !== '') {
    $where[] = '(room_number LIKE ? OR room_type LIKE ?)';
    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
}
if ($filterType !== '') {
    $where[] = 'room_type = ?';
    $params[] = $filterType;
}
if (in_array($filterStatus, $statuses, true)) {
    $where[] = 'status = ?';
    $params[] = $filterStatus;
}
$roomSql = 'SELECT * FROM rooms' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY room_number ASC';
$roomStmt = $db->prepare($roomSql);
$roomStmt->execute($params);
$rooms = $roomStmt->fetchAll(PDO::FETCH_ASSOC);
$roomTypes = $db->query('SELECT DISTINCT room_type FROM rooms ORDER BY room_type')->fetchAll(PDO::FETCH_COLUMN);
$summary = $db->query("
    SELECT
        COUNT(*) AS total_rooms,
        COUNT(DISTINCT room_type) AS room_types,
        COALESCE(SUM(status = 'maintenance'), 0) AS maintenance_rooms,
        COALESCE(SUM(status = 'available' AND EXISTS (
            SELECT 1 FROM reservations active_reservation
            WHERE active_reservation.room_id = rooms.id
              AND active_reservation.status IN ('pending', 'confirmed', 'cancel_requested')
              AND active_reservation.check_in <= CURDATE()
              AND active_reservation.check_out > CURDATE()
        )), 0) AS reserved_rooms,
        COALESCE(SUM(status = 'available' AND NOT EXISTS (
            SELECT 1 FROM reservations available_reservation
            WHERE available_reservation.room_id = rooms.id
              AND available_reservation.status IN ('pending', 'confirmed', 'cancel_requested')
              AND available_reservation.check_in <= CURDATE()
              AND available_reservation.check_out > CURDATE()
        )), 0) AS available_rooms
    FROM rooms
")->fetch(PDO::FETCH_ASSOC);
$fallbackImage = '/public/images/rooms/deluxe-1.svg';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Manage Rooms | LuxeStay</title>
    <link rel="stylesheet" href="/public/css/style.css">
    <link rel="stylesheet" href="/public/css/admin.css">
</head>
<body class="admin-ui">
<?php require_once __DIR__ . '/../partials/site-header.php'; ?>
<main class="admin-page room-management-page">
    <div class="page-heading room-page-heading">
        <div><p class="eyebrow">INVENTORY CONTROL</p><h1>Manage Rooms</h1><p>Manage room inventory, pricing, availability and room types.</p></div>
        <a class="button action-button" href="#add-room">+ Add New Room</a>
    </div>
    <?php if ($message): ?><p class="message"><?= htmlspecialchars($message) ?></p><?php endif; ?>
    <?php if ($error): ?><p class="message message-error"><?= htmlspecialchars($error) ?></p><?php endif; ?>
    <section class="cards">
        <article><strong>Total Rooms</strong><h2><?= (int) $summary['total_rooms'] ?></h2></article>
        <article><strong>Available Rooms</strong><h2><?= (int) $summary['available_rooms'] ?></h2><small>Bookable today</small></article>
        <article><strong>Reserved / Occupied</strong><h2><?= (int) $summary['reserved_rooms'] ?></h2><small>Active stays today</small></article>
        <article><strong>Maintenance Rooms</strong><h2><?= (int) $summary['maintenance_rooms'] ?></h2></article>
        <article><strong>Room Types</strong><h2><?= (int) $summary['room_types'] ?></h2></article>
    </section>
    <section class="table-container room-form-card" id="add-room">
        <div class="section-heading"><div><p class="eyebrow">ROOM INVENTORY</p><h2>Add New Room</h2></div><p>Room types remain flexible for future suites and categories.</p></div>
        <form method="post" class="room-form">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken(), ENT_QUOTES) ?>">
            <input type="hidden" name="action" value="create">
            <label>Room Number<input name="room_number" placeholder="e.g. 503" required></label>
            <label>Room Type<input name="room_type" placeholder="e.g. VVIP or Royal Suite" required></label>
            <label>Price Per Night<input name="price" type="number" min="0.01" step="0.01" placeholder="300.00" required></label>
            <label>Capacity<input name="capacity" type="number" min="1" placeholder="2" required></label>
            <label>Floor<input name="floor" type="number" min="0" placeholder="5"></label>
            <label>Status<select name="status"><?php foreach ($statuses as $status): ?><option value="<?= htmlspecialchars($status) ?>"><?= ucfirst($status) ?></option><?php endforeach; ?></select></label>
            <label class="full-width">Description<textarea name="description" placeholder="Describe this room"></textarea></label>
            <label class="full-width">Remote Image URL<input name="image_url" type="url" placeholder="https://example.com/room.jpg"></label>
            <div class="form-actions"><button type="submit">Add Room</button><button type="reset" class="button-secondary">Reset</button></div>
        </form>
    </section>
    <section class="table-container">
        <div class="section-heading"><div><p class="eyebrow">ROOM DIRECTORY</p><h2>Existing Rooms</h2></div></div>
        <form method="get" class="room-filter-form">
            <label class="search-field">Search rooms...<input name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Room number or type"></label>
            <label>Room Type<select name="room_type"><option value="">All Room Types</option><?php foreach ($roomTypes as $type): ?><option value="<?= htmlspecialchars($type) ?>" <?= $filterType === $type ? 'selected' : '' ?>><?= htmlspecialchars($type) ?></option><?php endforeach; ?></select></label>
            <label>Status<select name="filter_status"><option value="">All Statuses</option><?php foreach ($statuses as $status): ?><option value="<?= $status ?>" <?= $filterStatus === $status ? 'selected' : '' ?>><?= ucfirst($status) ?></option><?php endforeach; ?></select></label>
            <button type="submit">Filter</button>
        </form>
        <div class="table-wrapper"><table><thead><tr><th>Image</th><th>Room Number</th><th>Type</th><th>Price/Night</th><th>Capacity</th><th>Floor</th><th>Status</th><th>Created</th><th>Actions</th></tr></thead><tbody>
        <?php foreach ($rooms as $room): ?>
            <tr>
                <?php $roomImage = trim((string) ($room['image'] ?? '')) ?: $fallbackImage; ?>
                <td><img class="room-thumbnail" src="<?= htmlspecialchars($roomImage, ENT_QUOTES) ?>" alt="<?= htmlspecialchars($room['room_type']) ?> room" onerror="this.onerror=null;this.src='<?= htmlspecialchars($fallbackImage, ENT_QUOTES) ?>';"></td>
                <td><?= htmlspecialchars($room['room_number']) ?></td>
                <td><?= htmlspecialchars($room['room_type']) ?></td>
                <td>$<?= number_format((float) $room['price'], 2) ?></td>
                <td><?= (int) $room['capacity'] ?></td>
                <td><?= (int) ($room['floor'] ?? 0) ?></td>
                <td><span class="room-status status-<?= htmlspecialchars($room['status']) ?>"><?= htmlspecialchars(ucfirst($room['status'])) ?></span></td>
                <td><?= htmlspecialchars($room['created_at'] ?? '') ?></td>
                <td><a class="button-small" href="/views/rooms/index.php#room-type-<?= urlencode($room['room_type']) ?>">View</a> <details class="inline-edit"><summary class="button-small">Edit</summary>
            <form method="post">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken(), ENT_QUOTES) ?>">
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="id" value="<?= (int) $room['id'] ?>">
                <input name="room_number" value="<?= htmlspecialchars($room['room_number']) ?>" required>
                <input name="room_type" value="<?= htmlspecialchars($room['room_type']) ?>" required>
                <input name="price" type="number" min="0.01" step="0.01" value="<?= htmlspecialchars($room['price']) ?>" required>
                <input name="capacity" type="number" min="1" value="<?= (int) $room['capacity'] ?>" required>
                <input name="floor" type="number" min="0" value="<?= (int) $room['floor'] ?>">
                <select name="status"><?php foreach ($statuses as $status): ?><option <?= $room['status'] === $status ? 'selected' : '' ?>><?= htmlspecialchars($status) ?></option><?php endforeach; ?></select>
                <textarea name="description"><?= htmlspecialchars($room['description'] ?? '') ?></textarea>
                <input name="image_url" type="url" value="<?= htmlspecialchars($room['image'] ?? '') ?>" placeholder="Remote image URL">
                <button type="submit">Save Room #<?= (int) $room['id'] ?></button>
            </form></details></td></tr>
        <?php endforeach; ?>
        </tbody></table></div>
    </section>
</main>
</body>
</html>
