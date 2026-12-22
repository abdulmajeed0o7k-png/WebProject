<?php
// Module 1 equipment registration (FR105, FR106). Technical Staff manage; Lab and System Administrators view.
$manage = $user['role'] === 'TECHNICAL_STAFF';
$view = input('view', $_GET);
$unitId = (int) input('unit', $_GET);
$modelId = (int) input('model', $_GET);
$models = query("SELECT m.*, COUNT(e.equipment_id) AS units, SUM(e.service_status <> 'ARCHIVED') AS current_units
    FROM equipment_models m LEFT JOIN equipment e USING (model_id) GROUP BY m.model_id ORDER BY m.category, m.model_name")->fetchAll();
$modelState = fn (array $m): string => !(int) $m['units'] ? 'UNUSED' : ((int) $m['current_units'] ? 'ACTIVE' : 'ARCHIVED');
$value = fn (string $key, ?array $row) => is_string($_POST[$key] ?? null) ? $_POST[$key] : (string) ($row[$key] ?? '');
$history = function (array $events): void { ?>
    <section class="section-block"><div class="section-header"><h2>Record history</h2></div>
        <div class="panel table-wrap">
            <?php if (!$events) empty_state('No changes have been recorded in the portal yet.'); ?>
            <?php if ($events): ?><table>
                <thead><tr><th scope="col">When</th><th scope="col">By</th><th scope="col">Action</th><th scope="col">Details</th></tr></thead>
                <tbody><?php foreach ($events as $event): ?><tr><td><?= e(date_label($event['created_at'])) ?></td>
                    <td><?= e($event['full_name'] ?? 'System') ?></td><td><?= e(label($event['action'])) ?></td><td><?= e($event['description']) ?></td></tr><?php endforeach ?></tbody>
            </table><?php endif ?>
        </div>
    </section>
<?php };
$actionForm = function (string $action, int $id, string $button, string $class = 'button button-secondary', ?string $reason = null): void { ?>
    <form method="post" action="<?= e(page_url('inventory', ['view' => input('view', $_GET), 'unit' => input('unit', $_GET), 'model' => input('model', $_GET)])) ?>" class="stack-form">
        <?php csrf_field() ?><input type="hidden" name="action" value="<?= e($action) ?>"><input type="hidden" name="id" value="<?= e($id) ?>">
        <?php if ($reason !== null): ?><label for="<?= e($action) ?>-reason"><?= e($reason) ?></label>
            <input id="<?= e($action) ?>-reason" name="reason" maxlength="255" required><?php endif ?>
        <div><button type="submit" class="<?= e($class) ?>"><?= e($button) ?></button></div>
    </form>
<?php };
$unitForm = function (?array $unit) use ($models, $modelState, $value): void {
    $labs = query("SELECT lab_id, lab_name, status FROM labs WHERE status = 'ACTIVE' OR lab_id = ? ORDER BY lab_name", [$unit['lab_id'] ?? 0])->fetchAll(); ?>
    <form method="post" action="<?= e(page_url('inventory', $unit ? ['unit' => $unit['equipment_id'], 'edit' => 1] : ['view' => 'new-unit'])) ?>" class="stack-form">
        <?php csrf_field() ?>
        <input type="hidden" name="action" value="<?= $unit ? 'update_unit' : 'create_unit' ?>">
        <?php if ($unit): ?><input type="hidden" name="id" value="<?= e($unit['equipment_id']) ?>"><?php endif ?>
        <label for="model_id">Equipment model</label>
        <select id="model_id" name="model_id" required><option value="">Choose a model</option>
            <?php foreach ($models as $model): if ($modelState($model) === 'ARCHIVED' && (int) $model['model_id'] !== (int) ($unit['model_id'] ?? 0)) continue; ?>
                <option value="<?= e($model['model_id']) ?>" <?= $value('model_id', $unit) === (string) $model['model_id'] ? 'selected' : '' ?>><?= e($model['model_name'] . ' · ' . $model['category']) ?></option>
            <?php endforeach ?></select>
        <div class="form-row">
            <div><label for="asset_tag">Asset tag</label><input id="asset_tag" name="asset_tag" maxlength="50" required value="<?= e($value('asset_tag', $unit)) ?>" placeholder="e.g. FK-IOT-003"></div>
            <div><label for="serial_number">Serial number (optional)</label><input id="serial_number" name="serial_number" maxlength="100" value="<?= e($value('serial_number', $unit)) ?>"></div>
        </div>
        <label for="owner">Owner</label>
        <input id="owner" name="owner" maxlength="100" required value="<?= e($value('owner', $unit) ?: ($unit ? '' : 'Faculty of Computing')) ?>">
        <label for="lab_id">Home laboratory</label>
        <select id="lab_id" name="lab_id" required><option value="">Choose a laboratory</option>
            <?php foreach ($labs as $lab): ?><option value="<?= e($lab['lab_id']) ?>" <?= $value('lab_id', $unit) === (string) $lab['lab_id'] ? 'selected' : '' ?>><?= e($lab['lab_name']) ?></option><?php endforeach ?></select>
        <?php if ($unit): ?>
            <label for="service_status">Service condition</label>
            <select id="service_status" name="service_status">
                <?php foreach (UNIT_SERVICE_STATES as $state): ?><option value="<?= e($state) ?>" <?= $value('service_status', $unit) === $state ? 'selected' : '' ?>><?= e(label($state)) ?></option><?php endforeach ?>
            </select>
        <?php endif ?>
        <div class="button-group"><button type="submit" class="button"><?= $unit ? 'Save unit' : 'Register and submit for approval' ?></button>
            <a class="button button-secondary" href="<?= e(page_url('inventory', $unit ? ['unit' => $unit['equipment_id']] : [])) ?>">Cancel</a></div>
    </form>
<?php };
?>
<?php if ($unitId): ?>
    <?php
    $unit = unit_record('equipment_id', $unitId);
    if (!$unit) {
        throw new HttpError('This equipment unit could not be found.', 404);
    }
    $editing = $manage && input('edit', $_GET) === '1' && $unit['service_status'] !== 'ARCHIVED';
    page_heading($unit['asset_tag'], $unit['model_name'] . ' · ' . $unit['lab_name'], page_url('inventory'), 'All units');
    ?>
    <?php require __DIR__ . '/notice.php' ?>
    <?php if ($editing): ?>
        <section class="panel panel-padding form-panel"><h2>Edit unit</h2><?php $unitForm($unit) ?></section>
    <?php else: ?>
        <?php $available = unit_available_now($unit); ?>
        <div class="detail-grid">
            <section class="panel panel-padding">
                <h2><?= e($unit['model_name']) ?></h2>
                <dl class="record-meta">
                    <div><dt>Asset tag</dt><dd><span class="ref"><?= e($unit['asset_tag']) ?></span></dd></div>
                    <div><dt>Serial number</dt><dd><?= e($unit['serial_number'] ?: '—') ?></dd></div>
                    <div><dt>Category</dt><dd><?= e($unit['category']) ?></dd></div>
                    <div><dt>Specifications</dt><dd><?= e($unit['specifications']) ?></dd></div>
                    <div><dt>Owner</dt><dd><?= e($unit['owner']) ?></dd></div>
                    <div><dt>Home laboratory</dt><dd><?= e($unit['lab_name']) ?><small> · <?= e($unit['location']) ?></small></dd></div>
                    <div><dt>Service condition</dt><dd><?= badge($unit['service_status']) ?></dd></div>
                    <div><dt>Approval</dt><dd><?= badge($unit['approval_status']) ?> <?= $unit['approved_at'] ? e(date_label($unit['approved_at'])) : '' ?></dd></div>
                    <div><dt>Current availability</dt><dd><?= badge($available ? 'AVAILABLE' : 'UNAVAILABLE', $available ? 'Available now' : 'Not available now') ?></dd></div>
                </dl>
                <?php if ($manage && $unit['service_status'] !== 'ARCHIVED'): ?>
                    <a class="button" href="<?= e(page_url('inventory', ['unit' => $unitId, 'edit' => 1])) ?>">Edit unit</a>
                <?php endif ?>
            </section>
            <section class="panel panel-padding">
                <?php if ($unit['approval_status'] === 'APPROVED'): ?>
                    <?php qr_code(page_url('asset', ['reference' => $unit['qr_reference']]), $unit['qr_reference'], 'Print this tag and attach it to the unit.'); ?>
                <?php else: ?>
                    <h2>QR tag</h2><p>The QR tag is created when Lab Technical Staff approve this unit.</p>
                <?php endif ?>
            </section>
        </div>
        <?php if ($manage && $unit['service_status'] !== 'ARCHIVED'): ?>
            <section class="section-block"><div class="section-header"><h2>Approval and archive</h2></div>
                <div class="detail-grid">
                    <?php if ($unit['approval_status'] === 'PENDING'): ?>
                        <div class="panel panel-padding"><h3>Approve</h3><p>Approval activates one unique QR reference for this unit.</p><?php $actionForm('approve_unit', $unitId, 'Approve unit', 'button') ?></div>
                        <div class="panel panel-padding"><h3>Reject</h3><?php $actionForm('reject_unit', $unitId, 'Reject unit', 'button button-secondary', 'Reason for rejecting') ?></div>
                    <?php elseif ($unit['approval_status'] === 'REJECTED'): ?>
                        <div class="panel panel-padding"><h3>Resubmit</h3><p>Correct the details, then send the unit for approval again.</p><?php $actionForm('submit_unit', $unitId, 'Submit for approval', 'button') ?></div>
                    <?php endif ?>
                    <div class="panel panel-padding"><h3>Archive unit</h3><p>Archived units leave the catalogue but keep their borrowing and incident history.</p>
                        <?php $actionForm('archive_unit', $unitId, 'Archive unit', 'button button-secondary', 'Reason for archiving') ?></div>
                    <?php if ($unit['approval_status'] !== 'APPROVED'): ?>
                        <div class="panel panel-padding danger-zone"><h3>Delete draft</h3><p>An unapproved unit with no borrowing history can be removed permanently.</p>
                            <?php $actionForm('delete_unit', $unitId, 'Delete draft unit') ?></div>
                    <?php endif ?>
                </div>
            </section>
        <?php endif ?>
        <?php $history(record_history('equipment', $unitId)); ?>
    <?php endif ?>
<?php elseif ($view === 'new-unit' && $manage): ?>
    <?php page_heading('Register equipment unit', 'Add one physical asset. It stays pending until Lab Technical Staff approve it.', page_url('inventory'), 'All units'); ?>
    <?php require __DIR__ . '/notice.php' ?>
    <section class="panel panel-padding form-panel"><?php $unitForm(null) ?></section>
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
    page_heading('Equipment models', 'Shared specifications for physical units of the same model.', page_url('inventory'), 'Equipment units');
    ?>
    <?php require __DIR__ . '/notice.php' ?>
    <div class="tabs"><a href="<?= e(page_url('inventory')) ?>">Units</a><a class="tab-selected" href="<?= e(page_url('inventory', ['view' => 'models'])) ?>">Models</a>
        <?php if ($manage): ?><a href="<?= e(page_url('inventory', ['view' => 'new-model'])) ?>">Add model</a><?php endif ?></div>
    <?php if ($formOpen): ?>
        <section class="panel panel-padding form-panel">
            <h2><?= $model ? 'Edit model' : 'Add model' ?></h2>
            <form method="post" action="<?= e(page_url('inventory', $model ? ['model' => $modelId, 'edit' => 1] : ['view' => 'new-model'])) ?>" class="stack-form">
                <?php csrf_field() ?><input type="hidden" name="action" value="<?= $model ? 'update_model' : 'create_model' ?>">
                <?php if ($model): ?><input type="hidden" name="id" value="<?= e($modelId) ?>"><?php endif ?>
                <label for="model_name">Model name</label><input id="model_name" name="model_name" maxlength="100" required value="<?= e($value('model_name', $model)) ?>">
                <div class="form-row">
                    <div><label for="category">Category</label><input id="category" name="category" maxlength="50" required list="categories" value="<?= e($value('category', $model)) ?>"></div>
                    <div><label for="manufacturer">Manufacturer (optional)</label><input id="manufacturer" name="manufacturer" maxlength="100" value="<?= e($value('manufacturer', $model)) ?>"></div>
                </div>
                <datalist id="categories"><?php foreach (array_unique(array_column($models, 'category')) as $category): ?><option value="<?= e($category) ?>"><?php endforeach ?></datalist>
                <label for="specifications">Specifications and included accessories</label>
                <textarea id="specifications" name="specifications" rows="4" maxlength="2000" required><?= e($value('specifications', $model)) ?></textarea>
                <div class="button-group"><button type="submit" class="button"><?= $model ? 'Save model' : 'Add model' ?></button>
                    <a class="button button-secondary" href="<?= e(page_url('inventory', ['view' => 'models'])) ?>">Cancel</a></div>
            </form>
        </section>
    <?php elseif ($model): ?>
        <?php $state = $modelState($model); ?>
        <section class="panel panel-padding form-panel">
            <h2><?= e($model['model_name']) ?> <?= badge($state) ?></h2>
            <dl class="record-meta">
                <div><dt>Category</dt><dd><?= e($model['category']) ?></dd></div>
                <div><dt>Manufacturer</dt><dd><?= e($model['manufacturer'] ?: '—') ?></dd></div>
                <div><dt>Specifications</dt><dd><?= e($model['specifications']) ?></dd></div>
                <div><dt>Registered units</dt><dd><?= e($model['units']) ?> (<?= e((int) $model['current_units']) ?> not archived)</dd></div>
            </dl>
            <?php if ($manage): ?>
                <div class="button-group"><a class="button" href="<?= e(page_url('inventory', ['model' => $modelId, 'edit' => 1])) ?>">Edit model</a></div>
                <?php if ($state === 'ACTIVE'): ?>
                    <h3>Archive model</h3><p class="form-hint">Archiving also archives its units. Units on loan or reserved must be returned or released first.</p>
                    <?php $actionForm('archive_model', $modelId, 'Archive model and its units') ?>
                <?php elseif ($state === 'UNUSED'): ?>
                    <h3>Delete model</h3><p class="form-hint">This model has no units, so it can be removed permanently.</p>
                    <?php $actionForm('delete_model', $modelId, 'Delete unused model') ?>
                <?php endif ?>
            <?php endif ?>
        </section>
        <?php $history(record_history('equipment_models', $modelId)); ?>
    <?php endif ?>
    <?php if (!$formOpen && !$model): ?>
        <div class="panel table-wrap">
            <?php if (!$models) empty_state('No equipment models have been added.'); ?>
            <?php if ($models): ?><table>
                <thead><tr><th scope="col">Model</th><th scope="col">Category</th><th scope="col">Units</th><th scope="col">Status</th><th scope="col">Record</th></tr></thead>
                <tbody><?php foreach ($models as $row): ?><tr>
                    <td><strong><?= e($row['model_name']) ?></strong><small><?= e($row['manufacturer'] ?: '') ?></small></td>
                    <td><?= e($row['category']) ?></td><td><?= e($row['units']) ?></td><td><?= badge($modelState($row)) ?></td>
                    <td><a class="text-link" href="<?= e(page_url('inventory', ['model' => $row['model_id']])) ?>">View</a></td>
                </tr><?php endforeach ?></tbody>
            </table><?php endif ?>
        </div>
    <?php endif ?>
<?php else: ?>
    <?php
    $filters = ['approval' => ['PENDING', 'APPROVED', 'REJECTED'], 'service' => ['SERVICEABLE', 'MAINTENANCE', 'MISSING', 'ARCHIVED']];
    $where = [];
    $params = [];
    if (in_array($approval = input('approval', $_GET), $filters['approval'], true)) {
        $where[] = 'e.approval_status = ?';
        $params[] = $approval;
    }
    if (in_array($service = input('service', $_GET), $filters['service'], true)) {
        $where[] = 'e.service_status = ?';
        $params[] = $service;
    }
    if (($search = input('q', $_GET)) !== '') {
        $where[] = '(e.asset_tag LIKE ? OR m.model_name LIKE ? OR e.serial_number LIKE ?)';
        array_push($params, "%$search%", "%$search%", "%$search%");
    }
    $units = query('SELECT e.*, m.model_name, m.category, l.lab_name FROM equipment e JOIN equipment_models m USING (model_id)
        JOIN labs l USING (lab_id) ' . ($where ? 'WHERE ' . implode(' AND ', $where) : '') . '
        ORDER BY e.approval_status = \'PENDING\' DESC, e.asset_tag', $params)->fetchAll();
    page_heading('Equipment inventory', 'Register physical units, review approvals and keep service status and QR tags current.',
        $manage ? page_url('inventory', ['view' => 'new-unit']) : null, $manage ? 'Register unit' : null);
    ?>
    <?php require __DIR__ . '/notice.php' ?>
    <div class="tabs"><a class="tab-selected" href="<?= e(page_url('inventory')) ?>">Units</a><a href="<?= e(page_url('inventory', ['view' => 'models'])) ?>">Models</a>
        <a href="<?= e(page_url('asset')) ?>">Enter an equipment reference</a></div>
    <form method="get" action="index.php" class="panel filters">
        <input type="hidden" name="page" value="inventory">
        <div><label for="q">Asset tag, model or serial</label><input id="q" name="q" maxlength="100" value="<?= e($search) ?>"></div>
        <div><label for="approval">Approval</label><select id="approval" name="approval"><option value="">All</option>
            <?php foreach ($filters['approval'] as $state): ?><option value="<?= e($state) ?>" <?= $approval === $state ? 'selected' : '' ?>><?= e(label($state)) ?></option><?php endforeach ?></select></div>
        <div><label for="service">Service condition</label><select id="service" name="service"><option value="">All</option>
            <?php foreach ($filters['service'] as $state): ?><option value="<?= e($state) ?>" <?= $service === $state ? 'selected' : '' ?>><?= e(label($state)) ?></option><?php endforeach ?></select></div>
        <button type="submit" class="button">Filter</button>
    </form>
    <section class="section-block">
        <div class="section-header"><h2>Physical units</h2><span><?= count($units) ?> results</span></div>
        <div class="panel table-wrap">
            <?php if (!$units) empty_state('No equipment units match these filters.'); ?>
            <?php if ($units): ?><table>
                <thead><tr><th scope="col">Asset tag</th><th scope="col">Model</th><th scope="col">Home laboratory</th><th scope="col">Owner</th><th scope="col">Service</th><th scope="col">Approval</th><th scope="col">Record</th></tr></thead>
                <tbody><?php foreach ($units as $row): ?><tr>
                    <td><strong class="ref"><?= e($row['asset_tag']) ?></strong><small<?= $row['qr_reference'] ? ' class="ref"' : '' ?>><?= e($row['qr_reference'] ?? 'No QR tag yet') ?></small></td>
                    <td><?= e($row['model_name']) ?><small><?= e($row['category']) ?></small></td><td><?= e($row['lab_name']) ?></td>
                    <td><?= e($row['owner']) ?></td><td><?= badge($row['service_status']) ?></td><td><?= badge($row['approval_status']) ?></td>
                    <td><a class="text-link" href="<?= e(page_url('inventory', ['unit' => $row['equipment_id']])) ?>"><?= $manage && $row['approval_status'] === 'PENDING' ? 'Review' : 'View' ?></a></td>
                </tr><?php endforeach ?></tbody>
            </table><?php endif ?>
        </div>
    </section>
<?php endif ?>
