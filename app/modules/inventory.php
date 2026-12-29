<?php
declare(strict_types=1);

// Module 1: equipment models, physical units and QR references (FR105, FR106).
// Only Technical Staff register units, so saving a unit approves it and creates its QR reference.
const UNIT_SERVICE_STATES = ['SERVICEABLE', 'MAINTENANCE', 'MISSING', 'ARCHIVED'];

function manage_inventory(array $staff): void
{
    require_role($staff, ['TECHNICAL_STAFF']);
    $action = choice('action', ['create_model', 'update_model', 'archive_model', 'delete_model',
        'create_unit', 'update_unit', 'archive_unit', 'delete_unit']);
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
            $reference = resource_reference('EQ');
            query("INSERT INTO equipment (model_id, lab_id, asset_tag, serial_number, owner, approval_status, approved_at, qr_reference)
                VALUES (?,?,?,?,?,'APPROVED',NOW(),?)", [...$fields, $reference]);
            $id = (int) db()->lastInsertId();
            audit($actor, 'equipment', $id, 'REGISTER_UNIT', 'Registered ' . $fields[2] . ' with QR reference ' . $reference . '.');
            return ['Unit added. Its QR tag is ready.', ['unit' => $id]];
        }
        $unit = query('SELECT * FROM equipment WHERE equipment_id = ? FOR UPDATE', [$id])->fetch();
        if (!$unit) {
            throw new HttpError('This equipment unit could not be found.', 404);
        }
        if ($action === 'update_unit') {
            $fields = unit_fields($unit);
            $service = choice('service_status', UNIT_SERVICE_STATES);
            if ($service !== $unit['service_status']) {
                assert_unit_free($id);
                if ($unit['service_status'] === 'ARCHIVED'
                    && !query("SELECT 1 FROM labs WHERE lab_id = ? AND status = 'ACTIVE'", [$fields[1]])->fetchColumn()) {
                    throw new FormError('The home laboratory of this unit is inactive. Choose an active laboratory.');
                }
            }
            // Units registered before this rule may still be unapproved, so saving one also gives it a QR reference.
            query("UPDATE equipment SET model_id = ?, lab_id = ?, asset_tag = ?, serial_number = ?, owner = ?, service_status = ?,
                approval_status = 'APPROVED', approved_at = COALESCE(approved_at, NOW()), qr_reference = COALESCE(qr_reference, ?)
                WHERE equipment_id = ?", [...$fields, $service, resource_reference('EQ'), $id]);
            audit($actor, 'equipment', $id, 'UPDATE_UNIT', sprintf('Saved %s. Service %s to %s.', $fields[2], $unit['service_status'], $service));
            return ['Unit details saved.', ['unit' => $id]];
        }
        if ($action === 'archive_unit') {
            if ($unit['service_status'] === 'ARCHIVED') {
                throw new FormError('This unit is already archived.');
            }
            assert_unit_free($id);
            query("UPDATE equipment SET service_status = 'ARCHIVED' WHERE equipment_id = ?", [$id]);
            audit($actor, 'equipment', $id, 'ARCHIVE_UNIT', 'Archived ' . $unit['asset_tag'] . '.');
            return ['Unit archived. Its borrowing history is kept.', ['unit' => $id]];
        }
        if (unit_was_borrowed($id)) {
            throw new FormError('This unit has borrowing records, so it cannot be deleted. Archive it instead.');
        }
        query('DELETE FROM equipment WHERE equipment_id = ?', [$id]);
        audit($actor, 'equipment', $id, 'DELETE_UNIT', 'Deleted ' . $unit['asset_tag'] . '.');
        return ['Unit deleted.', []];
    } catch (PDOException $error) {
        if (is_duplicate($error)) {
            throw new FormError('Another unit already uses this asset tag or serial number.');
        }
        throw $error;
    }
}

// A unit in any borrowing record stays for history: it can be archived but not deleted.
function unit_was_borrowed(int $unitId): bool
{
    return (bool) query('SELECT 1 FROM borrowing_items WHERE equipment_id = ? LIMIT 1', [$unitId])->fetchColumn();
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

// Everything that happened to one unit: its own changes, plus each borrowing request, collection, return or
// cancellation. Only Technical Staff keep borrowing records, so other viewers see "Student" instead of a name.
function unit_history(int $unitId, bool $showNames): array
{
    $events = [];
    $loans = query("SELECT b.qr_reference, b.created_at, b.cancelled_at, b.requested_start_at, b.requested_end_at,
        i.pickup_at, i.expected_return_at, i.returned_at, i.return_condition, s.full_name AS student,
        (SELECT u.full_name FROM audit_logs a JOIN users u ON u.user_id = a.user_id WHERE a.table_name = 'borrowings'
            AND a.record_id = b.borrowing_id AND a.action = 'CHECKOUT' ORDER BY a.audit_id DESC LIMIT 1) AS checkout_staff,
        r.created_at AS inspected_at, ru.full_name AS return_staff, k.audit_id AS cancel_audit, ku.user_id AS cancelled_by,
        ku.full_name AS cancel_staff, b.student_id
        FROM borrowing_items i JOIN borrowings b USING (borrowing_id) JOIN users s ON s.user_id = b.student_id
        LEFT JOIN audit_logs r ON r.audit_id = (SELECT MAX(x.audit_id) FROM audit_logs x WHERE x.table_name = 'borrowing_items'
            AND x.record_id = i.borrowing_item_id AND x.action = 'RETURN_INSPECTION')
        LEFT JOIN users ru ON ru.user_id = r.user_id
        LEFT JOIN audit_logs k ON k.audit_id = (SELECT MAX(x.audit_id) FROM audit_logs x WHERE x.table_name = 'borrowings'
            AND x.record_id = b.borrowing_id AND x.action = 'CANCEL_REQUEST')
        LEFT JOIN users ku ON ku.user_id = k.user_id WHERE i.equipment_id = ?", [$unitId])->fetchAll();
    foreach ($loans as $loan) {
        $student = $showNames ? $loan['student'] : 'Student';
        $reference = $loan['qr_reference'];
        $add = function (?string $when, string $by, string $action, string $description) use (&$events): void {
            if ($when) {
                $events[] = ['created_at' => $when, 'full_name' => $by, 'action' => $action, 'description' => $description];
            }
        };
        // Demo requests are created when the data is loaded, so a request is never shown after its own collection.
        $add(min($loan['created_at'], $loan['pickup_at'] ?? $loan['created_at']), $student, 'BORROWING_REQUEST', sprintf('Requested in %s for %s to %s.', $reference,
            date_label($loan['requested_start_at']), date_label($loan['requested_end_at'])));
        $canceller = !$loan['cancel_audit'] || (int) $loan['cancelled_by'] === (int) $loan['student_id'] ? $student : ($loan['cancel_staff'] ?? 'System');
        $add($loan['cancelled_at'], $canceller, 'REQUEST_CANCELLED', 'Cancelled ' . $reference . ' before collection.');
        $add($loan['pickup_at'], $loan['checkout_staff'] ?? 'Lab Technical Staff', 'COLLECTED', sprintf('Given to %s in %s. Due back %s.',
            $showNames ? $student : 'a student', $reference, date_label($loan['expected_return_at'])));
        if ($loan['return_condition'] === 'MISSING') {
            $add($loan['inspected_at'] ?? $loan['expected_return_at'], $loan['return_staff'] ?? 'Lab Technical Staff', 'REPORTED_MISSING', 'Not returned in ' . $reference . '.');
        } else {
            $add($loan['returned_at'], $loan['return_staff'] ?? 'Lab Technical Staff', 'RETURNED',
                sprintf('Returned in %s. Condition: %s.', $reference, label((string) $loan['return_condition'])));
        }
    }
    // Newest first. Reversing keeps a collection above its own request when both have the same time.
    $events = array_merge(array_reverse($events), record_history('equipment', $unitId));
    usort($events, fn (array $a, array $b): int => $b['created_at'] <=> $a['created_at']);
    return $events;
}
