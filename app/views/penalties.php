<?php
$student = $user['role'] === 'STUDENT';
$reportOnly = $user['role'] === 'LAB_ADMIN';
$penaltyStaff = in_array($user['role'], PENALTY_STAFF, true);
$reference = $reportOnly ? '' : input('reference', $_GET);
$rows = penalty_rows($user, $reference);
$totals = penalty_totals($rows);
if ($reference !== '' && !$rows) {
    throw new HttpError('This penalty receipt could not be found.', 404);
}
page_heading($student ? 'My penalties' : ($reportOnly ? 'Penalty reports' : 'Incidents and penalties'),
    $student ? 'View your fines, demerit points and current laboratory restrictions.'
        : 'Track violations, verified collections and outstanding balances.');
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
<?php if (!$reportOnly): ?>
    <section class="section-block">
        <div class="section-header"><h2><?= $reference ? 'Penalty receipt' : 'Penalty history' ?></h2>
            <?php if ($reference !== ''): ?>
                <?php $documentParams = ['reference' => $rows[0]['qr_reference']]; ?>
                <a class="button button-secondary" href="<?= e(page_url('penalty-pdf', $documentParams + ['download' => '1'])) ?>">Download PDF</a>
            <?php endif ?>
        </div>
        <?php if ($reference !== ''): ?>
            <div class="panel panel-padding">
                <?php qr_code(page_url('penalty-pdf', $documentParams), $documentParams['reference'], 'Penalty document QR reference'); ?>
            </div>
        <?php endif ?>
        <div class="panel table-wrap">
            <?php if (!$rows) empty_state('There are no penalties on record.'); ?>
            <?php if ($rows): ?><table>
                <thead><tr><th scope="col">Violation</th><?php if (!$student): ?><th scope="col">Account</th><?php endif ?>
                    <th scope="col">Fine</th><th scope="col">Points</th><th scope="col">Due date</th><th scope="col">Status</th><th scope="col">Reference</th>
                    <?php if ($penaltyStaff): ?><th scope="col">Actions</th><?php endif ?></tr></thead>
                <tbody><?php foreach ($rows as $row): ?><tr>
                    <td><strong><?= e(label($row['violation_type'])) ?></strong><small><?= e($row['description']) ?></small></td>
                    <?php if (!$student): ?><td><?= e($row['full_name']) ?></td><?php endif ?>
                    <td><?= e(money($row['fine_amount'])) ?></td><td><?= e($row['demerit_points']) ?></td>
                    <td><?= e(date_label($row['due_date'], 'd M Y')) ?></td><td><?= badge($row['status']) ?></td>
                    <td><a class="text-link" href="<?= e(page_url('penalties', ['reference' => $row['qr_reference']])) ?>"><?= e($row['qr_reference']) ?></a>
                        <?php if ($reference && $row['payment_receipt']): ?><small>Payment <?= e($row['payment_receipt']) ?></small><?php endif ?></td>
                    <?php if ($penaltyStaff): ?><td class="table-actions">
                        <?php if ($row['status'] === 'ISSUED'): ?><form method="post" action="<?= e(page_url('penalties')) ?>" class="compact-action">
                            <?php csrf_field() ?><input type="hidden" name="action" value="record_payment"><input type="hidden" name="id" value="<?= e($row['penalty_id']) ?>">
                            <label for="receipt-<?= e($row['penalty_id']) ?>">Verified receipt</label>
                            <input id="receipt-<?= e($row['penalty_id']) ?>" name="payment_receipt" maxlength="100" required placeholder="Receipt reference">
                            <button type="submit" class="button button-secondary">Record full payment</button>
                        </form><?php endif ?>
                        <?php if (in_array($row['status'], ['ISSUED', 'PAID'], true)): ?><form method="post" action="<?= e(page_url('penalties')) ?>" class="compact-action">
                            <?php csrf_field() ?><input type="hidden" name="action" value="void_penalty"><input type="hidden" name="id" value="<?= e($row['penalty_id']) ?>">
                            <label for="void-<?= e($row['penalty_id']) ?>">Void reason</label>
                            <input id="void-<?= e($row['penalty_id']) ?>" name="void_reason" maxlength="1000" required>
                            <button type="submit" class="button button-danger">Void penalty</button>
                        </form><?php endif ?>
                    </td><?php endif ?>
                </tr><?php endforeach ?></tbody>
            </table><?php endif ?>
        </div>
    </section>
<?php endif ?>

<?php if ($penaltyStaff && !$reference): ?>
    <?php $students = query("SELECT user_id, full_name, university_id FROM users WHERE role = 'STUDENT' AND account_status = 'ACTIVE' ORDER BY full_name")->fetchAll(); ?>
    <section class="section-block">
        <div class="section-header"><div><h2>Record policy-breach incident</h2>
            <p>Damage, loss and late-return incidents arrive automatically from equipment inspections. Use this form for laboratory policy breaches.</p></div></div>
        <form method="post" action="<?= e(page_url('penalties')) ?>" class="panel panel-padding stack-form">
            <?php csrf_field() ?><input type="hidden" name="action" value="create_incident">
            <div class="form-row"><div><label for="incident-user">Student</label><select id="incident-user" name="user_id" required><option value="">Select a student</option>
                <?php foreach ($students as $account): ?><option value="<?= e($account['user_id']) ?>"><?= e($account['full_name'] . ' (' . $account['university_id'] . ')') ?></option><?php endforeach ?>
            </select></div><div><label for="occurred-at">Occurred at</label><input type="datetime-local" id="occurred-at" name="occurred_at" required value="<?= e(date('Y-m-d\\TH:i')) ?>"></div></div>
            <label for="incident-description">Description</label><textarea id="incident-description" name="description" maxlength="2000" rows="3" required></textarea>
            <div><button type="submit" class="button">Record incident</button></div>
        </form>
    </section>
    <?php $openIncidents = query("SELECT v.*, u.full_name, u.university_id FROM violations v JOIN users u USING (user_id) WHERE v.status = 'OPEN' ORDER BY v.occurred_at DESC, v.violation_id DESC")->fetchAll(); ?>
    <section class="section-block">
        <div class="section-header"><div><h2>Open incidents awaiting review</h2><p>Demerit points are assigned automatically from the incident type when a penalty is issued.</p></div></div>
        <?php if (!$openIncidents): ?><div class="panel panel-padding"><?php empty_state('There are no open incidents awaiting review.'); ?></div><?php endif ?>
        <?php foreach ($openIncidents as $incident): ?>
            <article class="panel loan-card">
                <div class="loan-header"><div><h3><?= e(label($incident['violation_type'])) ?></h3>
                    <p><?= e($incident['full_name'] . ' (' . $incident['university_id'] . ')') ?> - <?= e(date_label($incident['occurred_at'])) ?></p></div><?= badge('OPEN') ?></div>
                <p><?= e($incident['description']) ?></p>
                <div class="loan-footer staff-actions"><form method="post" action="<?= e(page_url('penalties')) ?>" class="stack-form inline-form">
                    <?php csrf_field() ?><input type="hidden" name="action" value="issue_penalty"><input type="hidden" name="id" value="<?= e($incident['violation_id']) ?>">
                    <p><strong><?= e(penalty_points($incident['violation_type'])) ?> demerit points</strong> will be assigned by policy.</p>
                    <div class="form-row"><div><label for="fine-<?= e($incident['violation_id']) ?>">Fine amount (RM)</label><input id="fine-<?= e($incident['violation_id']) ?>" name="fine_amount" inputmode="decimal" pattern="\d{1,8}(\.\d{1,2})?" required></div>
                        <div><label for="due-<?= e($incident['violation_id']) ?>">Payment due date</label><input type="date" id="due-<?= e($incident['violation_id']) ?>" name="due_date" min="<?= e(date('Y-m-d')) ?>" value="<?= e(date('Y-m-d', strtotime('+14 days'))) ?>" required></div></div>
                    <div><button type="submit" class="button">Issue penalty</button></div>
                </form><form method="post" action="<?= e(page_url('penalties')) ?>" class="stack-form inline-form">
                    <?php csrf_field() ?><input type="hidden" name="action" value="dismiss_incident"><input type="hidden" name="id" value="<?= e($incident['violation_id']) ?>">
                    <label for="dismiss-<?= e($incident['violation_id']) ?>">Dismissal reason</label><input id="dismiss-<?= e($incident['violation_id']) ?>" name="reason" maxlength="1000" required>
                    <div><button type="submit" class="button button-secondary">Dismiss incident</button></div>
                </form></div>
            </article>
        <?php endforeach ?>
    </section>
<?php endif ?>
<?php if (!$student && !$reference): ?>
    <?php
    $incidentSql = $reportOnly
        ? 'SELECT violation_type, COUNT(*) AS total FROM violations GROUP BY violation_type ORDER BY total DESC'
        : 'SELECT v.*, u.full_name, p.penalty_id FROM violations v JOIN users u USING (user_id)
            LEFT JOIN penalties p ON p.violation_id = v.violation_id ORDER BY v.occurred_at DESC';
    $incidents = query($incidentSql)->fetchAll();
    ?>
    <section class="section-block">
        <div class="section-header"><h2><?= $reportOnly ? 'Violations by category' : 'Incident register' ?></h2></div>
        <div class="panel table-wrap">
            <?php if (!$incidents) empty_state('There are no incident records.'); ?>
            <?php if ($incidents): ?><table>
                <thead><tr><th scope="col">Violation type</th>
                    <?php if ($reportOnly): ?><th scope="col">Incidents</th>
                    <?php else: ?><th scope="col">Account</th><th scope="col">Occurred</th><th scope="col">Status</th><?php endif ?>
                    <?php if ($penaltyStaff): ?><th scope="col">Actions</th><?php endif ?></tr></thead>
                <tbody><?php foreach ($incidents as $incident): ?><tr>
                    <td><strong><?= e(label($incident['violation_type'])) ?></strong>
                        <?php if (!$reportOnly): ?><small><?= e($incident['description']) ?></small><?php endif ?></td>
                    <?php if ($reportOnly): ?><td><?= e($incident['total']) ?></td>
                    <?php else: ?><td><?= e($incident['full_name']) ?></td>
                        <td><?= e(date_label($incident['occurred_at'])) ?></td><td><?= badge($incident['status']) ?></td><?php endif ?>
                    <?php if ($penaltyStaff): ?><td class="table-actions">
                        <?php if (incident_can_be_deleted($incident)): ?>
                            <details>
                                <summary class="button button-danger">Delete incident</summary>
                                <form method="post" action="<?= e(page_url('penalties')) ?>" class="compact-action">
                                    <?php csrf_field() ?>
                                    <input type="hidden" name="action" value="delete_incident">
                                    <input type="hidden" name="id" value="<?= e($incident['violation_id']) ?>">
                                    <p>Permanently delete this incident?</p>
                                    <button type="submit" class="button button-danger">Confirm delete</button>
                                </form>
                            </details>
                        <?php endif ?>
                    </td><?php endif ?>
                </tr><?php endforeach ?></tbody>
            </table><?php endif ?>
        </div>
    </section>
<?php endif ?>
