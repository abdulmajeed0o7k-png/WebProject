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
<section class="section-block" id="bookings" aria-labelledby="reports-heading">
    <div class="section-header"><div><span class="module-label">Module 2</span><h2 id="reports-heading">Booking and occupancy reports</h2>
        <p>Showing <?= e($shown) ?>.</p></div><a class="text-link" href="<?= e(page_url('bookings')) ?>">View reservations</a></div>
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
    <?php require __DIR__ . '/upcoming_bookings.php' ?>
</section>
