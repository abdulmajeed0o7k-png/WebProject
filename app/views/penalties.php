<?php
$student = $user['role'] === 'STUDENT';
$reportOnly = $user['role'] === 'LAB_ADMIN';
$staff = in_array($user['role'], PENALTY_STAFF, true);
$action = input('action', $_GET);
$reference = input('reference', $_GET);
?>
<link rel="stylesheet" href="assets/penalties.css">
<?php
if (in_array($action, ['record', 'issue', 'payment', 'dismiss', 'void'], true)) {
    require_role($user, PENALTY_STAFF);
    require __DIR__ . match ($action) {
        'payment' => '/penalty-payment.php',
        'dismiss', 'void' => '/penalty-reversal.php',
        default => '/penalty-form.php',
    };
    return;
}
if ($reference !== '') {
    require_role($user, ['STUDENT', ...PENALTY_STAFF]);
    $receipt = penalty_rows($user, $reference)[0] ?? null;
    if (!$receipt) {
        throw new HttpError('This penalty receipt could not be found.', 404);
    }
    require __DIR__ . '/penalty-receipt.php';
    return;
}
if ($reportOnly || $action === 'reports') {
    require_role($user, PENALTY_REPORT_ROLES);
    require __DIR__ . '/penalty-reports.php';
    return;
}

$rows = penalty_rows($user);
$totals = penalty_totals($rows);
page_heading($student ? 'My penalties' : 'Incidents and penalties',
    $student ? 'View your fines, demerit points and current laboratory restrictions.'
        : 'Track violations, verified collections and outstanding balances.',
    $staff ? page_url('penalties', ['action' => 'record']) : null, 'Record incident');
?>
<?php require __DIR__ . '/notice.php' ?>
<?php if (in_array($user['role'], PENALTY_REPORT_ROLES, true)): ?>
    <nav class="tabs" aria-label="Penalties">
        <a class="tab-selected" aria-current="page" href="<?= e(page_url('penalties')) ?>">Incidents and penalties</a>
        <a href="<?= e(page_url('penalties', ['action' => 'reports'])) ?>">Penalty reports</a>
    </nav>
<?php endif ?>
<div class="stat-grid">
    <?php stat_card($student ? 'Demerit points' : 'Issued fines', $student ? $totals['points'] : money($totals['fines']),
        $student ? 'Recorded points' : 'Total fines excluding void records', 'shield', 'gold'); ?>
    <?php stat_card('Outstanding balance', money($totals['balance']), 'Unpaid issued penalties', 'list', 'blue'); ?>
    <?php stat_card('Verified payments', money($totals['paid']), 'Receipts recorded', 'check', 'teal'); ?>
</div>
<?php if ($student): ?>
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
<?php if ($staff): ?>
    <?php
    $incidents = query("SELECT v.*, u.full_name, u.university_id, p.penalty_id, e.asset_tag, d.description AS dismissal_reason
        FROM violations v JOIN users u USING (user_id) LEFT JOIN penalties p USING (violation_id)
        LEFT JOIN borrowing_items bi ON bi.borrowing_item_id = v.borrowing_item_id
        LEFT JOIN equipment e ON e.equipment_id = bi.equipment_id
        LEFT JOIN audit_logs d ON d.table_name = 'violations' AND d.record_id = v.violation_id AND d.action = 'DISMISS_INCIDENT'
        ORDER BY v.occurred_at DESC, v.violation_id DESC")->fetchAll();
    ?>
    <section class="section-block">
        <div class="section-header"><h2>Incident register</h2></div>
        <div class="panel table-wrap">
            <?php if (!$incidents) empty_state('There are no incident records.'); ?>
            <?php if ($incidents): ?><table>
                <thead><tr><th scope="col">Violation type</th><th scope="col">Account</th><th scope="col">Occurred</th>
                    <th scope="col">Status</th><th scope="col">Actions</th></tr></thead>
                <tbody><?php foreach ($incidents as $incident): ?><tr>
                    <td><strong><?= e(label($incident['violation_type'])) ?></strong>
                        <small><?= e($incident['description']) ?></small>
                        <?php if ($incident['asset_tag']): ?><small>Equipment <?= e($incident['asset_tag']) ?></small><?php endif ?>
                        <?php if ($incident['source_reference']): ?><small>Source <?= e($incident['source_reference']) ?></small><?php endif ?></td>
                    <td><?= e($incident['full_name']) ?><small><?= e($incident['university_id']) ?></small></td>
                    <td><?= e(date_label($incident['occurred_at'])) ?></td>
                    <td><?= badge($incident['status']) ?>
                        <?php if ($incident['dismissal_reason']): ?><small><?= e($incident['dismissal_reason']) ?></small><?php endif ?></td>
                    <td><?php if ($incident['status'] === 'OPEN' && $incident['penalty_id'] === null): ?>
                        <div class="table-actions penalty-actions">
                            <a class="text-link" href="<?= e(page_url('penalties', ['action' => 'issue', 'violation_id' => $incident['violation_id']])) ?>">Issue penalty</a>
                            <a class="text-link" href="<?= e(page_url('penalties', ['action' => 'dismiss', 'violation_id' => $incident['violation_id']])) ?>">Dismiss incident</a>
                        </div>
                    <?php endif ?></td>
                </tr><?php endforeach ?></tbody>
            </table><?php endif ?>
        </div>
    </section>
<?php endif ?>
<section class="section-block">
    <div class="section-header"><h2>Penalty history</h2></div>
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
                <td><a class="text-link" href="<?= e(page_url('penalties', ['reference' => $row['qr_reference']])) ?>"><?= e($row['qr_reference']) ?></a></td>
                <?php if ($staff): ?>
                    <td><div class="table-actions penalty-actions">
                        <?php if ($row['status'] === 'ISSUED'): ?>
                            <a class="text-link" href="<?= e(page_url('penalties', ['action' => 'payment', 'penalty_id' => $row['penalty_id']])) ?>">Record payment</a>
                        <?php endif ?>
                        <?php if ($row['status'] !== 'VOID'): ?>
                            <a class="text-link" href="<?= e(page_url('penalties', ['action' => 'void', 'penalty_id' => $row['penalty_id']])) ?>">Void penalty</a>
                        <?php endif ?>
                    </div></td>
                <?php endif ?>
            </tr><?php endforeach ?></tbody>
        </table><?php endif ?>
    </div>
</section>
