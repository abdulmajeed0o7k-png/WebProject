<?php
// Module 4 on the student overview: only the student's own points, fines and restrictions (FR404).
$myRestrictions = personal_restrictions((int) $user['user_id']);
$latestPenalties = array_slice(penalty_rows($user), 0, 4);
$pointsByType = [];
foreach (query("SELECT v.violation_type, SUM(p.demerit_points) AS points FROM penalties p JOIN violations v USING (violation_id)
    WHERE v.user_id = ? AND p.status <> 'VOID' GROUP BY v.violation_type ORDER BY points DESC", [$user['user_id']])->fetchAll() as $row) {
    $pointsByType[label($row['violation_type'])] = (int) $row['points'];
}
?>
<section class="section-block" id="penalties" aria-labelledby="my-penalties-heading">
    <div class="section-header"><div><span class="module-label">Module 4</span><h2 id="my-penalties-heading">Penalties</h2>
        <p>Your demerit points, fines and current restrictions.</p></div><a class="text-link" href="<?= e(page_url('penalties')) ?>">Open my penalties</a></div>
    <div class="stat-grid">
        <?php stat_card('Current restriction', $myRestrictions ? label($myRestrictions[0]['restriction_type']) : 'None',
            $myRestrictions && $myRestrictions[0]['end_date'] ? 'Until ' . date_label($myRestrictions[0]['end_date'], 'd M Y') : ($myRestrictions ? 'No end date' : 'You can book and borrow'), 'shield', 'gold'); ?>
        <?php stat_card('Outstanding fines', money($penaltySummary['balance']), 'Not paid yet', 'list', 'blue'); ?>
        <?php stat_card('Fines paid', money($penaltySummary['paid']), 'Confirmed by staff', 'check', 'teal'); ?>
    </div>
    <div class="row g-3 mt-0" data-fit-labels><div class="col-lg-6 d-grid"><?php report_chart('My demerit points by violation', 'Without voided penalties (penalties joined with violations, SUM).', $pointsByType, 'Points', 'You have no demerit points.', null, 'bar'); ?></div>
        <div class="col-lg-6 d-grid"><section class="card panel-padding" aria-labelledby="latest-penalties-heading"><h3 id="latest-penalties-heading">Latest penalties</h3>
            <?php if (!$latestPenalties): ?><?php empty_state('You have no penalties.'); ?><?php else: ?>
                <ul class="list-group list-group-flush mt-2"><?php foreach ($latestPenalties as $row): ?>
                    <li class="list-group-item px-0 d-flex flex-wrap justify-content-between align-items-center gap-2"><span><a class="text-link fw-semibold" href="<?= e(page_url('penalties', ['reference' => $row['qr_reference']])) ?>"><?= e(label($row['violation_type'])) ?></a>
                        <small class="d-block text-body-secondary"><?= e(date_label($row['issued_at'], 'd M Y')) ?> · <?= e($row['demerit_points']) ?> points</small></span>
                        <span class="text-nowrap"><?= e(money($row['fine_amount'])) ?> <?= badge($row['status']) ?></span></li><?php endforeach ?></ul>
            <?php endif ?></section></div>
    </div>
</section>
