<?php
require_once __DIR__ . '/borrowing_tabs.php';

// Module 3 borrowing records (FR302-FR306). Students see only their own requests; technical staff use this page as
// the borrowing desk: find a record by its reference (typed, or opened from the student's QR code), check it out,
// and inspect returns. Every action posts to app/modules/borrowing.php, which re-checks the rules.
$staff = $user['role'] === 'TECHNICAL_STAFF';
$ref = strtoupper(input('reference', $_GET));
$filters = borrowing_filters($_GET);
$referenceError = '';
if ($ref !== '' && !preg_match('/\A[A-Z0-9-]{1,64}\z/', $ref)) {
    $referenceError = 'A borrowing reference uses only letters, numbers and hyphens, for example BR-DEMO-1101.';
    $rows = [];
} else {
    $rows = borrowing_rows($user, $ref === '' ? $filters : [], $ref);
}
if ($ref !== '' && !$rows && !$staff) {
    // The same answer whether the record is missing or belongs to someone else, so references cannot be probed.
    throw new HttpError('This borrowing request could not be found.', 404);
}
if ($ref !== '' && !$rows) {
    http_response_code(404);
}
$requests = [];
foreach ($rows as $row) {
    $requests[$row['borrowing_id']][] = $row;
}
$shownLimit = 50;
$totalRequests = count($requests);
$requests = array_slice($requests, 0, $shownLimit, true);
$now = date('Y-m-d H:i:s');
$filtering = $ref === '' && ($filters['q'] !== '' || $filters['status'] !== '' || $filters['from'] !== '' || $filters['to'] !== '');
$statusNames = ['CONFIRMED' => 'Confirmed, awaiting pickup', 'ACTIVE' => 'Active, on loan', 'OVERDUE' => 'Overdue items',
    'CLOSED' => 'Closed', 'CANCELLED' => 'Cancelled'];
$eventNames = ['CREATE_REQUEST' => 'Request submitted', 'UPDATE_PURPOSE' => 'Purpose edited by the student',
    'CORRECT_REQUEST' => 'Pickup time corrected by staff', 'CHECKOUT' => 'Equipment collected',
    'RETURN_INSPECTION' => 'Return inspected', 'CANCEL_REQUEST' => 'Request cancelled'];
$local = fn (?string $date): string => $date ? date('Y-m-d\TH:i', strtotime($date)) : '';

module1_heading($staff ? 'Borrowing desk' : 'My borrowing requests',
    $staff ? 'Find a borrowing record by its reference or QR code to record collection and returns, or search all records.'
        : 'Track each request from submission to return. Open a reference to show its QR code at the borrowing desk.',
    $staff ? page_url('inventory') : null, $staff ? 'Equipment inventory' : null);
if (!$staff) borrowing_tabs($page);
module1_alerts($error, $message);
?>

<?php if ($staff): ?>
    <form method="get" action="index.php" class="card mb-3" role="search" aria-labelledby="lookup-heading">
        <div class="card-body">
            <input type="hidden" name="page" value="loans">
            <h2 class="card-title h6 mb-1" id="lookup-heading">Find a borrowing record</h2>
            <p class="card-text mb-3">Type the reference shown under the student's QR code. Scanning the code with a phone opens the same record.</p>
            <div class="row g-2 align-items-end">
                <div class="col-sm-8 col-lg-6">
                    <label class="form-label" for="reference">Borrowing reference</label>
                    <input class="form-control ref" id="reference" name="reference" value="<?= e($ref) ?>" placeholder="e.g. BR-DEMO-1101"
                        maxlength="64" pattern="[A-Za-z0-9\-]{1,64}" autocomplete="off" spellcheck="false" required>
                </div>
                <div class="col-sm-4 col-lg-auto"><button type="submit" class="btn btn-primary w-100">Find record</button></div>
            </div>
        </div>
    </form>
<?php endif ?>

<?php if ($ref !== ''): ?>
    <a class="back-link align-self-start fw-semibold" href="<?= e(page_url('loans')) ?>"><?= icon('chevron', 16) ?> <?= $staff ? 'All borrowing records' : 'All my requests' ?></a>
    <?php if ($referenceError): ?>
        <div class="alert alert-danger" role="alert"><?= icon('alert', 18) ?><span><?= e($referenceError) ?></span></div>
    <?php elseif (!$rows): ?>
        <div class="alert alert-warning" role="alert"><?= icon('alert', 18) ?><span>No borrowing record has the reference
            <span class="ref"><?= e($ref) ?></span>. Check the code with the student, or search the records below.</span></div>
    <?php endif ?>
<?php else: ?>
    <form method="get" action="index.php" class="card mb-3" role="search" aria-labelledby="history-heading" id="history-filters">
        <div class="card-body">
            <input type="hidden" name="page" value="loans">
            <h2 class="card-title h6 mb-3" id="history-heading"><?= $staff ? 'Search borrowing records' : 'Search your borrowing history' ?></h2>
            <div class="row g-3 align-items-end">
                <div class="col-md-6 col-xl-4">
                    <label class="form-label" for="q">Keyword</label>
                    <input class="form-control" type="search" id="q" name="q" value="<?= e($filters['q']) ?>" maxlength="100"
                        placeholder="<?= $staff ? 'Reference, student name or ID, equipment' : 'Reference, equipment, asset tag or purpose' ?>">
                </div>
                <div class="col-md-6 col-xl-3">
                    <label class="form-label" for="status">Status</label>
                    <select class="form-select" id="status" name="status">
                        <option value="">All statuses</option>
                        <?php foreach ($statusNames as $value => $name): ?>
                            <option value="<?= e($value) ?>" <?= $filters['status'] === $value ? 'selected' : '' ?>><?= e($name) ?></option>
                        <?php endforeach ?>
                    </select>
                </div>
                <div class="col-6 col-md-3 col-xl-2">
                    <label class="form-label" for="from">Borrowing from</label>
                    <input class="form-control" type="date" id="from" name="from" value="<?= e($filters['from']) ?>">
                </div>
                <div class="col-6 col-md-3 col-xl-2">
                    <label class="form-label" for="to">To</label>
                    <input class="form-control" type="date" id="to" name="to" value="<?= e($filters['to']) ?>" data-after="from"
                        data-after-message="The end date must be on or after the start date.">
                </div>
                <div class="col-md-6 col-xl-1 d-flex gap-2">
                    <button type="submit" class="btn btn-outline-primary flex-fill">Search</button>
                </div>
            </div>
            <?php if ($filtering): ?><p class="form-text"><a class="fw-semibold" href="<?= e(page_url('loans')) ?>">Clear search</a></p><?php endif ?>
        </div>
    </form>
    <?php if ($filters['error']): ?><div class="alert alert-danger" role="alert"><?= icon('alert', 18) ?><span><?= e($filters['error']) ?></span></div><?php endif ?>
    <p class="text-body-secondary mb-3" role="status"><?= e($totalRequests . ' ' . ($totalRequests === 1 ? 'request' : 'requests')
            . ($filtering ? ' match your search' : ($staff ? ' on record' : ' in your history'))
            . ($totalRequests > $shownLimit ? '; showing the latest ' . $shownLimit . '. Narrow the search to see others.' : '.')) ?></p>
    <?php if (!$requests): ?>
        <div class="card"><?php borrowing_empty($filtering ? 'No borrowing requests match your search. Try another keyword, status or date.'
            : ($staff ? 'No borrowing requests have been made yet.' : 'You have not requested any equipment yet.')); ?></div>
    <?php endif ?>
<?php endif ?>

<?php foreach ($requests as $id => $items): $request = $items[0]; $detail = $ref !== ''; ?>
    <?php
    $overdueItems = array_filter($items, fn (array $item): bool => $item['pickup_at'] && !$item['return_condition'] && $item['expected_return_at'] < $now);
    $openItems = array_filter($items, fn (array $item): bool => $item['pickup_at'] && !$item['return_condition']);
    $unserviceable = $request['status'] === 'CONFIRMED'
        ? array_filter($items, fn (array $item): bool => $item['service_status'] !== 'SERVICEABLE' || $item['approval_status'] !== 'APPROVED') : [];
    $history = $detail || $request['status'] === 'CANCELLED' ? borrowing_history((int) $id) : [];
    $recordUrl = page_url('loans', ['reference' => $request['qr_reference']]);
    $missed = $request['status'] === 'CONFIRMED' && $request['requested_start_at'] <= $now;
    $revision = $detail ? array_values(array_filter($history, fn (array $event): bool => $event['action'] === 'CHECKOUT' && str_contains($event['description'], 'revised from'))) : [];
    ?>
    <article class="card mb-3" aria-labelledby="record-<?= e($id) ?>">
        <div class="card-header bg-white border-0 pt-3 d-flex flex-wrap justify-content-between align-items-start gap-2">
            <div class="text-break">
                <h2 class="card-title mb-1" id="record-<?= e($id) ?>">
                    <?php if ($detail): ?><span class="ref"><?= e($request['qr_reference']) ?></span>
                    <?php else: ?><a class="ref fw-semibold" href="<?= e(page_url('loans', ['reference' => $request['qr_reference']])) ?>"><?= e($request['qr_reference']) ?></a><?php endif ?>
                </h2>
                <p class="text-body-secondary small">
                    <?php if ($staff): ?><strong class="text-body"><?= e($request['full_name']) ?></strong> (<?= e($request['university_id']) ?>) · <?php endif ?>
                    Requested <?= e(date_label($request['created_at'])) ?>
                </p>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <?= badge($request['status']) ?>
                <?php if ($overdueItems): ?><?= badge('OVERDUE', count($overdueItems) . ' overdue') ?><?php endif ?>
            </div>
        </div>
        <div class="card-body">
            <div class="row g-4">
                <div class="<?= $detail && !$staff && $request['status'] !== 'CANCELLED' ? 'col-lg-8' : 'col-12' ?>">
                    <?php
                    $facts = [
                        'Purpose' => e($request['purpose']),
                        $request['status'] === 'CONFIRMED' ? 'Requested period' : 'Borrowing period' => e(date_label($request['requested_start_at']) . ' to ' . date_label($request['requested_end_at'])),
                        'Units' => e(count($items)),
                    ];
                    if ($request['cancelled_at']) {
                        $cancellation = array_filter($history, fn (array $event): bool => $event['action'] === 'CANCEL_REQUEST');
                        $facts['Cancelled'] = e(date_label($request['cancelled_at'])) . ($cancellation
                            ? '<small class="d-block fw-normal text-body-secondary">' . e(end($cancellation)['description']) . '</small>' : '');
                    }
                    module1_details($facts);
                    ?>
                    <?php if ($revision && !$staff): ?>
                        <div class="alert alert-info mt-3 mb-0" role="status"><?= icon('calendar', 18) ?><span>Your return deadline was revised at collection,
                            with your agreement at the desk, to <strong><?= e(date_label($request['requested_end_at'])) ?></strong>.</span></div>
                    <?php endif ?>
                    <?php foreach ($unserviceable as $item): ?>
                        <div class="alert alert-warning mt-3 mb-0" role="status"><?= icon('alert', 18) ?><span><span class="ref"><?= e($item['asset_tag']) ?></span>
                            is now <?= e(strtolower(label($item['service_status'] !== 'SERVICEABLE' ? $item['service_status'] : $item['approval_status']))) ?>,
                            so it cannot be collected. <?= $staff ? 'Ask the student to cancel and request another unit.' : 'Cancel this request and request another unit.' ?></span></div>
                    <?php endforeach ?>
                </div>
                <?php if ($detail && !$staff && $request['status'] !== 'CANCELLED'): ?>
                    <div class="col-lg-4 d-flex justify-content-center">
                        <?php // qr.js draws the code and looks for "qr-card". ?>
                        <figure class="qr-card d-flex flex-column align-items-center gap-3 text-center">
                            <canvas class="img-fluid border rounded" data-qr="<?= e(page_url('loans', ['reference' => $request['qr_reference']])) ?>" hidden
                                role="img" aria-label="<?= e('QR code for ' . $request['qr_reference']) ?>"></canvas>
                            <figcaption class="figure-caption"><strong class="d-block fs-5 text-body font-monospace text-break"><?= e($request['qr_reference']) ?></strong>
                                <span><?= $request['status'] === 'CONFIRMED' ? 'Show this at the borrowing desk to collect your equipment.' : 'Borrowing record QR reference' ?></span></figcaption>
                            <button type="button" class="btn btn-outline-primary btn-sm" data-qr-download="<?= e($request['qr_reference']) ?>" hidden>Download QR code</button>
                        </figure>
                        <script type="module" src="assets/qr.js"></script>
                    </div>
                <?php endif ?>
            </div>
        </div>
        <div class="table-responsive table-wrap border-top">
            <table class="table table-hover align-middle">
                <caption class="visually-hidden">Equipment units in <?= e($request['qr_reference']) ?></caption>
                <thead><tr><th scope="col">Unit</th><th scope="col">Picked up</th><th scope="col">Return by</th><th scope="col">Returned</th><th scope="col">Condition</th></tr></thead>
                <tbody>
                <?php foreach ($items as $item): $deadline = $item['expected_return_at'] ?: $request['requested_end_at']; ?>
                    <tr>
                        <td><strong><?= e($item['model_name']) ?></strong><small class="ref"><?= e($item['asset_tag']) ?></small></td>
                        <td><?= e(date_label($item['pickup_at'])) ?></td>
                        <td><?= e(date_label($deadline)) ?>
                            <?php if ($item['pickup_at'] && !$item['return_condition']): ?>
                                <small data-deadline="<?= e(date('c', strtotime($deadline))) ?>" class="<?= $deadline < $now ? 'text-danger' : '' ?>">
                                    <?= $deadline < $now ? 'Overdue' : 'On loan' ?></small>
                            <?php endif ?>
                        </td>
                        <td><?= $item['return_condition'] === 'MISSING' ? 'Not returned' : e(date_label($item['returned_at'])) ?></td>
                        <td><?= $item['return_condition'] ? badge($item['return_condition'] === 'GOOD' ? 'COMPLETED' : ($item['return_condition'] === 'MISSING' ? 'MISSING' : 'WARNING'), label($item['return_condition'])) : '—' ?>
                            <?php if ($item['inspection_note']): ?><small><?= e($item['inspection_note']) ?></small><?php endif ?></td>
                    </tr>
                <?php endforeach ?>
                </tbody>
            </table>
        </div>

        <?php if (!$detail): ?>
            <div class="card-footer bg-transparent">
                <a class="btn btn-outline-primary btn-sm" href="<?= e(page_url('loans', ['reference' => $request['qr_reference']])) ?>">
                    <?= $staff && in_array($request['status'], ['CONFIRMED', 'ACTIVE'], true) ? 'Open at the desk' : 'Open record' ?><?= icon('chevron', 16) ?></a>
            </div>
        <?php elseif ($staff && $request['status'] === 'CONFIRMED'): ?>
            <div class="card-footer py-3 d-grid gap-3 staff-actions">
                <form method="post" action="<?= e($recordUrl) ?>" class="desk-form border rounded bg-white p-3" data-checkout data-once
                    data-confirm="Record that the student has collected these units? The return deadline cannot be changed afterwards."
                    data-confirm-title="Collect equipment" data-confirm-action="Collect">
                    <?php csrf_field() ?><input type="hidden" name="action" value="checkout">
                    <input type="hidden" name="reference" value="<?= e($request['qr_reference']) ?>">
                    <h3 class="h6">Collect equipment</h3>
                    <fieldset class="mb-3">
                        <legend class="form-label fw-semibold text-body d-flex align-items-center gap-2"><?= step_number(1) ?> Check the student card and each unit</legend>
                        <div class="form-check mb-2">
                            <input class="form-check-input" type="checkbox" id="identity-<?= e($id) ?>" name="identity_checked" value="1">
                            <label class="form-check-label" for="identity-<?= e($id) ?>">The student card matches <strong><?= e($request['full_name']) ?></strong>
                                (<?= e($request['university_id']) ?>)</label>
                        </div>
                        <?php foreach ($items as $item): ?>
                            <div class="form-check mb-2">
                                <input class="form-check-input verify-unit" type="checkbox" id="verify-<?= e($item['borrowing_item_id']) ?>"
                                    name="verified_items[]" value="<?= e($item['borrowing_item_id']) ?>">
                                <label class="form-check-label" for="verify-<?= e($item['borrowing_item_id']) ?>"><?= e($item['model_name']) ?>:
                                    the asset tag reads <span class="ref"><?= e($item['asset_tag']) ?></span> and the unit is complete</label>
                            </div>
                        <?php endforeach ?>
                        <div class="d-flex flex-wrap align-items-center gap-3 mt-1">
                            <button type="button" class="btn btn-outline-primary btn-sm" data-verify-all><?= icon('check', 16) ?> Mark all units verified</button>
                            <span class="form-text mt-0 verify-progress" aria-live="polite"></span>
                        </div>
                    </fieldset>
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label" for="deadline-<?= e($id) ?>"><?= step_number(2) ?> Confirm the return deadline</label>
                            <input class="form-control" type="datetime-local" id="deadline-<?= e($id) ?>" name="expected_return" required
                                value="<?= e($local($request['requested_end_at'])) ?>" data-requested="<?= e($local($request['requested_end_at'])) ?>" data-min-now>
                            <p class="form-text">Requested by the student: <?= e(date_label($request['requested_end_at'])) ?>.</p>
                        </div>
                    </div>
                    <div class="form-check mb-3 deadline-agreement">
                        <input class="form-check-input" type="checkbox" id="agreed-<?= e($id) ?>" name="deadline_agreed" value="1">
                        <label class="form-check-label" for="agreed-<?= e($id) ?>">The student agreed in person to the revised deadline. It is recorded in the
                            history the student can see. Only needed if you changed the deadline.</label>
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-3">
                        <button type="submit" class="btn btn-primary">Collect</button>
                        <span class="form-text mt-0" data-ready-hint aria-live="polite"></span>
                    </div>
                </form>
                <details class="desk-form">
                    <summary class="btn btn-outline-primary"><?= icon('clock', 17) ?><span>Change the pickup time</span><?= icon('down', 17) ?></summary>
                    <form method="post" action="<?= e($recordUrl) ?>" class="card card-body mt-3" data-once>
                        <?php csrf_field() ?><input type="hidden" name="action" value="update_request">
                        <input type="hidden" name="reference" value="<?= e($request['qr_reference']) ?>">
                        <div class="row g-3 align-items-end">
                            <div class="col-md-6"><label class="form-label" for="start-<?= e($id) ?>">Requested pickup</label>
                                <input class="form-control" type="datetime-local" id="start-<?= e($id) ?>" name="start" required value="<?= e($local($request['requested_start_at'])) ?>"></div>
                            <div class="col-md-auto d-grid"><button type="submit" class="btn btn-outline-primary">Save correction</button></div>
                        </div>
                        <p class="form-text">The purpose stays the student's own. Corrections are recorded in the record's history.</p>
                    </form>
                </details>
                <?php if ($missed): ?>
                    <form method="post" action="<?= e($recordUrl) ?>" class="desk-form border rounded bg-white p-3 d-flex flex-wrap align-items-center justify-content-between gap-2" data-once
                        data-confirm="Cancel this request because the student did not collect the equipment? The units are released for other students and the record is kept."
                        data-confirm-title="Cancel borrowing request" data-confirm-action="Cancel request" data-confirm-back="Keep request" data-confirm-danger>
                        <?php csrf_field() ?><input type="hidden" name="action" value="cancel_missed">
                        <input type="hidden" name="reference" value="<?= e($request['qr_reference']) ?>">
                        <span class="text-body-secondary small">The pickup time has passed. If the student did not come, cancel the request to free the equipment.</span>
                        <button type="submit" class="btn btn-outline-danger">Cancel request</button>
                    </form>
                <?php endif ?>
            </div>
        <?php elseif ($staff && $request['status'] === 'ACTIVE' && $openItems): ?>
            <div class="card-footer py-3 d-grid gap-3 staff-actions">
                <form method="post" action="<?= e($recordUrl) ?>" class="desk-form border rounded bg-white p-3" data-inspection data-once
                    data-confirm="Save the inspection for the selected items? Damaged or missing items are taken out of service and sent to penalty review."
                    data-confirm-title="Save return inspection" data-confirm-action="Save inspection">
                    <?php csrf_field() ?><input type="hidden" name="action" value="inspect_returns">
                    <input type="hidden" name="reference" value="<?= e($request['qr_reference']) ?>">
                    <h3 class="h6">Return and inspect equipment</h3>
                    <ol class="list-group list-group-flush mt-2 mb-3">
                        <?php foreach (['Tick each item being handed back, or found missing. Items you leave unticked stay on loan.',
                            'Choose its condition. Damage or a missing item needs a note.', 'Save the inspection.'] as $index => $step): ?>
                            <li class="list-group-item d-flex gap-2 border-0 px-0 py-1 small text-body-secondary"><?= step_number($index + 1) ?><span><?= e($step) ?></span></li>
                        <?php endforeach ?>
                    </ol>
                    <div class="table-responsive table-wrap mb-3">
                        <table class="table align-middle inspection-table">
                            <caption class="visually-hidden">Items awaiting return inspection</caption>
                            <thead><tr>
                                <th scope="col"><label class="d-inline-flex align-items-center gap-2 fw-semibold text-nowrap"><input class="form-check-input" type="checkbox" data-select-all><span>All</span></label></th>
                                <th scope="col">Unit</th><th scope="col">Condition</th><th scope="col">Inspection note</th>
                            </tr></thead>
                            <tbody>
                            <?php foreach ($openItems as $item): $itemId = (int) $item['borrowing_item_id']; ?>
                                <tr data-inspection-row>
                                    <td><label class="d-inline-flex align-items-center gap-2 fw-semibold text-nowrap"><input class="form-check-input inspect-select" type="checkbox" id="pick-<?= e($itemId) ?>" name="items[<?= e($itemId) ?>][selected]" value="1"
                                        aria-label="<?= e('Returning ' . $item['model_name'] . ', ' . $item['asset_tag']) ?>"><span aria-hidden="true">Returning</span></label></td>
                                    <td><label class="text-body" for="pick-<?= e($itemId) ?>"><strong><?= e($item['model_name']) ?></strong></label><small class="ref"><?= e($item['asset_tag']) ?></small>
                                        <?php if ($item['expected_return_at'] < $now): ?><small class="text-danger">Late: due <?= e(date_label($item['expected_return_at'])) ?></small><?php endif ?></td>
                                    <td><select class="form-select form-select-sm" name="items[<?= e($itemId) ?>][condition]" aria-label="<?= e('Condition of ' . $item['asset_tag']) ?>">
                                            <option value="GOOD">Good</option><option value="MINOR_DAMAGE">Minor damage</option>
                                            <option value="SEVERE_DAMAGE">Severe damage</option><option value="MISSING">Missing</option></select>
                                        <small class="condition-hint" aria-live="polite"></small></td>
                                    <td><input class="form-control form-control-sm px-2" type="text" name="items[<?= e($itemId) ?>][note]" maxlength="1000"
                                        aria-label="<?= e('Inspection note for ' . $item['asset_tag']) ?>" placeholder="Optional note"></td>
                                </tr>
                            <?php endforeach ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-3">
                        <button type="submit" class="btn btn-primary">Save inspection</button>
                        <span class="form-text mt-0" data-ready-hint aria-live="polite"></span>
                    </div>
                </form>
            </div>
        <?php elseif (!$staff && $request['status'] === 'CONFIRMED'): ?>
            <div class="card-footer py-3 d-grid gap-3 staff-actions">
                <details class="desk-form">
                    <summary class="btn btn-outline-primary"><?= icon('list', 17) ?><span>Edit purpose</span><?= icon('down', 17) ?></summary>
                    <form method="post" action="<?= e(page_url('loans', ['reference' => $request['qr_reference']])) ?>" class="card card-body mt-3" data-once>
                        <?php csrf_field() ?><input type="hidden" name="action" value="update_purpose">
                        <input type="hidden" name="borrowing_id" value="<?= e($id) ?>">
                        <label class="form-label" for="purpose-<?= e($id) ?>">Purpose</label>
                        <textarea class="form-control mb-3" id="purpose-<?= e($id) ?>" name="purpose" rows="2" maxlength="500" required><?= e($request['purpose']) ?></textarea>
                        <button type="submit" class="btn btn-outline-primary align-self-start">Save purpose</button>
                    </form>
                </details>
                <form method="post" action="<?= e(page_url('loans')) ?>" class="desk-form border rounded bg-white p-3 d-flex flex-wrap align-items-center justify-content-between gap-2" data-once
                    data-confirm="Cancel this request? The units are released for other students. The record stays in your history."
                    data-confirm-title="Cancel borrowing request" data-confirm-action="Cancel request" data-confirm-back="Keep request" data-confirm-danger>
                    <?php csrf_field() ?><input type="hidden" name="action" value="cancel"><input type="hidden" name="borrowing_id" value="<?= e($id) ?>">
                    <span class="text-body-secondary small">Plans changed? You can cancel until the equipment is collected.</span>
                    <button type="submit" class="btn btn-outline-danger">Cancel request</button>
                </form>
            </div>
        <?php elseif (!$staff && $request['status'] === 'CANCELLED'): ?>
            <div class="card-footer py-3 d-grid gap-3 staff-actions">
                <form method="post" action="<?= e(page_url('loans')) ?>" class="desk-form border rounded bg-white p-3 d-flex flex-wrap align-items-center justify-content-between gap-2" data-once
                    data-confirm="Permanently delete this cancelled request and its item records? This cannot be undone. The deletion itself stays in the audit log."
                    data-confirm-title="Delete cancelled request" data-confirm-action="Delete permanently" data-confirm-danger>
                    <?php csrf_field() ?><input type="hidden" name="action" value="delete_cancelled"><input type="hidden" name="borrowing_id" value="<?= e($id) ?>">
                    <span class="text-body-secondary small">Cancelled requests that were never collected can be removed from your list.</span>
                    <button type="submit" class="btn btn-outline-danger">Delete permanently</button>
                </form>
            </div>
        <?php endif ?>

        <?php if ($detail): ?>
            <div class="card-body border-top">
                <h3 class="h6 mb-3">Record history</h3>
                <ol class="list-group list-group-numbered history-list">
                    <?php if (!array_filter($history, fn (array $event): bool => $event['action'] === 'CREATE_REQUEST')): ?>
                        <li class="list-group-item"><strong>Request submitted</strong><small class="d-block text-body-secondary"><?= e(date_label($request['created_at'])) ?></small></li>
                    <?php endif ?>
                    <?php foreach ($history as $event): ?>
                        <li class="list-group-item">
                            <strong><?= e($eventNames[$event['action']] ?? label($event['action'])) ?></strong>
                            <small class="d-block text-body-secondary"><?= e(date_label($event['created_at'])) ?>
                                <?= $event['full_name'] ? ' · ' . e($event['full_name']) . ' (' . e(ROLES[$event['role']] ?? '') . ')' : '' ?></small>
                            <span class="d-block small"><?= e($event['description']) ?></span>
                        </li>
                    <?php endforeach ?>
                </ol>
            </div>
        <?php endif ?>
    </article>
<?php endforeach ?>
<script defer src="assets/borrowing.js"></script>
