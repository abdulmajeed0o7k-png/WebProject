<?php
$role = $user['role'];
$date = date('l, d F Y');
$firstName = explode(' ', trim($user['full_name']), 2)[0];
$personalBookings = in_array($role, BOOKERS, true);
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
        ['Available labs', count(active_labs()), 'Faculty of Computing inventory', 'flask', 'blue'],
    ],
    'TECHNICAL_STAFF' => [
        ['Equipment units', (int) query('SELECT COUNT(*) FROM equipment')->fetchColumn(), 'Physical units on record', 'box', 'blue'],
        ['Active borrowed items', count($activeItems), 'Equipment currently in custody', 'clock', 'teal'],
        ['Clearance queue', (int) query("SELECT COUNT(*) FROM borrowing_clearances WHERE status = 'PENDING'")->fetchColumn(),
            'Submissions awaiting review', 'shield', 'gold'],
    ],
    'LAB_ADMIN' => [
        ['Upcoming bookings', count($bookingRows), 'Across all laboratory spaces', 'calendar', 'teal'],
        ['Active laboratories', count(active_labs()), 'Open for scheduled use', 'flask', 'blue'],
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
    'equipment' => ['box', 'blue', $role === 'TECHNICAL_STAFF' ? 'Equipment inventory' : 'Equipment borrowing',
        $role === 'TECHNICAL_STAFF' ? 'Review registered equipment units and service status.'
            : 'Browse available equipment and request units for your coursework.'],
    'penalties' => ['shield', 'gold', $role === 'LAB_ADMIN' ? 'Penalty reports' : 'Penalties',
        $role === 'STUDENT' ? 'Check your demerit points, balances and lab privileges.'
            : 'Monitor violations, issued fines and payment records.'],
    'accounts' => ['users', 'teal', 'User accounts', 'Review registrations and manage user roles and account access.'],
    'clearance' => ['shield', 'gold', 'Borrowing clearance', 'Review clearance records and verification decisions.'],
    'profile' => ['user', 'blue', 'My profile', 'View your account and update contact or programme details.'],
];
$tilePages = match ($role) {
    'STUDENT' => ['spaces', 'equipment', 'penalties'],
    'FACULTY_STAFF' => ['spaces', 'profile'],
    'TECHNICAL_STAFF' => ['equipment', 'clearance', 'penalties'],
    'LAB_ADMIN' => ['spaces', 'penalties'],
    'SYSTEM_ADMIN' => ['accounts', 'penalties'],
};
?>
<?php require __DIR__ . '/notice.php' ?>
<div class="dashboard-kicker"><span>Dashboard</span><time datetime="<?= e(date('Y-m-d')) ?>"><?= icon('calendar', 16) ?> <?= e($date) ?></time></div>
<section class="dashboard-hero">
    <div class="hero-copy">
        <p class="hero-label"><span></span> FACULTY OF COMPUTING</p>
        <h1>Welcome, <?= e($firstName) ?>.</h1>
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
</section>
<section class="section-block" aria-labelledby="services-heading">
    <div class="section-header"><div><h2 id="services-heading">Lab services</h2><p>Open a module to manage your laboratory activity.</p></div></div>
    <div class="service-grid">
        <?php foreach ($tilePages as $target): [$symbol, $color, $name, $copy] = $tiles[$target]; ?>
            <a class="service-card" href="<?= e(page_url($target)) ?>">
                <span class="tile-icon tile-<?= e($color) ?>"><?= icon($symbol, 23) ?></span>
                <div><h3><?= e($name) ?></h3><p><?= e($copy) ?></p></div>
            </a>
        <?php endforeach ?>
    </div>
</section>
<?php if ($personalBookings || $role === 'LAB_ADMIN'): ?>
    <section class="section-block" aria-labelledby="upcoming-heading">
        <div class="section-header"><h2 id="upcoming-heading">Upcoming bookings</h2>
            <a class="text-link" href="<?= e(page_url('bookings')) ?>">View bookings</a></div>
        <div class="panel activity-panel">
            <?php if (!$bookingRows) empty_state('There are no upcoming bookings.'); ?>
            <?php foreach (array_slice($bookingRows, 0, 3) as $row): ?>
                <div class="activity-row">
                    <div class="activity-date"><strong><?= e(date_label($row['start_at'], 'd')) ?></strong><span><?= e(date_label($row['start_at'], 'M')) ?></span></div>
                    <div class="activity-name"><strong><?= e($row['space_name']) ?></strong><p><?= e($row['lab_name']) ?></p></div>
                    <span class="activity-time"><?= icon('clock', 16) ?> <?= e(date_label($row['start_at'], 'g:i A')) ?></span>
                    <?= badge($row['status']) ?>
                </div>
            <?php endforeach ?>
        </div>
    </section>
<?php endif ?>
