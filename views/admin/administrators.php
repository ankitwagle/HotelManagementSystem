<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../models/User.php';

requireCEO();

$userModel = new User();
$message = '';
$error = '';
$validGenders = ['Male', 'Female', 'Other', 'Prefer not to say'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $userId = (int) ($_POST['user_id'] ?? 0);
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $gender = trim($_POST['gender'] ?? '');
    $password = $_POST['password'] ?? '';
    $newRole = strtolower(trim($_POST['role'] ?? 'admin'));
    $validAdminRoles = ['admin', 'ceo'];

    if ($action === 'toggle') {
        if ($userId === (int) ($_SESSION['user']['id'] ?? 0)) {
            $error = 'You cannot deactivate your own CEO account.';
        } else {
            $userModel->setAdministratorActive(
                $userId,
                ($_POST['active'] ?? '0') === '1'
            );
            $message = 'Administrator status updated.';
        }
    } elseif ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Name and a valid email are required.';
    } elseif ($action === 'create' && !in_array($newRole, $validAdminRoles, true)) {
        $error = 'Choose either Administrator or CEO as the account role.';
    } elseif ($gender !== '' && !in_array($gender, $validGenders, true)) {
        $error = 'Invalid gender selection.';
    } elseif (
        $phone !== ''
        && (
            !preg_match('/^[0-9]{7,15}$/', preg_replace('/\D+/', '', $phone))
            || str_starts_with($phone, '+977')
                && !preg_match('/^\+977\s*9[78][0-9]{8}$/', $phone)
        )
    ) {
        $error = 'Please enter a valid phone number.';
    } elseif (
        $action === 'create'
        && (
            strlen($password) < 8
            || !preg_match('/[A-Z]/', $password)
            || !preg_match('/[a-z]/', $password)
            || !preg_match('/[0-9]/', $password)
            || !preg_match('/[^A-Za-z0-9]/', $password)
        )
    ) {
        $error = 'Password must meet the secure password requirements.';
    } else {
        try {
            if ($action === 'create') {
                $userModel->createAdministrator(
                    $name,
                    $email,
                    $phone,
                    $gender !== '' ? $gender : null,
                    $password,
                    $newRole
                );
                $message = $newRole === 'ceo'
                    ? 'CEO account created successfully.'
                    : 'Administrator account created successfully.';
            } elseif ($action === 'update' && $userId > 0) {
                $userModel->updateAdministrator(
                    $userId,
                    $name,
                    $email,
                    $phone,
                    $gender !== '' ? $gender : null,
                    $password !== '' ? $password : null
                );
                $message = 'Administrator updated.';
            }
        } catch (PDOException $e) {
            $error = 'Unable to save administrator. Email may already be in use.';
        }
    }
}

$administrators = $userModel->getAdministrators();
$totalAdministrators = count($administrators);
$activeAdministrators = count(array_filter(
    $administrators,
    static fn (array $administrator): bool => empty($administrator['deleted_at'])
));
$inactiveAdministrators = $totalAdministrators - $activeAdministrators;
$recentAdministrators = count(array_filter(
    $administrators,
    static fn (array $administrator): bool =>
        !empty($administrator['created_at'])
        && strtotime((string) $administrator['created_at']) >= strtotime('-30 days')
));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Administrators | LuxeStay</title>
    <link rel="stylesheet" href="/public/css/style.css">
    <link rel="stylesheet" href="/public/css/admin.css">
    <link rel="stylesheet" href="/public/css/ceo-polish.css?v=1">
</head>
<body class="admin-ui">
<header class="site-header">
    <div class="logo"><a href="/index.php"><span class="logo-icon">✦</span> Luxe<span>Stay</span></a></div>
    <nav>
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
    </nav>
</header>
<main class="admin-page administrator-management-page">
    <section class="page-heading administrator-heading administrator-hero">
        <div>
            <p class="eyebrow">CEO CONTROL CENTER</p>
            <h1>Administrator Management</h1>
            <p>Control the hotel&rsquo;s administrative team, account status, and staff profiles from one place.</p>
            <div class="administrator-hero-meta">
                <span>CEO access</span>
                <span>Admin &amp; CEO account creation</span>
                <span>Operational access remains separate</span>
            </div>
        </div>
        <div class="administrator-hero-mark" aria-hidden="true"><span>♜</span><small>CEO</small></div>
    </section>
    <?php if ($message): ?><p class="message"><?= htmlspecialchars($message) ?></p><?php endif; ?>
    <?php if ($error): ?><p class="message message-error"><?= htmlspecialchars($error) ?></p><?php endif; ?>
    <section class="admin-summary-cards administrator-summary" aria-label="Administrator account summary">
        <article class="administrator-stat total"><span class="stat-icon">⌘</span><div><small>Total Admin &amp; CEO Accounts</small><strong><?= $totalAdministrators ?></strong><p>Privileged staff accounts</p></div></article>
        <article class="administrator-stat active"><span class="stat-icon">✓</span><div><small>Active</small><strong><?= $activeAdministrators ?></strong><p>Currently enabled</p></div></article>
        <article class="administrator-stat inactive"><span class="stat-icon">○</span><div><small>Inactive</small><strong><?= $inactiveAdministrators ?></strong><p>Deactivated accounts</p></div></article>
        <article class="administrator-stat recent"><span class="stat-icon">＋</span><div><small>Recently Created</small><strong><?= $recentAdministrators ?></strong><p>Added in the last 30 days</p></div></article>
    </section>
    <section class="table-container administrator-form-card">
        <div class="section-heading">
            <div><p class="eyebrow">STAFF ACCESS</p><h2>Create Admin / CEO Account</h2><p class="administrator-help">Create either an Administrator account for day-to-day hotel operations or a CEO account for executive oversight.</p></div>
            <span class="section-note">CEO only</span>
        </div>
        <form method="post" class="administrator-form" autocomplete="off">
            <input type="hidden" name="action" value="create">
            <label>Name<input name="name" placeholder="e.g. Alex Morgan" required></label>
            <label>Email<input name="email" type="email" placeholder="e.g. alex@luxestay.com" required></label>
            <label>Phone<input name="phone" placeholder="+977 98XXXXXXXX" pattern="\+977\s*9[78][0-9]{8}|[0-9]{7,15}" title="Use +977 followed by 10 digits beginning with 97 or 98 for Nepal numbers."></label>
            <label>Gender<select name="gender"><option value="">Select gender</option><?php foreach ($validGenders as $gender): ?><option value="<?= htmlspecialchars($gender) ?>"><?= htmlspecialchars($gender) ?></option><?php endforeach; ?></select></label>
            <label>Account Role
                <select name="role" id="new-account-role" required>
                    <option value="admin" selected>Administrator</option>
                    <option value="ceo">CEO</option>
                </select>
            </label>
            <label>Password<input name="password" type="password" placeholder="Secure password" required autocomplete="new-password"></label>
            <button type="submit" id="create-account-button">Create Administrator</button>
        </form>
        <div class="administrator-form-note"><strong>Access rule:</strong> The CEO may create either Administrator or CEO accounts. CEO accounts receive executive-level access; Administrator accounts receive operational access.</div>
    </section>
    <section class="table-container administrator-list-card">
        <div class="section-heading administrator-directory-heading">
            <div><p class="eyebrow">ADMINISTRATIVE STAFF</p><h2>Administrator &amp; CEO Directory</h2><p>Review staff identity, account role, status, and creation date. CEO accounts are protected from edits and deactivation here.</p></div>
            <span class="section-note"><?= $totalAdministrators ?> profile<?= $totalAdministrators === 1 ? '' : 's' ?></span>
        </div>
        <?php if ($administrators): ?>
            <div class="administrator-toolbar">
                <label class="administrator-search">
                    <span>Search directory</span>
                    <input type="search" id="administrator-search" placeholder="Search name, email or phone..." autocomplete="off">
                </label>
                <label class="administrator-filter">
                    <span>Status</span>
                    <select id="administrator-status-filter">
                        <option value="all">All accounts</option>
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                    </select>
                </label>
                <span class="administrator-result-count" id="administrator-result-count"><?= $totalAdministrators ?> profiles</span>
            </div>
        <?php endif; ?>

        <?php if (!$administrators): ?>
            <div class="empty-state"><strong>No administrators found</strong><p>Create the first administrator account using the form above.</p></div>
        <?php else: ?>
        <table class="administrator-table">
            <thead><tr><th>Name</th><th>Email</th><th>Phone</th><th>Gender</th><th>Status</th><th>Created</th><th>Actions</th></tr></thead>
            <tbody>
            <?php foreach ($administrators as $administrator): ?>
                <tr class="administrator-row" data-name="<?= htmlspecialchars(strtolower($administrator['name'])) ?>" data-email="<?= htmlspecialchars(strtolower($administrator['email'])) ?>" data-phone="<?= htmlspecialchars(strtolower($administrator['phone'] ?? '')) ?>" data-status="<?= $administrator['deleted_at'] ? 'inactive' : 'active' ?>">
                    <td><strong><?= htmlspecialchars($administrator['name']) ?></strong><small><?= $administrator['role'] === 'ceo' ? 'CEO' : 'Administrator' ?></small></td>
                    <td><?= htmlspecialchars($administrator['email']) ?></td>
                    <td><?= htmlspecialchars($administrator['phone'] ?? '') ?></td>
                    <td><?= htmlspecialchars($administrator['gender'] ?? 'Not specified') ?></td>
                    <td><span class="status-badge <?= $administrator['deleted_at'] ? 'status-inactive' : 'status-active' ?>"><?= $administrator['deleted_at'] ? 'Inactive' : 'Active' ?></span></td>
                    <td><?= !empty($administrator['created_at']) ? htmlspecialchars(date('M j, Y', strtotime($administrator['created_at']))) : '—' ?></td>
                    <td>
                        <?php if ($administrator['role'] === 'admin'): ?>
                            <details><summary>Edit</summary>
                            <form method="post" class="administrator-inline-form">
                                <input type="hidden" name="action" value="update">
                                <input type="hidden" name="user_id" value="<?= (int) $administrator['id'] ?>">
                                <input name="name" value="<?= htmlspecialchars($administrator['name']) ?>" required>
                                <input name="email" type="email" value="<?= htmlspecialchars($administrator['email']) ?>" required>
                                <input name="phone" value="<?= htmlspecialchars($administrator['phone'] ?? '') ?>" pattern="\+977\s*9[78][0-9]{8}|[0-9]{7,15}" title="Use +977 followed by 10 digits beginning with 97 or 98 for Nepal numbers.">
                                <select name="gender"><option value="">Gender</option><?php foreach ($validGenders as $gender): ?><option value="<?= htmlspecialchars($gender) ?>" <?= ($administrator['gender'] ?? '') === $gender ? 'selected' : '' ?>><?= htmlspecialchars($gender) ?></option><?php endforeach; ?></select>
                                <input name="password" type="password" placeholder="Leave blank to keep password">
                                <button type="submit">Save</button>
                            </form></details>
                            <form method="post">
                                <input type="hidden" name="action" value="toggle">
                                <input type="hidden" name="user_id" value="<?= (int) $administrator['id'] ?>">
                                <input type="hidden" name="active" value="<?= $administrator['deleted_at'] ? '1' : '0' ?>">
                                <button type="submit" class="secondary-action"><?= $administrator['deleted_at'] ? 'Activate' : 'Deactivate' ?></button>
                            </form>
                        <?php else: ?><span class="protected-role">CEO account protected</span><?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </section>
</main>
<script>
(function () {
    const search = document.getElementById('administrator-search');
    const status = document.getElementById('administrator-status-filter');
    const count = document.getElementById('administrator-result-count');
    const rows = Array.from(document.querySelectorAll('.administrator-row'));
    const roleSelect = document.getElementById('new-account-role');
    const createButton = document.getElementById('create-account-button');
    if (roleSelect && createButton) {
        roleSelect.addEventListener('change', function () {
            createButton.textContent = this.value === 'ceo' ? 'Create CEO Account' : 'Create Administrator';
        });
    }
    if (!search || !status || !count) return;
    function applyFilters() {
        const query = search.value.trim().toLowerCase();
        const wanted = status.value;
        let visible = 0;
        rows.forEach(row => {
            const haystack = [row.dataset.name || '', row.dataset.email || '', row.dataset.phone || ''].join(' ');
            const matchText = !query || haystack.includes(query);
            const matchStatus = wanted === 'all' || row.dataset.status === wanted;
            const show = matchText && matchStatus;
            row.hidden = !show;
            if (show) visible++;
        });
        count.textContent = visible + ' profile' + (visible === 1 ? '' : 's');
    }
    search.addEventListener('input', applyFilters);
    status.addEventListener('change', applyFilters);
})();
</script>

</body>
</html>
