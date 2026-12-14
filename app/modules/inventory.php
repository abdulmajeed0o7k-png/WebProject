<?php
declare(strict_types=1);

// Module 1: equipment models, physical units, approval and QR references (FR105, FR106).
const UNIT_SERVICE_STATES = ['SERVICEABLE', 'MAINTENANCE', 'MISSING'];

function manage_inventory(array $staff): void
{
    require_role($staff, ['TECHNICAL_STAFF']);
    $action = choice('action', ['create_model', 'update_model', 'archive_model', 'delete_model',
        'create_unit', 'update_unit', 'submit_unit', 'approve_unit', 'reject_unit', 'archive_unit', 'delete_unit']);
    $id = (int) input('id');
    [$message, $target] = transaction(function () use ($staff, $action, $id): array {
        locked_user($staff);
        return str_ends_with($action, '_model') ? model_action($staff, $action, $id) : unit_action($staff, $action, $id);
    });
    set_flash($message);
    redirect('inventory', $target);
}

// A model counts as archived once it has units and every unit is archived. Unused models can be deleted.
function model_state(int $modelId): string
{
    $counts = query("SELECT COUNT(*) AS units, SUM(service_status <> 'ARCHIVED') AS current FROM equipment WHERE model_id = ?", [$modelId])->fetch();
    return !(int) $counts['units'] ? 'UNUSED' : ((int) $counts['current'] ? 'ACTIVE' : 'ARCHIVED');
}

function model_fields(): array
{
    return [field('model_name', 'Model name', 100), field('category', 'Category', 50),
        field('specifications', 'Specifications', 2000), field('manufacturer', 'Manufacturer', 100, false)];
}

function model_action(array $staff, string $action, int $id): array
{
    $actor = (int) $staff['user_id'];
    if ($action === 'create_model') {
        $fields = model_fields();
        query('INSERT INTO equipment_models (model_name, category, specifications, manufacturer) VALUES (?,?,?,?)', $fields);
        $id = (int) db()->lastInsertId();
        audit($actor, 'equipment_models', $id, 'CREATE_MODEL', 'Created model ' . $fields[0] . '.');
        return ['Equipment model added.', ['view' => 'models']];
    }
    $model = query('SELECT * FROM equipment_models WHERE model_id = ? FOR UPDATE', [$id])->fetch();
    if (!$model) {
        throw new HttpError('This equipment model could not be found.', 404);
    }
    // Lock the model's units so archive and delete checks cannot race with a registration.
    $units = query('SELECT equipment_id FROM equipment WHERE model_id = ? ORDER BY equipment_id FOR UPDATE', [$id])->fetchAll(PDO::FETCH_COLUMN);
    if ($action === 'update_model') {
        $fields = model_fields();
        query('UPDATE equipment_models SET model_name = ?, category = ?, specifications = ?, manufacturer = ? WHERE model_id = ?', [...$fields, $id]);
        audit($actor, 'equipment_models', $id, 'UPDATE_MODEL', sprintf('Changed %s (%s) to %s (%s).',
            $model['model_name'], $model['category'], $fields[0], $fields[1]));
        return ['Model details saved.', ['view' => 'models']];
    }
    if ($action === 'delete_model') {
        if ($units) {
            throw new FormError('This model has registered units, so it cannot be deleted. Archive it instead.');
        }
        query('DELETE FROM equipment_models WHERE model_id = ?', [$id]);
        audit($actor, 'equipment_models', $id, 'DELETE_MODEL', 'Deleted unused model ' . $model['model_name'] . '.');
        return ['Unused model deleted.', ['view' => 'models']];
    }
    if (!$units) {
        throw new FormError('This model has no units. Delete it instead of archiving it.');
    }
    $archived = 0;
    foreach ($units as $unitId) {
        $state = query('SELECT service_status FROM equipment WHERE equipment_id = ?', [$unitId])->fetchColumn();
        if ($state !== 'ARCHIVED') {
            assert_unit_free((int) $unitId);
            query("UPDATE equipment SET service_status = 'ARCHIVED' WHERE equipment_id = ?", [$unitId]);
            audit($actor, 'equipment', (int) $unitId, 'ARCHIVE_UNIT', 'Archived with model ' . $model['model_name'] . '.');
            $archived++;
        }
    }
    if (!$archived) {
        throw new FormError('This model is already archived.');
    }
    audit($actor, 'equipment_models', $id, 'ARCHIVE_MODEL', "Archived model and $archived unit(s).");
    return ["Model archived with $archived unit(s). Its history is kept.", ['view' => 'models']];
}

// An archived or deleted unit must not be in custody or allocated to an uncollected request.
function assert_unit_free(int $unitId): void
{
    $use = query("SELECT b.status FROM borrowing_items i JOIN borrowings b USING (borrowing_id)
        WHERE i.equipment_id = ? AND i.return_condition IS NULL
        AND ((b.status = 'ACTIVE' AND i.pickup_at IS NOT NULL) OR (b.status = 'CONFIRMED' AND b.requested_end_at > NOW()))
        LIMIT 1", [$unitId])->fetchColumn();
    if ($use) {
        $tag = query('SELECT asset_tag FROM equipment WHERE equipment_id = ?', [$unitId])->fetchColumn();
        throw new FormError($tag . ($use === 'ACTIVE' ? ' is on loan. Record its return first.'
            : ' is reserved by an uncollected borrowing request.'));
    }
}

function unit_fields(?array $unit): array
{
    $modelId = (int) input('model_id');
    $labId = (int) input('lab_id');
    $tag = strtoupper(field('asset_tag', 'Asset tag', 50));
    if (!preg_match('/^[A-Z0-9][A-Z0-9-]{2,49}$/D', $tag)) {
        throw new FormError('Enter an asset tag of 3 to 50 letters, numbers or hyphens.');
    }
    $serial = field('serial_number', 'Serial number', 100, false);
    $owner = field('owner', 'Owner', 100);
    if ($modelId !== (int) ($unit['model_id'] ?? 0)) {
        if (!query('SELECT 1 FROM equipment_models WHERE model_id = ?', [$modelId])->fetchColumn()) {
            throw new FormError('Select an existing equipment model.');
        }
        if (model_state($modelId) === 'ARCHIVED') {
            throw new FormError('The selected model is archived. Choose a current model.');
        }
    }
    if ($labId !== (int) ($unit['lab_id'] ?? 0)
        && !query("SELECT 1 FROM labs WHERE lab_id = ? AND status = 'ACTIVE'", [$labId])->fetchColumn()) {
        throw new FormError('Select an active laboratory as the home location.');
    }
    return [$modelId, $labId, $tag, $serial, $owner];
}

function unit_action(array $staff, string $action, int $id): array
{
    $actor = (int) $staff['user_id'];
    try {
        if ($action === 'create_unit') {
            $fields = unit_fields(null);
            query('INSERT INTO equipment (model_id, lab_id, asset_tag, serial_number, owner) VALUES (?,?,?,?,?)', $fields);
            $id = (int) db()->lastInsertId();
            audit($actor, 'equipment', $id, 'REGISTER_UNIT', 'Registered ' . $fields[2] . ' and submitted it for approval.');
            return ['Unit registered and submitted for approval.', ['unit' => $id]];
        }
        $unit = query('SELECT * FROM equipment WHERE equipment_id = ? FOR UPDATE', [$id])->fetch();
        if (!$unit) {
            throw new HttpError('This equipment unit could not be found.', 404);
        }
        if ($unit['service_status'] === 'ARCHIVED') {
            throw new FormError('Archived units are kept for history and cannot be changed.');
        }
        $tag = $unit['asset_tag'];
        switch ($action) {
            case 'update_unit':
                $fields = unit_fields($unit);
                $service = choice('service_status', UNIT_SERVICE_STATES);
                if ($service !== $unit['service_status']) {
                    assert_unit_free($id);
                }
                query('UPDATE equipment SET model_id = ?, lab_id = ?, asset_tag = ?, serial_number = ?, owner = ?, service_status = ?
                    WHERE equipment_id = ?', [...$fields, $service, $id]);
                audit($actor, 'equipment', $id, 'UPDATE_UNIT', sprintf('Saved %s. Service %s to %s.', $fields[2], $unit['service_status'], $service));
                return ['Unit details saved.', ['unit' => $id]];
            case 'submit_unit':
                expect_approval($unit, 'REJECTED', 'Only a rejected unit can be resubmitted.');
                query("UPDATE equipment SET approval_status = 'PENDING' WHERE equipment_id = ?", [$id]);
                audit($actor, 'equipment', $id, 'SUBMIT_UNIT', 'Resubmitted ' . $tag . ' for approval.');
                return ['Unit resubmitted for approval.', ['unit' => $id]];
            case 'approve_unit':
                expect_approval($unit, 'PENDING', 'Only a pending unit can be approved.');
                if (model_state((int) $unit['model_id']) === 'ARCHIVED'
                    || !query("SELECT 1 FROM labs WHERE lab_id = ? AND status = 'ACTIVE'", [$unit['lab_id']])->fetchColumn()) {
                    throw new FormError('The unit\'s model and home laboratory must both be active before approval.');
                }
                $reference = $unit['qr_reference'] ?? resource_reference('EQ');
                query("UPDATE equipment SET approval_status = 'APPROVED', approved_at = NOW(), qr_reference = ? WHERE equipment_id = ?", [$reference, $id]);
                audit($actor, 'equipment', $id, 'APPROVE_UNIT', "Approved $tag and activated QR reference $reference.");
                return ['Unit approved. Its QR tag is ready.', ['unit' => $id]];
            case 'reject_unit':
                expect_approval($unit, 'PENDING', 'Only a pending unit can be rejected.');
                $reason = field('reason', 'Rejection reason', 255);
                query("UPDATE equipment SET approval_status = 'REJECTED' WHERE equipment_id = ?", [$id]);
                audit($actor, 'equipment', $id, 'REJECT_UNIT', 'Rejected: ' . $reason);
                return ['Unit rejected. Correct its details and resubmit it.', ['unit' => $id]];
            case 'archive_unit':
                assert_unit_free($id);
                query("UPDATE equipment SET service_status = 'ARCHIVED' WHERE equipment_id = ?", [$id]);
                audit($actor, 'equipment', $id, 'ARCHIVE_UNIT', 'Archived ' . $tag . ': ' . field('reason', 'Archive reason', 255));
                return ['Unit archived. Its borrowing history is kept.', ['unit' => $id]];
            default: // delete_unit
                if ($unit['approval_status'] === 'APPROVED'
                    || query('SELECT 1 FROM borrowing_items WHERE equipment_id = ? LIMIT 1', [$id])->fetchColumn()) {
                    throw new FormError('Only an unapproved unit with no borrowing history can be deleted. Archive it instead.');
                }
                query('DELETE FROM equipment WHERE equipment_id = ?', [$id]);
                audit($actor, 'equipment', $id, 'DELETE_UNIT', 'Deleted unapproved draft ' . $tag . '.');
                return ['Draft unit deleted.', []];
        }
    } catch (PDOException $error) {
        if (is_duplicate($error)) {
            throw new FormError('Another unit already uses this asset tag or serial number.');
        }
        throw $error;
    }
}

function expect_approval(array $unit, string $status, string $message): void
{
    if ($unit['approval_status'] !== $status) {
        throw new FormError($message);
    }
}

// Current availability for a QR scan: approved, serviceable, in an active lab and not held or reserved now.
function unit_available_now(array $unit): bool
{
    return $unit['approval_status'] === 'APPROVED' && $unit['service_status'] === 'SERVICEABLE'
        && $unit['lab_status'] === 'ACTIVE' && equipment_available((int) $unit['equipment_id'], null);
}

function unit_record(string $column, string|int $value): array|false
{
    return query("SELECT e.*, m.model_name, m.category, m.specifications, m.manufacturer, l.lab_name, l.location,
        l.status AS lab_status FROM equipment e JOIN equipment_models m USING (model_id) JOIN labs l USING (lab_id)
        WHERE e.$column = ?", [$value])->fetch();
}

function record_history(string $table, int $id): array
{
    return query('SELECT a.action, a.description, a.created_at, u.full_name FROM audit_logs a
        LEFT JOIN users u ON u.user_id = a.user_id WHERE a.table_name = ? AND a.record_id = ?
        ORDER BY a.created_at DESC, a.audit_id DESC', [$table, $id])->fetchAll();
}
