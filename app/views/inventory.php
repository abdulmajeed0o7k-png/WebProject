<?php
// Module 1 equipment registration (FR105, FR106). Technical Staff manage; Lab and System Administrators view.
require_once __DIR__ . '/module1_ui.php';
$manage = $user['role'] === 'TECHNICAL_STAFF';
$view = input('view', $_GET);
$unitId = (int) input('unit', $_GET);
$modelId = (int) input('model', $_GET);
$models = query("SELECT m.*, COUNT(e.equipment_id) AS units, SUM(e.service_status <> 'ARCHIVED') AS current_units
    FROM equipment_models m LEFT JOIN equipment e USING (model_id) GROUP BY m.model_id ORDER BY m.category, m.model_name")->fetchAll();
$modelState = fn (array $m): string => !(int) $m['units'] ? 'UNUSED' : ((int) $m['current_units'] ? 'ACTIVE' : 'ARCHIVED');
$value = fn (string $key, ?array $row) => is_string($_POST[$key] ?? null) ? $_POST[$key] : (string) ($row[$key] ?? '');
$noHistory = 'No changes have been recorded in the portal yet.';
$actionForm = function (string $action, int $id, string $button, string $class = 'btn btn-outline-primary', ?string $reason = null): void { ?>
    <form method="post" action="<?= e(page_url('inventory', ['view' => input('view', $_GET), 'unit' => input('unit', $_GET), 'model' => input('model', $_GET)])) ?>" class="stack-form mt-3 gap-3">
        <?php csrf_field() ?><input type="hidden" name="action" value="<?= e($action) ?>"><input type="hidden" name="id" value="<?= e($id) ?>">
        <?php if ($reason !== null): ?><div><label class="form-label" for="<?= e($action) ?>-reason"><?= e($reason) ?></label>
            <input class="form-control" id="<?= e($action) ?>-reason" name="reason" maxlength="255" required></div><?php endif ?>
        <div><button type="submit" class="<?= e($class) ?>"><?= e($button) ?></button></div>
    </form>
<?php };
$unitForm = function (?array $unit) use ($models, $modelState, $value): void {
    $labs = query("SELECT lab_id, lab_name, status FROM labs WHERE status = 'ACTIVE' OR lab_id = ? ORDER BY lab_name", [$unit['lab_id'] ?? 0])->fetchAll(); ?>
    <form method="post" action="<?= e(page_url('inventory', $unit ? ['unit' => $unit['equipment_id'], 'edit' => 1] : ['view' => 'new-unit'])) ?>" class="stack-form mt-0">
        <?php csrf_field() ?>
        <input type="hidden" name="action" value="<?= $unit ? 'update_unit' : 'create_unit' ?>">
        <?php if ($unit): ?><input type="hidden" name="id" value="<?= e($unit['equipment_id']) ?>"><?php endif ?>
        <div class="row g-3">
            <div class="col-12"><label class="form-label" for="model_id">Equipment model</label>
                <select class="form-select" id="model_id" name="model_id" required><option value="">Choose a model</option>
                    <?php foreach ($models as $model): if ($modelState($model) === 'ARCHIVED' && (int) $model['model_id'] !== (int) ($unit['model_id'] ?? 0)) continue; ?>
                        <option value="<?= e($model['model_id']) ?>" <?= $value('model_id', $unit) === (string) $model['model_id'] ? 'selected' : '' ?>><?= e($model['model_name'] . ' · ' . $model['category']) ?></option>
                    <?php endforeach ?></select></div>
            <div class="col-md-6"><label class="form-label" for="asset_tag">Asset tag</label>
                <input class="form-control" id="asset_tag" name="asset_tag" maxlength="50" required value="<?= e($value('asset_tag', $unit)) ?>" placeholder="e.g. FK-IOT-003"></div>
            <div class="col-md-6"><label class="form-label" for="serial_number">Serial number (optional)</label>
                <input class="form-control" id="serial_number" name="serial_number" maxlength="100" value="<?= e($value('serial_number', $unit)) ?>"></div>
            <div class="col-md-6"><label class="form-label" for="owner">Owner</label>
                <input class="form-control" id="owner" name="owner" maxlength="100" required value="<?= e($value('owner', $unit) ?: ($unit ? '' : 'Faculty of Computing')) ?>"></div>
            <div class="col-md-6"><label class="form-label" for="lab_id">Home laboratory</label>
                <select class="form-select" id="lab_id" name="lab_id" required><option value="">Choose a laboratory</option>
                    <?php foreach ($labs as $lab): ?><option value="<?= e($lab['lab_id']) ?>" <?= $value('lab_id', $unit) === (string) $lab['lab_id'] ? 'selected' : '' ?>><?= e($lab['lab_name']) ?></option><?php endforeach ?></select></div>
            <?php if ($unit): ?>
                <div class="col-md-6"><label class="form-label" for="service_status">Service condition</label>
                    <select class="form-select" id="service_status" name="service_status">
                        <?php foreach (UNIT_SERVICE_STATES as $state): ?><option value="<?= e($state) ?>" <?= $value('service_status', $unit) === $state ? 'selected' : '' ?>><?= e(label($state)) ?></option><?php endforeach ?>
                    </select></div>
            <?php endif ?>
            <div class="col-12 d-flex flex-wrap gap-2"><button type="submit" class="btn btn-primary"><?= $unit ? 'Save unit' : 'Add unit' ?></button>
                <a class="btn btn-outline-primary" href="<?= e(page_url('inventory', $unit ? ['unit' => $unit['equipment_id']] : [])) ?>">Cancel</a></div>
        </div>
    </form>
<?php };
?>
<?php if ($unitId): ?>
    <?php
    $unit = unit_record('equipment_id', $unitId);
    if (!$unit) {
        throw new HttpError('This equipment unit could not be found.', 404);
    }
    $editing = $manage && input('edit', $_GET) === '1';
    module1_heading($unit['asset_tag'], $unit['model_name'] . ' · ' . $unit['lab_name'], page_url('inventory'), 'All units');
    module1_alerts($error, $message);
    ?>
    <?php if ($editing): ?>
        <div class="row"><section class="col-xl-9"><div class="card"><div class="card-body p-md-4"><h2 class="card-title mb-3">Edit unit</h2><?php $unitForm($unit) ?></div></div></section></div>
    <?php else: ?>
        <?php $available = unit_available_now($unit); ?>
        <div class="row g-3">
            <section class="col-lg-7"><div class="card h-100"><div class="card-body p-md-4">
                <h2 class="card-title mb-2"><?= e($unit['model_name']) ?></h2>
                <?php module1_details([
                    'Asset tag' => '<span class="ref font-monospace">' . e($unit['asset_tag']) . '</span>',
                    'Serial number' => e($unit['serial_number'] ?: '—'),
                    'Category' => e($unit['category']),
                    'Specifications' => e($unit['specifications']),
                    'Owner' => e($unit['owner']),
                    'Home laboratory' => e($unit['lab_name']) . '<small class="d-block fw-normal text-body-secondary">' . e($unit['location']) . '</small>',
                    'Service condition' => badge($unit['service_status']),
                    'Approval' => badge($unit['approval_status']) . ($unit['approved_at'] ? ' ' . e(date_label($unit['approved_at'])) : ''),
                    'Current availability' => badge($available ? 'AVAILABLE' : 'UNAVAILABLE', $available ? 'Available now' : 'Not available now'),
                ]) ?>
                <?php if ($manage): ?>
                    <?php
                    // A unit that was ever borrowed can only be archived. A unit with no borrowing history can be deleted.
                    $borrowed = unit_was_borrowed($unitId);
                    $remove = $borrowed ? 'Archive unit' : 'Delete unit';
                    $canRemove = !$borrowed || $unit['service_status'] !== 'ARCHIVED';
                    ?>
                    <div class="d-flex flex-wrap gap-2 mt-3 d-print-none">
                        <a class="btn btn-primary" href="<?= e(page_url('inventory', ['unit' => $unitId, 'edit' => 1])) ?>">Edit unit</a>
                        <?php if ($canRemove): ?><button type="button" class="btn <?= $borrowed ? 'btn-outline-primary' : 'btn-outline-danger' ?>" data-dialog="remove-unit"><?= e($remove) ?></button><?php endif ?>
                    </div>
                    <?php if ($canRemove): ?>
                        <dialog class="form-dialog" id="remove-unit" aria-labelledby="remove-unit-title">
                            <div class="dialog-head modal-header"><h2 class="modal-title" id="remove-unit-title"><?= e(($borrowed ? 'Archive ' : 'Delete ') . $unit['asset_tag'] . '?') ?></h2>
                                <button type="button" class="btn-close dialog-close m-0" aria-label="Close"></button></div>
                            <div class="dialog-body modal-body">
                                <p><?= $borrowed ? 'Students will no longer see or borrow this unit. Its borrowing history is kept, and you can bring it back in Edit unit.'
                                    : 'The unit and its QR tag will be removed permanently. This cannot be undone.' ?></p>
                                <?php $actionForm($borrowed ? 'archive_unit' : 'delete_unit', $unitId, $remove, $borrowed ? 'btn btn-primary' : 'btn btn-danger') ?>
                            </div>
                        </dialog>
                    <?php endif ?>
                <?php endif ?>
            </div></div></section>
            <section class="col-lg-5"><div class="card h-100"><div class="card-body p-md-4<?= $unit['approval_status'] === 'APPROVED' ? ' d-flex align-items-center justify-content-center' : '' ?>">
                <?php if ($unit['approval_status'] === 'APPROVED'): ?>
                    <?php qr_code(page_url('asset', ['reference' => $unit['qr_reference']]), $unit['qr_reference'], 'Print this tag and attach it to the unit.'); ?>
                <?php else: ?>
                    <h2 class="card-title mb-2">QR tag</h2><p class="card-text">This unit has no QR tag yet. Open Edit unit and save it to create one.</p>
                <?php endif ?>
            </div></div></section>
        </div>
        <?php module1_history('Record history', unit_history($unitId, $manage), 'Nothing has been recorded for this unit yet.') ?>
    <?php endif ?>
<?php elseif ($view === 'new-unit' && $manage): ?>
    <?php
    module1_heading('Add equipment unit', 'Add one physical asset. Its QR tag is created as soon as you add it.', page_url('inventory'), 'All units');
    module1_alerts($error, $message);
    ?>
    <div class="row"><section class="col-xl-9"><div class="card"><div class="card-body p-md-4"><?php $unitForm(null) ?></div></div></section></div>
<?php elseif ($view === 'models' || $modelId || $view === 'new-model'): ?>
    <?php
    $model = null;
    if ($modelId) {
        $model = current(array_filter($models, fn (array $m): bool => (int) $m['model_id'] === $modelId)) ?: null;
        if (!$model) {
            throw new HttpError('This equipment model could not be found.', 404);
        }
    }
    $formOpen = $manage && ($view === 'new-model' || ($model && input('edit', $_GET) === '1'));
    module1_heading('Equipment models', 'Shared specifications for physical units of the same model.', page_url('inventory'), 'Equipment units');
    module1_alerts($error, $message);
    $modelsLink = page_url('inventory', ['view' => 'models']);
    $newLink = page_url('inventory', ['view' => 'new-model']);
    module1_tabs([page_url('inventory') => 'Units', $modelsLink => 'Models'] + ($manage ? [$newLink => 'Add model'] : [])
        + [page_url('inventory', ['view' => 'archived']) => 'Archived'],
        $formOpen && !$model ? $newLink : $modelsLink, 'Inventory sections');
    ?>
    <?php if ($formOpen): ?>
        <div class="row"><section class="col-xl-9"><div class="card"><div class="card-body p-md-4">
            <h2 class="card-title mb-3"><?= $model ? 'Edit model' : 'Add model' ?></h2>
            <form method="post" action="<?= e(page_url('inventory', $model ? ['model' => $modelId, 'edit' => 1] : ['view' => 'new-model'])) ?>" class="stack-form mt-0">
                <?php csrf_field() ?><input type="hidden" name="action" value="<?= $model ? 'update_model' : 'create_model' ?>">
                <?php if ($model): ?><input type="hidden" name="id" value="<?= e($modelId) ?>"><?php endif ?>
                <div class="row g-3">
                    <div class="col-12"><label class="form-label" for="model_name">Model name</label>
                        <input class="form-control" id="model_name" name="model_name" maxlength="100" required value="<?= e($value('model_name', $model)) ?>"></div>
                    <div class="col-md-6"><label class="form-label" for="category">Category</label>
                        <input class="form-control" id="category" name="category" maxlength="50" required list="categories" value="<?= e($value('category', $model)) ?>"></div>
                    <div class="col-md-6"><label class="form-label" for="manufacturer">Manufacturer (optional)</label>
                        <input class="form-control" id="manufacturer" name="manufacturer" maxlength="100" value="<?= e($value('manufacturer', $model)) ?>"></div>
                    <div class="col-12"><label class="form-label" for="specifications">Specifications and included accessories</label>
                        <textarea class="form-control" id="specifications" name="specifications" rows="4" maxlength="2000" required><?= e($value('specifications', $model)) ?></textarea></div>
                    <div class="col-12 d-flex flex-wrap gap-2"><button type="submit" class="btn btn-primary"><?= $model ? 'Save model' : 'Add model' ?></button>
                        <a class="btn btn-outline-primary" href="<?= e($modelsLink) ?>">Cancel</a></div>
                </div>
                <datalist id="categories"><?php foreach (array_unique(array_column($models, 'category')) as $category): ?><option value="<?= e($category) ?>"><?php endforeach ?></datalist>
            </form>
        </div></div></section></div>
    <?php elseif ($model): ?>
        <?php $state = $modelState($model); ?>
        <div class="row"><section class="col-xl-9"><div class="card"><div class="card-body p-md-4">
            <h2 class="card-title mb-2"><?= e($model['model_name']) ?> <?= badge($state) ?></h2>
            <?php module1_details([
                'Category' => e($model['category']),
                'Manufacturer' => e($model['manufacturer'] ?: '—'),
                'Specifications' => e($model['specifications']),
                'Registered units' => e($model['units']) . ' (' . e((int) $model['current_units']) . ' not archived)',
            ]) ?>
            <?php if ($manage): ?>
                <a class="btn btn-primary mt-3 d-print-none" href="<?= e(page_url('inventory', ['model' => $modelId, 'edit' => 1])) ?>">Edit model</a>
                <?php if ($state === 'ACTIVE'): ?>
                    <h3 class="border-top mt-4 pt-3 mb-1">Archive model</h3><p class="card-text mb-0">Archiving also archives its units. Units on loan or reserved must be returned or released first.</p>
                    <?php $actionForm('archive_model', $modelId, 'Archive model and its units') ?>
                <?php elseif ($state === 'UNUSED'): ?>
                    <h3 class="border-top mt-4 pt-3 mb-1">Delete model</h3><p class="card-text mb-0">This model has no units, so it can be removed permanently.</p>
                    <?php $actionForm('delete_model', $modelId, 'Delete unused model', 'btn btn-outline-danger') ?>
                <?php endif ?>
            <?php endif ?>
        </div></div></section></div>
        <?php module1_history('Record history', record_history('equipment_models', $modelId), $noHistory) ?>
    <?php endif ?>
    <?php if (!$formOpen && !$model): ?>
        <div class="card table-responsive table-wrap">
            <?php if (!$models) empty_state('No equipment models have been added.'); ?>
            <?php if ($models): ?><table class="table table-hover align-middle">
                <thead><tr><th scope="col">Model</th><th scope="col">Category</th><th scope="col">Units</th><th scope="col">Status</th><th scope="col">Record</th></tr></thead>
                <tbody><?php foreach ($models as $row): ?><tr>
                    <td><strong><?= e($row['model_name']) ?></strong><small><?= e($row['manufacturer'] ?: '') ?></small></td>
                    <td><?= e($row['category']) ?></td><td><?= e($row['units']) ?></td><td><?= badge($modelState($row)) ?></td>
                    <td><a class="text-link fw-semibold" href="<?= e(page_url('inventory', ['model' => $row['model_id']])) ?>">View</a></td>
                </tr><?php endforeach ?></tbody>
            </table><?php endif ?>
        </div>
    <?php endif ?>
<?php else: ?>
    <?php
    $where = [];
    $params = [];
    // Archived units have their own tab, so the main list shows only units in use.
    $archived = $view === 'archived';
    $states = array_diff(UNIT_SERVICE_STATES, ['ARCHIVED']);
    $where[] = 'e.service_status ' . ($archived ? '=' : '<>') . " 'ARCHIVED'";
    if (!$archived && in_array($service = input('service', $_GET), $states, true)) {
        $where[] = 'e.service_status = ?';
        $params[] = $service;
    }
    if (($search = input('q', $_GET)) !== '') {
        $where[] = '(e.asset_tag LIKE ? OR m.model_name LIKE ? OR e.serial_number LIKE ?)';
        array_push($params, "%$search%", "%$search%", "%$search%");
    }
    $units = query('SELECT e.*, m.model_name, m.category, l.lab_name FROM equipment e JOIN equipment_models m USING (model_id)
        JOIN labs l USING (lab_id) WHERE ' . implode(' AND ', $where) . '
        ORDER BY e.qr_reference IS NULL DESC, e.asset_tag', $params)->fetchAll();
    module1_heading('Equipment inventory', $manage ? 'Add, edit or delete physical units and keep their service status and QR tags current.'
        : 'See every physical unit, its service status and its QR tag.',
        $manage ? page_url('inventory', ['view' => 'new-unit']) : null, $manage ? 'Add unit' : null, true);
    module1_alerts($error, $message);
    $archivedLink = page_url('inventory', ['view' => 'archived']);
    module1_tabs([page_url('inventory') => 'Units', page_url('inventory', ['view' => 'models']) => 'Models',
        page_url('asset') => 'Enter an equipment reference', $archivedLink => 'Archived'], $archived ? $archivedLink : page_url('inventory'), 'Inventory sections');
    ?>
    <form method="get" action="index.php" class="card card-body flex-grow-0 mb-3 d-print-none" role="search" aria-label="Search equipment units">
        <input type="hidden" name="page" value="inventory"><?php if ($archived): ?><input type="hidden" name="view" value="archived"><?php endif ?>
        <div class="row g-3 align-items-end">
            <div class="col-lg-6"><label class="form-label" for="q">Asset tag, model or serial</label>
                <input class="form-control" id="q" name="q" maxlength="100" value="<?= e($search) ?>"></div>
            <?php if (!$archived): ?><div class="col-sm-8 col-lg-4"><label class="form-label" for="service">Service condition</label>
                <select class="form-select" id="service" name="service"><option value="">All</option>
                    <?php foreach ($states as $state): ?><option value="<?= e($state) ?>" <?= $service === $state ? 'selected' : '' ?>><?= e(label($state)) ?></option><?php endforeach ?></select></div><?php endif ?>
            <div class="col-sm-4 col-lg-2"><button type="submit" class="btn btn-outline-primary w-100"><?= $archived ? 'Search' : 'Filter' ?></button></div>
        </div>
    </form>
    <section class="mt-2">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3"><h2 class="mb-0"><?= $archived ? 'Archived units' : 'Physical units' ?></h2><span class="text-body-secondary"><?= count($units) ?> results</span></div>
        <div class="card table-responsive table-wrap">
            <?php if (!$units) empty_state($archived && $search === '' ? 'No units are archived.' : 'No equipment units match these filters.'); ?>
            <?php if ($units): ?><table class="table table-hover align-middle">
                <thead><tr><th scope="col">Asset tag</th><th scope="col">Model</th><th scope="col">Home laboratory</th><th scope="col">Owner</th><th scope="col">Service</th><th scope="col">Record</th></tr></thead>
                <tbody><?php foreach ($units as $row): ?><tr>
                    <td><strong class="ref font-monospace"><?= e($row['asset_tag']) ?></strong><small<?= $row['qr_reference'] ? ' class="ref font-monospace"' : '' ?>><?= e($row['qr_reference'] ?? 'No QR tag yet') ?></small></td>
                    <td><?= e($row['model_name']) ?><small><?= e($row['category']) ?></small></td><td><?= e($row['lab_name']) ?></td>
                    <td><?= e($row['owner']) ?></td><td><?= badge($row['service_status']) ?></td>
                    <td><a class="text-link fw-semibold" href="<?= e(page_url('inventory', ['unit' => $row['equipment_id']])) ?>"><?= $manage ? 'Review' : 'View' ?></a></td>
                </tr><?php endforeach ?></tbody>
            </table><?php endif ?>
        </div>
    </section>
<?php endif ?>
