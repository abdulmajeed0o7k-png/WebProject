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
page_heading($staff ? 'Equipment inventory' : 'Equipment borrowing',
    $staff ? 'View physical units, asset tags, approval and service status.' : 'Find lab equipment and request available units for your coursework.',
    page_url('loans'), $staff ? 'Borrowing records' : 'My requests');
?>
<?php require __DIR__ . '/notice.php' ?>
<?php if (!$staff && $clearance !== 'APPROVED'): ?>
    <div class="notice notice-info"><?= icon('alert', 18) ?><span>
        Approved borrowing clearance is required to submit a request.
        <a class="text-link" href="<?= e(page_url('clearance')) ?>">View clearance</a>
    </span></div>
<?php endif ?>
<?php if (!$reference): ?>
    <?php $categories = query('SELECT DISTINCT category FROM equipment_models ORDER BY category')->fetchAll(PDO::FETCH_COLUMN); ?>
    <form method="get" action="index.php" class="panel filters equipment-filters">
        <input type="hidden" name="page" value="equipment">
        <div><label for="q">Equipment or asset tag</label><input id="q" name="q" placeholder="Search equipment" value="<?= e(input('q', $_GET)) ?>" maxlength="100"></div>
        <div><label for="category">Category</label><select id="category" name="category"><option value="">All categories</option>
            <?php foreach ($categories as $category): ?><option value="<?= e($category) ?>" <?= $category === input('category', $_GET) ? 'selected' : '' ?>><?= e($category) ?></option><?php endforeach ?>
        </select></div>
        <div><label for="lab">Laboratory</label><select id="lab" name="lab"><option value="">All laboratories</option>
            <?php foreach (active_labs() as $lab): ?><option value="<?= e($lab['lab_id']) ?>"
                <?= (string) $lab['lab_id'] === input('lab', $_GET) ? 'selected' : '' ?>><?= e($lab['lab_name']) ?></option><?php endforeach ?>
        </select></div>
        <?php if (!$staff): ?>
            <div><label for="start">Pickup</label><input type="datetime-local" id="start" name="start" value="<?= e(input('start', $_GET)) ?>"></div>
            <div><label for="end">Return</label><input type="datetime-local" id="end" name="end" value="<?= e(input('end', $_GET)) ?>"></div>
        <?php endif ?>
        <button type="submit" class="button">Search</button>
    </form>
<?php else: ?>
    <a class="text-link" href="<?= e(page_url('equipment')) ?>">Back to equipment</a>
<?php endif ?>
<?php if ($filterError): ?><p class="notice notice-error" role="alert"><?= e($filterError) ?></p><?php endif ?>
<section class="section-block">
    <div class="section-header"><div><h2><?= $reference ? 'Equipment details' : ($staff ? 'Registered equipment' : 'Equipment catalogue') ?></h2>
        <?php if (!$staff && !$slot && !$reference): ?><p>Set a pickup and return time to choose units for a request.</p><?php endif ?>
    </div></div>
    <?php if (!$catalogue) empty_state('No equipment matches your search. Try changing a filter.'); ?>
    <div class="resource-grid">
        <?php foreach ($catalogue as $unit): ?>
            <article class="panel resource-card">
                <div class="resource-top"><span class="tile-icon tile-blue"><?= icon('box', 22) ?></span>
                    <?= $staff || $unit['service_status'] !== 'SERVICEABLE'
                        ? badge($unit['service_status']) : badge($unit['available'] ? 'AVAILABLE' : 'UNAVAILABLE') ?>
                </div>
                <h3><?= e($unit['model_name']) ?></h3><p><?= e($unit['category']) ?> · <?= e($unit['asset_tag']) ?></p>
                <ul class="resource-meta"><li><?= icon('pin', 16) ?> <?= e($unit['lab_name']) ?></li></ul>
                <?php if ($staff): ?><p>Approval <?= badge($unit['approval_status']) ?></p><?php endif ?>
                <?php if ($reference): ?>
                    <dl class="record-meta">
                        <div><dt>Owner</dt><dd><?= e($unit['owner']) ?></dd></div>
                        <div><dt>Specifications</dt><dd><?= e($unit['specifications']) ?></dd></div>
                        <div><dt>Available now</dt><dd><?= $unit['available'] ? 'Yes' : 'No' ?></dd></div>
                        <div><dt>Equipment reference</dt><dd><?= e($unit['qr_reference']) ?></dd></div>
                    </dl>
                <?php elseif ($unit['qr_reference']): ?>
                    <a class="text-link" href="<?= e(page_url('equipment', ['reference' => $unit['qr_reference']])) ?>">Equipment details</a>
                <?php endif ?>
                <?php if ($canRequest): ?>
                    <label class="checkbox-label"><input type="checkbox" form="borrow-form" name="equipment_ids[]" value="<?= e($unit['equipment_id']) ?>"> Select <?= e($unit['asset_tag']) ?></label>
                <?php endif ?>
            </article>
        <?php endforeach ?>
    </div>
</section>
<?php if ($canRequest): ?>
    <?php $search = array_intersect_key($_GET, array_flip(['q', 'category', 'lab', 'start', 'end'])); ?>
    <section class="section-block panel panel-padding form-panel">
        <h2>Confirm borrowing request</h2>
        <p><?= e(date_label($slot[0])) ?> to <?= e(date_label($slot[1])) ?></p>
        <form method="post" id="borrow-form" action="<?= e(page_url('equipment', $search)) ?>" class="stack-form">
            <?php csrf_field() ?>
            <input type="hidden" name="start" value="<?= e(input('start', $_GET)) ?>">
            <input type="hidden" name="end" value="<?= e(input('end', $_GET)) ?>">
            <label for="purpose">Purpose</label>
            <textarea id="purpose" name="purpose" rows="3" maxlength="500" required><?= e(input('purpose')) ?></textarea>
            <div><button type="submit" class="button">Request equipment</button></div>
        </form>
    </section>
<?php endif ?>
