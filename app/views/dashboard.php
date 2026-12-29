<?php
$role = $user['role'];
$date = date('l, d F Y');
$firstName = explode(' ', trim($user['full_name']), 2)[0];
$greeting = str_ends_with($firstName, '.') ? trim($user['full_name']) : $firstName; // "Dr." is a title, so the full name is used.
$personalBookings = in_array($role, BOOKERS, true);
if ($personalBookings || $role === 'LAB_ADMIN') {
    complete_ended_sessions();
}
$bookingRows = $personalBookings || $role === 'LAB_ADMIN' ? reservation_rows($user, true) : [];
$loanRows = in_array($role, ['STUDENT', 'TECHNICAL_STAFF'], true) ? borrowing_rows($user) : [];
$activeItems = array_filter($loanRows, fn(array $row): bool => $row['status'] === 'ACTIVE' && $row['pickup_at'] && !$row['return_condition']);
$penaltySummary = in_array($role, ['STUDENT', 'SYSTEM_ADMIN', 'TECHNICAL_STAFF', 'LAB_ADMIN'], true)
    ? penalty_totals(penalty_rows($user)) : [];
$clearance = $role === 'STUDENT' ? (latest_clearance((int) $user['user_id'])['status'] ?? '') : '';

$stats = match ($role) {
    'STUDENT' => [
        ['Upcoming bookings', count($bookingRows), 'Confirmed lab sessions', 'calendar', 'teal'],
        ['Active borrowed items', count($activeItems), 'Equipment in your custody', 'box', 'blue'],
        ['Demerit points', $penaltySummary['points'], 'Recorded on your account', 'shield', 'gold'],
    ],
    'FACULTY_STAFF' => [
        ['Upcoming bookings', count($bookingRows), 'Your scheduled lab sessions', 'calendar', 'teal'],
        ['Available labs', open_lab_count(), 'Faculty of Computing inventory', 'flask', 'blue'],
    ],
    'TECHNICAL_STAFF' => [
        ['Equipment units', (int) query('SELECT COUNT(*) FROM equipment')->fetchColumn(), 'Physical units on record', 'box', 'blue'],
        ['Active borrowed items', count($activeItems), 'Equipment currently in custody', 'clock', 'teal'],
        ['Clearance queue', (int) query("SELECT COUNT(*) FROM borrowing_clearances WHERE status = 'PENDING'")->fetchColumn(),
            'Submissions awaiting review', 'shield', 'gold'],
    ],
    'LAB_ADMIN' => [
        ['Upcoming bookings', count($bookingRows), 'Across all laboratory spaces', 'calendar', 'teal'],
        ['Active laboratories', open_lab_count(), 'Open for scheduled use', 'flask', 'blue'],
        ['Outstanding fines', money($penaltySummary['balance']), 'Unpaid issued penalties', 'chart', 'gold'],
    ],
    'SYSTEM_ADMIN' => [
        ['Pending registrations', (int) query("SELECT COUNT(*) FROM users WHERE account_status = 'PENDING'")->fetchColumn(),
            'Accounts awaiting approval', 'users', 'gold'],
        ['Active accounts', (int) query("SELECT COUNT(*) FROM users WHERE account_status = 'ACTIVE'")->fetchColumn(),
            'Approved portal users', 'user', 'teal'],
        ['Outstanding fines', money($penaltySummary['balance']), 'Unpaid issued penalties', 'list', 'blue'],
    ],
};

$tiles = [
    'spaces' => ['flask', 'teal', 'Lab reservations', $role === 'LAB_ADMIN'
        ? 'View laboratories, workstations and scheduled bookings.'
        : 'Find a laboratory room or workstation and reserve a time slot.'],
    'equipment' => ['swap', 'blue', $role === 'TECHNICAL_STAFF' ? 'Equipment inventory' : 'Equipment borrowing',
        $role === 'TECHNICAL_STAFF' ? 'Review registered equipment units and service status.'
            : 'Browse available equipment and request units for your coursework.'],
    'penalties' => ['shield', 'gold', $role === 'LAB_ADMIN' ? 'Penalty reports' : 'Penalties',
        $role === 'STUDENT' ? 'Check your demerit points, balances and lab privileges.'
            : 'Monitor violations, issued fines and payment records.'],
    'accounts' => ['users', 'teal', 'User accounts', 'Review registrations and manage user roles and account access.'],
    'clearance' => ['shield', 'gold', 'Borrowing clearance', 'Review clearance records and verification decisions.'],
    'inventory' => ['box', 'blue', 'Equipment inventory', 'Register units, approve assets and print QR tags.'],
    'venues' => ['pin', 'blue', 'Labs and spaces', 'Maintain laboratories, rooms, workstations and closures.'],
    'profile' => ['user', 'blue', 'My profile', 'View your account and update contact or programme details.'],
    'borrowing-dashboard' => ['chart', 'teal', 'Borrowing dashboard', 'See items in your custody, deadlines and your borrowing history.'],
    'loans' => ['swap', 'teal', 'Borrowing desk', 'Find a borrowing record by reference to collect or inspect equipment.'],
];
// One report section for each module the role can open. The files are in app/views/dashboard/.
$sections = match ($role) {
    'STUDENT' => ['my_account' => 'Account and clearance', 'my_bookings' => 'Lab bookings', 'my_borrowing' => 'Equipment borrowing', 'my_penalties' => 'Penalties'],
    'FACULTY_STAFF' => ['my_bookings' => 'Lab bookings'],
    'TECHNICAL_STAFF' => ['equipment' => 'Equipment and clearance', 'borrowing' => 'Borrowing', 'penalties' => 'Penalties'],
    'LAB_ADMIN' => ['equipment' => 'Equipment', 'bookings' => 'Bookings and lab use', 'penalties' => 'Penalties'],
    'SYSTEM_ADMIN' => ['accounts' => 'Accounts', 'equipment' => 'Equipment', 'penalties' => 'Penalties'],
};
$tilePages = match ($role) {
    'STUDENT' => ['spaces', 'equipment', 'borrowing-dashboard', 'penalties'],
    'FACULTY_STAFF' => ['spaces', 'profile'],
    'TECHNICAL_STAFF' => ['loans', 'inventory', 'clearance', 'penalties'],
    'LAB_ADMIN' => ['venues', 'spaces', 'penalties'],
    'SYSTEM_ADMIN' => ['accounts', 'penalties'],
};
?>
<?php require __DIR__ . '/notice.php' ?>
<?php if ($personalBookings): ?>
    <?php $closureCancelled = (int) query('SELECT COUNT(*) FROM lab_bookings WHERE user_id = ? AND status = \'CANCELLED\'
        AND cancellation_reason LIKE ? AND start_at >= NOW()', [$user['user_id'], CLOSURE_CANCEL_NOTE . '%'])->fetchColumn(); ?>
    <?php if ($closureCancelled): ?>
        <div class="notice notice-error" role="status"><?= icon('alert', 18) ?><span><?= e($closureCancelled) ?> of your upcoming bookings
            were cancelled because of a laboratory closure. <a class="text-link" href="<?= e(page_url('bookings')) ?>">View the reason</a></span></div>
    <?php endif ?>
<?php endif ?>
<div class="dashboard-kicker"><span>Dashboard</span><time datetime="<?= e(date('Y-m-d')) ?>"><?= icon('calendar', 16) ?> <?= e($date) ?></time></div>
<section class="dashboard-hero">
    <div class="hero-copy">
        <p class="hero-label">Faculty of Computing</p>
        <h1>Welcome, <?= e($greeting) ?>.</h1>
        <p><?= $role === 'STUDENT' ? 'Manage your lab bookings, equipment and borrowing clearance from your student dashboard.'
            : 'Manage your laboratory activity and access the tools assigned to your account.' ?></p>
    </div>
</section>
<section class="section-block" aria-labelledby="summary-heading">
    <div class="section-header"><div><h2 id="summary-heading">At a glance</h2></div>
        <?php if ($role === 'STUDENT'): ?>
            <a class="clearance-shortcut" href="<?= e(page_url('clearance')) ?>">Borrowing clearance
                <?= badge($clearance ?: 'UNSUBMITTED', $clearance ? null : 'Not submitted') ?></a>
        <?php endif ?>
    </div>
    <div class="stat-grid"><?php foreach ($stats as $stat) stat_card(...$stat); ?></div>
    <?php if (count($sections) > 1): ?>
        <nav class="nav section-links d-print-none" aria-label="Dashboard sections"><?php foreach ($sections as $file => $name): ?>
            <a class="btn btn-outline-primary btn-sm" href="#<?= e(str_replace('my_', '', $file)) ?>"><?= e($name) ?></a><?php endforeach ?></nav>
    <?php endif ?>
</section>
<?php foreach ($sections as $file => $name) require __DIR__ . '/dashboard/' . $file . '.php'; ?>
<section class="section-block" aria-labelledby="services-heading">
    <div class="section-header"><div><h2 id="services-heading">Lab services</h2><p>Open a module to manage your laboratory activity.</p></div></div>
    <div class="service-grid">
        <?php foreach ($tilePages as $target): [$symbol, $color, $name, $copy] = $tiles[$target]; ?>
            <a class="service-card" href="<?= e(page_url($target)) ?>">
                <span class="tile-icon tile-<?= e($color) ?>"><?= icon($symbol, 23) ?></span>
                <div><h3><?= e($name) ?></h3><p><?= e($copy) ?></p></div>
                <?= icon('chevron', 18) ?>
            </a>
        <?php endforeach ?>
    </div>
</section>
