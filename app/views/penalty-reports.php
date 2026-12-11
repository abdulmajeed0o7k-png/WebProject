<?php
[$trend, $byType, $monthlyFines] = penalty_report_data();
$charts = [
    ['Monthly violation trend', $trend, false],
    ['Monthly issued fines', $monthlyFines, true],
    ['Violations by category', array_column($byType, 'count'), false],
    ['Issued fines', array_column($byType, 'fines'), true],
    ['Verified collections', array_column($byType, 'collections'), true],
    ['Outstanding balances', array_column($byType, 'balance'), true],
];
$categories = array_map('label', array_keys($byType));
page_heading('Penalty reports', 'Compare violations and issued fines over six months, or view all-time totals by category.');
?>
<?php require __DIR__ . '/notice.php' ?>
<?php if ($user['role'] === 'TECHNICAL_STAFF'): ?>
    <nav class="tabs" aria-label="Penalties">
        <a href="<?= e(page_url('penalties')) ?>">Incidents and penalties</a>
        <a class="tab-selected" aria-current="page" href="<?= e(page_url('penalties', ['action' => 'reports'])) ?>">Penalty reports</a>
    </nav>
<?php endif ?>
<div class="stat-grid">
    <?php stat_card('Issued fines', money(array_sum(array_column($byType, 'fines'))), 'Excluding void penalties', 'shield', 'gold'); ?>
    <?php stat_card('Verified collections', money(array_sum(array_column($byType, 'collections'))), 'On non-void penalties', 'check', 'teal'); ?>
    <?php stat_card('Outstanding balances', money(array_sum(array_column($byType, 'balance'))), 'Unpaid issued penalties', 'list', 'blue'); ?>
</div>
<div class="penalty-charts section-block">
    <?php foreach ($charts as [$heading, $values, $currency]): ?>
        <?php $maximum = max(1, max($values)); ?>
        <section class="panel panel-padding penalty-chart">
            <h2><?= e($heading) ?></h2>
            <ul>
                <?php foreach ($values as $item => $value): ?>
                    <li>
                        <span><?= e($categories[$item] ?? $item) ?></span>
                        <strong><?= e($currency ? money($value) : $value) ?></strong>
                        <meter min="0" max="<?= e($maximum) ?>" value="<?= e($value) ?>" aria-hidden="true"></meter>
                    </li>
                <?php endforeach ?>
            </ul>
        </section>
    <?php endforeach ?>
</div>
