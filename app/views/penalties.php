<?php
$student = $user['role'] === 'STUDENT';
$reportOnly = $user['role'] === 'LAB_ADMIN';
$staff = in_array($user['role'], PENALTY_STAFF, true);
$action = input('action', $_GET);
if (in_array($action, ['record', 'issue', 'payment'], true)) {
    require_role($user, PENALTY_STAFF);
    require __DIR__ . ($action === 'payment' ? '/penalty-payment.php' : '/penalty-form.php');
    return;
}

$rows = penalty_rows($user);
$totals = penalty_totals($rows);
$reference = $reportOnly ? '' : input('reference', $_GET);
if ($reference !== '') {
    $rows = array_filter($rows, fn(array $row): bool => strcasecmp($row['qr_reference'], $reference) === 0);
    if (!$rows) {
        throw new HttpError('This penalty receipt could not be found.', 404);
    }
}
page_heading($student ? 'My penalties' : ($reportOnly ? 'Penalty reports' : 'Incidents and penalties'),
    $student ? 'View your fines, demerit points and current laboratory restrictions.'
        : 'Track violations, verified collections and outstanding balances.',
    $staff && $reference === '' ? page_url('penalties', ['action' => 'record']) : null, 'Record incident');
?>
<?php require __DIR__ . '/notice.php' ?>
<?php if (!$reference): ?>
    <div class="stat-grid">
        <?php stat_card($student ? 'Demerit points' : 'Issued fines', $student ? $totals['points'] : money($totals['fines']),
            $student ? 'Recorded points' : 'Total fines excluding void records', 'shield', 'gold'); ?>
        <?php stat_card('Outstanding balance', money($totals['balance']), 'Unpaid issued penalties', 'list', 'blue'); ?>
        <?php stat_card('Verified payments', money($totals['paid']), 'Receipts recorded', 'check', 'teal'); ?>
    </div>
<?php else: ?>
    <a class="text-link" href="<?= e(page_url('penalties')) ?>">Back to penalties</a>
<?php endif ?>
<?php if ($student && !$reference): ?>
    <?php $restrictions = personal_restrictions((int) $user['user_id']); ?>
    <section class="section-block">
        <div class="section-header"><h2>Current restrictions</h2></div>
        <div class="panel panel-padding">
            <?php if (!$restrictions) empty_state('Your account has no current privilege restrictions.'); ?>
            <?php foreach ($restrictions as $restriction): ?>
                <div class="restriction-row"><?= badge($restriction['restriction_type']) ?><p><?= e($restriction['reason']) ?></p>
                    <span>From <?= e(date_label($restriction['start_date'], 'd M Y')) ?>
                        <?= $restriction['end_date'] ? ' to ' . e(date_label($restriction['end_date'], 'd M Y')) : '' ?></span>
                </div>
            <?php endforeach ?>
        </div>
    </section>
<?php endif ?>
<?php if (!$student && !$reference): ?>
    <?php
    $incidentSql = $reportOnly
        ? 'SELECT violation_type, COUNT(*) AS total FROM violations GROUP BY violation_type ORDER BY total DESC'
        : 'SELECT v.*, u.full_name, u.university_id, p.penalty_id FROM violations v JOIN users u USING (user_id)
            LEFT JOIN penalties p USING (violation_id) ORDER BY v.occurred_at DESC, v.violation_id DESC';
    $incidents = query($incidentSql)->fetchAll();
    ?>
    <section class="section-block">
        <div class="section-header"><h2><?= $reportOnly ? 'Violations by category' : 'Incident register' ?></h2></div>
        <div class="panel table-wrap">
            <?php if (!$incidents) empty_state('There are no incident records.'); ?>
            <?php if ($incidents): ?><table>
                <thead><tr><th scope="col">Violation type</th>
                    <?php if ($reportOnly): ?><th scope="col">Incidents</th>
                    <?php else: ?><th scope="col">Account</th><th scope="col">Occurred</th><th scope="col">Status</th>
                        <th scope="col">Actions</th><?php endif ?></tr></thead>
                <tbody><?php foreach ($incidents as $incident): ?><tr>
                    <td><strong><?= e(label($incident['violation_type'])) ?></strong>
                        <?php if (!$reportOnly): ?><small><?= e($incident['description']) ?></small><?php endif ?></td>
                    <?php if ($reportOnly): ?><td><?= e($incident['total']) ?></td>
                    <?php else: ?><td><?= e($incident['full_name']) ?><small><?= e($incident['university_id']) ?></small></td>
                        <td><?= e(date_label($incident['occurred_at'])) ?></td><td><?= badge($incident['status']) ?></td>
                        <td><?php if ($staff && $incident['status'] === 'OPEN' && $incident['penalty_id'] === null): ?>
                            <a class="text-link" href="<?= e(page_url('penalties', ['action' => 'issue', 'violation_id' => $incident['violation_id']])) ?>">Issue penalty</a>
                        <?php endif ?></td>
                    <?php endif ?>
                </tr><?php endforeach ?></tbody>
            </table><?php endif ?>
        </div>
    </section>
<?php endif ?>
<?php if (!$reportOnly): ?>
    <section class="section-block">
        <div class="section-header"><h2><?= $reference ? 'Penalty receipt' : 'Penalty history' ?></h2></div>
        <div class="panel table-wrap">
            <?php if (!$rows) empty_state('There are no penalties on record.'); ?>
            <?php if ($rows): ?><table>
                <thead><tr><th scope="col">Violation</th><?php if (!$student): ?><th scope="col">Account</th><?php endif ?>
                    <th scope="col">Fine</th><th scope="col">Points</th><th scope="col">Due date</th><th scope="col">Status</th><th scope="col">Reference</th>
                    <?php if ($staff): ?><th scope="col">Actions</th><?php endif ?></tr></thead>
                <tbody><?php foreach ($rows as $row): ?><tr>
                    <td><strong><?= e(label($row['violation_type'])) ?></strong><small><?= e($row['description']) ?></small></td>
                    <?php if (!$student): ?><td><?= e($row['full_name']) ?></td><?php endif ?>
                    <td><?= e(money($row['fine_amount'])) ?></td><td><?= e($row['demerit_points']) ?></td>
                    <td><?= e(date_label($row['due_date'], 'd M Y')) ?></td><td><?= badge($row['status']) ?></td>
                    <td><a class="text-link" href="<?= e(page_url('penalties', ['reference' => $row['qr_reference']])) ?>"><?= e($row['qr_reference']) ?></a>
                        <?php if ($reference && $row['payment_receipt']): ?><small>Payment <?= e($row['payment_receipt']) ?></small><?php endif ?></td>
                    <?php if ($staff): ?>
                        <td><?php if ($row['status'] === 'ISSUED'): ?>
                            <a class="text-link" href="<?= e(page_url('penalties', ['action' => 'payment', 'penalty_id' => $row['penalty_id']])) ?>">Record payment</a>
                        <?php endif ?></td>
                    <?php endif ?>
                </tr><?php endforeach ?></tbody>
            </table><?php endif ?>
        </div>
    </section>
<?php endif ?>
