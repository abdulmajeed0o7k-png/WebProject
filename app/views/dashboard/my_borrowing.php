<?php
// Module 3 on the student overview (FR307). The borrowing dashboard has the full history and more charts.
$overdueItems = array_filter($activeItems, fn(array $row): bool => $row['expected_return_at'] < date('Y-m-d H:i:s'));
$totalHours = (float) query('SELECT COALESCE(SUM(' . BORROWED_SECONDS . '), 0) / 3600
    FROM borrowing_items i JOIN borrowings b USING (borrowing_id) WHERE b.student_id = ?', [$user['user_id']])->fetchColumn();
$myReturns = [];
foreach (query('SELECT i.return_condition, COUNT(*) AS items FROM borrowing_items i JOIN borrowings b USING (borrowing_id)
    WHERE b.student_id = ? AND i.return_condition IS NOT NULL GROUP BY i.return_condition ORDER BY items DESC', [$user['user_id']])->fetchAll() as $row) {
    $myReturns[label($row['return_condition'])] = (int) $row['items'];
}
$nextDue = $activeItems ? min(array_column($activeItems, 'expected_return_at')) : null;
?>
<section class="section-block" id="borrowing" aria-labelledby="borrowing-summary-heading">
    <div class="section-header"><div><span class="module-label">Module 3</span><h2 id="borrowing-summary-heading">Equipment borrowing</h2>
        <p>Equipment in your custody and your total borrowing time.</p></div><a class="text-link" href="<?= e(page_url('borrowing-dashboard')) ?>">Open borrowing dashboard</a></div>
    <?php if ($overdueItems): ?><p class="alert alert-danger" role="status"><?= icon('alert', 18) ?><span>You have <?= e(count($overdueItems)) ?> overdue borrowed item(s). Please return them to the borrowing desk.</span></p><?php endif ?>
    <div class="stat-grid">
        <?php stat_card('Total borrowing hours', number_format($totalHours, 2), 'Pickup to return, or to now while on loan', 'clock', 'teal'); ?>
        <?php stat_card('Overdue items', count($overdueItems), 'Active items beyond their deadline', 'alert', 'gold'); ?>
        <?php stat_card('Next return', $nextDue ? date_label($nextDue, 'd M, g:i A') : 'None', $nextDue ? 'Return it to the borrowing desk' : 'You have nothing on loan', 'calendar', 'blue'); ?>
    </div>
    <div class="row g-3 mt-0" data-fit-labels><div class="col-lg-6 d-grid"><?php report_chart('Condition of my returned items', 'From the return inspection (borrowing items joined with requests, COUNT).', $myReturns, 'Items', 'You have not returned any equipment yet.', null, 'bar'); ?></div>
        <div class="col-lg-6 d-grid"><section class="card panel-padding" aria-labelledby="with-me-heading"><h3 id="with-me-heading">Equipment with you now</h3>
            <?php if (!$activeItems): ?><?php empty_state('You have no equipment on loan.'); ?><?php else: ?>
                <ul class="list-group list-group-flush mt-2"><?php foreach (array_slice($activeItems, 0, 5) as $item): $isLate = $item['expected_return_at'] < date('Y-m-d H:i:s'); ?>
                    <li class="list-group-item px-0 d-flex flex-wrap justify-content-between align-items-center gap-2"><span><strong><?= e($item['model_name']) ?></strong>
                        <small class="d-block text-body-secondary ref"><?= e($item['asset_tag']) ?></small></span>
                        <span class="text-nowrap"><?= $isLate ? badge('OVERDUE', 'Overdue') : 'Return by ' . e(date_label($item['expected_return_at'], 'd M, g:i A')) ?></span></li><?php endforeach ?></ul>
            <?php endif ?></section></div>
    </div>
</section>
