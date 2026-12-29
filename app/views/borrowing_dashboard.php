<?php
// Module 3 student dashboard (FR307). Every figure is read from the database by student_borrowing_report() in
// app/modules/borrowing.php; docs/MODULE3_SQL_REPORTS.md explains each query.
$period = report_period($_GET);
$report = student_borrowing_report((int) $user['user_id'], $period);
$totals = $report['totals'];
$hours = fn ($value): string => number_format((float) $value, 2) . ' h';
$statusRows = [];
foreach ($report['byStatus'] as $status => $count) {
    $statusRows[label($status)] = (int) $count;
}
$monthRows = [];
foreach ($report['months'] as $month => $count) {
    $monthRows[date_label($month . '-01', 'M Y')] = $count;
}
$categoryHours = array_column($report['byCategory'], 'hours', 'category');
$periodText = date_label($period['from'], 'd M Y') . ' to ' . date_label($period['to'], 'd M Y');

page_heading('Borrowing dashboard', 'Your equipment in custody, upcoming deadlines and borrowing history, from your own records.');
?>
<?php require __DIR__ . '/borrowing_tabs.php'; ?>
<?php require __DIR__ . '/notice.php' ?>

<?php if ($report['overdue']): ?>
    <div class="alert alert-danger" role="alert"><?= icon('alert', 18) ?><span>
        You have <?= e(count($report['overdue'])) ?> overdue <?= count($report['overdue']) === 1 ? 'item' : 'items' ?>.
        Return <?= count($report['overdue']) === 1 ? 'it' : 'them' ?> to the borrowing desk as soon as possible; late returns are recorded for penalty review.</span></div>
<?php endif ?>

<section aria-labelledby="custody-heading">
    <div class="section-header"><div><h2 id="custody-heading">Right now</h2><p>Items you have collected and not yet returned.</p></div></div>
    <div class="stat-grid">
        <?php stat_card('Items in your custody', count($report['custody']), 'Collected, awaiting return', 'box', 'blue'); ?>
        <?php stat_card('Overdue items', count($report['overdue']), 'Past their return deadline', 'alert', 'gold'); ?>
        <?php stat_card('Next deadline', $report['custody'] ? date_label($report['custody'][0]['expected_return_at'], 'd M, g:i A') : '—',
            $report['custody'] ? $report['custody'][0]['model_name'] . ' · ' . $report['custody'][0]['asset_tag'] : 'Nothing on loan', 'clock', 'teal'); ?>
    </div>

    <div class="row g-3 mt-0">
        <div class="col-xl-7">
            <div class="card h-100">
                <div class="card-header"><h3 class="h6 mb-0">Active items and deadlines</h3></div>
                <?php if (!$report['custody']): ?>
                    <?php empty_state('You have no equipment on loan.'); ?>
                <?php else: ?>
                    <div class="table-wrap"><table class="table table-hover align-middle" data-no-stack>
                        <caption class="visually-hidden">Equipment currently in your custody</caption>
                        <thead><tr><th scope="col">Unit</th><th scope="col">Return by</th><th scope="col">Time left</th></tr></thead>
                        <tbody><?php foreach ($report['custody'] as $item): ?>
                            <tr><td><strong><?= e($item['model_name']) ?></strong><small><span class="ref"><?= e($item['asset_tag']) ?></span> · <?= e($item['lab_name']) ?></small>
                                    <small><a class="text-link ref" href="<?= e(page_url('loans', ['reference' => $item['qr_reference']])) ?>"><?= e($item['qr_reference']) ?></a></small></td>
                                <td><?= e(date_label($item['expected_return_at'])) ?><small>Picked up <?= e(date_label($item['pickup_at'])) ?></small></td>
                                <td><span data-deadline="<?= e(date('c', strtotime($item['expected_return_at']))) ?>" class="<?= (int) $item['minutes_left'] < 0 ? 'text-danger' : '' ?>">
                                    <?= e(((int) $item['minutes_left'] < 0 ? 'Overdue by ' : 'Due in ') . minutes_label((int) $item['minutes_left'])) ?></span></td></tr>
                        <?php endforeach ?></tbody>
                    </table></div>
                <?php endif ?>
            </div>
        </div>
        <div class="col-xl-5">
            <div class="card h-100">
                <div class="card-header"><h3 class="h6 mb-0">Overdue items</h3></div>
                <?php if (!$report['overdue']): ?>
                    <?php empty_state('Nothing is overdue. Well done.'); ?>
                <?php else: ?>
                    <ul class="list-group list-group-flush">
                        <?php foreach ($report['overdue'] as $item): ?>
                            <li class="list-group-item d-flex justify-content-between align-items-start gap-3">
                                <div class="min-w-0"><strong><?= e($item['model_name']) ?></strong>
                                    <small class="d-block text-body-secondary"><span class="ref"><?= e($item['asset_tag']) ?></span> · due <?= e(date_label($item['expected_return_at'])) ?></small></div>
                                <?= badge('OVERDUE', minutes_label((int) $item['minutes_overdue'])) ?>
                            </li>
                        <?php endforeach ?>
                    </ul>
                <?php endif ?>
            </div>
        </div>
    </div>
</section>

<section class="section-block" aria-labelledby="history-heading">
    <div class="section-header"><div><h2 id="history-heading">Borrowing history</h2>
        <p>Requests you made from <?= e($periodText) ?>. Borrowing hours count pickup to return, or to now for items still on loan; missing items are not counted.</p></div></div>
    <form method="get" action="index.php" class="card card-body report-period mb-3" data-autosubmit aria-label="Reporting period">
        <input type="hidden" name="page" value="borrowing-dashboard">
        <div class="row g-3 align-items-end">
            <div class="col-sm-5"><label class="form-label" for="from">From</label>
                <input class="form-control" type="date" id="from" name="from" value="<?= e($period['from']) ?>" required></div>
            <div class="col-sm-5"><label class="form-label" for="to">To</label>
                <input class="form-control" type="date" id="to" name="to" value="<?= e($period['to']) ?>" required data-after="from"
                    data-after-message="The end of the period must be on or after its start."></div>
            <div class="col-sm-2 d-grid"><button type="submit" class="btn btn-outline-primary">Update</button></div>
        </div>
    </form>
    <?php if ($period['error']): ?><div class="alert alert-danger" role="alert"><?= icon('alert', 18) ?><span><?= e($period['error']) ?> Showing the last 12 months instead.</span></div><?php endif ?>

    <div class="stat-grid mb-3">
        <?php stat_card('Requests made', (int) $totals['requests'], 'Borrowing requests in this period', 'list', 'teal'); ?>
        <?php stat_card('Items requested', (int) $totals['items'], (int) $totals['collected'] . ' of them collected', 'box', 'blue'); ?>
        <?php stat_card('Borrowing hours', $hours($totals['hours']), 'Total time the equipment was with you', 'clock', 'gold'); ?>
    </div>

    <div class="report-grid">
        <?php report_chart('Requests by status', 'Each request is counted once by its current status (borrowings table).', $statusRows,
            'Requests', 'No requests were made in this period.', null, 'bar'); ?>
        <?php report_chart('Requests per month', 'Requests made in each month of the period (borrowings table).', array_sum($monthRows) ? $monthRows : [],
            'Requests', 'No requests were made in this period.', null, 'line'); ?>
    </div>

    <div class="row g-3 mt-0">
        <div class="col-xl-6">
            <section class="card panel-padding report-chart h-100">
                <h3>Borrowing hours by equipment category</h3>
                <p>Items and hours per category (borrowing items joined with requests, units and models).</p>
                <?php if (!$report['byCategory']): ?>
                    <?php empty_state('No equipment was requested in this period.'); ?>
                <?php else: ?>
                    <?php if (array_sum(array_map('floatval', $categoryHours)) > 0): ?>
                        <?php chart_canvas('bar', 'Borrowing hours by equipment category', array_map(fn (array $row): array => [
                            'label' => $row['category'], 'value' => (float) $row['hours'], 'short' => $hours($row['hours']),
                            'text' => $hours($row['hours']) . ' across ' . $row['items'] . ' ' . ((int) $row['items'] === 1 ? 'item' : 'items')], $report['byCategory'])); ?>
                    <?php endif ?>
                    <div class="table-wrap mt-3"><table class="table table-sm" data-no-stack>
                        <caption class="visually-hidden">Items and borrowing hours by category</caption>
                        <thead><tr><th scope="col">Category</th><th scope="col">Items</th><th scope="col">Hours</th></tr></thead>
                        <tbody><?php foreach ($report['byCategory'] as $row): ?>
                            <tr><td><?= e($row['category']) ?></td><td><?= e($row['items']) ?></td><td><?= e($hours($row['hours'])) ?></td></tr>
                        <?php endforeach ?></tbody>
                        <tfoot><tr><th scope="row">Total</th><td><?= e((int) $totals['items']) ?></td><td><?= e($hours($totals['hours'])) ?></td></tr></tfoot>
                    </table></div>
                <?php endif ?>
            </section>
        </div>
        <div class="col-xl-6">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-center gap-2">
                    <h3 class="h6 mb-0">Recent returns</h3>
                    <a class="text-link small" href="<?= e(page_url('loans', ['status' => 'CLOSED'])) ?>">Full history</a>
                </div>
                <?php if (!$report['returns']): ?>
                    <?php empty_state('No items were returned in this period.'); ?>
                <?php else: ?>
                    <div class="table-wrap"><table class="table table-hover align-middle" data-no-stack>
                        <caption class="visually-hidden">The latest inspected items in this period</caption>
                        <thead><tr><th scope="col">Unit</th><th scope="col">Returned</th><th scope="col">Condition</th></tr></thead>
                        <tbody><?php foreach ($report['returns'] as $item): ?>
                            <tr><td><strong><?= e($item['model_name']) ?></strong><small class="ref"><?= e($item['asset_tag']) ?></small></td>
                                <td><?= $item['return_condition'] === 'MISSING' ? 'Not returned' : e(date_label($item['returned_at'])) ?>
                                    <small><?= $item['return_condition'] === 'MISSING' ? 'Recorded missing' : e($hours($item['hours'])) . ($item['late'] ? ' · late' : '') ?></small></td>
                                <td><?= badge($item['return_condition'] === 'GOOD' ? 'COMPLETED' : ($item['return_condition'] === 'MISSING' ? 'MISSING' : 'WARNING'), label($item['return_condition'])) ?></td></tr>
                        <?php endforeach ?></tbody>
                    </table></div>
                <?php endif ?>
            </div>
        </div>
    </div>
</section>
<script defer src="assets/borrowing.js"></script>
