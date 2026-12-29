<?php
$role = $user['role'];
$date = date('l, d F Y');
$firstName = explode(' ', trim($user['full_name']), 2)[0];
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
    'loans' => ['swap', 'teal', 'Borrowing desk', 'Find a borrowing record by reference to check out or inspect equipment.'],
];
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
<?php if ($role === 'STUDENT'): ?>
    <?php
    // Module 3 summary (FR307); the full borrowing dashboard has the charts and history.
    $overdueItems = array_filter($activeItems, fn(array $row): bool => $row['expected_return_at'] < date('Y-m-d H:i:s'));
    $totalHours = (float) query('SELECT COALESCE(SUM(' . BORROWED_SECONDS . '), 0) / 3600
        FROM borrowing_items i JOIN borrowings b USING (borrowing_id) WHERE b.student_id = ?', [$user['user_id']])->fetchColumn();
    ?>
    <section class="section-block" aria-labelledby="borrowing-summary-heading">
        <div class="section-header"><div><h2 id="borrowing-summary-heading">Borrowing summary</h2>
            <p>Equipment in your custody and your total borrowing time.</p></div><a class="text-link" href="<?= e(page_url('borrowing-dashboard')) ?>">Open borrowing dashboard</a></div>
        <?php if ($overdueItems): ?><p class="alert alert-danger" role="status"><?= icon('alert', 18) ?><span>You have <?= e(count($overdueItems)) ?> overdue borrowed item(s). Please return them to the borrowing desk.</span></p><?php endif ?>
        <div class="stat-grid">
            <?php stat_card('Total borrowing hours', number_format($totalHours, 2), 'Pickup to return, or to now while on loan', 'clock', 'teal'); ?>
            <?php stat_card('Overdue items', count($overdueItems), 'Active items beyond their deadline', 'alert', 'gold'); ?>
        </div>
    </section>
<?php endif ?>
<?php if ($role === 'TECHNICAL_STAFF'): ?>
    <?php
    // Module 3 desk reports: custody counts (COUNT/SUM), requests by status (single table: borrowings)
    // and the most borrowed equipment models (borrowing_items joined with equipment and models).
    $desk = query("SELECT
        COUNT(CASE WHEN pickup_at IS NOT NULL AND return_condition IS NULL THEN 1 END) AS on_loan,
        COUNT(CASE WHEN pickup_at IS NOT NULL AND return_condition IS NULL AND expected_return_at < NOW() THEN 1 END) AS overdue,
        COALESCE(SUM(CASE WHEN returned_at IS NOT NULL THEN TIMESTAMPDIFF(SECOND, pickup_at, returned_at) END), 0) / 3600 AS hours
        FROM borrowing_items")->fetch();
    $requestStatus = query('SELECT status, COUNT(*) AS total FROM borrowings GROUP BY status ORDER BY total DESC, status')
        ->fetchAll(PDO::FETCH_KEY_PAIR);
    $topModels = query('SELECT m.model_name, COUNT(*) AS items FROM borrowing_items i
        JOIN equipment e USING (equipment_id) JOIN equipment_models m USING (model_id)
        GROUP BY m.model_id, m.model_name ORDER BY items DESC, m.model_name LIMIT 6')->fetchAll(PDO::FETCH_KEY_PAIR);
    // Overdue items across all students (borrowing items joined with requests, students and units), longest first.
    $deskOverdue = query("SELECT b.qr_reference, u.full_name, u.university_id, e.asset_tag, m.model_name, i.expected_return_at,
        TIMESTAMPDIFF(MINUTE, i.expected_return_at, NOW()) AS minutes_overdue
        FROM borrowing_items i JOIN borrowings b USING (borrowing_id) JOIN users u ON u.user_id = b.student_id
        JOIN equipment e USING (equipment_id) JOIN equipment_models m USING (model_id)
        WHERE b.status = 'ACTIVE' AND i.pickup_at IS NOT NULL AND i.return_condition IS NULL AND i.expected_return_at < NOW()
        ORDER BY minutes_overdue DESC LIMIT 10")->fetchAll();
    ?>
    <section class="section-block" aria-labelledby="borrowing-reports-heading">
        <div class="section-header"><div><h2 id="borrowing-reports-heading">Borrowing reports</h2>
            <p>Equipment in custody, borrowing requests by status and the most requested equipment models.</p></div><a class="text-link" href="<?= e(page_url('loans')) ?>">Open borrowing desk</a></div>
        <div class="stat-grid">
            <?php stat_card('Items on loan', (int) $desk['on_loan'], 'Collected and not yet returned', 'box', 'blue'); ?>
            <?php stat_card('Overdue items', (int) $desk['overdue'], 'On loan past the expected return', 'alert', 'gold'); ?>
            <?php stat_card('Borrowing hours', number_format((float) $desk['hours'], 2), 'Total time of returned items', 'clock', 'teal'); ?>
        </div>
        <div class="report-grid">
            <?php report_chart('Borrowing requests by status', 'Each request is counted once (borrowings table).', array_combine(array_map('label', array_keys($requestStatus)), $requestStatus), 'Requests', 'No borrowing requests are recorded.', null, 'bar'); ?>
            <?php report_chart('Most borrowed equipment models', 'Borrowed items per model (borrowing items joined with equipment and models).', $topModels, 'Items', 'No equipment has been borrowed yet.', null, 'bar'); ?>
        </div>
        <div class="card mt-3">
            <div class="card-header d-flex justify-content-between align-items-center gap-2"><h3 class="h6 mb-0">Overdue items to follow up</h3>
                <a class="text-link small" href="<?= e(page_url('loans', ['status' => 'OVERDUE'])) ?>">All overdue records</a></div>
            <?php if (!$deskOverdue): ?>
                <?php empty_state('No borrowed item is past its deadline.'); ?>
            <?php else: ?>
                <div class="table-wrap"><table class="table table-hover align-middle">
                    <caption class="visually-hidden">Overdue borrowed items, longest overdue first</caption>
                    <thead><tr><th scope="col">Unit</th><th scope="col">Student</th><th scope="col">Due</th><th scope="col">Overdue by</th></tr></thead>
                    <tbody><?php foreach ($deskOverdue as $item): ?>
                        <tr><td><strong><?= e($item['model_name']) ?></strong><small><a class="text-link ref" href="<?= e(page_url('loans', ['reference' => $item['qr_reference']])) ?>"><?= e($item['qr_reference']) ?></a></small></td>
                            <td><?= e($item['full_name']) ?><small><?= e($item['university_id']) ?></small></td>
                            <td><?= e(date_label($item['expected_return_at'])) ?><small class="ref"><?= e($item['asset_tag']) ?></small></td>
                            <td><?= badge('OVERDUE', minutes_label((int) $item['minutes_overdue'])) ?></td></tr>
                    <?php endforeach ?></tbody>
                </table></div>
            <?php endif ?>
        </div>
    </section>
<?php endif ?>
<?php if (in_array($role, ['TECHNICAL_STAFF', 'LAB_ADMIN'], true)): ?>
    <?php
    // Module 4: overdue penalties, incidents waiting for review and students restricted now (warnings not counted).
    $followUp = query("SELECT COUNT(*) AS overdue, COALESCE(SUM(fine_amount), 0) AS overdue_amount
        FROM penalties WHERE status = 'ISSUED' AND fine_amount > 0 AND due_date < CURDATE()")->fetch();
    $awaitingReview = (int) query("SELECT COUNT(*) FROM violations WHERE status = 'OPEN'")->fetchColumn();
    $effective = "status = 'ACTIVE' AND start_date <= CURDATE() AND (end_date IS NULL OR end_date >= CURDATE())";
    $restricted = (int) query("SELECT COUNT(DISTINCT user_id) FROM restrictions WHERE $effective AND restriction_type <> 'WARNING'")->fetchColumn();
    // Incidents in each of the last six months.
    $violationTrend = [];
    for ($i = 5; $i >= 0; $i--) {
        $violationTrend[date('Y-m', strtotime("first day of -$i month"))] = 0;
    }
    foreach (query("SELECT DATE_FORMAT(occurred_at, '%Y-%m') AS month, COUNT(*) AS incidents FROM violations
        WHERE occurred_at >= ? GROUP BY month", [array_key_first($violationTrend) . '-01'])->fetchAll() as $row) {
        $violationTrend[$row['month']] = (int) $row['incidents'];
    }
    $violationTrend = array_combine(array_map(fn (string $month): string => date_label($month . '-01', 'M Y'), array_keys($violationTrend)), $violationTrend);
    // Students at each restriction level now.
    $levelNames = ['WARNING' => 'Warning', 'BORROWING' => 'Borrowing', 'BORROWING_AND_BOOKING' => 'Borrow and book',
        'FACULTY_REVIEW' => 'Faculty review', 'ALL_LAB' => 'All privileges'];
    $levels = query("SELECT restriction_type, COUNT(DISTINCT user_id) AS students FROM restrictions WHERE $effective
        GROUP BY restriction_type")->fetchAll(PDO::FETCH_KEY_PAIR);
    $levelRows = [];
    foreach (array_keys($levelNames) as $level) {
        if (isset($levels[$level])) {
            $levelRows[$levelNames[$level]] = (int) $levels[$level];
        }
    }
    // Penalties by student programme, without void ones.
    $penaltyProgrammes = query("SELECT COALESCE(NULLIF(TRIM(u.programme), ''), 'Programme not recorded') AS programme_name, COUNT(*) AS penalties
        FROM penalties p JOIN violations v ON v.violation_id = p.violation_id JOIN users u ON u.user_id = v.user_id
        WHERE p.status <> 'VOID' GROUP BY programme_name ORDER BY penalties DESC, programme_name")->fetchAll(PDO::FETCH_KEY_PAIR);
    // Five students with the most demerit points.
    $topStudents = query("SELECT u.full_name, u.university_id, COUNT(*) AS penalties, SUM(p.demerit_points) AS points,
        SUM(p.fine_amount - p.paid_amount) AS outstanding
        FROM penalties p JOIN violations v ON v.violation_id = p.violation_id JOIN users u ON u.user_id = v.user_id
        WHERE p.status <> 'VOID' GROUP BY u.user_id, u.full_name, u.university_id
        ORDER BY points DESC, outstanding DESC, u.full_name LIMIT 5")->fetchAll();
    ?>
    <section class="section-block" aria-labelledby="penalty-reports-heading">
        <div class="section-header"><div><h2 id="penalty-reports-heading">Penalty enforcement</h2>
            <p>Penalties to follow up, violation trends and the demerit enforcement currently in force.</p></div>
            <a class="text-link" href="<?= e(page_url('penalties', $role === 'LAB_ADMIN' ? [] : ['view' => 'reports'])) ?>">Collection reports</a></div>
        <div class="stat-grid penalty-stats">
            <?php stat_card('Overdue penalties', (int) $followUp['overdue'], money($followUp['overdue_amount']) . ' unpaid after the due date', 'alert', 'gold'); ?>
            <?php stat_card('Incidents awaiting review', $awaitingReview, 'Open incidents without a decision', 'list', 'blue'); ?>
            <?php stat_card('Students restricted', $restricted, 'Borrowing or facility privileges revoked', 'shield', 'teal'); ?>
            <?php // All payments to date, including those on void penalties.
            stat_card('Verified payments', money($penaltySummary['paid']), $penaltySummary['void_paid'] > 0
                ? 'All time; includes ' . money($penaltySummary['void_paid']) . ' paid on voided penalties' : 'All payments verified to date', 'check', 'teal'); ?>
        </div>
        <div class="row g-3 mt-0 penalty-charts">
            <div class="col-12 col-xl-4"><?php report_chart('Violation trend', 'Incidents recorded in each of the last six months (violations table, COUNT).', $violationTrend, 'Incidents', 'No incidents were recorded in the last six months.', null, 'line'); ?></div>
            <div class="col-md-6 col-xl-4"><?php report_chart('Enforcement in force', 'Students per current restriction level (restrictions table, COUNT).', $levelRows, 'Students', 'No restriction is currently in force.', null, 'bar'); ?></div>
            <div class="col-md-6 col-xl-4"><?php report_chart('Penalties by programme', 'Non-void penalties by student programme (penalties joined with violations and users, COUNT).', $penaltyProgrammes, 'Penalties', 'No penalties are on record.'); ?></div>
        </div>
        <div class="card mt-3">
            <div class="card-header"><h3 class="h6 mb-0">Highest demerit totals</h3>
                <p class="small text-body-secondary mb-0">Non-void penalties joined with incidents and students. Enforcement follows Table 3 of the project brief.</p></div>
            <?php if (!$topStudents): ?>
                <?php empty_state('No student has demerit points.'); ?>
            <?php else: ?>
                <div class="table-wrap"><table class="table table-hover align-middle">
                    <caption class="visually-hidden">Students with the highest demerit point totals</caption>
                    <thead><tr><th scope="col">Student</th><th scope="col">Penalties</th><th scope="col">Points</th><th scope="col">Outstanding</th><th scope="col">Enforcement</th></tr></thead>
                    <tbody><?php foreach ($topStudents as $row): ?>
                        <tr><td><?= e($row['full_name']) ?><small><?= e($row['university_id']) ?></small></td>
                            <td><?= e($row['penalties']) ?></td><td><strong><?= e($row['points']) ?></strong></td>
                            <td class="nowrap"><?= e(money($row['outstanding'])) ?></td><td><?= e(enforcement_label((int) $row['points'])) ?></td></tr>
                    <?php endforeach ?></tbody>
                </table></div>
            <?php endif ?>
        </div>
    </section>
<?php endif ?>
<?php if ($personalBookings || $role === 'LAB_ADMIN'): ?>
    <section class="mt-4 pt-2" aria-labelledby="upcoming-heading">
        <div class="d-flex justify-content-between align-items-center gap-3 mb-3"><h2 class="mb-0" id="upcoming-heading">Upcoming bookings</h2>
            <a class="text-link fw-semibold" href="<?= e(page_url('bookings')) ?>">View bookings</a></div>
        <div class="card activity-panel">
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
<?php if ($role === 'TECHNICAL_STAFF'): ?>
    <?php
    // Module 1 reports: one single-table count and three joined counts (FR107).
    $serviceCounts = array_fill_keys(['SERVICEABLE', 'MAINTENANCE', 'MISSING', 'ARCHIVED'], 0);
    foreach (query('SELECT service_status, COUNT(*) AS units FROM equipment GROUP BY service_status')->fetchAll() as $row) {
        $serviceCounts[$row['service_status']] = (int) $row['units'];
    }
    $serviceRows = array_combine(array_map('label', array_keys($serviceCounts)), $serviceCounts);
    $programmeRows = query("SELECT COALESCE(NULLIF(u.programme, ''), 'Programme not recorded') AS programme, COUNT(*) AS students
        FROM borrowing_clearances c JOIN users u ON u.user_id = c.student_id
        WHERE c.status = 'APPROVED' AND u.role = 'STUDENT' AND u.account_status = 'ACTIVE'
        AND c.clearance_id = (SELECT MAX(latest.clearance_id) FROM borrowing_clearances latest WHERE latest.student_id = c.student_id)
        GROUP BY programme ORDER BY students DESC, programme")->fetchAll(PDO::FETCH_KEY_PAIR);
    $labRows = query("SELECT l.lab_name, COUNT(*) AS units FROM equipment e JOIN labs l ON l.lab_id = e.lab_id
        WHERE e.service_status <> 'ARCHIVED' GROUP BY l.lab_id, l.lab_name ORDER BY units DESC, l.lab_name")->fetchAll(PDO::FETCH_KEY_PAIR);
    $categoryRows = query("SELECT m.category, COUNT(*) AS units FROM equipment e JOIN equipment_models m ON m.model_id = e.model_id
        WHERE e.service_status <> 'ARCHIVED' GROUP BY m.category ORDER BY units DESC, m.category")->fetchAll(PDO::FETCH_KEY_PAIR);
    ?>
    <section class="section-block" aria-labelledby="reports-heading">
        <div class="section-header"><div><h2 id="reports-heading">Equipment and clearance reports</h2>
            <p>Physical units by service condition, laboratory and category, and students whose latest clearance is approved, by programme.</p></div></div>
        <div class="row row-cols-1 row-cols-lg-2 g-3" data-fit-labels>
            <div class="col d-grid"><?php report_chart('Units by service condition', 'Each physical unit is counted once (equipment table).', $serviceRows, 'Units', 'No equipment units are registered.', null, 'bar'); ?></div>
            <div class="col d-grid"><?php report_chart('Approved borrowers by programme', 'Latest clearance approved and account active (clearances joined with users).', $programmeRows, 'Students', 'No students currently hold approved borrowing clearance.', null, 'bar'); ?></div>
            <div class="col d-grid"><?php report_chart('Equipment units by laboratory', 'Units by home laboratory, without archived units (equipment joined with labs).', $labRows, 'Units', 'No current equipment units are registered.', null, 'bar'); ?></div>
            <div class="col d-grid"><?php report_chart('Equipment units by category', 'Units by model category, without archived units (equipment joined with equipment models).', $categoryRows, 'Units', 'No current equipment units are registered.', null, 'bar'); ?></div>
        </div>
    </section>
<?php elseif ($role === 'LAB_ADMIN'): ?>
    <?php
    // Module 2 reports (FR207). Every report follows the dates and the laboratory.
    $from = input('from', $_GET) ?: date('Y-m-d', strtotime('-30 days'));
    $to = input('to', $_GET) ?: date('Y-m-d', strtotime('+30 days'));
    $rangeError = '';
    $valid = fn (string $day): bool => ($parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $day)) && $parsed->format('Y-m-d') === $day;
    if (!$valid($from) || !$valid($to) || $from > $to || strtotime($to) - strtotime($from) >= 365 * 86400) {
        $rangeError = 'Choose a valid date range of up to one year.';
        [$from, $to] = [date('Y-m-d', strtotime('-30 days')), date('Y-m-d', strtotime('+30 days'))];
    }
    $rangeEnd = date('Y-m-d', strtotime($to . ' +1 day'));
    $range = [$from, $rangeEnd];

    // The space IDs of the chosen lab come first, so the booking reports below read one table only.
    $labNames = query('SELECT lab_id, lab_name FROM labs ORDER BY lab_name')->fetchAll(PDO::FETCH_KEY_PAIR);
    $labId = (int) input('lab', $_GET);
    $labId = isset($labNames[$labId]) ? $labId : 0;
    $inLab = '';
    if ($labId) {
        $spaceIds = array_map('intval', query('SELECT space_id FROM lab_spaces WHERE lab_id = ?', [$labId])->fetchAll(PDO::FETCH_COLUMN));
        $inLab = ' AND b.space_id IN (' . implode(',', $spaceIds ?: [0]) . ')';
    }

    // Single table: bookings by day and bookings by status.
    $perDay = query("SELECT DATE(b.start_at) AS day, COUNT(*) AS bookings FROM lab_bookings b
        WHERE b.status <> 'CANCELLED' AND b.start_at >= ? AND b.start_at < ? $inLab GROUP BY day", $range)->fetchAll(PDO::FETCH_KEY_PAIR);
    $bookingTotal = array_sum($perDay);
    $dayRows = [];
    for ($day = $from; $bookingTotal && $day <= $to; $day = date('Y-m-d', strtotime($day . ' +1 day'))) {
        $dayRows[date_label($day, 'j M')] = (int) ($perDay[$day] ?? 0);
    }
    $statusRows = [];
    foreach (query("SELECT CASE WHEN b.status = 'CONFIRMED' AND b.end_at <= NOW() THEN 'MISSED' ELSE b.status END AS state, COUNT(*) AS bookings
        FROM lab_bookings b WHERE b.start_at >= ? AND b.start_at < ? $inLab GROUP BY state ORDER BY bookings DESC, state", $range)->fetchAll() as $row) {
        $statusRows[label($row['state'])] = (int) $row['bookings'];
    }

    // Joined: occupied hours by lab, most booked spaces, and bookings with borrowed equipment for each lab.
    $occupancyRows = query("SELECT l.lab_name, ROUND(SUM(TIMESTAMPDIFF(SECOND, GREATEST(b.check_in_at, ?), LEAST(b.check_out_at, ?))) / 3600, 2) AS hours
        FROM lab_bookings b JOIN lab_spaces s USING (space_id) JOIN labs l USING (lab_id)
        WHERE b.status = 'COMPLETED' AND b.check_in_at < ? AND b.check_out_at > ? $inLab
        GROUP BY l.lab_id, l.lab_name ORDER BY hours DESC", [$from, $rangeEnd, $rangeEnd, $from])->fetchAll(PDO::FETCH_KEY_PAIR);
    $spaceRows = query("SELECT CONCAT(s.space_name, ', ', l.lab_name) AS place, COUNT(*) AS bookings
        FROM lab_bookings b JOIN lab_spaces s USING (space_id) JOIN labs l USING (lab_id)
        WHERE b.status <> 'CANCELLED' AND b.start_at >= ? AND b.start_at < ? $inLab
        GROUP BY s.space_id, l.lab_name, s.space_name ORDER BY bookings DESC, place LIMIT 8", $range)->fetchAll(PDO::FETCH_KEY_PAIR);
    $labUse = query("SELECT l.lab_name, COALESCE(booked.total, 0) AS bookings, COALESCE(borrowed.total, 0) AS items FROM labs l
        LEFT JOIN (SELECT s.lab_id, COUNT(*) AS total FROM lab_bookings b JOIN lab_spaces s USING (space_id)
            WHERE b.status <> 'CANCELLED' AND b.start_at >= ? AND b.start_at < ? GROUP BY s.lab_id) booked ON booked.lab_id = l.lab_id
        LEFT JOIN (SELECT q.lab_id, COUNT(*) AS total FROM borrowing_items i JOIN equipment q USING (equipment_id)
            WHERE i.pickup_at >= ? AND i.pickup_at < ? GROUP BY q.lab_id) borrowed ON borrowed.lab_id = l.lab_id
        WHERE (booked.total > 0 OR borrowed.total > 0) AND (? = 0 OR l.lab_id = ?)
        ORDER BY bookings DESC, items DESC, l.lab_name", [...$range, ...$range, $labId, $labId])->fetchAll();
    $closureCount = (int) query("SELECT COUNT(*) FROM lab_closures b WHERE b.status = 'ACTIVE' AND b.start_at > NOW()
        AND b.start_at >= ? AND b.start_at < ? $inLab", $range)->fetchColumn();
    $hours = fn ($value): string => number_format((float) $value, 2);
    $shown = date_label($from, 'j M Y') . ' to ' . date_label($to, 'j M Y') . ($labId ? ', ' . $labNames[$labId] : '');
    ?>
    <section class="mt-4 pt-2" aria-labelledby="reports-heading">
        <div class="mb-3"><h2 id="reports-heading">Booking and occupancy reports</h2>
            <p class="text-body-secondary mb-0">Showing <?= e($shown) ?>.</p></div>
        <form method="get" action="index.php#reports-heading" class="card card-body flex-grow-0 mb-3 d-print-none">
            <input type="hidden" name="page" value="dashboard">
            <div class="row g-3 align-items-end">
                <div class="col-sm-6 col-lg"><label class="form-label" for="from">From</label><input class="form-control" type="date" id="from" name="from" value="<?= e($from) ?>"></div>
                <div class="col-sm-6 col-lg"><label class="form-label" for="to">To</label><input class="form-control" type="date" id="to" name="to" value="<?= e($to) ?>"></div>
                <div class="col-sm-6 col-lg-4"><label class="form-label" for="lab">Laboratory</label>
                    <select class="form-select" id="lab" name="lab"><option value="">All laboratories</option>
                        <?php foreach ($labNames as $id => $name): ?><option value="<?= e($id) ?>" <?= $id === $labId ? 'selected' : '' ?>><?= e($name) ?></option><?php endforeach ?></select></div>
                <div class="col-sm-6 col-lg-auto"><button type="submit" class="btn btn-primary w-100">Update reports</button></div>
            </div>
        </form>
        <?php if ($rangeError): ?><p class="alert alert-danger" role="alert"><?= e($rangeError) ?></p><?php endif ?>
        <div class="stat-grid mb-3">
            <?php stat_card('Bookings', $bookingTotal, 'Without cancelled bookings', 'calendar', 'teal'); ?>
            <?php stat_card('Occupied hours', $hours(array_sum($occupancyRows)), 'From check-in to check-out', 'clock', 'blue'); ?>
            <?php stat_card('Upcoming closures', $closureCount, 'Planned and not started yet', 'lock', 'gold'); ?>
        </div>
        <div class="row row-cols-1 row-cols-lg-2 g-3" data-fit-labels>
            <div class="col-lg-12 d-grid"><?php report_chart('Bookings by day', 'By start date, without cancelled bookings (bookings table, COUNT).', $dayRows, 'Bookings', 'No bookings are planned for these dates.', null, 'line'); ?></div>
            <div class="col d-grid"><?php report_chart('Bookings by status', 'Missed means confirmed with no check-in before the end time (bookings table, COUNT).', $statusRows, 'Bookings', 'No bookings are recorded for these dates.', null, 'bar'); ?></div>
            <div class="col d-grid"><?php report_chart('Occupied hours by laboratory', 'Completed sessions (bookings joined with spaces and labs, SUM).', $occupancyRows, 'Hours', 'No completed sessions fall in these dates.', $hours, 'bar'); ?></div>
            <div class="col-lg-12 d-grid"><?php report_chart('Most booked spaces', 'The top eight, without cancelled bookings (bookings joined with spaces and labs, COUNT).', $spaceRows, 'Bookings', 'No spaces were booked for these dates.', null, 'bar'); ?></div>
            <div class="col-lg-12 d-grid"><div class="card">
                <div class="card-body pb-2"><h3>Bookings and borrowed equipment by laboratory</h3>
                    <p class="card-text">Lab bookings, with the equipment items collected from the same lab (joined with Module 3 borrowing, COUNT).</p></div>
                <?php if (!$labUse): ?><?php empty_state('No bookings or borrowed items fall in these dates.'); ?><?php else: ?>
                    <div class="table-responsive table-wrap"><table class="table table-hover align-middle" data-no-stack>
                        <thead><tr><th scope="col">Laboratory</th><th scope="col">Bookings</th><th scope="col">Items</th></tr></thead>
                        <tbody><?php foreach ($labUse as $row): ?><tr><td><?= e($row['lab_name']) ?></td><td><?= e($row['bookings']) ?></td><td><?= e($row['items']) ?></td></tr><?php endforeach ?></tbody>
                    </table></div>
                <?php endif ?>
            </div></div>
        </div>
    </section>
<?php endif ?>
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
