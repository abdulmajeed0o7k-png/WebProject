<?php
$student = $user['role'] === 'STUDENT';
$reportOnly = $user['role'] === 'LAB_ADMIN';
$penaltyStaff = in_array($user['role'], PENALTY_STAFF, true);
$reference = $reportOnly ? '' : input('reference', $_GET);
$rows = $penaltyStaff && $reference === '' ? [] : penalty_rows($user, $reference);
$totals = penalty_totals($rows);
if ($reference !== '' && !$rows) {
    throw new HttpError('This penalty receipt could not be found.', 404);
}

$tabs = ['record' => 'Incidents', 'review' => 'Review and Issue', 'history' => 'Penalties and Payments', 'reports' => 'Reports'];
$incidentId = $penaltyStaff && $reference === '' ? input('incident', $_GET) : '';
$viewed = $incidentId === '' ? null : incident_record((int) $incidentId);
if ($viewed === false) {
    throw new HttpError('This incident could not be found.', 404);
}
$tab = $penaltyStaff ? (array_key_exists(input('view', $_GET), $tabs) ? input('view', $_GET) : 'review') : '';
$retry = $error !== '' ? input('action') . '-' . input('id') : '';

// Open incidents with the student's points and the return inspection details.
$openIncidents = $penaltyStaff && !$reference ? query("SELECT v.*, u.full_name, u.university_id,
        (SELECT p.qr_reference FROM penalties p WHERE p.violation_id = v.violation_id AND p.status = 'VOID' ORDER BY p.penalty_id DESC LIMIT 1) AS voided_reference,
        (SELECT MAX(p.penalty_id) FROM penalties p WHERE p.violation_id = v.violation_id) AS penalty_id,
        (SELECT COALESCE(SUM(p.demerit_points), 0) FROM penalties p JOIN violations own ON own.violation_id = p.violation_id
            WHERE own.user_id = v.user_id AND p.status <> 'VOID') AS current_points,
        i.return_condition, i.inspection_note, i.expected_return_at, i.returned_at, e.asset_tag, m.model_name, b.qr_reference AS borrowing_reference
    FROM violations v JOIN users u USING (user_id)
    LEFT JOIN borrowing_items i ON i.borrowing_item_id = v.borrowing_item_id
    LEFT JOIN borrowings b ON b.borrowing_id = i.borrowing_id
    LEFT JOIN equipment e ON e.equipment_id = i.equipment_id
    LEFT JOIN equipment_models m ON m.model_id = e.model_id
    WHERE v.status = 'OPEN' ORDER BY v.occurred_at DESC, v.violation_id DESC")->fetchAll() : [];

$heading = $student ? ['My penalties', 'View your fines, demerit points and current laboratory restrictions.']
    : ($reportOnly ? ['Penalty reports', 'Issued fines, collections and violation statistics.']
        : ['Penalty Management', 'Record incidents, issue penalties and track payments.']);
?>
<header class="mb-4"><h1 class="mb-1"><?= e($heading[0]) ?></h1><p class="text-body-secondary mb-0"><?= e($heading[1]) ?></p></header>
<?php
$figures = function (array $cards): void { ?>
    <div class="row row-cols-1 row-cols-md-2 row-cols-xl-4 g-3 mb-4">
        <?php foreach ($cards as [$name, $value, $note, $symbol, $color]): ?>
            <div class="col"><article class="card h-100"><div class="card-body d-flex justify-content-between gap-2 penalty-figure">
                <div class="flex-grow-1"><h3 class="fw-medium mb-0"><?= e($name) ?></h3><strong><?= e($value) ?></strong><p class="small text-body-secondary mb-0"><?= e($note) ?></p></div>
                <span class="tile-icon tile-<?= e($color) ?>"><?= icon($symbol, 20) ?></span>
            </div></article></div>
        <?php endforeach ?>
    </div>
<?php };

$dialog = function (string $id, string $title, string $intro, callable $body) use ($retry, $error): void { ?>
    <dialog class="form-dialog" id="<?= e($id) ?>" aria-labelledby="<?= e($id) ?>-title"<?= $retry === $id ? ' data-reopen' : '' ?>>
        <div class="dialog-head modal-header"><h2 class="modal-title" id="<?= e($id) ?>-title"><?= e($title) ?></h2>
            <button type="button" class="btn-close dialog-close m-0" aria-label="Close"></button></div>
        <div class="dialog-body modal-body"><?php if ($retry === $id): ?><div class="alert alert-danger" role="alert"><?= icon('alert', 18) ?><span><?= e($error) ?></span></div><?php endif ?><?php if ($intro !== ''): ?><p class="text-body-secondary small mb-3"><?= e($intro) ?></p><?php endif ?><?php $body() ?></div>
    </dialog>
<?php };

$searching = fn (array $filters): bool => $filters['q'] !== '' || $filters['status'] !== '' || $filters['type'] !== '';

$searchForm = function (string $id, array $filters, array $statuses, string $placeholder, string $caption, string $results = '') use ($tab, $searching): void { ?>
    <form method="get" action="index.php<?= $results !== '' ? '#' . e($results) : '' ?>" class="card card-body mb-3 penalty-search" id="<?= e($id) ?>" role="search" aria-label="<?= e($caption) ?>">
        <input type="hidden" name="page" value="penalties"><input type="hidden" name="view" value="<?= e($tab) ?>">
        <div class="row g-3 align-items-end">
            <div class="col-md-6 col-xl-5">
                <label class="form-label" for="<?= e($id) ?>-q">Keyword</label>
                <input class="form-control" type="search" id="<?= e($id) ?>-q" name="q" value="<?= e($filters['q']) ?>" maxlength="100" placeholder="<?= e($placeholder) ?>">
            </div>
            <div class="col-6 col-md-3 col-xl-2">
                <label class="form-label" for="<?= e($id) ?>-status">Status</label>
                <select class="form-select" id="<?= e($id) ?>-status" name="status" data-auto-submit>
                    <option value="">Any status</option>
                    <?php foreach ($statuses as $status): ?><option value="<?= e($status) ?>"<?= $filters['status'] === $status ? ' selected' : '' ?>><?= e($status === 'OVERDUE' ? 'Overdue (unpaid)' : label($status)) ?></option><?php endforeach ?>
                </select>
            </div>
            <div class="col-6 col-md-3 col-xl-3">
                <label class="form-label" for="<?= e($id) ?>-type">Violation type</label>
                <select class="form-select" id="<?= e($id) ?>-type" name="type" data-auto-submit>
                    <option value="">Any type</option>
                    <?php foreach (VIOLATION_TYPES as $type): ?><option value="<?= e($type) ?>"<?= $filters['type'] === $type ? ' selected' : '' ?>><?= e(label($type)) ?></option><?php endforeach ?>
                </select>
            </div>
            <div class="col-xl-2 d-flex gap-2">
                <button type="submit" class="btn btn-outline-primary flex-fill">Search</button>
                <?php if ($searching($filters)): ?><button type="button" class="btn btn-link" data-clear-search>Clear</button><?php endif ?>
            </div>
        </div>
        <?php if ($filters['error'] !== ''): ?><p class="alert alert-danger mt-3 mb-0" role="alert"><?= icon('alert', 18) ?><span><?= e($filters['error']) ?></span></p><?php endif ?>
    </form>
<?php };

$penaltyActions = function (array $row) use ($reference, $dialog): void { $id = (string) $row['penalty_id']; ?>
    <div class="row-actions d-flex flex-wrap gap-2">
        <?php $payable = $row['status'] === 'ISSUED' && (float) $row['fine_amount'] > 0; if ($payable): ?>
            <button type="button" class="btn btn-primary btn-sm" data-dialog="record_payment-<?= e($id) ?>">Record payment</button>
        <?php endif ?>
        <?php if (in_array($row['status'], ['ISSUED', 'PAID'], true)): ?>
            <button type="button" class="btn btn-outline-primary btn-sm" data-dialog="void_penalty-<?= e($id) ?>">Void</button>
        <?php endif ?>
        <?php if (!$reference): ?><a class="text-link fw-semibold" href="<?= e(page_url('penalties', ['reference' => $row['qr_reference']])) ?>">Receipt</a><?php endif ?>
    </div>
    <?php if ($payable) $dialog('record_payment-' . $id, 'Record payment', '', function () use ($row, $reference): void { ?>
        <form method="post" action="<?= e(page_url('penalties', $reference ? ['reference' => $row['qr_reference']] : ['view' => 'history'])) ?>" class="stack-form d-grid">
            <?php csrf_field() ?><input type="hidden" name="action" value="record_payment"><input type="hidden" name="id" value="<?= e($row['penalty_id']) ?>">
            <p class="mb-1"><strong><?= e($row['full_name']) ?></strong> paid <strong><?= e(money($row['fine_amount'])) ?></strong> in full?</p>
            <p class="form-text mt-0 mb-1">A receipt number is created automatically. Demerit points stay on record.</p>
            <div class="dialog-actions d-flex justify-content-end gap-2 mt-2"><button type="submit" class="btn btn-primary">Confirm payment</button></div>
        </form>
    <?php }); ?>
    <?php if (in_array($row['status'], ['ISSUED', 'PAID'], true)) $dialog('void_penalty-' . $id, 'Void penalty',
        $row['full_name'] . ' · ' . $row['qr_reference'], function () use ($row, $reference): void { ?>
        <form method="post" action="<?= e(page_url('penalties', $reference ? ['reference' => $row['qr_reference']] : ['view' => 'history'])) ?>" class="stack-form d-grid">
            <?php csrf_field() ?><input type="hidden" name="action" value="void_penalty"><input type="hidden" name="id" value="<?= e($row['penalty_id']) ?>">
            <label class="form-label" for="void-<?= e($row['penalty_id']) ?>">Reason for voiding</label>
            <input class="form-control" id="void-<?= e($row['penalty_id']) ?>" name="void_reason" maxlength="1000" required>
            <?php if ($row['status'] === 'PAID'): ?>
                <p class="alert alert-info"><?= icon('alert', 18) ?><span>This penalty is paid. The verified payment
                    (<span class="ref"><?= e($row['payment_receipt']) ?></span>, <?= e(money($row['paid_amount'])) ?>) stays on record and in verified payments;
                    any refund is handled outside MyFKLab.</span></p>
            <?php endif ?>
            <p class="form-text mt-0 mb-1">The record is kept as history, its demerit points are removed and restrictions are recalculated.
                The incident reopens under Review and Issue, so a corrected penalty can be issued.</p>
            <div class="dialog-actions d-flex justify-content-end gap-2 mt-2"><button type="submit" class="btn btn-danger">Void penalty</button></div>
        </form>
    <?php }); ?>
<?php };

$penaltyTable = function (array $rows, bool $withActions, string $empty = 'There are no penalties on record.') use ($student, $penaltyActions): void { ?>
    <div class="card table-responsive table-wrap penalty-table">
        <?php if (!$rows) empty_state($empty); ?>
        <?php if ($rows): ?><table class="table table-hover align-middle">
            <thead><tr><th scope="col">Reference</th><?php if (!$student): ?><th scope="col">Student</th><?php endif ?><th scope="col">Violation</th>
                <th scope="col">Fine</th><th scope="col">Points</th><th scope="col">Due date</th><th scope="col">Status</th>
                <?php if ($withActions): ?><th scope="col">Actions</th><?php endif ?></tr></thead>
            <tbody><?php foreach ($rows as $row): ?><tr>
                <td><a class="text-link ref font-monospace" href="<?= e(page_url('penalties', ['reference' => $row['qr_reference']])) ?>"><?= e($row['qr_reference']) ?></a>
                    <?php if ($row['payment_receipt']): ?><small>Payment <?= e($row['payment_receipt']) ?></small><?php endif ?></td>
                <?php if (!$student): ?><td><?= e($row['full_name']) ?><small><?= e($row['university_id']) ?></small></td><?php endif ?>
                <td><strong><?= e(label($row['violation_type'])) ?></strong><small><?= e($row['description']) ?></small></td>
                <td class="nowrap"><?= e(money($row['fine_amount'])) ?></td><td><?= e($row['demerit_points']) ?></td>
                <td class="nowrap"><?= e(date_label($row['due_date'], 'd M Y')) ?></td><td><?= badge($row['status']) ?>
                    <?php if (penalty_overdue($row)): ?><?= badge('OVERDUE', 'Overdue') ?><?php endif ?>
                    <?php if ($row['status'] === 'VOID' && $row['paid_at'] !== null): ?><small>Payment kept: <?= e(money($row['paid_amount'])) ?></small><?php endif ?></td>
                <?php if ($withActions): ?><td><?php $penaltyActions($row) ?></td><?php endif ?>
            </tr><?php endforeach ?></tbody>
        </table><?php endif ?>
    </div>
<?php };
?>
<?php require __DIR__ . '/notice.php' ?>

<?php if ($reference !== ''): ?>
    <?php $waiting = $penaltyStaff ? (int) query("SELECT COUNT(*) FROM violations WHERE status = 'OPEN'")->fetchColumn() : 0; ?>
    <div class="d-flex flex-wrap justify-content-between gap-2 mb-3">
        <a class="text-link back-link d-inline-flex align-items-center gap-1 mb-0" href="<?= e(page_url('penalties', $penaltyStaff ? ['view' => 'history'] : [])) ?>"><?= icon('chevron', 16) ?> Back to penalties</a>
        <?php if ($waiting): ?><a class="text-link fw-semibold" href="<?= e(page_url('penalties', ['view' => 'review'])) ?>">Review <?= e($waiting) ?> open <?= $waiting === 1 ? 'incident' : 'incidents' ?></a><?php endif ?>
    </div>
    <?php
    $penalty = $rows[0];
    $documentParams = ['reference' => $penalty['qr_reference']];
    $paymentDue = (float) $penalty['fine_amount'] > 0 ? date_label($penalty['due_date'], 'd M Y') : 'No payment';
    ?>
    <section class="card overflow-hidden mb-4" aria-labelledby="receipt-heading">
        <div class="row g-0">
            <div class="col-lg-8 p-3 p-md-4">
                <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
                    <div class="me-auto"><h2 class="fw-semibold mb-1" id="receipt-heading">Penalty receipt</h2><p class="ref font-monospace text-body-secondary mb-0"><?= e($penalty['qr_reference']) ?></p></div>
                    <div class="d-flex flex-wrap gap-2"><?= badge($penalty['status']) ?><?php if (penalty_overdue($penalty)): ?><?= badge('OVERDUE', 'Overdue') ?><?php endif ?></div>
                </div>
                <div class="row row-cols-1 row-cols-sm-3 g-3 m-0 px-2 pb-3 rounded bg-primary-subtle text-primary-emphasis receipt-figures">
                    <?php foreach (['Fine amount' => money($penalty['fine_amount']), 'Demerit points' => $penalty['demerit_points'], 'Payment due' => $paymentDue] as $name => $value): ?>
                        <div class="col"><span class="d-block small"><?= e($name) ?></span><strong class="d-block fs-4"><?= e($value) ?></strong></div>
                    <?php endforeach ?>
                </div>
                <?php
                $lines = [
                    ['Student', $penalty['full_name'], $penalty['university_id']],
                    ['Violation', label($penalty['violation_type']), $penalty['description']],
                    ['Occurred', date_label($penalty['occurred_at']), ''],
                    ['Issued', date_label($penalty['issued_at']), ''],
                ];
                if ($penalty['paid_at'] !== null) {
                    $lines[] = ['Payment', money($penalty['paid_amount']) . ' on ' . date_label($penalty['paid_at']), $penalty['payment_receipt']];
                }
                if ($penalty['status'] === 'VOID') {
                    $lines[] = ['Voided', date_label($penalty['voided_at']), $penalty['void_reason']];
                }
                ?>
                <dl class="mt-2 mb-3">
                    <?php foreach ($lines as [$name, $value, $more]): ?>
                        <div class="row g-0 py-2 border-bottom"><dt class="col-4 text-body-secondary"><?= e($name) ?></dt>
                            <dd class="col-8 mb-0 fw-medium text-break"><?= e($value) ?><?php if ((string) $more !== ''): ?><small class="d-block fw-normal text-body-secondary"><?= e($more) ?></small><?php endif ?></dd></div>
                    <?php endforeach ?>
                </dl>
                <?php if ($penaltyStaff && $penalty['status'] !== 'VOID') $penaltyActions($penalty); ?>
            </div>
            <div class="col-lg-4 p-4 d-flex flex-column align-items-center justify-content-center gap-3 bg-body-tertiary receipt-side">
                <?php qr_code(page_url('penalty-pdf', $documentParams), $documentParams['reference'], 'Scan to open the penalty document'); ?>
                <a class="btn btn-primary" href="<?= e(page_url('penalty-pdf', $documentParams + ['download' => '1'])) ?>">Download PDF</a>
            </div>
        </div>
    </section>

<?php elseif ($viewed): ?>
    <?php
    require_once __DIR__ . '/module1_ui.php';
    $penalties = incident_penalties((int) $viewed['violation_id']);
    $steps = incident_history($viewed, $penalties);
    $current = $penalties && $penalties[0]['status'] !== 'VOID' ? $penalties[0] : null;
    $dismissal = array_filter($steps, fn (array $step): bool => $step['action'] === 'INCIDENT_DISMISSED');
    $dismissal = $viewed['status'] === 'DISMISSED' && $dismissal ? end($dismissal) : null;
    $equipment = [];
    if ($viewed['asset_tag']) {
        $equipment = ['Equipment' => e($viewed['model_name']) . '<small class="d-block fw-normal text-body-secondary ref">' . e($viewed['asset_tag']) . '</small>',
            'Borrowing' => $user['role'] === 'TECHNICAL_STAFF'
                ? '<a class="text-link ref" href="' . e(page_url('loans', ['reference' => $viewed['borrowing_reference']])) . '">' . e($viewed['borrowing_reference']) . '</a>'
                : '<span class="ref">' . e($viewed['borrowing_reference']) . '</span>',
            'Due back' => e(date_label($viewed['expected_return_at'])),
            'Returned' => $viewed['return_condition'] === 'MISSING' ? 'Not returned' : e(date_label($viewed['returned_at'])),
            'Condition' => e(label((string) $viewed['return_condition'])),
            'Inspection note' => e($viewed['inspection_note'] ?: '—')];
    }
    ?>
    <a class="text-link back-link d-inline-flex align-items-center gap-1 mb-3" href="<?= e(page_url('penalties', ['view' => 'record']) . '#incidents') ?>"><?= icon('chevron', 16) ?> Back to all incidents</a>
    <div class="row g-3">
        <section class="col-lg-7"><div class="card h-100"><div class="card-body p-md-4">
            <h2 class="card-title mb-2"><?= e(label($viewed['violation_type'])) ?> <?= badge($viewed['status']) ?></h2>
            <?php module1_details([
                'Student' => e($viewed['full_name']) . '<small class="d-block fw-normal text-body-secondary">' . e($viewed['university_id']) . '</small>',
                'Occurred' => e(date_label($viewed['occurred_at'])),
                'What happened' => e($viewed['description']),
            ] + $equipment) ?>
        </div></div></section>
        <section class="col-lg-5"><div class="card h-100"><div class="card-body p-md-4">
            <h2 class="card-title mb-2">Outcome</h2>
            <?php if ($viewed['status'] === 'DISMISSED'): ?>
                <p class="mb-3">This incident was dismissed. The student has no penalty for it.</p>
                <?php module1_details(['Reason' => e($dismissal['description'] ?? 'No reason was recorded.')]
                    + ($dismissal ? ['Dismissed by' => e($dismissal['full_name'] ?? 'System'), 'Dismissed on' => e(date_label($dismissal['created_at']))] : [])) ?>
            <?php elseif ($current): ?>
                <p class="mb-3">A penalty was issued for this incident.</p>
                <?php module1_details([
                    'Fine' => e(money($current['fine_amount'])),
                    'Demerit points' => e($current['demerit_points']),
                    'Payment' => badge($current['status']) . (penalty_overdue($current) ? ' ' . badge('OVERDUE', 'Overdue') : ''),
                    'Due date' => e(date_label($current['due_date'], 'd M Y')),
                    'Issued by' => e($current['issued_by_name'] ?? 'System'),
                ]) ?>
                <a class="btn btn-primary mt-3" href="<?= e(page_url('penalties', ['reference' => $current['qr_reference']])) ?>">Open receipt</a>
            <?php else: ?>
                <p class="mb-3">Waiting for review.<?= $penalties ? ' The earlier penalty was voided: ' . e($penalties[0]['void_reason']) : '' ?></p>
                <a class="btn btn-primary" href="<?= e(page_url('penalties', ['view' => 'review']) . '#incident-' . $viewed['violation_id']) ?>">Review this incident</a>
            <?php endif ?>
        </div></div></section>
    </div>
    <div class="mb-4 pb-2"><?php module1_history('Incident history', $steps, 'No steps have been recorded for this incident yet.') ?></div>

<?php elseif ($student): ?>
    <?php
    $restrictions = personal_restrictions((int) $user['user_id']);
    $points = (int) $totals['points'];
    // Show the restriction in force now: a high total may belong to a suspension that has ended.
    $inForce = $restrictions ? label($restrictions[0]['restriction_type']) : 'No restriction in force';
    // Demerit levels: from, below, name, effect.
    $steps = [
        [0, 20, 'Warning', 'Below 20 points'],
        [20, 50, 'No borrowing', '20 to 49 points, one semester'],
        [50, 81, 'No borrowing or booking', '50 to 80 points, two semesters'],
        [81, 101, 'All lab privileges revoked', 'More than 80 points'],
    ];
    $nextStep = $points < 20 ? 20 : ($points < 50 ? 50 : ($points <= 80 ? 81 : 0));
    ?>
    <?php $overdueRows = array_filter($rows, 'penalty_overdue'); ?>
    <?php if ($overdueRows): ?>
        <p class="alert alert-danger" role="status"><?= icon('alert', 18) ?><span><?= count($overdueRows) === 1 ? 'One penalty is' : count($overdueRows) . ' penalties are' ?> past the due date:
            <?= e(money(array_sum(array_column($overdueRows, 'fine_amount')))) ?> is unpaid.</span></p>
    <?php endif ?>
    <div class="row g-3 mb-4 pb-2">
        <section class="col-lg-8" aria-label="Demerit standing"><div class="card h-100"><div class="card-body p-md-4">
            <div class="d-flex flex-wrap align-items-end gap-3 mb-4">
                <div class="standing-points"><h2 class="fw-medium mb-0">Demerit points</h2><strong><?= e($points) ?></strong></div>
                <div class="flex-grow-1 pb-1"><p class="fw-semibold mb-0"><?= e($inForce) ?></p>
                    <p class="small text-body-secondary mb-0"><?= $nextStep ? e($nextStep - $points) . ' more ' . ($nextStep - $points === 1 ? 'point leads' : 'points lead') . ' to the next enforcement step.' : 'You are at the highest enforcement step.' ?></p></div>
            </div>
            <ol class="demerit-track list-unstyled mb-4">
                <?php foreach ($steps as $index => [$low, $high, $name, $effect]):
                    $current = $points > 0 && $points >= $low && ($points < $high || $index === 3);
                    $fill = max($current ? 2 : 0, min($high - $low, $points - $low)); ?>
                    <li class="demerit-step text-body-secondary step-<?= $index + 1 ?><?= $current ? ' is-current' : '' ?>"<?= $current ? ' aria-current="step"' : '' ?>>
                        <svg viewBox="0 0 <?= e($high - $low) ?> 1" preserveAspectRatio="none" aria-hidden="true"><rect width="<?= e($fill) ?>" height="1"/></svg>
                        <strong><?= e($name) ?></strong><small><?= e($effect) ?></small>
                    </li>
                <?php endforeach ?>
            </ol>
            <div class="border-top pt-3">
                <h3 class="fw-semibold mb-2">Current restrictions</h3>
                <?php if (!$restrictions): ?><p class="text-body-secondary mb-0">Your account has no current privilege restrictions.</p><?php endif ?>
                <?php foreach ($restrictions as $restriction): ?>
                    <div class="py-1"><p class="mb-0"><?= badge($restriction['restriction_type']) ?>
                        <span class="fw-medium text-nowrap"><?= $restriction['end_date'] ? 'Until ' . e(date_label($restriction['end_date'], 'd M Y')) : 'From ' . e(date_label($restriction['start_date'], 'd M Y')) . ', no end date' ?></span></p>
                        <p class="small text-body-secondary mt-1 mb-0"><?= e($restriction['reason']) ?><?= $restriction['end_date'] ? ' In force since ' . e(date_label($restriction['start_date'], 'd M Y')) . '.' : '' ?></p></div>
                <?php endforeach ?>
            </div>
        </div></div></section>
        <div class="col-lg-4 vstack gap-3">
            <section class="card flex-grow-1" aria-label="Payments"><div class="card-body penalty-figure">
                <h2 class="fw-medium mb-0">Outstanding balance</h2><strong><?= e(money($totals['balance'])) ?></strong>
                <p class="small text-body-secondary mb-0"><?= e(money($totals['paid'])) ?> paid and verified so far</p>
                <?php if ((float) $totals['balance'] > 0): ?><p class="small mt-2 mb-0">After paying, show your payment slip to Lab Technical Staff so they can record it.</p><?php endif ?>
            </div></section>
            <form method="get" action="index.php" class="card card-body flex-grow-1 open-receipt">
                <input type="hidden" name="page" value="penalties">
                <h2 class="fs-6 fw-semibold mb-2">Open a receipt</h2>
                <?php
                $receipts = [];
                foreach ($rows as $row) {
                    $group = match (true) {
                        $row['status'] === 'VOID' => 'Voided',
                        $row['status'] === 'PAID' => 'Paid',
                        (float) $row['fine_amount'] > 0 => 'Not paid',
                        default => 'No fine',
                    };
                    $receipts[$group][] = $row;
                }
                ?>
                <?php if (!$receipts): ?>
                    <p class="small text-body-secondary mb-0">You have no penalty receipts.</p>
                <?php else: ?>
                    <label class="form-label" for="receipt-reference">Choose a receipt</label>
                    <select class="form-select mb-3" id="receipt-reference" name="reference" required><option value="">Select a receipt</option>
                        <?php foreach (['Not paid', 'Paid', 'No fine', 'Voided'] as $group): if (empty($receipts[$group])) continue; ?>
                            <optgroup label="<?= e($group) ?>"><?php foreach ($receipts[$group] as $row): ?>
                                <option value="<?= e($row['qr_reference']) ?>"><?= e(money($row['fine_amount']) . ' · ' . label($row['violation_type']) . ' · ' . date_label($row['issued_at'], 'd M Y')) ?></option><?php endforeach ?>
                            </optgroup>
                        <?php endforeach ?></select>
                    <div class="mt-auto"><button type="submit" class="btn btn-primary w-100">Open Receipt</button></div>
                <?php endif ?>
            </form>
        </div>
    </div>
    <section class="mb-4 pb-2">
        <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3"><h2 class="fw-semibold mb-0">Penalty history</h2></div>
        <?php $penaltyTable($rows, false); ?>
    </section>

<?php else: ?>
    <?php if ($penaltyStaff): ?>
        <nav class="tabs step-tabs nav flex-nowrap" aria-label="Penalty sections">
            <?php $step = 0; foreach ($tabs as $key => $name): $step++; ?>
                <a href="<?= e(page_url('penalties', ['view' => $key])) ?>" class="d-inline-flex gap-2<?= $tab === $key ? ' tab-selected" aria-current="page' : '' ?>">
                    <span class="step-number"><span class="visually-hidden">Step </span><?= $step ?></span><?= e($name) ?>
                    <?php if ($key === 'review' && $openIncidents): // The only count that asks for action: incidents still waiting for a decision. ?>
                        <span class="tab-count"><?= count($openIncidents) ?><span class="visually-hidden"> waiting</span></span>
                    <?php endif ?>
                </a>
            <?php endforeach ?>
        </nav>
    <?php endif ?>

    <?php if ($tab === 'record'): ?>
        <?php $students = query("SELECT user_id, full_name, university_id FROM users WHERE role = 'STUDENT' AND account_status = 'ACTIVE' ORDER BY full_name")->fetchAll();
        $incidentSearch = penalty_filters($_GET, INCIDENT_FILTERS);
        $register = incident_rows($incidentSearch);
        ?>
        <section class="mb-4 pb-2">
            <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3"><div class="col-lg-8"><h2 class="fw-semibold mb-1">Record a policy-breach incident</h2>
                <p class="text-body-secondary mb-0">Use this for laboratory rule breaches. Damage, loss and late returns are recorded automatically during equipment return inspection.
                    New incidents wait under <a class="text-link fw-semibold" href="<?= e(page_url('penalties', ['view' => 'review'])) ?>">Review and Issue</a>.</p></div></div>
            <form method="post" action="<?= e(page_url('penalties', ['view' => 'record'])) ?>" class="card card-body d-grid stack-form mt-0 record-form">
                <?php csrf_field() ?><input type="hidden" name="action" value="create_incident">
                <div class="row g-3">
                    <div class="col-md-7"><label class="form-label" for="incident-user">Student</label><select class="form-select" id="incident-user" name="user_id" required><option value="">Select a student</option>
                        <?php foreach ($students as $account): ?><option value="<?= e($account['user_id']) ?>" <?= input('user_id') === (string) $account['user_id'] ? 'selected' : '' ?>><?= e($account['full_name'] . ' (' . $account['university_id'] . ')') ?></option><?php endforeach ?>
                    </select></div>
                    <div class="col-md-5"><label class="form-label" for="occurred-at">Occurred at</label><input class="form-control" type="datetime-local" id="occurred-at" name="occurred_at" required max="<?= e(date('Y-m-d\\TH:i')) ?>" value="<?= e(input('occurred_at') ?: date('Y-m-d\\TH:i')) ?>" data-not-future></div>
                </div>
                <label class="form-label mt-2 mb-0" for="incident-description">What happened</label><textarea class="form-control" id="incident-description" name="description" minlength="<?= MIN_DESCRIPTION ?>" maxlength="2000" placeholder="e.g. Ate food at workstation 12 in the Networking Lab" rows="4" required data-count="incident-description-count"><?= e(input('description')) ?></textarea>
                <p class="form-text mt-0 mb-1"><span id="incident-description-count" aria-live="polite"></span> A policy breach carries <?= e(penalty_points('POLICY_BREACH')) ?> demerit points if a penalty is issued.</p>
                <div class="mt-2"><button type="submit" class="btn btn-primary">Record incident</button></div>
            </form>
        </section>
        <section class="mb-4 pb-2" id="incidents">
            <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3"><div class="col-lg-8"><h2 class="fw-semibold mb-1">All incidents</h2><p class="text-body-secondary mb-0">Every recorded incident and its outcome. Search by student, description or source reference.</p></div></div>
            <?php $searchForm('incident-search', $incidentSearch, INCIDENT_FILTERS, 'Student name, ID or description', 'Search incidents', 'incidents'); ?>
            <?php if ($searching($incidentSearch)): ?><p class="search-summary small text-body-secondary mb-2" role="status"><?= e(count($register)) ?> matching <?= count($register) === 1 ? 'incident' : 'incidents' ?>.</p><?php endif ?>
            <div class="card table-responsive table-wrap">
                <?php if (!$register) empty_state($searching($incidentSearch) ? 'No incidents match this search.' : 'There are no incident records.'); ?>
                <?php if ($register): ?><table class="table table-hover align-middle">
                    <thead><tr><th scope="col">Incident</th><th scope="col">Student</th><th scope="col">Occurred</th><th scope="col">Status</th><th scope="col">Summary</th></tr></thead>
                    <tbody><?php foreach ($register as $incident): ?><tr>
                        <td><strong><?= e(label($incident['violation_type'])) ?></strong><small><?= e($incident['description']) ?></small></td>
                        <td><?= e($incident['full_name']) ?><small><?= e($incident['university_id']) ?></small></td>
                        <td class="nowrap"><?= e(date_label($incident['occurred_at'])) ?></td>
                        <td><?= badge($incident['status']) ?><?php if ($incident['status'] === 'DISMISSED' && $incident['dismiss_reason']): ?><small class="text-break">Reason: <?= e(mb_strimwidth($incident['dismiss_reason'], 0, 100, '…')) ?></small><?php endif ?></td>
                        <td><a class="text-link fw-semibold" href="<?= e(page_url('penalties', ['incident' => $incident['violation_id']])) ?>" aria-label="<?= e('View ' . label($incident['violation_type']) . ' incident of ' . $incident['full_name']) ?>">View</a></td>
                    </tr><?php endforeach ?></tbody>
                </table><?php endif ?>
            </div>
        </section>

    <?php elseif ($tab === 'review'): ?>
        <section class="mb-4 pb-2">
            <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3"><div class="col-lg-8"><h2 class="fw-semibold mb-1">Incidents awaiting review</h2>
                <p class="text-body-secondary mb-0">Decide each open incident: issue a penalty, correct its details, or dismiss it. Demerit points are set by the violation type.</p></div></div>
            <?php if (!$openIncidents): ?>
                <div class="card card-body align-items-center text-center gap-2 py-5">
                    <span class="tile-icon tile-teal"><?= icon('check', 22) ?></span>
                    <h3 class="fs-5 mb-0">No incidents are waiting for review</h3>
                    <p class="text-body-secondary mb-2 empty-note">Late returns and damage appear here when equipment is returned. Policy breaches appear when staff record them.</p>
                    <a class="btn btn-outline-primary" href="<?= e(page_url('penalties', ['view' => 'record'])) ?>">Record an incident</a>
                </div>
            <?php endif ?>
            <div class="vstack gap-3">
                <?php foreach ($openIncidents as $incident): $id = (string) $incident['violation_id']; $points = penalty_points($incident['violation_type']); ?>
                    <article class="card" aria-labelledby="incident-<?= e($id) ?>">
                        <div class="card-body d-flex gap-3">
                        <span class="tile-icon incident-icon <?= ['LATE_RETURN' => 'tile-gold', 'POLICY_BREACH' => 'tile-blue', 'DAMAGE_LOSS' => 'tile-red'][$incident['violation_type']] ?>"><?= icon(['LATE_RETURN' => 'clock', 'POLICY_BREACH' => 'alert', 'DAMAGE_LOSS' => 'box'][$incident['violation_type']], 22) ?></span>
                        <div class="row g-3 flex-grow-1">
                        <div class="col-lg-8">
                            <div class="d-flex flex-wrap align-items-center gap-2 mb-1"><h3 class="fs-5 mb-0" id="incident-<?= e($id) ?>"><?= e(label($incident['violation_type'])) ?></h3><?= badge('OPEN') ?></div>
                            <p class="small text-body-secondary mb-2"><span class="fw-semibold text-body"><?= e($incident['full_name']) ?></span> <?= e($incident['university_id']) ?></p>
                            <p class="mb-0 text-break"><?= e($incident['description']) ?></p>
                            <?php if ($incident['voided_reference']): ?><p class="small text-info-emphasis mb-0">Earlier penalty <span class="ref"><?= e($incident['voided_reference']) ?></span> was voided</p><?php endif ?>
                            <?php if ($incident['asset_tag']): ?>
                                <?php
                                $evidence = ['Equipment' => $incident['model_name'] . ' ' . $incident['asset_tag'], 'Borrowing' => $incident['borrowing_reference']];
                                if ($incident['violation_type'] === 'LATE_RETURN') {
                                    $evidence += ['Due' => date_label($incident['expected_return_at']), 'Returned' => date_label($incident['returned_at'])];
                                } elseif ($incident['return_condition']) {
                                    $evidence['Condition'] = label($incident['return_condition']);
                                }
                                if ($incident['inspection_note']) {
                                    $evidence['Inspection note'] = $incident['inspection_note'];
                                }
                                ?>
                                <dl class="row row-cols-auto g-3 m-0 mt-3 px-2 pb-3 rounded bg-body-tertiary">
                                    <?php foreach ($evidence as $name => $value): ?>
                                        <div class="<?= $name === 'Inspection note' ? 'col-12 mt-2' : 'col mt-2' ?>"><dt class="small text-body-secondary"><?= e($name) ?></dt><dd class="mb-0 fw-medium text-break"><?= e($value) ?></dd></div>
                                    <?php endforeach ?>
                                </dl>
                            <?php endif ?>
                        <div class="row-actions d-flex flex-wrap gap-2 mt-3">
                            <button type="button" class="btn btn-primary btn-sm" data-dialog="issue_penalty-<?= e($id) ?>">Issue penalty</button>
                            <button type="button" class="btn btn-outline-primary btn-sm" data-dialog="update_incident-<?= e($id) ?>">Edit</button>
                            <button type="button" class="btn btn-outline-primary btn-sm" data-dialog="dismiss_incident-<?= e($id) ?>">Dismiss</button>
                            <?php if (incident_can_be_deleted($incident)): ?>
                                <button type="button" class="btn btn-outline-danger btn-sm" data-dialog="delete_incident-<?= e($id) ?>">Delete</button>
                            <?php endif ?>
                        </div>
                        </div>
                        <div class="col-lg-4 incident-facts"><dl class="row row-cols-1 row-cols-sm-2 row-cols-lg-1 g-2 mb-0">
                            <?php foreach ([['Occurred', date_label($incident['occurred_at'])],
                                ['Demerit points', $incident['current_points'] . ' now, ' . ((int) $incident['current_points'] + $points) . ' after penalty']] as [$name, $value]): ?>
                                <div class="col"><dt class="small text-body-secondary"><?= e($name) ?></dt><dd class="mb-0 fw-medium text-break"><?= e($value) ?></dd></div>
                            <?php endforeach ?>
                        </dl></div>
                        </div>
                        </div>
                        <?php $who = $incident['full_name'] . ' · ' . label($incident['violation_type']); ?>
                        <?php $dialog('issue_penalty-' . $id, 'Issue penalty', $who, function () use ($incident, $points): void {
                            $current = (int) $incident['current_points'];
                            $after = $current + $points; ?>
                            <?php if ($incident['voided_reference']): ?><p class="alert alert-info"><?= icon('alert', 18) ?><span>Penalty <span class="ref"><?= e($incident['voided_reference']) ?></span> was voided. This creates a replacement; the voided record stays in history.</span></p><?php endif ?>
                            <form method="post" action="<?= e(page_url('penalties', ['view' => 'review'])) ?>" class="stack-form d-grid">
                                <?php csrf_field() ?><input type="hidden" name="action" value="issue_penalty"><input type="hidden" name="id" value="<?= e($incident['violation_id']) ?>">
                                <p class="alert alert-primary d-block mb-2 points-line"><strong><?= e($points) ?> demerit points</strong> are assigned by policy for this violation type.
                                    The student's total goes from <?= e($current) ?> to <strong><?= e($after) ?></strong>:
                                    <?= e(enforcement_label($after)) ?><?= $after === 80 ? ', with faculty review' : '' ?>.</p>
                                <div class="row g-3"><div class="col-sm-6"><label class="form-label" for="fine-<?= e($incident['violation_id']) ?>">Fine amount (RM)</label><input class="form-control" id="fine-<?= e($incident['violation_id']) ?>" name="fine_amount" inputmode="decimal" pattern="\d{1,8}(\.\d{1,2})?" required placeholder="0.00" data-money></div>
                                    <div class="col-sm-6"><label class="form-label" for="due-<?= e($incident['violation_id']) ?>">Payment due date</label><input class="form-control" type="date" id="due-<?= e($incident['violation_id']) ?>" name="due_date" min="<?= e(date('Y-m-d')) ?>" value="<?= e(date('Y-m-d', strtotime('+14 days'))) ?>" required data-due-hint="due-hint-<?= e($incident['violation_id']) ?>"></div></div>
                                <p class="form-text mt-0 mb-1"><span id="due-hint-<?= e($incident['violation_id']) ?>" aria-live="polite"></span> A QR receipt is created, and the student's restrictions are recalculated from their new point total.</p>
                                <div class="dialog-actions d-flex justify-content-end gap-2 mt-2"><button type="submit" class="btn btn-primary">Issue penalty</button></div>
                            </form>
                        <?php }); ?>
                        <?php $dialog('update_incident-' . $id, 'Edit incident', $who, function () use ($incident): void { ?>
                            <form method="post" action="<?= e(page_url('penalties', ['view' => 'review'])) ?>" class="stack-form d-grid">
                                <?php csrf_field() ?><input type="hidden" name="action" value="update_incident"><input type="hidden" name="id" value="<?= e($incident['violation_id']) ?>">
                                <?php if ($incident['borrowing_item_id'] === null): ?>
                                    <label class="form-label" for="edit-time-<?= e($incident['violation_id']) ?>">Occurred at</label>
                                    <input class="form-control" type="datetime-local" id="edit-time-<?= e($incident['violation_id']) ?>" name="occurred_at" required max="<?= e(date('Y-m-d\\TH:i')) ?>" value="<?= e(date('Y-m-d\\TH:i', strtotime($incident['occurred_at']))) ?>" data-not-future>
                                <?php else: ?><p class="form-text mt-0 mb-1">The time comes from the equipment return inspection and cannot be changed.</p><?php endif ?>
                                <label class="form-label" for="edit-description-<?= e($incident['violation_id']) ?>">Description</label>
                                <textarea class="form-control" id="edit-description-<?= e($incident['violation_id']) ?>" name="description" minlength="<?= MIN_DESCRIPTION ?>" maxlength="2000" rows="4" required><?= e($incident['description']) ?></textarea>
                                <p class="form-text mt-0 mb-1">The violation type cannot change because it sets the demerit points. The previous details are kept in the audit log.</p>
                                <div class="dialog-actions d-flex justify-content-end gap-2 mt-2"><button type="submit" class="btn btn-primary">Save changes</button></div>
                            </form>
                        <?php }); ?>
                        <?php $dialog('dismiss_incident-' . $id, 'Dismiss incident', $who, function () use ($incident): void { ?>
                            <form method="post" action="<?= e(page_url('penalties', ['view' => 'review'])) ?>" class="stack-form d-grid">
                                <?php csrf_field() ?><input type="hidden" name="action" value="dismiss_incident"><input type="hidden" name="id" value="<?= e($incident['violation_id']) ?>">
                                <label class="form-label" for="dismiss-<?= e($incident['violation_id']) ?>">Reason for dismissal</label><input class="form-control" id="dismiss-<?= e($incident['violation_id']) ?>" name="reason" maxlength="1000" required>
                                <p class="form-text mt-0 mb-1">No penalty or points are given. The incident stays on record as dismissed.</p>
                                <div class="dialog-actions d-flex justify-content-end gap-2 mt-2"><button type="submit" class="btn btn-primary">Dismiss incident</button></div>
                            </form>
                        <?php }); ?>
                        <?php if (incident_can_be_deleted($incident)) $dialog('delete_incident-' . $id, 'Delete incident', $who, function () use ($incident): void { ?>
                            <form method="post" action="<?= e(page_url('penalties', ['view' => 'review'])) ?>" class="stack-form d-grid">
                                <?php csrf_field() ?><input type="hidden" name="action" value="delete_incident"><input type="hidden" name="id" value="<?= e($incident['violation_id']) ?>">
                                <p class="mb-2">Permanently delete this incident? Use this only for an incident recorded by mistake. The deletion is kept in the audit log.</p>
                                <div class="dialog-actions d-flex justify-content-end gap-2 mt-2"><button type="submit" class="btn btn-danger">Delete incident</button></div>
                            </form>
                        <?php }); ?>
                    </article>
                <?php endforeach ?>
            </div>
        </section>

    <?php elseif ($tab === 'history'): ?>
        <?php
        $penaltySearch = penalty_filters($_GET, PENALTY_FILTERS);
        $penaltyRows = penalty_rows($user, '', $penaltySearch);
        ?>
        <section class="mb-4 pb-2">
            <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3"><div class="col-lg-8"><h2 class="fw-semibold mb-1">Penalties and payments</h2>
                <p class="text-body-secondary mb-0">Search by penalty or payment reference, student name or ID. Record a verified payment, void a penalty issued in error, or open its QR receipt.</p></div></div>
            <?php $searchForm('penalty-search', $penaltySearch, PENALTY_FILTERS, 'Reference, student name or ID', 'Search penalties'); ?>
            <?php if ($searching($penaltySearch)): ?><p class="search-summary small text-body-secondary mb-2" role="status"><?= e(count($penaltyRows)) ?> matching <?= count($penaltyRows) === 1 ? 'penalty' : 'penalties' ?>.</p><?php endif ?>
            <?php $penaltyTable($penaltyRows, true, $searching($penaltySearch) ? 'No penalties match this search.' : 'There are no penalties on record.'); ?>
        </section>

    <?php else: ?>
        <?php
        // Fines are filtered by issue date, payments by payment date and incidents by the date they happened.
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
        [$joinedIssued] = $within('p.issued_at');
        // 1. Fines issued, balance and unpaid penalties.
        $report = query("SELECT COALESCE(SUM(fine_amount), 0) AS fines, COALESCE(SUM(fine_amount - paid_amount), 0) AS balance,
            COUNT(*) AS cases, COUNT(CASE WHEN status = 'ISSUED' AND fine_amount > 0 THEN 1 END) AS unpaid
            FROM penalties WHERE status <> 'VOID' AND $issued", $issuedParams)->fetch();
        // Money received, including payments on penalties voided later.
        $payments = query("SELECT COALESCE(SUM(paid_amount), 0) AS received, COALESCE(SUM(CASE WHEN status = 'VOID' THEN paid_amount END), 0) AS voided
            FROM penalties WHERE paid_at IS NOT NULL AND $paid", $paidParams)->fetch();
        // 2. Number of incidents by violation type.
        $byType = query("SELECT violation_type, COUNT(*) AS total FROM violations WHERE $occurred
            GROUP BY violation_type ORDER BY total DESC", $occurredParams)->fetchAll(PDO::FETCH_KEY_PAIR);
        // 3. Total fines by violation type.
        $finesByType = query("SELECT v.violation_type, SUM(p.fine_amount) AS fines FROM penalties p JOIN violations v USING (violation_id)
            WHERE p.status <> 'VOID' AND $joinedIssued GROUP BY v.violation_type ORDER BY fines DESC", $issuedParams)
            ->fetchAll(PDO::FETCH_KEY_PAIR);
        // 4. Damage and loss fines by equipment category.
        $damageByCategory = query("SELECT m.category, SUM(p.fine_amount) AS fines FROM penalties p
            JOIN violations v ON v.violation_id = p.violation_id
            JOIN borrowing_items i ON i.borrowing_item_id = v.borrowing_item_id
            JOIN equipment e ON e.equipment_id = i.equipment_id JOIN equipment_models m ON m.model_id = e.model_id
            WHERE p.status <> 'VOID' AND v.violation_type = 'DAMAGE_LOSS' AND $joinedIssued
            GROUP BY m.category ORDER BY fines DESC, m.category", $issuedParams)->fetchAll(PDO::FETCH_KEY_PAIR);
        // 5. Cases, fines, collected and outstanding amounts by month.
        $months = query("SELECT DATE_FORMAT(issued_at, '%Y-%m') AS month, COUNT(*) AS cases, SUM(fine_amount) AS fines,
            SUM(paid_amount) AS collected, SUM(fine_amount - paid_amount) AS outstanding FROM penalties
            WHERE status <> 'VOID' AND $issued GROUP BY month ORDER BY month", $issuedParams)->fetchAll();
        $period = match (true) {
            $from !== '' && $to !== '' => date_label($from, 'd M Y') . ' to ' . date_label($to, 'd M Y'),
            $from !== '' => 'From ' . date_label($from, 'd M Y'),
            $to !== '' => 'Up to ' . date_label($to, 'd M Y'),
            default => 'All records',
        };
        $received = (float) $report['fines'] - (float) $report['balance'];
        $moneyText = fn ($value): string => money($value);
        ?>
        <section class="mb-4 pb-2">
            <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3"><div class="col-lg-8"><h2 class="fw-semibold mb-1">Penalty collection statistics</h2><p class="text-body-secondary mb-0">Reporting period: <strong><?= e($period) ?></strong>. Void penalties are excluded from fines and balances.</p></div>
                <?php if (!$student && $user['role'] !== 'SYSTEM_ADMIN'): ?><a class="text-link fw-semibold" href="<?= e(page_url('dashboard')) ?>">Enforcement overview on the dashboard</a><?php endif ?></div>
            <form method="get" action="index.php" class="card card-body mb-3 report-period mw-100" id="report-period">
                <input type="hidden" name="page" value="penalties"><?php if ($penaltyStaff): ?><input type="hidden" name="view" value="reports"><?php endif ?>
                <div class="row g-3 align-items-end">
                    <div class="col-12 col-xl"><label class="form-label" for="report-preset">Reporting period</label><select class="form-select" id="report-preset" data-period-from="report-from" data-period-to="report-to">
                        <?php foreach ([['All records', '', ''], ['This month', date('Y-m-01'), date('Y-m-d')], ['Last 3 months', date('Y-m-01', strtotime('first day of -2 month')), date('Y-m-d')], ['This year', date('Y-01-01'), date('Y-m-d')]] as [$name, $start, $end]): ?>
                            <option value="<?= e($start . '|' . $end) ?>"<?= $from === $start && $to === $end ? ' selected' : '' ?>><?= e($name) ?></option>
                        <?php endforeach ?>
                        <option value="custom" disabled<?= in_array([$from, $to], [['', ''], [date('Y-m-01'), date('Y-m-d')], [date('Y-m-01', strtotime('first day of -2 month')), date('Y-m-d')], [date('Y-01-01'), date('Y-m-d')]], true) ? '' : ' selected' ?>>Custom dates</option></select></div>
                    <div class="col-6 col-md-4 col-xl"><label class="form-label" for="report-from">From <span class="optional">(optional)</span></label><input class="form-control" type="date" id="report-from" name="from" value="<?= e($from) ?>"></div>
                    <div class="col-6 col-md-4 col-xl"><label class="form-label" for="report-to">To <span class="optional">(optional)</span></label><input class="form-control" type="date" id="report-to" name="to" value="<?= e($to) ?>" data-not-before="report-from"></div>
                    <div class="col-md-4 col-xl-auto d-flex flex-wrap gap-3 align-items-center"><button type="submit" class="btn btn-primary text-nowrap">Apply Filter</button>
                        <?php if ($from !== '' || $to !== ''): ?><a class="text-link fw-semibold text-nowrap" href="<?= e(page_url('penalties', $penaltyStaff ? ['view' => 'reports'] : [])) ?>">Show all records</a><?php endif ?></div>
                </div>
            </form>
            <?php if ($rangeError): ?><p class="alert alert-danger" role="alert"><?= icon('alert', 18) ?><span><?= e($rangeError) ?></span></p><?php endif ?>
            <?php $figures([
        ['Issued fines', money($report['fines']), $report['cases'] . ((int) $report['cases'] === 1 ? ' case' : ' cases') . ' issued in this period', 'shield', 'gold'],
        ['Collection rate', (float) $report['fines'] > 0 ? round($received / (float) $report['fines'] * 100) . '%' : 'No fines', money($received) . ' of these fines collected', 'check', 'teal'],
        ['Payments received', money($payments['received']), (float) $payments['voided'] > 0
            ? 'By payment date; includes ' . money($payments['voided']) . ' on penalties voided later' : 'By payment date, including penalties voided later', 'chart', 'teal'],
        ['Outstanding balance', money($report['balance']), $report['unpaid'] . ((int) $report['unpaid'] === 1 ? ' unpaid penalty' : ' unpaid penalties'), 'list', 'blue'],
    ]); ?>
            <div class="report-grid penalty-reports mb-3">
                <?php report_chart('Incidents by violation type', 'Incidents that occurred in this period (violations table, COUNT).', array_combine(array_map('label', array_keys($byType)), $byType), 'Incidents', 'No incidents occurred in this period.', null, 'bar'); ?>
                <?php report_chart('Issued fines by violation type', 'Non-void fines (penalties joined with violations, SUM).', array_combine(array_map('label', array_keys($finesByType)), $finesByType), 'Fines', 'No fines were issued in this period.', $moneyText, 'bar'); ?>
                <?php report_chart('Damage and loss fines by equipment category', 'Penalties joined with violations, borrowed items, equipment units and models (SUM).', $damageByCategory, 'Fines', 'No damage or loss fines were issued in this period.', $moneyText, 'bar'); ?>
                <section class="card panel-padding month-chart">
                    <h3 class="fw-semibold mb-0">Collected and outstanding by month</h3>
                    <p class="small text-body-secondary mb-3">Non-void fines by the month they were issued (penalties table, SUM).</p>
                    <?php if (!$months): ?>
                        <?php empty_state('No fines were issued in this period.'); ?>
                    <?php else: $highest = max(1, ...array_map('floatval', array_column($months, 'fines'))); ?>
                        <ul class="list-unstyled d-flex flex-wrap gap-3 small mb-3" aria-label="Legend">
                            <li class="d-flex align-items-center gap-2"><span class="legend-key key-collected"></span>Collected</li>
                            <li class="d-flex align-items-center gap-2"><span class="legend-key key-outstanding"></span>Outstanding</li>
                        </ul>
                        <?php foreach (array_reverse(array_slice($months, -6)) as $row):
                            $name = date_label($row['month'] . '-01', 'M Y');
                            $collectedWidth = round((float) $row['collected'] / $highest * 100, 2);
                            $outstandingWidth = round((float) $row['outstanding'] / $highest * 100, 2);
                            $summary = $name . ': ' . money($row['collected']) . ' collected, ' . money($row['outstanding']) . ' outstanding'; ?>
                            <div class="d-flex align-items-center gap-3 py-1 month-row">
                                <span class="small month-name"><?= e($name) ?></span>
                                <svg class="flex-grow-1" height="18" role="img" aria-label="<?= e($summary) ?>"><title><?= e($summary) ?></title>
                                    <?php if ($collectedWidth > 0): ?><rect class="bar-collected" width="<?= e($collectedWidth) ?>%" height="18" rx="3"/><?php endif ?>
                                    <?php if ($outstandingWidth > 0): ?><rect class="bar-outstanding" x="<?= e($collectedWidth) ?>%" width="<?= e($outstandingWidth) ?>%" height="18" rx="3"/><?php endif ?>
                                </svg>
                                <strong class="small text-end month-total"><?= e(money($row['fines'])) ?></strong>
                            </div>
                        <?php endforeach ?>
                    <?php endif ?>
                </section>
            </div>
            <div class="card">
                <div class="card-header"><h3 class="h6 mb-0">Fines issued by month</h3>
                    <p class="small text-body-secondary mb-0">Each month shows the fines issued in it, and how much of them is collected or outstanding.</p></div>
                <?php if (!$months): ?>
                    <?php empty_state('No fines were issued in this period.'); ?>
                <?php else: ?>
                    <div class="table-responsive table-wrap"><table class="table table-hover align-middle month-table">
                        <caption class="visually-hidden">Fines issued, collected and outstanding by month</caption>
                        <thead><tr><th scope="col">Month</th><th scope="col">Cases</th><th scope="col">Fines issued</th><th scope="col">Collected</th><th scope="col">Outstanding</th></tr></thead>
                        <tbody><?php foreach (array_reverse($months) as $row): ?>
                            <tr><td><strong><?= e(date_label($row['month'] . '-01', 'M Y')) ?></strong></td><td><?= e($row['cases']) ?></td><td><?= e(money($row['fines'])) ?></td>
                                <td><?= e(money($row['collected'])) ?></td><td><?= e(money($row['outstanding'])) ?></td></tr>
                        <?php endforeach ?></tbody>
                    </table></div>
                <?php endif ?>
            </div>
        </section>
    <?php endif ?>
<?php endif ?>
<script defer src="assets/penalties.js"></script>
