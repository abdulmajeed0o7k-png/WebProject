<?php
$staff = $user['role'] === 'TECHNICAL_STAFF';
$slot = null;
$filterError = '';
try {
    $slot = resource_interval($_GET, true);
} catch (FormError $issue) {
    $filterError = $issue->getMessage();
}
$catalogue = equipment_rows($_GET, $slot, $staff);
$reference = input('reference', $_GET);
$clearance = $staff ? '' : (latest_clearance((int) $user['user_id'])['status'] ?? '');
if ($reference !== '') {
    if (!$catalogue) {
        throw new HttpError('This equipment reference could not be found.', 404);
    }
}
$canRequest = !$staff && $clearance === 'APPROVED' && $slot && $catalogue && !$reference;
if ($reference) {
    $slot = null; // The reference lookup ignores dates, so its availability means "now".
}

// Presentation only. The student query above returns just the units that can be requested. To show
// unavailable units for reference, the same query is read in its staff form and limited to approved units
// in an active laboratory; its per-unit "available" flag applies the identical rules. The request itself
// is still validated by create_borrowing(), so nothing shown here can bypass the backend checks.
$units = $catalogue;
$restricted = false;
if (!$staff && !$reference) {
    $units = array_values(array_filter(equipment_rows($_GET, $slot, true), fn (array $unit): bool =>
        $unit['approval_status'] === 'APPROVED' && $unit['lab_status'] === 'ACTIVE' && $unit['service_status'] !== 'ARCHIVED'));
    $restricted = $slot && has_restriction((int) $user['user_id'], 'borrowing', $slot);
}
$canSelect = !$staff && !$reference && $clearance === 'APPROVED' && !$restricted && !$filterError;
$posted = array_map('strval', is_array($_POST['equipment_ids'] ?? null) ? $_POST['equipment_ids'] : []);

// Works out what a card says about a unit, using only values already loaded for it.
// Red, as badge() colours the MISSING status; the text is what users read.
$unavailable = badge('MISSING', 'Unavailable');
$describe = function (array $unit) use ($staff, $slot, $canSelect, $unavailable): array {
    if ($staff) {
        return ['selectable' => false, 'badge' => $unit['approval_status'] !== 'APPROVED'
            ? badge($unit['approval_status'], 'Approval ' . strtolower(label($unit['approval_status'])))
            : badge($unit['service_status']), 'reason' => '', 'state' => 'staff'];
    }
    if ($unit['service_status'] !== 'SERVICEABLE') {
        $reason = match ($unit['service_status']) {
            'MAINTENANCE' => 'Under maintenance, so it cannot be borrowed at the moment.',
            'MISSING' => 'Reported missing from the laboratory.',
            default => 'Not in service for borrowing.',
        };
        return ['selectable' => false, 'badge' => $unavailable, 'reason' => $reason, 'state' => 'unavailable'];
    }
    if ($slot && !$unit['available']) {
        return ['selectable' => false, 'badge' => $unavailable,
            'reason' => 'Already reserved or on loan during your selected dates.', 'state' => 'unavailable'];
    }
    if ($slot) {
        return ['selectable' => $canSelect, 'badge' => badge('AVAILABLE', 'Available'),
            'reason' => 'Free for your selected dates.', 'state' => 'available'];
    }
    return $unit['available']
        ? ['selectable' => $canSelect, 'badge' => badge('AVAILABLE', 'Available now'),
            'reason' => 'Choose your dates to confirm.', 'state' => 'available']
        : ['selectable' => $canSelect, 'badge' => badge('MAINTENANCE', 'On loan now'),
            'reason' => 'May be free later. Choose your dates to check.', 'state' => 'on-loan'];
};
$rows = [];
foreach ($units as $unit) {
    $rows[] = ['unit' => $unit, 'photo' => equipment_photo($unit['model_name'], $unit['category'])] + $describe($unit);
}
// Units a student can pick come first; the rest stay listed for reference.
if (!$staff) {
    usort($rows, fn (array $a, array $b): int => ($a['state'] === 'unavailable') <=> ($b['state'] === 'unavailable'));
}
$selectableCount = count(array_filter($rows, fn (array $row): bool => $row['state'] !== 'unavailable'));

page_heading($staff ? 'Equipment inventory' : 'Equipment borrowing',
    $staff ? 'View physical units, asset tags, approval and service status.' : 'Borrow lab equipment in three steps: choose your dates, select the units, then review and send your request.',
    $staff ? page_url('loans') : null, $staff ? 'Borrowing records' : null);
?>
<?php if (!$staff) require __DIR__ . '/borrowing_tabs.php'; ?>
<?php require __DIR__ . '/notice.php' ?>
<?php if (!$staff && $clearance !== 'APPROVED'): ?>
    <div class="alert alert-info" role="status"><?= icon('alert', 18) ?><span>
        Approved borrowing clearance is required to submit a request.
        <a class="text-link" href="<?= e(page_url('clearance')) ?>">View clearance</a>
    </span></div>
<?php endif ?>
<?php if (!$reference): ?>
    <?php $categories = query('SELECT DISTINCT category FROM equipment_models ORDER BY category')->fetchAll(PDO::FETCH_COLUMN); ?>
    <form method="get" action="index.php" class="card catalogue-filters" id="catalogue-filters" role="search" aria-label="Equipment catalogue filters">
        <input type="hidden" name="page" value="equipment">
        <?php if (!$staff): ?>
            <fieldset class="date-picker">
                <legend><?= step_number(1) ?> When do you need it?</legend>
                <p class="field-help">Availability below updates for the times you choose.</p>
                <div class="row g-3 date-fields">
                    <div class="col-sm-6"><label class="form-label" for="start">Pickup</label><input class="form-control" type="datetime-local" id="start" name="start" value="<?= e(input('start', $_GET)) ?>" data-min-now></div>
                    <div class="col-sm-6"><label class="form-label" for="end">Return</label><input class="form-control" type="datetime-local" id="end" name="end" value="<?= e(input('end', $_GET)) ?>" data-min-now
                        data-after="start" data-after-message="The return time must be after the pickup time."></div>
                </div>
            </fieldset>
        <?php endif ?>
        <div class="row g-3 align-items-end filter-fields">
            <div class="col-md-12 col-lg-4 filter-search"><label class="form-label" for="q">Equipment or asset tag</label><input class="form-control" id="q" name="q" type="search" placeholder="Search equipment" value="<?= e(input('q', $_GET)) ?>" maxlength="100"></div>
            <div class="col-sm-6 col-lg-3"><label class="form-label" for="category">Category</label><select class="form-select" id="category" name="category"><option value="">All categories</option>
                <?php foreach ($categories as $category): ?><option value="<?= e($category) ?>" <?= $category === input('category', $_GET) ? 'selected' : '' ?>><?= e($category) ?></option><?php endforeach ?>
            </select></div>
            <div class="col-sm-6 col-lg-3"><label class="form-label" for="lab">Laboratory</label><select class="form-select" id="lab" name="lab"><option value="">All laboratories</option>
                <?php foreach (active_labs() as $lab): ?><option value="<?= e($lab['lab_id']) ?>"
                    <?= (string) $lab['lab_id'] === input('lab', $_GET) ? 'selected' : '' ?>><?= e($lab['lab_name']) ?></option><?php endforeach ?>
            </select></div>
            <div class="col-lg-auto col-12 d-grid"><button type="submit" class="btn btn-outline-primary filter-submit">Search</button></div>
        </div>
    </form>
<?php else: ?>
    <a class="text-link back-link" href="<?= e(page_url('equipment')) ?>"><?= icon('chevron', 16) ?> Back to equipment</a>
<?php endif ?>

<div id="equipment-results">
<?php if ($filterError): ?><p class="alert alert-danger" role="alert"><?= icon('alert', 18) ?><span><?= e($filterError) ?></span></p><?php endif ?>
<?php if ($restricted): ?>
    <div class="alert alert-danger" role="alert"><?= icon('alert', 18) ?><span>
        An active laboratory restriction on your account prevents borrowing for these dates, so equipment cannot be selected.
        <a class="text-link" href="<?= e(page_url('penalties')) ?>">View penalties</a>
    </span></div>
<?php endif ?>

<?php if ($reference): ?>
    <?php $row = $rows[0]; $unit = $row['unit']; ?>
    <section class="section-block card equipment-detail-page">
        <?php require __DIR__ . '/equipment_detail.php' ?>
    </section>
<?php else: ?>
    <section class="section-block" aria-labelledby="catalogue-heading">
        <div class="section-header catalogue-header"><div>
            <h2 id="catalogue-heading"><?= $staff ? 'Registered equipment' : step_number(2) . ' Select the equipment you need' ?></h2>
            <p><?php if ($staff): ?><?= e(count($rows) . ' ' . (count($rows) === 1 ? 'unit' : 'units')) ?>
                <?php elseif ($slot): ?><?= e($selectableCount . ' of ' . count($rows) . ' units available from ' . date_label($slot[0]) . ' to ' . date_label($slot[1]) . '.') ?>
                <?php else: ?><?= e(count($rows) . ' ' . (count($rows) === 1 ? 'unit' : 'units') . '. Choose pickup and return times to confirm availability.') ?><?php endif ?></p>
        </div></div>
        <?php if (!$rows) empty_state('No equipment matches your search. Try changing a filter.'); ?>
        <div class="row row-cols-1 row-cols-sm-2 row-cols-xl-3 row-cols-xxl-4 g-3 equipment-grid">
            <?php foreach ($rows as $index => $row): $unit = $row['unit']; $id = (string) $unit['equipment_id']; ?>
                <div class="col"><article class="card h-100 equipment-card is-<?= e($row['state']) ?>" aria-labelledby="unit-<?= e($id) ?>">
                    <?php equipment_picture($row['photo'], $unit['model_name'], $index < 6) ?>
                    <div class="equipment-body">
                        <div class="equipment-status"><?= $row['badge'] ?></div>
                        <h3 id="unit-<?= e($id) ?>"><?= e($unit['model_name']) ?></h3>
                        <p class="equipment-tag"><span class="ref"><?= e($unit['asset_tag']) ?></span></p>
                        <?php if ($row['reason'] !== ''): ?><p class="equipment-reason"><?= e($row['reason']) ?></p><?php endif ?>
                        <div class="equipment-actions">
                            <?php if ($row['selectable']): ?>
                                <label class="select-toggle">
                                    <input type="checkbox" form="borrow-form" name="equipment_ids[]" value="<?= e($id) ?>"
                                        data-name="<?= e($unit['model_name']) ?>" data-tag="<?= e($unit['asset_tag']) ?>"
                                        <?= in_array($id, $posted, true) ? 'checked' : '' ?>>
                                    <span class="select-box" aria-hidden="true"><?= icon('check', 15) ?></span>
                                    <span><span class="select-off">Select</span><span class="select-on">Selected</span><span class="visually-hidden"> <?= e($unit['model_name'] . ', ' . $unit['asset_tag']) ?></span></span>
                                </label>
                            <?php elseif (!$staff && $row['state'] === 'unavailable'): ?>
                                <label class="select-toggle is-disabled">
                                    <input type="checkbox" disabled aria-describedby="unit-<?= e($id) ?>-reason">
                                    <span class="select-box" aria-hidden="true"></span>
                                    <span>Not selectable<span class="visually-hidden" id="unit-<?= e($id) ?>-reason">: <?= e($row['reason']) ?></span></span>
                                </label>
                            <?php endif ?>
                            <?php if ($unit['qr_reference']): ?>
                                <a class="btn btn-outline-primary details-button" data-dialog="details-<?= e($id) ?>"
                                    href="<?= e(page_url('equipment', ['reference' => $unit['qr_reference']])) ?>">Equipment details</a>
                            <?php else: ?>
                                <button type="button" class="btn btn-outline-primary details-button" data-dialog="details-<?= e($id) ?>">Equipment details</button>
                            <?php endif ?>
                        </div>
                    </div>
                    <dialog class="equipment-dialog" id="details-<?= e($id) ?>" aria-labelledby="details-<?= e($id) ?>-title">
                        <div class="dialog-head">
                            <h2 id="details-<?= e($id) ?>-title">Equipment details</h2>
                            <button type="button" class="icon-button dialog-close" aria-label="Close equipment details"><?= icon('close', 20) ?></button>
                        </div>
                        <?php require __DIR__ . '/equipment_detail.php' ?>
                    </dialog>
                </article></div>
            <?php endforeach ?>
        </div>
    </section>

    <?php if (!$staff && $canSelect): ?>
        <?php $search = array_intersect_key($_GET, array_flip(['q', 'category', 'lab', 'start', 'end'])); ?>
        <section class="section-block card card-body form-panel request-panel" id="request-panel" aria-labelledby="request-heading">
            <h2 id="request-heading"><?= step_number(3) ?> Review and send your request</h2>
            <?php if ($canRequest): ?>
                <p class="request-dates"><?= icon('calendar', 17) ?> <?= e(date_label($slot[0])) ?> to <?= e(date_label($slot[1])) ?></p>
                <div class="selection-summary" hidden><p class="selection-count"></p><ul class="selection-list"></ul></div>
                <form method="post" id="borrow-form" action="<?= e(page_url('equipment', $search)) ?>" class="mt-3" data-once
                    data-confirm="" data-confirm-title="Review your borrowing request" data-confirm-action="Confirm request" data-confirm-back="Make changes"
                    data-period="<?= e(date_label($slot[0]) . ' to ' . date_label($slot[1])) ?>">
                    <?php csrf_field() ?>
                    <input type="hidden" name="start" value="<?= e(input('start', $_GET)) ?>">
                    <input type="hidden" name="end" value="<?= e(input('end', $_GET)) ?>">
                    <label class="form-label" for="purpose">Purpose</label>
                    <textarea class="form-control" id="purpose" name="purpose" rows="3" maxlength="500" required
                        placeholder="e.g. BCS3133 IoT mini project: sensor testing"><?= e(input('purpose')) ?></textarea>
                    <p class="form-text mb-3">Select between 1 and 10 units. You can review the request before it is sent, and availability is checked again when you confirm.</p>
                    <button type="submit" class="btn btn-primary">Review request</button>
                </form>
            <?php elseif ($slot): ?>
                <p class="request-hint"><?= icon('alert', 17) ?> None of the listed units are free for these dates. Try other pickup and return times.</p>
            <?php else: ?>
                <p class="request-hint"><?= icon('calendar', 17) ?> Choose pickup and return times above to confirm availability, then submit your request here.</p>
                <div class="selection-summary" hidden><p class="selection-count"></p><ul class="selection-list"></ul></div>
            <?php endif ?>
        </section>
        <div class="selection-bar" hidden>
            <p><strong class="selection-total">0</strong> <span class="selection-noun">units selected</span></p>
            <a class="btn" href="#request-panel"><?= $canRequest ? 'Review request' : 'Choose dates' ?></a>
        </div>
    <?php endif ?>
<?php endif ?>
</div>
<script defer src="assets/borrowing.js"></script>
