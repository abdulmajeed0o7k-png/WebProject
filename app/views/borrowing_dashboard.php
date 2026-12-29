<?php
require_once __DIR__ . '/borrowing_tabs.php';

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

// One figure of a Bootstrap card group.
$figure = function (string $name, string|int $value, string $note, string $symbol, string $color): void {
    ?>
    <article class="card"><div class="card-body d-flex justify-content-between align-items-start gap-2">
        <div><div class="fs-2 lh-sm"><h3><?= e($name) ?></h3><strong><?= e($value) ?></strong></div><p class="small text-body-secondary mt-1"><?= e($note) ?></p></div>
        <span class="tile-icon tile-<?= e($color) ?>"><?= icon($symbol, 20) ?></span>
    </div></article>
    <?php
};
// A chart card. charts.js draws the chart and hides the list, which is there for browsers without JavaScript.
$chart = function (string $title, string $note, array $rows, string $type): void {
    ?>
    <div class="col"><section class="card h-100"><div class="card-body p-md-4 report-chart">
        <h3 class="card-title"><?= e($title) ?></h3><p class="card-text"><?= e($note) ?></p>
        <?php if (!array_sum($rows)): ?>
            <?php borrowing_empty('No requests were made in this period.'); ?>
        <?php else: ?>
            <?php chart_canvas($type, $title, array_map(fn ($name, $value): array => ['label' => (string) $name, 'value' => (float) $value,
                'text' => $value . ' requests', 'short' => (string) $value], array_keys($rows), $rows)); ?>
            <ul class="list-unstyled"><?php foreach ($rows as $name => $value): ?>
                <li><span><?= e($name) ?></span><strong><?= e($value) ?></strong>
                    <meter min="0" max="<?= e(max($rows)) ?>" value="<?= e($value) ?>" aria-label="<?= e($name . ': ' . $value) ?>"></meter></li>
            <?php endforeach ?></ul>
            <details class="mt-3"><summary>Data table</summary>
                <table class="table table-sm"><thead><tr><th scope="col"><?= e($title) ?></th><th scope="col">Requests</th></tr></thead>
                    <tbody><?php foreach ($rows as $name => $value): ?><tr><td><?= e($name) ?></td><td><?= e($value) ?></td></tr><?php endforeach ?></tbody>
                </table>
            </details>
        <?php endif ?>
    </div></section></div>
    <?php
};

module1_heading('Borrowing dashboard', 'Your equipment in custody, upcoming deadlines and borrowing history, from your own records.');
borrowing_tabs($page);
module1_alerts($error, $message);
?>

<?php if ($report['overdue']): ?>
    <div class="alert alert-danger" role="alert"><?= icon('alert', 18) ?><span>
        You have <?= e(count($report['overdue'])) ?> overdue <?= count($report['overdue']) === 1 ? 'item' : 'items' ?>.
        Return <?= count($report['overdue']) === 1 ? 'it' : 'them' ?> to the borrowing desk as soon as possible; late returns are recorded for penalty review.</span></div>
<?php endif ?>

<section aria-labelledby="custody-heading">
    <h2 class="mb-1" id="custody-heading">Right now</h2>
    <p class="text-body-secondary mb-3">Items you have collected and not yet returned.</p>
    <div class="card-group">
        <?php $figure('Items in your custody', count($report['custody']), 'Collected, awaiting return', 'box', 'blue'); ?>
        <?php $figure('Overdue items', count($report['overdue']), 'Past their return deadline', 'alert', 'gold'); ?>
        <?php $figure('Next deadline', $report['custody'] ? date_label($report['custody'][0]['expected_return_at'], 'd M, g:i A') : '—',
            $report['custody'] ? $report['custody'][0]['model_name'] . ' · ' . $report['custody'][0]['asset_tag'] : 'Nothing on loan', 'clock', 'teal'); ?>
    </div>

    <div class="row g-3 mt-0">
        <div class="col-xl-7">
            <div class="card h-100 overflow-hidden">
                <div class="card-header"><h3 class="h6 mb-0">Active items and deadlines</h3></div>
                <?php if (!$report['custody']): ?>
                    <?php borrowing_empty('You have no equipment on loan.'); ?>
                <?php else: ?>
                    <div class="table-responsive table-wrap"><table class="table table-hover align-middle" data-no-stack>
                        <caption class="visually-hidden">Equipment currently in your custody</caption>
                        <thead><tr><th scope="col">Unit</th><th scope="col">Return by</th><th scope="col">Time left</th></tr></thead>
                        <tbody><?php foreach ($report['custody'] as $item): ?>
                            <tr><td><strong><?= e($item['model_name']) ?></strong><small><span class="ref"><?= e($item['asset_tag']) ?></span> · <?= e($item['lab_name']) ?></small>
                                    <small><a class="ref fw-semibold" href="<?= e(page_url('loans', ['reference' => $item['qr_reference']])) ?>"><?= e($item['qr_reference']) ?></a></small></td>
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
                    <?php borrowing_empty('Nothing is overdue. Well done.'); ?>
                <?php else: ?>
                    <ul class="list-group list-group-flush">
                        <?php foreach ($report['overdue'] as $item): ?>
                            <li class="list-group-item d-flex justify-content-between align-items-start gap-3">
                                <div class="text-break"><strong><?= e($item['model_name']) ?></strong>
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

<section class="mt-4 pt-2 mb-4" aria-labelledby="history-heading">
    <h2 class="mb-1" id="history-heading">Borrowing history</h2>
    <p class="text-body-secondary mb-3">Requests you made from <?= e($periodText) ?>. Borrowing hours count pickup to return, or to now for items still on loan; missing items are not counted.</p>
    <div class="row"><div class="col-xl-9"><form method="get" action="index.php" class="card card-body mb-3" data-autosubmit aria-label="Reporting period">
        <input type="hidden" name="page" value="borrowing-dashboard">
        <div class="row g-3 align-items-end">
            <div class="col-sm-5"><label class="form-label" for="from">From</label>
                <input class="form-control" type="date" id="from" name="from" value="<?= e($period['from']) ?>" required></div>
            <div class="col-sm-5"><label class="form-label" for="to">To</label>
                <input class="form-control" type="date" id="to" name="to" value="<?= e($period['to']) ?>" required data-after="from"
                    data-after-message="The end of the period must be on or after its start."></div>
            <div class="col-sm-2 d-grid"><button type="submit" class="btn btn-outline-primary">Update</button></div>
        </div>
    </form></div></div>
    <?php if ($period['error']): ?><div class="alert alert-danger" role="alert"><?= icon('alert', 18) ?><span><?= e($period['error']) ?> Showing the last 12 months instead.</span></div><?php endif ?>

    <div class="card-group mb-3">
        <?php $figure('Requests made', (int) $totals['requests'], 'Borrowing requests in this period', 'list', 'teal'); ?>
        <?php $figure('Items requested', (int) $totals['items'], (int) $totals['collected'] . ' of them collected', 'box', 'blue'); ?>
        <?php $figure('Borrowing hours', $hours($totals['hours']), 'Total time the equipment was with you', 'clock', 'gold'); ?>
    </div>

    <div class="row row-cols-1 row-cols-xl-2 g-3">
        <?php $chart('Requests by status', 'Each request is counted once by its current status (borrowings table).', $statusRows, 'bar'); ?>
        <?php $chart('Requests per month', 'Requests made in each month of the period (borrowings table).', array_sum($monthRows) ? $monthRows : [], 'line'); ?>
    </div>

    <div class="row g-3 mt-0">
        <div class="col-xl-6">
            <section class="card h-100"><div class="card-body p-md-4 report-chart">
                <h3 class="card-title">Borrowing hours by equipment category</h3>
                <p class="card-text">Items and hours per category (borrowing items joined with requests, units and models).</p>
                <?php if (!$report['byCategory']): ?>
                    <?php borrowing_empty('No equipment was requested in this period.'); ?>
                <?php else: ?>
                    <?php if (array_sum(array_map('floatval', $categoryHours)) > 0): ?>
                        <?php chart_canvas('bar', 'Borrowing hours by equipment category', array_map(fn (array $row): array => [
                            'label' => $row['category'], 'value' => (float) $row['hours'], 'short' => $hours($row['hours']),
                            'text' => $hours($row['hours']) . ' across ' . $row['items'] . ' ' . ((int) $row['items'] === 1 ? 'item' : 'items')], $report['byCategory'])); ?>
                    <?php endif ?>
                    <div class="table-responsive table-wrap mt-3"><table class="table table-sm" data-no-stack>
                        <caption class="visually-hidden">Items and borrowing hours by category</caption>
                        <thead><tr><th scope="col">Category</th><th scope="col">Items</th><th scope="col">Hours</th></tr></thead>
                        <tbody><?php foreach ($report['byCategory'] as $row): ?>
                            <tr><td><?= e($row['category']) ?></td><td><?= e($row['items']) ?></td><td><?= e($hours($row['hours'])) ?></td></tr>
                        <?php endforeach ?></tbody>
                        <tfoot><tr><th scope="row">Total</th><td><?= e((int) $totals['items']) ?></td><td><?= e($hours($totals['hours'])) ?></td></tr></tfoot>
                    </table></div>
                <?php endif ?>
            </div></section>
        </div>
        <div class="col-xl-6">
            <div class="card h-100 overflow-hidden">
                <div class="card-header d-flex justify-content-between align-items-center gap-2">
                    <h3 class="h6 mb-0">Recent returns</h3>
                    <a class="small fw-semibold" href="<?= e(page_url('loans', ['status' => 'CLOSED'])) ?>">Full history</a>
                </div>
                <?php if (!$report['returns']): ?>
                    <?php borrowing_empty('No items were returned in this period.'); ?>
                <?php else: ?>
                    <div class="table-responsive table-wrap"><table class="table table-hover align-middle" data-no-stack>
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
