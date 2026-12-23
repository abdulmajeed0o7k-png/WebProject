<?php
declare(strict_types=1);

function latest_clearance(int $userId): array|false
{
    return query('SELECT * FROM borrowing_clearances WHERE student_id = ? ORDER BY clearance_id DESC LIMIT 1', [$userId])->fetch();
}

function equipment_rows(array $filters, ?array $slot, bool $staff): array
{
    $sql = 'SELECT e.*, m.model_name, m.category, m.specifications, m.manufacturer, l.lab_name, l.status AS lab_status
        FROM equipment e JOIN equipment_models m USING (model_id) JOIN labs l USING (lab_id) WHERE 1 = 1';
    $params = [];
    $reference = input('reference', $filters);
    if (!$staff) {
        $sql .= " AND e.approval_status = 'APPROVED'";
        if ($reference === '') {
            $sql .= " AND e.service_status = 'SERVICEABLE' AND l.status = 'ACTIVE'";
        }
    }
    if ($reference !== '') {
        $sql .= ' AND e.qr_reference = ?';
        $params[] = $reference;
        $filters = [];
        $slot = null;
    }
    if ($search = input('q', $filters)) {
        $sql .= ' AND (m.model_name LIKE ? OR e.asset_tag LIKE ?)';
        array_push($params, '%' . $search . '%', '%' . $search . '%');
    }
    if ($category = input('category', $filters)) {
        $sql .= ' AND m.category = ?';
        $params[] = $category;
    }
    if ($lab = input('lab', $filters)) {
        $sql .= ' AND e.lab_id = ?';
        $params[] = $lab;
    }
    $equipment = query($sql . ' ORDER BY m.model_name, e.asset_tag', $params)->fetchAll();
    foreach ($equipment as &$unit) {
        $unit['available'] = $unit['approval_status'] === 'APPROVED' && $unit['service_status'] === 'SERVICEABLE'
            && $unit['lab_status'] === 'ACTIVE'
            && equipment_available((int) $unit['equipment_id'], $slot);
    }
    unset($unit);
    return $slot && !$staff ? array_values(array_filter($equipment, fn (array $unit): bool => $unit['available'])) : $equipment;
}

function equipment_available(int $id, ?array $slot): bool
{
    $slot ??= [date('Y-m-d H:i:s'), date('Y-m-d H:i:s', time() + 1)];
    return !query("SELECT 1 FROM borrowing_items i JOIN borrowings b USING (borrowing_id)
        WHERE i.equipment_id = ? AND i.return_condition IS NULL AND (
            (b.status = 'ACTIVE' AND i.pickup_at IS NOT NULL)
            OR (b.status = 'CONFIRMED' AND b.requested_start_at < ? AND b.requested_end_at > ?)
        ) LIMIT 1", [$id, $slot[1], $slot[0]])->fetchColumn();
}

function borrowing_rows(array $user): array
{
    $where = $user['role'] === 'STUDENT' ? 'WHERE b.student_id = ?' : '';
    return query("SELECT b.*, u.full_name, u.university_id, i.borrowing_item_id, i.expected_return_at,
        i.pickup_at, i.returned_at, i.return_condition, i.inspection_note, e.asset_tag, m.model_name, m.category
        FROM borrowings b JOIN users u ON u.user_id = b.student_id JOIN borrowing_items i USING (borrowing_id)
        JOIN equipment e USING (equipment_id) JOIN equipment_models m USING (model_id)
        $where ORDER BY b.created_at DESC, b.borrowing_id DESC, i.borrowing_item_id",
        $where ? [$user['user_id']] : [])->fetchAll();
}

function create_borrowing(array $user): void
{
    $slot = resource_interval($_POST);
    $purpose = field('purpose', 'Purpose', 500);
    $inputIds = $_POST['equipment_ids'] ?? [];
    if (!is_array($inputIds) || count($inputIds) < 1 || count($inputIds) > 10) {
        throw new FormError('Select between 1 and 10 equipment units.');
    }
    $ids = [];
    foreach ($inputIds as $value) {
        if (!is_string($value) || !ctype_digit($value) || (int) $value <= 0) {
            throw new FormError('Select valid equipment units.');
        }
        $ids[] = (int) $value;
    }
    $ids = array_unique($ids);
    sort($ids);
    transaction(function () use ($user, $slot, $purpose, $ids): void {
        locked_user($user);
        if ((latest_clearance((int) $user['user_id'])['status'] ?? '') !== 'APPROVED') {
            throw new FormError('Approved borrowing clearance is required.');
        }
        if (has_restriction((int) $user['user_id'], 'borrowing', $slot)) {
            throw new FormError('A laboratory restriction prevents this borrowing request.');
        }
        foreach ($ids as $id) {
            query('SELECT equipment_id FROM equipment WHERE equipment_id = ? FOR UPDATE', [$id]);
            $unit = query("SELECT e.equipment_id FROM equipment e JOIN labs l USING (lab_id)
                WHERE e.equipment_id = ? AND e.approval_status = 'APPROVED'
                AND e.service_status = 'SERVICEABLE' AND l.status = 'ACTIVE'", [$id])->fetch();
            if (!$unit || !equipment_available($id, $slot)) {
                throw new FormError('One or more selected units are unavailable. Search again to update the list.');
            }
        }
        query('INSERT INTO borrowings (student_id, requested_start_at, requested_end_at, purpose, qr_reference)
            VALUES (?,?,?,?,?)', [$user['user_id'], ...$slot, $purpose, resource_reference('BR')]);
        $borrowing = (int) db()->lastInsertId();
        foreach ($ids as $id) {
            query('INSERT INTO borrowing_items (borrowing_id, equipment_id) VALUES (?,?)', [$borrowing, $id]);
        }
    });
    set_flash('Equipment request confirmed. Keep the reference for collection.');
    redirect('loans');
}

function cancel_borrowing(array $user): void
{
    $updated = query("UPDATE borrowings SET status = 'CANCELLED', cancelled_at = NOW()
        WHERE borrowing_id = ? AND student_id = ? AND status = 'CONFIRMED'",
        [(int) input('borrowing_id'), $user['user_id']]);
    if (!$updated->rowCount()) {
        throw new FormError('Only your uncollected requests can be cancelled.');
    }
    set_flash('Borrowing request cancelled.');
    redirect('loans');
}

// Students may change the purpose of their own request until it is collected.
function update_borrowing_purpose(array $user): void
{
    $borrowingId = (int) input('borrowing_id');
    $purpose = field('purpose', 'Purpose', 500);
    transaction(function () use ($user, $borrowingId, $purpose): void {
        locked_user($user);
        $borrowing = query("SELECT borrowing_id FROM borrowings
            WHERE borrowing_id = ? AND student_id = ? AND status = 'CONFIRMED' FOR UPDATE",
            [$borrowingId, $user['user_id']])->fetch();
        if (!$borrowing) {
            throw new FormError('Only the purpose of your own uncollected requests can be edited.');
        }
        query('UPDATE borrowings SET purpose = ? WHERE borrowing_id = ? AND student_id = ?',
            [$purpose, $borrowingId, $user['user_id']]);
        audit((int) $user['user_id'], 'borrowings', $borrowingId, 'UPDATE_PURPOSE', 'Updated borrowing purpose before pickup.');
    });
    set_flash('Borrowing purpose updated.');
    redirect('loans');
}

// A cancelled, uncollected request can be permanently removed for the CRUD
// delete demonstration. Active and closed loans remain immutable history.
function delete_cancelled_borrowing(array $user): void
{
    $borrowingId = (int) input('borrowing_id');
    transaction(function () use ($user, $borrowingId): void {
        locked_user($user);
        $borrowing = query("SELECT borrowing_id, qr_reference FROM borrowings
            WHERE borrowing_id = ? AND student_id = ? AND status = 'CANCELLED' FOR UPDATE",
            [$borrowingId, $user['user_id']])->fetch();
        if (!$borrowing) {
            throw new FormError('Only your cancelled, uncollected requests can be permanently deleted.');
        }
        query('DELETE FROM borrowing_items WHERE borrowing_id = ?', [$borrowingId]);
        query('DELETE FROM borrowings WHERE borrowing_id = ? AND student_id = ?', [$borrowingId, $user['user_id']]);
        audit((int) $user['user_id'], 'borrowings', $borrowingId, 'DELETE_BORROWING',
            'Permanently deleted cancelled borrowing request ' . $borrowing['qr_reference'] . '.');
    });
    set_flash('Cancelled borrowing request permanently deleted.');
    redirect('loans');
}

// Module 3 desk workflow (FR303-FR306). Only technical staff can alter a
// request once it has been submitted, collect equipment, or record an
// inspection. Students continue to have a read-only history plus cancellation
// of an uncollected request.
function manage_borrowing_record(array $staff): void
{
    require_role($staff, ['TECHNICAL_STAFF']);
    $action = choice('action', ['update_request', 'checkout', 'inspect_return']);
    $reference = field('reference', 'Borrowing reference', 64);

    [$message, $target] = transaction(function () use ($staff, $action, $reference): array {
        locked_user($staff);
        $borrowing = query('SELECT * FROM borrowings WHERE qr_reference = ? FOR UPDATE', [$reference])->fetch();
        if (!$borrowing) {
            throw new HttpError('This borrowing request could not be found.', 404);
        }
        return match ($action) {
            'update_request' => correct_borrowing_request($staff, $borrowing),
            'checkout' => checkout_borrowing($staff, $borrowing),
            default => inspect_borrowing_item($staff, $borrowing),
        };
    });

    set_flash($message);
    redirect('loans', $target + ['reference' => $reference]);
}

// Staff correct only the pickup time; the return date is set once, at checkout.
function staff_borrowing_interval(array $borrowing): array
{
    $value = input('start');
    $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value);
    if (!$date || $date->format('Y-m-d\TH:i') !== $value) {
        throw new FormError('Enter a valid requested pickup date and time.');
    }
    $start = $date->format('Y-m-d H:i:s');
    if ($start >= $borrowing['requested_end_at']) {
        throw new FormError('The pickup time must be before the requested return time (' . date_label($borrowing['requested_end_at']) . ').');
    }
    return [$start, $borrowing['requested_end_at']];
}

function correct_borrowing_request(array $staff, array $borrowing): array
{
    if ($borrowing['status'] !== 'CONFIRMED') {
        throw new FormError('Only an uncollected borrowing request can be corrected.');
    }
    $slot = staff_borrowing_interval($borrowing);
    $items = query('SELECT equipment_id FROM borrowing_items WHERE borrowing_id = ? ORDER BY equipment_id FOR UPDATE',
        [$borrowing['borrowing_id']])->fetchAll(PDO::FETCH_COLUMN);
    if (!$items) {
        throw new FormError('This request has no equipment items.');
    }
    foreach ($items as $equipmentId) {
        query('SELECT equipment_id FROM equipment WHERE equipment_id = ? FOR UPDATE', [$equipmentId]);
        if (!equipment_available_except((int) $equipmentId, $slot, (int) $borrowing['borrowing_id'])) {
            throw new FormError('One or more units are no longer available for the corrected period.');
        }
    }
    query('UPDATE borrowings SET requested_start_at = ? WHERE borrowing_id = ?',
        [$slot[0], $borrowing['borrowing_id']]);
    audit((int) $staff['user_id'], 'borrowings', (int) $borrowing['borrowing_id'], 'CORRECT_REQUEST',
        'Corrected requested pickup time before pickup.');
    return ['Requested pickup time corrected.', []];
}

function equipment_available_except(int $equipmentId, array $slot, int $borrowingId): bool
{
    return !query("SELECT 1 FROM borrowing_items i JOIN borrowings b USING (borrowing_id)
        WHERE i.equipment_id = ? AND b.borrowing_id <> ? AND i.return_condition IS NULL AND (
            (b.status = 'ACTIVE' AND i.pickup_at IS NOT NULL)
            OR (b.status = 'CONFIRMED' AND b.requested_start_at < ? AND b.requested_end_at > ?)
        ) LIMIT 1", [$equipmentId, $borrowingId, $slot[1], $slot[0]])->fetchColumn();
}

function checkout_borrowing(array $staff, array $borrowing): array
{
    if ($borrowing['status'] !== 'CONFIRMED') {
        throw new FormError('Only a confirmed, uncollected request can be checked out.');
    }
    $deadlineInput = input('expected_return');
    $deadline = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $deadlineInput);
    if (!$deadline || $deadline->format('Y-m-d\TH:i') !== $deadlineInput || $deadline <= new DateTimeImmutable()) {
        throw new FormError('Enter an expected return time after the current time.');
    }
    $expectedReturn = $deadline->format('Y-m-d H:i:s');
    $custody = [date('Y-m-d H:i:s'), $expectedReturn];
    // A deadline other than the student's requested return time needs the student's in-person agreement.
    $revised = $expectedReturn !== date('Y-m-d H:i:00', strtotime($borrowing['requested_end_at']));
    if ($revised && input('deadline_agreed') !== '1') {
        throw new FormError('The return deadline differs from the requested return time. Confirm that the student has agreed to the revised deadline in person.');
    }

    // The student must still be eligible at the desk, not only when the request was made.
    $studentId = (int) $borrowing['student_id'];
    $student = query('SELECT account_status FROM users WHERE user_id = ? FOR UPDATE', [$studentId])->fetch();
    if (!$student || $student['account_status'] !== 'ACTIVE') {
        throw new FormError('Checkout blocked: the student account is no longer active.');
    }
    if ((latest_clearance($studentId)['status'] ?? '') !== 'APPROVED') {
        throw new FormError('Checkout blocked: the student no longer holds approved borrowing clearance.');
    }
    if (has_restriction($studentId, 'borrowing', $custody)) {
        throw new FormError('Checkout blocked: an active penalty restriction prevents this student from borrowing equipment.');
    }
    $items = query('SELECT i.borrowing_item_id, i.equipment_id, e.asset_tag FROM borrowing_items i
        JOIN equipment e USING (equipment_id) WHERE i.borrowing_id = ? ORDER BY i.borrowing_item_id FOR UPDATE',
        [$borrowing['borrowing_id']])->fetchAll();
    if (!$items) {
        throw new FormError('This request has no equipment items.');
    }
    foreach ($items as $item) {
        $unit = query("SELECT approval_status, service_status FROM equipment WHERE equipment_id = ? FOR UPDATE",
            [$item['equipment_id']])->fetch();
        if (!$unit || $unit['approval_status'] !== 'APPROVED' || $unit['service_status'] !== 'SERVICEABLE') {
            throw new FormError($item['asset_tag'] . ' is not serviceable for checkout.');
        }
        // Same overlap rule as a request: the unit must stay free from now until the expected return.
        if (!equipment_available_except((int) $item['equipment_id'], $custody, (int) $borrowing['borrowing_id'])) {
            $next = query("SELECT b.requested_start_at FROM borrowing_items i JOIN borrowings b USING (borrowing_id)
                WHERE i.equipment_id = ? AND b.borrowing_id <> ? AND b.status = 'CONFIRMED' AND b.requested_end_at > ?
                AND b.requested_start_at < ? ORDER BY b.requested_start_at LIMIT 1",
                [$item['equipment_id'], $borrowing['borrowing_id'], $custody[0], $custody[1]])->fetchColumn();
            throw new FormError($item['asset_tag'] . ($next
                ? ' is reserved by another request from ' . date_label($next) . '. Choose an expected return time before then.'
                : ' is still on loan under another borrowing record.'));
        }
    }
    query('UPDATE borrowing_items SET pickup_at = NOW(), expected_return_at = ? WHERE borrowing_id = ? AND pickup_at IS NULL',
        [$expectedReturn, $borrowing['borrowing_id']]);
    // The agreed deadline becomes the borrowing's return date. A pickup earlier than the
    // requested start moves the start to now, so the period stays valid.
    query("UPDATE borrowings SET requested_start_at = LEAST(requested_start_at, NOW()), requested_end_at = ?, status = 'ACTIVE'
        WHERE borrowing_id = ? AND status = 'CONFIRMED'",
        [$expectedReturn, $borrowing['borrowing_id']]);
    audit((int) $staff['user_id'], 'borrowings', (int) $borrowing['borrowing_id'], 'CHECKOUT',
        'Checked out ' . count($items) . ' unit(s); return date ' . $expectedReturn
        . ($revised ? ' (revised from ' . $borrowing['requested_end_at'] . ', agreed with student in person)' : '') . '.');
    return ['Equipment checkout recorded.', []];
}

function inspect_borrowing_item(array $staff, array $borrowing): array
{
    if ($borrowing['status'] !== 'ACTIVE') {
        throw new FormError('Only active borrowing records can be inspected for return.');
    }
    $itemId = (int) input('borrowing_item_id');
    $condition = choice('return_condition', ['GOOD', 'MINOR_DAMAGE', 'SEVERE_DAMAGE', 'MISSING']);
    $note = field('inspection_note', 'Inspection note', 1000, $condition !== 'GOOD');
    $item = query('SELECT i.*, e.asset_tag, e.service_status FROM borrowing_items i JOIN equipment e USING (equipment_id)
        WHERE i.borrowing_item_id = ? AND i.borrowing_id = ? FOR UPDATE', [$itemId, $borrowing['borrowing_id']])->fetch();
    if (!$item || !$item['pickup_at'] || $item['return_condition'] !== null) {
        throw new FormError('This item is not awaiting a return inspection.');
    }

    if ($condition === 'MISSING') {
        query("UPDATE borrowing_items SET return_condition = 'MISSING', inspection_note = ? WHERE borrowing_item_id = ?",
            [$note, $itemId]);
        query("UPDATE equipment SET service_status = 'MISSING' WHERE equipment_id = ?", [$item['equipment_id']]);
    } else {
        query('UPDATE borrowing_items SET returned_at = NOW(), return_condition = ?, inspection_note = ? WHERE borrowing_item_id = ?',
            [$condition, $note, $itemId]);
        if ($condition !== 'GOOD') {
            query("UPDATE equipment SET service_status = 'MAINTENANCE' WHERE equipment_id = ?", [$item['equipment_id']]);
        }
    }

    if ($condition !== 'GOOD') {
        create_equipment_violation((int) $borrowing['student_id'], $itemId, 'DAMAGE_LOSS', $condition, $item['asset_tag']);
    }
    if ($condition !== 'MISSING' && $item['expected_return_at'] < date('Y-m-d H:i:s')) {
        create_equipment_violation((int) $borrowing['student_id'], $itemId, 'LATE_RETURN', 'LATE_RETURN', $item['asset_tag']);
    }

    $remaining = (int) query('SELECT COUNT(*) FROM borrowing_items WHERE borrowing_id = ? AND return_condition IS NULL',
        [$borrowing['borrowing_id']])->fetchColumn();
    if ($remaining === 0) {
        query("UPDATE borrowings SET status = 'CLOSED' WHERE borrowing_id = ? AND status = 'ACTIVE'", [$borrowing['borrowing_id']]);
    }
    audit((int) $staff['user_id'], 'borrowing_items', $itemId, 'RETURN_INSPECTION',
        $condition === 'MISSING' ? 'Recorded missing item ' . $item['asset_tag'] . '.' : 'Returned ' . $item['asset_tag'] . ' as ' . $condition . '.');
    return [$remaining ? 'Return inspection recorded. Other items remain active.' : 'Return inspection recorded and borrowing closed.', []];
}

function create_equipment_violation(int $studentId, int $itemId, string $type, string $condition, string $assetTag): void
{
    $description = match ($type) {
        'LATE_RETURN' => "$assetTag was returned after its recorded deadline.",
        default => "$assetTag was recorded as " . label($condition) . ' during return inspection.',
    };
    query('INSERT INTO violations (user_id, borrowing_item_id, violation_type, occurred_at, description, source_reference)
        VALUES (?,?,?,?,?,?) ON DUPLICATE KEY UPDATE violation_id = violation_id',
        [$studentId, $itemId, $type, date('Y-m-d H:i:s'), $description, 'BI-' . $itemId . '-' . $type]);
}
