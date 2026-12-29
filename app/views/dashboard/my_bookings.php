<?php
// Module 2 on the overview of students and faculty staff: only their own bookings (FR204, FR206).
$mine = query("SELECT COUNT(CASE WHEN status = 'COMPLETED' THEN 1 END) AS attended,
    COUNT(CASE WHEN status = 'CONFIRMED' AND end_at <= NOW() THEN 1 END) AS missed,
    COALESCE(SUM(CASE WHEN status = 'COMPLETED' THEN TIMESTAMPDIFF(MINUTE, check_in_at, check_out_at) END), 0) / 60 AS hours
    FROM lab_bookings WHERE user_id = ?", [$user['user_id']])->fetch();
// Bookings in each of the last four months, and visits by laboratory (joined).
$myMonths = [];
for ($i = 3; $i >= 0; $i--) {
    $myMonths[date('Y-m', strtotime("first day of -$i month"))] = 0;
}
foreach (query("SELECT DATE_FORMAT(start_at, '%Y-%m') AS month, COUNT(*) AS bookings FROM lab_bookings
    WHERE user_id = ? AND status <> 'CANCELLED' AND start_at >= ? GROUP BY month", [$user['user_id'], array_key_first($myMonths) . '-01'])->fetchAll() as $row) {
    if (isset($myMonths[$row['month']])) {
        $myMonths[$row['month']] = (int) $row['bookings'];
    }
}
$myMonths = array_combine(array_map(fn (string $month): string => date_label($month . '-01', 'M Y'), array_keys($myMonths)), $myMonths);
$myLabs = query("SELECT l.lab_name, COUNT(*) AS bookings FROM lab_bookings b JOIN lab_spaces s USING (space_id) JOIN labs l USING (lab_id)
    WHERE b.user_id = ? AND b.status <> 'CANCELLED' GROUP BY l.lab_id, l.lab_name ORDER BY bookings DESC, l.lab_name",
    [$user['user_id']])->fetchAll(PDO::FETCH_KEY_PAIR);
?>
<section class="section-block" id="bookings" aria-labelledby="my-bookings-heading">
    <div class="section-header"><div><span class="module-label">Module 2</span><h2 id="my-bookings-heading">Lab bookings</h2>
        <p>Your own laboratory bookings and visits.</p></div><a class="text-link" href="<?= e(page_url('spaces')) ?>">Book a laboratory</a></div>
    <div class="stat-grid">
        <?php stat_card('Sessions attended', (int) $mine['attended'], 'Checked in and completed', 'check', 'teal'); ?>
        <?php stat_card('Hours in the lab', number_format((float) $mine['hours'], 2), 'From check-in to check-out', 'clock', 'blue'); ?>
        <?php stat_card('Missed bookings', (int) $mine['missed'], 'Ended with no check-in', 'alert', 'gold'); ?>
    </div>
    <div class="row row-cols-1 row-cols-lg-2 g-3 mt-0" data-fit-labels>
        <div class="col d-grid"><?php report_chart('My bookings by month', 'Without cancelled bookings (bookings table, COUNT).', $myMonths, 'Bookings', 'You have no bookings in the last four months.', null, 'line'); ?></div>
        <div class="col d-grid"><?php report_chart('My bookings by laboratory', 'Without cancelled bookings (bookings joined with spaces and labs, COUNT).', $myLabs, 'Bookings', 'You have not booked a laboratory yet.', null, 'bar'); ?></div>
    </div>
    <?php require __DIR__ . '/upcoming_bookings.php' ?>
</section>
