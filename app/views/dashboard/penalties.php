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
<section class="section-block" id="penalties" aria-labelledby="penalty-reports-heading">
    <div class="section-header"><div><span class="module-label">Module 4</span><h2 id="penalty-reports-heading">Penalty enforcement</h2>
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
