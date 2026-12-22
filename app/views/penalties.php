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

// Penalty staff work in four sections, one at a time: record, review, history, reports.
$tabs = ['record' => 'Record Incident', 'review' => 'Review and Issue', 'history' => 'History and Payments', 'reports' => 'Reports'];
$tab = $penaltyStaff ? (array_key_exists(input('view', $_GET), $tabs) ? input('view', $_GET) : 'review') : '';
// After a failed submission, reopen the form that was being used so the error is next to it.
$retry = $error !== '' ? input('action') . '-' . input('id') : '';

$openIncidents = $penaltyStaff && !$reference ? query("SELECT v.*, u.full_name, u.university_id,
        (SELECT p.qr_reference FROM penalties p WHERE p.violation_id = v.violation_id AND p.status = 'VOID' ORDER BY p.penalty_id DESC LIMIT 1) AS voided_reference,
        (SELECT MAX(p.penalty_id) FROM penalties p WHERE p.violation_id = v.violation_id) AS penalty_id
    FROM violations v JOIN users u USING (user_id) WHERE v.status = 'OPEN' ORDER BY v.occurred_at DESC, v.violation_id DESC")->fetchAll() : [];

page_heading($student ? 'My penalties' : ($reportOnly ? 'Penalty reports' : 'Penalty Management'),
    $student ? 'View your fines, demerit points and current laboratory restrictions.'
        : ($reportOnly ? 'Issued fines, collections and violation statistics.' : 'Record incidents, issue penalties and track payments.'));

// One modal form. Its button and the form inside share an id so a failed submission can reopen it.
$dialog = function (string $id, string $title, string $intro, callable $body) use ($retry, $error): void { ?>
    <dialog class="form-dialog" id="<?= e($id) ?>" aria-labelledby="<?= e($id) ?>-title"<?= $retry === $id ? ' data-reopen' : '' ?>>
        <div class="dialog-head"><h2 id="<?= e($id) ?>-title"><?= e($title) ?></h2>
            <button type="button" class="icon-button dialog-close" aria-label="Close"><?= icon('close', 20) ?></button></div>
        <div class="dialog-body"><?php if ($retry === $id): ?><div class="notice notice-error" role="alert"><?= icon('alert', 18) ?><span><?= e($error) ?></span></div><?php endif ?><?php if ($intro !== ''): ?><p class="dialog-intro"><?= e($intro) ?></p><?php endif ?><?php $body() ?></div>
    </dialog>
<?php };

// The penalty table is shared by the history section, the receipt page and the student view.
$penaltyTable = function (array $rows, bool $withActions) use ($student, $reference, $dialog): void { ?>
    <div class="panel table-wrap">
        <?php if (!$rows) empty_state('There are no penalties on record.'); ?>
        <?php if ($rows): ?><table>
            <thead><tr><th scope="col">Reference</th><?php if (!$student): ?><th scope="col">Student</th><?php endif ?><th scope="col">Violation</th>
                <th scope="col">Fine</th><th scope="col">Points</th><th scope="col">Due date</th><th scope="col">Status</th>
                <?php if ($withActions): ?><th scope="col">Actions</th><?php endif ?></tr></thead>
            <tbody><?php foreach ($rows as $row): $id = (string) $row['penalty_id']; ?><tr>
                <td><a class="text-link ref" href="<?= e(page_url('penalties', ['reference' => $row['qr_reference']])) ?>"><?= e($row['qr_reference']) ?></a>
                    <?php if ($reference && $row['payment_receipt']): ?><small>Payment <?= e($row['payment_receipt']) ?></small><?php endif ?></td>
                <?php if (!$student): ?><td><?= e($row['full_name']) ?><small><?= e($row['university_id']) ?></small></td><?php endif ?>
                <td><strong><?= e(label($row['violation_type'])) ?></strong><small><?= e($row['description']) ?></small></td>
                <td class="nowrap"><?= e(money($row['fine_amount'])) ?></td><td><?= e($row['demerit_points']) ?></td>
                <td class="nowrap"><?= e(date_label($row['due_date'], 'd M Y')) ?></td><td><?= badge($row['status']) ?>
                    <?php if ($row['status'] === 'VOID' && $row['paid_at'] !== null): ?><small>Payment kept: <?= e(money($row['paid_amount'])) ?></small><?php endif ?></td>
                <?php if ($withActions): ?><td><div class="row-actions">
                    <?php if ($row['status'] === 'ISSUED'): ?>
                        <button type="button" class="button button-small" data-dialog="record_payment-<?= e($id) ?>">Record payment</button>
                    <?php endif ?>
                    <?php if (in_array($row['status'], ['ISSUED', 'PAID'], true)): ?>
                        <button type="button" class="button button-small button-secondary" data-dialog="void_penalty-<?= e($id) ?>">Void</button>
                    <?php endif ?>
                    <?php if (!$reference): ?><a class="text-link" href="<?= e(page_url('penalties', ['reference' => $row['qr_reference']])) ?>">Receipt</a><?php endif ?>
                </div>
                <?php if ($row['status'] === 'ISSUED') $dialog('record_payment-' . $id, 'Record payment',
                    $row['full_name'] . ' · ' . $row['qr_reference'] . ' · ' . money($row['fine_amount']), function () use ($row, $reference): void { ?>
                    <form method="post" action="<?= e(page_url('penalties', $reference ? ['reference' => $row['qr_reference']] : ['view' => 'history'])) ?>" class="stack-form">
                        <?php csrf_field() ?><input type="hidden" name="action" value="record_payment"><input type="hidden" name="id" value="<?= e($row['penalty_id']) ?>">
                        <label for="receipt-<?= e($row['penalty_id']) ?>">Verified receipt reference</label>
                        <input id="receipt-<?= e($row['penalty_id']) ?>" name="payment_receipt" value="" maxlength="100" required autocomplete="off" spellcheck="false"
                            aria-describedby="receipt-help-<?= e($row['penalty_id']) ?>" data-penalty-reference="<?= e($row['qr_reference']) ?>">
                        <p class="field-help" id="receipt-help-<?= e($row['penalty_id']) ?>">Enter the transaction reference from the verified payment slip, not the penalty reference
                            <span class="ref"><?= e($row['qr_reference']) ?></span>. Records full payment of <?= e(money($row['fine_amount'])) ?>; demerit points stay on record.</p>
                        <div class="dialog-actions"><button type="submit" class="button">Record full payment</button></div>
                    </form>
                <?php }); ?>
                <?php if (in_array($row['status'], ['ISSUED', 'PAID'], true)) $dialog('void_penalty-' . $id, 'Void penalty',
                    $row['full_name'] . ' · ' . $row['qr_reference'], function () use ($row, $reference): void { ?>
                    <form method="post" action="<?= e(page_url('penalties', $reference ? ['reference' => $row['qr_reference']] : ['view' => 'history'])) ?>" class="stack-form">
                        <?php csrf_field() ?><input type="hidden" name="action" value="void_penalty"><input type="hidden" name="id" value="<?= e($row['penalty_id']) ?>">
                        <label for="void-<?= e($row['penalty_id']) ?>">Reason for voiding</label>
                        <input id="void-<?= e($row['penalty_id']) ?>" name="void_reason" maxlength="1000" required>
                        <?php if ($row['status'] === 'PAID'): ?>
                            <p class="notice notice-info"><?= icon('alert', 18) ?><span>This penalty is paid. The verified payment
                                (<span class="ref"><?= e($row['payment_receipt']) ?></span>, <?= e(money($row['paid_amount'])) ?>) stays on record and in verified payments;
                                any refund is handled outside MyFKLab.</span></p>
                        <?php endif ?>
                        <p class="field-help">The record is kept as history, its demerit points are removed and restrictions are recalculated.
                            The incident reopens under Review and Issue, so a corrected penalty can be issued.</p>
                        <div class="dialog-actions"><button type="submit" class="button button-danger">Void penalty</button></div>
                    </form>
                <?php }); ?>
                </td><?php endif ?>
            </tr><?php endforeach ?></tbody>
        </table><?php endif ?>
    </div>
<?php };
?>
<?php require __DIR__ . '/notice.php' ?>

<?php if ($reference !== ''): ?>
    <a class="text-link back-link" href="<?= e(page_url('penalties', $penaltyStaff ? ['view' => 'history'] : [])) ?>"><?= icon('chevron', 16) ?> Back to penalties</a>
    <?php $documentParams = ['reference' => $rows[0]['qr_reference']]; ?>
    <section class="section-block">
        <div class="section-header"><h2>Penalty receipt</h2>
            <a class="button button-secondary" href="<?= e(page_url('penalty-pdf', $documentParams + ['download' => '1'])) ?>">Download PDF</a></div>
        <div class="panel panel-padding">
            <?php qr_code(page_url('penalty-pdf', $documentParams), $documentParams['reference'], 'Penalty document QR reference'); ?>
        </div>
    </section>
    <section class="section-block"><?php $penaltyTable($rows, $penaltyStaff); ?></section>

<?php elseif ($student): ?>
    <div class="stat-grid">
        <?php stat_card('Demerit points', $totals['points'], 'Recorded points', 'shield', 'gold'); ?>
        <?php stat_card('Outstanding balance', money($totals['balance']), 'Unpaid issued penalties', 'list', 'blue'); ?>
        <?php stat_card('Verified payments', money($totals['paid']), 'Receipts recorded', 'check', 'teal'); ?>
    </div>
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
    <section class="section-block">
        <div class="section-header"><h2>Penalty history</h2></div>
        <?php $penaltyTable($rows, false); ?>
    </section>

<?php else: ?>
    <?php if ($penaltyStaff): ?>
        <nav class="tabs step-tabs" aria-label="Penalty sections">
            <?php $step = 0; foreach ($tabs as $key => $name): $step++; ?>
                <a href="<?= e(page_url('penalties', ['view' => $key])) ?>"<?= $tab === $key ? ' class="tab-selected" aria-current="page"' : '' ?>>
                    <span class="step-number"><span class="visually-hidden">Step </span><?= $step ?></span><?= e($name) ?>
                    <?php if ($key === 'review' && $openIncidents): // The only count that asks for action: incidents still waiting for a decision. ?>
                        <span class="tab-count"><?= count($openIncidents) ?><span class="visually-hidden"> waiting</span></span>
                    <?php endif ?>
                </a>
            <?php endforeach ?>
        </nav>
    <?php endif ?>

    <?php if ($tab === 'record'): ?>
        <?php $students = query("SELECT user_id, full_name, university_id FROM users WHERE role = 'STUDENT' AND account_status = 'ACTIVE' ORDER BY full_name")->fetchAll(); ?>
        <section class="section-block">
            <div class="section-header"><div><h2>Record a policy-breach incident</h2>
                <p>Use this for laboratory rule breaches. Damage, loss and late returns are recorded automatically during equipment return inspection.
                    New incidents wait under <a class="text-link" href="<?= e(page_url('penalties', ['view' => 'review'])) ?>">Review and issue</a>.</p></div></div>
            <form method="post" action="<?= e(page_url('penalties', ['view' => 'record'])) ?>" class="panel panel-padding stack-form record-form">
                <?php csrf_field() ?><input type="hidden" name="action" value="create_incident">
                <div class="form-row"><div><label for="incident-user">Student</label><select id="incident-user" name="user_id" required><option value="">Select a student</option>
                    <?php foreach ($students as $account): ?><option value="<?= e($account['user_id']) ?>" <?= input('user_id') === (string) $account['user_id'] ? 'selected' : '' ?>><?= e($account['full_name'] . ' (' . $account['university_id'] . ')') ?></option><?php endforeach ?>
                </select></div><div><label for="occurred-at">Occurred at</label><input type="datetime-local" id="occurred-at" name="occurred_at" required max="<?= e(date('Y-m-d\\TH:i')) ?>" value="<?= e(input('occurred_at') ?: date('Y-m-d\\TH:i')) ?>"></div></div>
                <label for="incident-description">What happened</label><textarea id="incident-description" name="description" maxlength="2000" rows="4" required><?= e(input('description')) ?></textarea>
                <p class="field-help">A policy breach carries <?= e(penalty_points('POLICY_BREACH')) ?> demerit points if a penalty is issued.</p>
                <div><button type="submit" class="button">Record incident</button></div>
            </form>
        </section>

    <?php elseif ($tab === 'review'): ?>
        <section class="section-block">
            <div class="section-header"><div><h2>Incidents awaiting review</h2>
                <p>Decide each open incident: issue a penalty, correct its details, or dismiss it. Demerit points are set by the violation type.</p></div></div>
            <div class="panel table-wrap">
                <?php if (!$openIncidents) empty_state('No incidents are waiting for review.'); ?>
                <?php if ($openIncidents): ?><table>
                    <thead><tr><th scope="col">Incident</th><th scope="col">Student</th><th scope="col">Occurred</th><th scope="col">Points</th><th scope="col">Actions</th></tr></thead>
                    <tbody><?php foreach ($openIncidents as $incident): $id = (string) $incident['violation_id']; $points = penalty_points($incident['violation_type']); ?><tr>
                        <td><strong><?= e(label($incident['violation_type'])) ?></strong><small><?= e($incident['description']) ?></small>
                            <?php if ($incident['voided_reference']): ?><small class="row-note">Earlier penalty <span class="ref"><?= e($incident['voided_reference']) ?></span> was voided</small><?php endif ?></td>
                        <td><?= e($incident['full_name']) ?><small><?= e($incident['university_id']) ?></small></td>
                        <td class="nowrap"><?= e(date_label($incident['occurred_at'])) ?></td>
                        <td><?= e($points) ?></td>
                        <td><div class="row-actions">
                            <button type="button" class="button button-small" data-dialog="issue_penalty-<?= e($id) ?>">Issue penalty</button>
                            <button type="button" class="button button-small button-secondary" data-dialog="update_incident-<?= e($id) ?>">Edit</button>
                            <button type="button" class="button button-small button-secondary" data-dialog="dismiss_incident-<?= e($id) ?>">Dismiss</button>
                            <?php if (incident_can_be_deleted($incident)): ?>
                                <button type="button" class="button button-small button-quiet-danger" data-dialog="delete_incident-<?= e($id) ?>">Delete</button>
                            <?php endif ?>
                        </div>
                        <?php $who = $incident['full_name'] . ' · ' . label($incident['violation_type']); ?>
                        <?php $dialog('issue_penalty-' . $id, 'Issue penalty', $who, function () use ($incident, $points): void { ?>
                            <?php if ($incident['voided_reference']): ?><p class="notice notice-info"><?= icon('alert', 18) ?><span>Penalty <span class="ref"><?= e($incident['voided_reference']) ?></span> was voided. This creates a replacement; the voided record stays in history.</span></p><?php endif ?>
                            <form method="post" action="<?= e(page_url('penalties', ['view' => 'review'])) ?>" class="stack-form">
                                <?php csrf_field() ?><input type="hidden" name="action" value="issue_penalty"><input type="hidden" name="id" value="<?= e($incident['violation_id']) ?>">
                                <p class="points-line"><strong><?= e($points) ?> demerit points</strong> are assigned by policy for this violation type.</p>
                                <div class="form-row"><div><label for="fine-<?= e($incident['violation_id']) ?>">Fine amount (RM)</label><input id="fine-<?= e($incident['violation_id']) ?>" name="fine_amount" inputmode="decimal" pattern="\d{1,8}(\.\d{1,2})?" required placeholder="0.00"></div>
                                    <div><label for="due-<?= e($incident['violation_id']) ?>">Payment due date</label><input type="date" id="due-<?= e($incident['violation_id']) ?>" name="due_date" min="<?= e(date('Y-m-d')) ?>" value="<?= e(date('Y-m-d', strtotime('+14 days'))) ?>" required></div></div>
                                <p class="field-help">A QR receipt is created, and the student's restrictions are recalculated from their new point total.</p>
                                <div class="dialog-actions"><button type="submit" class="button">Issue penalty</button></div>
                            </form>
                        <?php }); ?>
                        <?php $dialog('update_incident-' . $id, 'Edit incident', $who, function () use ($incident): void { ?>
                            <form method="post" action="<?= e(page_url('penalties', ['view' => 'review'])) ?>" class="stack-form">
                                <?php csrf_field() ?><input type="hidden" name="action" value="update_incident"><input type="hidden" name="id" value="<?= e($incident['violation_id']) ?>">
                                <?php if ($incident['borrowing_item_id'] === null): ?>
                                    <label for="edit-time-<?= e($incident['violation_id']) ?>">Occurred at</label>
                                    <input type="datetime-local" id="edit-time-<?= e($incident['violation_id']) ?>" name="occurred_at" required max="<?= e(date('Y-m-d\\TH:i')) ?>" value="<?= e(date('Y-m-d\\TH:i', strtotime($incident['occurred_at']))) ?>">
                                <?php else: ?><p class="field-help">The time comes from the equipment return inspection and cannot be changed.</p><?php endif ?>
                                <label for="edit-description-<?= e($incident['violation_id']) ?>">Description</label>
                                <textarea id="edit-description-<?= e($incident['violation_id']) ?>" name="description" maxlength="2000" rows="4" required><?= e($incident['description']) ?></textarea>
                                <p class="field-help">The violation type cannot change because it sets the demerit points. The previous details are kept in the audit log.</p>
                                <div class="dialog-actions"><button type="submit" class="button">Save changes</button></div>
                            </form>
                        <?php }); ?>
                        <?php $dialog('dismiss_incident-' . $id, 'Dismiss incident', $who, function () use ($incident): void { ?>
                            <form method="post" action="<?= e(page_url('penalties', ['view' => 'review'])) ?>" class="stack-form">
                                <?php csrf_field() ?><input type="hidden" name="action" value="dismiss_incident"><input type="hidden" name="id" value="<?= e($incident['violation_id']) ?>">
                                <label for="dismiss-<?= e($incident['violation_id']) ?>">Reason for dismissal</label><input id="dismiss-<?= e($incident['violation_id']) ?>" name="reason" maxlength="1000" required>
                                <p class="field-help">No penalty or points are given. The incident stays on record as dismissed.</p>
                                <div class="dialog-actions"><button type="submit" class="button">Dismiss incident</button></div>
                            </form>
                        <?php }); ?>
                        <?php if (incident_can_be_deleted($incident)) $dialog('delete_incident-' . $id, 'Delete incident', $who, function () use ($incident): void { ?>
                            <form method="post" action="<?= e(page_url('penalties', ['view' => 'review'])) ?>" class="stack-form">
                                <?php csrf_field() ?><input type="hidden" name="action" value="delete_incident"><input type="hidden" name="id" value="<?= e($incident['violation_id']) ?>">
                                <p>Permanently delete this incident? Use this only for an incident recorded by mistake. The deletion is kept in the audit log.</p>
                                <div class="dialog-actions"><button type="submit" class="button button-danger">Delete incident</button></div>
                            </form>
                        <?php }); ?>
                        </td>
                    </tr><?php endforeach ?></tbody>
                </table><?php endif ?>
            </div>
        </section>

    <?php elseif ($tab === 'history'): ?>
        <section class="section-block">
            <div class="section-header"><div><h2>Penalties and payments</h2>
                <p>Record a verified payment, void a penalty issued in error, or open its QR receipt.</p></div></div>
            <?php $penaltyTable($rows, true); ?>
        </section>
        <?php $register = query('SELECT v.*, u.full_name, u.university_id FROM violations v JOIN users u USING (user_id) ORDER BY v.occurred_at DESC, v.violation_id DESC')->fetchAll(); ?>
        <section class="section-block">
            <div class="section-header"><div><h2>All incidents</h2><p>Every recorded incident and its outcome.</p></div></div>
            <div class="panel table-wrap">
                <?php if (!$register) empty_state('There are no incident records.'); ?>
                <?php if ($register): ?><table>
                    <thead><tr><th scope="col">Incident</th><th scope="col">Student</th><th scope="col">Occurred</th><th scope="col">Status</th></tr></thead>
                    <tbody><?php foreach ($register as $incident): ?><tr>
                        <td><strong><?= e(label($incident['violation_type'])) ?></strong><small><?= e($incident['description']) ?></small></td>
                        <td><?= e($incident['full_name']) ?><small><?= e($incident['university_id']) ?></small></td>
                        <td class="nowrap"><?= e(date_label($incident['occurred_at'])) ?></td><td><?= badge($incident['status']) ?></td>
                    </tr><?php endforeach ?></tbody>
                </table><?php endif ?>
            </div>
        </section>

    <?php else: ?>
        <?php
        // Reporting period (UC09): optional From/To dates; with neither, every record is reported.
        // Fines and balances follow the issue date, payments the payment date and incidents the occurrence date.
        $from = input('from', $_GET);
        $to = input('to', $_GET);
        $valid = fn (string $day): bool => ($parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $day)) && $parsed->format('Y-m-d') === $day;
        $rangeError = '';
        if (($from !== '' && !$valid($from)) || ($to !== '' && !$valid($to)) || ($from !== '' && $to !== '' && $from > $to)) {
            $rangeError = 'Choose a valid reporting period: the From date must be on or before the To date.';
            $from = $to = '';
        }
        $within = function (string $column) use ($from, $to): array {
            $sql = [];
            $params = [];
            if ($from !== '') {
                $sql[] = "$column >= ?";
                $params[] = $from;
            }
            if ($to !== '') {
                $sql[] = "$column < ?";
                $params[] = date('Y-m-d', strtotime($to . ' +1 day'));
            }
            return [$sql ? implode(' AND ', $sql) : '1 = 1', $params];
        };
        [$issued, $issuedParams] = $within('issued_at');
        [$paid, $paidParams] = $within('paid_at');
        [$occurred, $occurredParams] = $within('occurred_at');
        // Totals (single table, conditional SUM). A verified payment counts even if its penalty was voided later.
        $report = query("SELECT
            COALESCE(SUM(CASE WHEN status <> 'VOID' AND $issued THEN fine_amount END), 0) AS fines,
            COALESCE(SUM(CASE WHEN status <> 'VOID' AND $issued THEN fine_amount - paid_amount END), 0) AS balance,
            COALESCE(SUM(CASE WHEN paid_at IS NOT NULL AND $paid THEN paid_amount END), 0) AS paid,
            COALESCE(SUM(CASE WHEN status = 'VOID' AND paid_at IS NOT NULL AND $paid THEN paid_amount END), 0) AS void_paid
            FROM penalties", [...$issuedParams, ...$issuedParams, ...$paidParams, ...$paidParams])->fetch();
        $byType = query("SELECT violation_type, COUNT(*) AS total FROM violations WHERE $occurred
            GROUP BY violation_type ORDER BY total DESC", $occurredParams)->fetchAll(PDO::FETCH_KEY_PAIR);
        $finesByType = query("SELECT v.violation_type, SUM(p.fine_amount) AS fines FROM penalties p JOIN violations v USING (violation_id)
            WHERE p.status <> 'VOID' AND " . str_replace('issued_at', 'p.issued_at', $issued) . ' GROUP BY v.violation_type ORDER BY fines DESC', $issuedParams)
            ->fetchAll(PDO::FETCH_KEY_PAIR);
        $monthly = query("SELECT DATE_FORMAT(issued_at, '%Y-%m') AS month, SUM(fine_amount) AS fines FROM penalties
            WHERE status <> 'VOID' AND $issued GROUP BY month ORDER BY month", $issuedParams)->fetchAll(PDO::FETCH_KEY_PAIR);
        $monthly = array_combine(array_map(fn (string $month): string => date_label($month . '-01', 'M Y'), array_keys($monthly)), $monthly);
        $period = match (true) {
            $from !== '' && $to !== '' => date_label($from, 'd M Y') . ' to ' . date_label($to, 'd M Y'),
            $from !== '' => 'From ' . date_label($from, 'd M Y'),
            $to !== '' => 'Up to ' . date_label($to, 'd M Y'),
            default => 'All records',
        };
        ?>
        <section class="section-block">
            <div class="section-header"><div><h2>Penalty statistics</h2><p>Reporting period: <strong><?= e($period) ?></strong>. Void penalties are excluded from fines and balances.</p></div>
                <a class="text-link" href="<?= e(page_url('dashboard')) ?>">More charts on the overview</a></div>
            <form method="get" action="index.php" class="panel filters report-filter">
                <input type="hidden" name="page" value="penalties"><?php if ($penaltyStaff): ?><input type="hidden" name="view" value="reports"><?php endif ?>
                <div><label for="report-from">From <span class="optional">(optional)</span></label><input type="date" id="report-from" name="from" value="<?= e($from) ?>"></div>
                <div><label for="report-to">To <span class="optional">(optional)</span></label><input type="date" id="report-to" name="to" value="<?= e($to) ?>"></div>
                <button type="submit" class="button">Update reports</button>
                <?php if ($from !== '' || $to !== ''): ?><a class="text-link" href="<?= e(page_url('penalties', $penaltyStaff ? ['view' => 'reports'] : [])) ?>">Show all records</a><?php endif ?>
            </form>
            <?php if ($rangeError): ?><p class="notice notice-error" role="alert"><?= icon('alert', 18) ?><span><?= e($rangeError) ?></span></p><?php endif ?>
            <div class="stat-grid">
                <?php stat_card('Issued fines', money($report['fines']), 'Non-void fines issued in this period', 'shield', 'gold'); ?>
                <?php stat_card('Verified payments', money($report['paid']),
                    $report['void_paid'] > 0 ? 'Includes ' . money($report['void_paid']) . ' paid on voided penalties' : 'Payments verified in this period', 'check', 'teal'); ?>
                <?php stat_card('Outstanding balance', money($report['balance']), 'Unpaid part of fines issued in this period', 'list', 'blue'); ?>
            </div>
            <div class="report-grid">
                <?php report_chart('Violations by category', 'Incidents that occurred in this period, by violation type.', array_combine(array_map('label', array_keys($byType)), $byType), 'Incidents', 'No incidents occurred in this period.'); ?>
                <?php report_chart('Issued fines by violation type', 'Non-void fines (penalties joined with violations).', array_combine(array_map('label', array_keys($finesByType)), $finesByType), 'Fines', 'No fines were issued in this period.', fn ($value): string => money($value)); ?>
                <?php report_chart('Monthly issued fines', 'Non-void fines issued in each month of this period.', $monthly, 'Fines', 'No fines were issued in this period.', fn ($value): string => money($value)); ?>
            </div>
        </section>
    <?php endif ?>
<?php endif ?>
