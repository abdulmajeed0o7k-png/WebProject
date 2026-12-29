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

// Escapes LIKE wildcards so a search for "50%" or "FK_NET" matches those characters literally.
function like_pattern(string $text): string
{
    return '%' . addcslashes($text, '\\%_') . '%';
}

// Borrowing statuses a history filter accepts. OVERDUE is derived: an active item past its deadline.
const BORROWING_FILTERS = ['CONFIRMED', 'ACTIVE', 'OVERDUE', 'CLOSED', 'CANCELLED'];

// Validated history filters from a query string (FR306 search). Invalid values become errors, not silent matches.
function borrowing_filters(array $source): array
{
    $filters = ['q' => mb_substr(input('q', $source), 0, 100), 'status' => input('status', $source),
        'from' => input('from', $source), 'to' => input('to', $source), 'error' => ''];
    if ($filters['status'] !== '' && !in_array($filters['status'], BORROWING_FILTERS, true)) {
        $filters['status'] = '';
        $filters['error'] = 'Choose a status from the list.';
    }
    foreach (['from', 'to'] as $key) {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $filters[$key]);
        if ($filters[$key] !== '' && (!$date || $date->format('Y-m-d') !== $filters[$key])) {
            $filters[$key] = '';
            $filters['error'] = 'Enter dates in the format YYYY-MM-DD.';
        }
    }
    if ($filters['from'] !== '' && $filters['to'] !== '' && $filters['from'] > $filters['to']) {
        $filters['error'] = 'The "from" date must be on or before the "to" date.';
        $filters['to'] = '';
    }
    return $filters;
}

// One row per borrowing item, joined with its request, student, unit and model. A student sees only their own
// requests. Filters match a whole request: if any of its items matches the search, every item is listed.
function borrowing_rows(array $user, array $filters = [], string $reference = ''): array
{
    $where = [];
    $params = [];
    if ($user['role'] === 'STUDENT') {
        $where[] = 'b.student_id = ?';
        $params[] = $user['user_id'];
    }
    if ($reference !== '') {
        $where[] = 'b.qr_reference = ?';
        $params[] = $reference;
    }
    if (($filters['q'] ?? '') !== '') {
        $pattern = like_pattern($filters['q']);
        $studentMatch = $user['role'] === 'STUDENT' ? '' : ' OR su.full_name LIKE ? OR su.university_id LIKE ?';
        $where[] = "b.borrowing_id IN (SELECT si.borrowing_id FROM borrowing_items si
            JOIN borrowings sb ON sb.borrowing_id = si.borrowing_id JOIN users su ON su.user_id = sb.student_id
            JOIN equipment se ON se.equipment_id = si.equipment_id JOIN equipment_models sm ON sm.model_id = se.model_id
            WHERE sb.qr_reference LIKE ? OR sb.purpose LIKE ? OR sm.model_name LIKE ? OR se.asset_tag LIKE ? OR sm.category LIKE ?$studentMatch)";
        array_push($params, ...array_fill(0, $studentMatch ? 7 : 5, $pattern));
    }
    if (($filters['status'] ?? '') === 'OVERDUE') {
        $where[] = "b.status = 'ACTIVE' AND EXISTS (SELECT 1 FROM borrowing_items oi WHERE oi.borrowing_id = b.borrowing_id
            AND oi.pickup_at IS NOT NULL AND oi.return_condition IS NULL AND oi.expected_return_at < NOW())";
    } elseif (($filters['status'] ?? '') !== '') {
        $where[] = 'b.status = ?';
        $params[] = $filters['status'];
    }
    // The date range applies to the requested borrowing period: requests overlapping the chosen days.
    if (($filters['from'] ?? '') !== '') {
        $where[] = 'b.requested_end_at >= ?';
        $params[] = $filters['from'] . ' 00:00:00';
    }
    if (($filters['to'] ?? '') !== '') {
        $where[] = 'b.requested_start_at < ?';
        $params[] = date('Y-m-d', strtotime($filters['to'] . ' +1 day')) . ' 00:00:00';
    }
    $sql = 'SELECT b.*, u.full_name, u.university_id, i.borrowing_item_id, i.equipment_id, i.expected_return_at,
        i.pickup_at, i.returned_at, i.return_condition, i.inspection_note, e.asset_tag, e.service_status,
        e.approval_status, m.model_name, m.category
        FROM borrowings b JOIN users u ON u.user_id = b.student_id JOIN borrowing_items i USING (borrowing_id)
        JOIN equipment e USING (equipment_id) JOIN equipment_models m USING (model_id)'
        . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
        . ' ORDER BY b.created_at DESC, b.borrowing_id DESC, i.borrowing_item_id';
    return query($sql, $params)->fetchAll();
}

// The record's change history, oldest first, from the audit log: request, edits, checkout, inspections, cancellation.
function borrowing_history(int $borrowingId): array
{
    return query("SELECT a.action, a.description, a.created_at, u.full_name, u.role FROM audit_logs a
        LEFT JOIN users u ON u.user_id = a.user_id
        WHERE (a.table_name = 'borrowings' AND a.record_id = ?)
            OR (a.table_name = 'borrowing_items' AND a.record_id IN (SELECT borrowing_item_id FROM borrowing_items WHERE borrowing_id = ?))
        ORDER BY a.created_at, a.audit_id", [$borrowingId, $borrowingId])->fetchAll();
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
    $reference = transaction(function () use ($user, $slot, $purpose, $ids): string {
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
        audit((int) $user['user_id'], 'borrowings', $borrowing, 'CREATE_REQUEST',
            'Requested ' . count($ids) . ' unit(s) from ' . $slot[0] . ' to ' . $slot[1] . '.');
        return query('SELECT qr_reference FROM borrowings WHERE borrowing_id = ?', [$borrowing])->fetchColumn();
    });
    set_flash('Equipment request confirmed. Show this QR code or reference at the borrowing desk to collect it.');
    redirect('loans', ['reference' => $reference]);
}

// An uncollected request must not hold equipment when its student can no longer collect it. The student account must be
// active, with approved clearance and no borrowing restriction in the period. Equipment already collected is not touched.
function release_blocked_requests(): void
{
    $requests = query("SELECT b.borrowing_id, b.student_id, b.requested_start_at, b.requested_end_at, u.account_status,
        (SELECT c.status FROM borrowing_clearances c WHERE c.student_id = b.student_id ORDER BY c.clearance_id DESC LIMIT 1) AS clearance
        FROM borrowings b JOIN users u ON u.user_id = b.student_id WHERE b.status = 'CONFIRMED' AND b.requested_end_at > NOW()")->fetchAll();
    foreach ($requests as $request) {
        $period = [max(date('Y-m-d H:i:s'), $request['requested_start_at']), $request['requested_end_at']];
        $reason = match (true) {
            $request['account_status'] !== 'ACTIVE' => 'the student account is not active',
            $request['clearance'] !== 'APPROVED' => 'the student no longer has approved borrowing clearance',
            has_restriction((int) $request['student_id'], 'borrowing', $period) => 'the student has a borrowing restriction',
            default => '',
        };
        if ($reason !== '') {
            transaction(fn () => cancel_uncollected(null, (int) $request['borrowing_id'], "Cancelled automatically because $reason."));
        }
    }
}

// Cancellation is the logical delete: the record and its items stay as history and free the units.
function cancel_uncollected(?int $actor, int $borrowingId, string $reason): bool
{
    $cancelled = query("UPDATE borrowings SET status = 'CANCELLED', cancelled_at = NOW() WHERE borrowing_id = ? AND status = 'CONFIRMED'",
        [$borrowingId])->rowCount() === 1;
    if ($cancelled) {
        audit($actor, 'borrowings', $borrowingId, 'CANCEL_REQUEST', $reason);
    }
    return $cancelled;
}

// Staff free the units of a student who did not come. Before the pickup time, only the student can cancel.
function cancel_missed_request(array $staff, array $borrowing): array
{
    if ($borrowing['requested_start_at'] > date('Y-m-d H:i:s')) {
        throw new FormError('This request can be cancelled at the desk only after its pickup time has passed.');
    }
    if (!cancel_uncollected((int) $staff['user_id'], (int) $borrowing['borrowing_id'], 'Cancelled by Lab Technical Staff because the equipment was not collected.')) {
        throw new FormError('Only an uncollected request can be cancelled.');
    }
    return ['Request cancelled. Its units are free for other students.', []];
}

function cancel_borrowing(array $user): void
{
    $borrowingId = (int) input('borrowing_id');
    transaction(function () use ($user, $borrowingId): void {
        locked_user($user);
        $borrowing = query("SELECT borrowing_id FROM borrowings
            WHERE borrowing_id = ? AND student_id = ? AND status = 'CONFIRMED' FOR UPDATE",
            [$borrowingId, $user['user_id']])->fetch();
        if (!$borrowing) {
            throw new FormError('Only your uncollected requests can be cancelled.');
        }
        cancel_uncollected((int) $user['user_id'], $borrowingId, 'Cancelled the request before pickup.');
    });
    set_flash('Borrowing request cancelled. The units are free for other students.');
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
    $action = choice('action', ['update_request', 'cancel_missed', 'checkout', 'inspect_return', 'inspect_returns']);
    $reference = field('reference', 'Borrowing reference', 64);

    [$message, $target] = transaction(function () use ($staff, $action, $reference): array {
        locked_user($staff);
        $borrowing = query('SELECT * FROM borrowings WHERE qr_reference = ? FOR UPDATE', [$reference])->fetch();
        if (!$borrowing) {
            throw new HttpError('This borrowing request could not be found.', 404);
        }
        return match ($action) {
            'update_request' => correct_borrowing_request($staff, $borrowing),
            'cancel_missed' => cancel_missed_request($staff, $borrowing),
            'checkout' => checkout_borrowing($staff, $borrowing),
            'inspect_returns' => inspect_borrowing_items($staff, $borrowing),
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
        throw new FormError('Only a confirmed, uncollected request can be collected.');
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
        throw new FormError('Collection blocked: the student account is no longer active.');
    }
    if ((latest_clearance($studentId)['status'] ?? '') !== 'APPROVED') {
        throw new FormError('Collection blocked: the student no longer holds approved borrowing clearance.');
    }
    if (has_restriction($studentId, 'borrowing', $custody)) {
        throw new FormError('Collection blocked: an active penalty restriction prevents this student from borrowing equipment.');
    }
    $items = query('SELECT i.borrowing_item_id, i.equipment_id, e.asset_tag FROM borrowing_items i
        JOIN equipment e USING (equipment_id) WHERE i.borrowing_id = ? ORDER BY i.borrowing_item_id FOR UPDATE',
        [$borrowing['borrowing_id']])->fetchAll();
    if (!$items) {
        throw new FormError('This request has no equipment items.');
    }
    // The desk confirms the student's identity and that each physical unit matches its asset tag.
    if (input('identity_checked') !== '1') {
        throw new FormError('Confirm that you checked the student\'s identity card against the request.');
    }
    $verified = array_map('strval', is_array($_POST['verified_items'] ?? null) ? $_POST['verified_items'] : []);
    foreach ($items as $item) {
        if (!in_array((string) $item['borrowing_item_id'], $verified, true)) {
            throw new FormError('Verify every unit against its asset tag before collection. ' . $item['asset_tag'] . ' is not verified.');
        }
    }
    foreach ($items as $item) {
        $unit = query("SELECT approval_status, service_status FROM equipment WHERE equipment_id = ? FOR UPDATE",
            [$item['equipment_id']])->fetch();
        if (!$unit || $unit['approval_status'] !== 'APPROVED' || $unit['service_status'] !== 'SERVICEABLE') {
            throw new FormError($item['asset_tag'] . ' is not serviceable, so it cannot be collected.');
        }
        // Same overlap rule as a request: the unit must stay free from now until the expected return.
        if (!equipment_available_except((int) $item['equipment_id'], $custody, (int) $borrowing['borrowing_id'])) {
            $next = query("SELECT b.qr_reference, b.requested_start_at FROM borrowing_items i JOIN borrowings b USING (borrowing_id)
                WHERE i.equipment_id = ? AND b.borrowing_id <> ? AND b.status = 'CONFIRMED' AND b.requested_end_at > ?
                AND b.requested_start_at < ? ORDER BY b.requested_start_at LIMIT 1",
                [$item['equipment_id'], $borrowing['borrowing_id'], $custody[0], $custody[1]])->fetch();
            throw new FormError($item['asset_tag'] . match (true) {
                !$next => ' is still on loan under another borrowing record.',
                $next['requested_start_at'] <= $custody[0] => ' is held by request ' . $next['qr_reference'] . ', which was not collected. Open that request and cancel it first.',
                default => ' is reserved by request ' . $next['qr_reference'] . ' from ' . date_label($next['requested_start_at']) . '. Choose an expected return time before then.',
            });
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
        'Collected ' . count($items) . ' unit(s); return date ' . $expectedReturn
        . ($revised ? ' (revised from ' . $borrowing['requested_end_at'] . ', agreed with student in person)' : '') . '.');
    return ['Equipment collected. The pickup time is recorded.', []];
}

// One item per request (kept for direct use); the desk form posts several items at once to inspect_borrowing_items().
function inspect_borrowing_item(array $staff, array $borrowing): array
{
    if ($borrowing['status'] !== 'ACTIVE') {
        throw new FormError('Only active borrowing records can be inspected for return.');
    }
    $condition = choice('return_condition', ['GOOD', 'MINOR_DAMAGE', 'SEVERE_DAMAGE', 'MISSING']);
    $note = field('inspection_note', 'Inspection note', 1000, $condition !== 'GOOD');
    $remaining = record_item_inspection($staff, $borrowing, (int) input('borrowing_item_id'), $condition, $note);
    return [$remaining ? 'Return inspection recorded. Other items remain active.' : 'Return inspection recorded and borrowing closed.', []];
}

// Full or partial return (FR304): every selected item gets a condition and, unless it is good, a note.
// All selected items are saved together or, if any is invalid, none are.
function inspect_borrowing_items(array $staff, array $borrowing): array
{
    if ($borrowing['status'] !== 'ACTIVE') {
        throw new FormError('Only active borrowing records can be inspected for return.');
    }
    $posted = $_POST['items'] ?? null;
    if (!is_array($posted)) {
        throw new FormError('Select at least one returned or missing item to inspect.');
    }
    $chosen = [];
    foreach ($posted as $itemId => $values) {
        if (!is_array($values) || ($values['selected'] ?? '') !== '1') {
            continue;
        }
        if (!ctype_digit((string) $itemId)) {
            throw new FormError('Select valid borrowing items.');
        }
        $condition = $values['condition'] ?? '';
        if (!is_string($condition) || !in_array($condition, ['GOOD', 'MINOR_DAMAGE', 'SEVERE_DAMAGE', 'MISSING'], true)) {
            throw new FormError('Choose a return condition for every selected item.');
        }
        $note = trim(is_string($values['note'] ?? null) ? $values['note'] : '');
        if (mb_strlen($note) > 1000) {
            throw new FormError('Inspection notes must be 1000 characters or fewer.');
        }
        if ($condition !== 'GOOD' && $note === '') {
            throw new FormError('Add an inspection note for every damaged or missing item.');
        }
        $chosen[(int) $itemId] = [$condition, $note];
    }
    if (!$chosen) {
        throw new FormError('Select at least one returned or missing item to inspect.');
    }
    ksort($chosen);
    $remaining = 0;
    foreach ($chosen as $itemId => [$condition, $note]) {
        $remaining = record_item_inspection($staff, $borrowing, $itemId, $condition, $note);
    }
    $count = count($chosen);
    return [($count === 1 ? 'One item inspected.' : "$count items inspected.")
        . ($remaining ? " $remaining item(s) are still on loan." : ' All items are accounted for, so the borrowing is closed.'), []];
}

// Records one inspection and its consequences, and returns how many items are still awaiting inspection.
// Missing items get no return time; damaged or missing units leave service; violations go to Module 4.
function record_item_inspection(array $staff, array $borrowing, int $itemId, string $condition, string $note): int
{
    $item = query('SELECT i.*, e.asset_tag, e.service_status FROM borrowing_items i JOIN equipment e USING (equipment_id)
        WHERE i.borrowing_item_id = ? AND i.borrowing_id = ? FOR UPDATE', [$itemId, $borrowing['borrowing_id']])->fetch();
    if (!$item || !$item['pickup_at'] || $item['return_condition'] !== null) {
        throw new FormError('An item is not awaiting a return inspection. Reload the record and try again.');
    }
    $note = $note === '' ? null : $note;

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
    $late = $condition !== 'MISSING' && $item['expected_return_at'] < date('Y-m-d H:i:s');
    if ($late) {
        create_equipment_violation((int) $borrowing['student_id'], $itemId, 'LATE_RETURN', 'LATE_RETURN', $item['asset_tag']);
    }

    $remaining = (int) query('SELECT COUNT(*) FROM borrowing_items WHERE borrowing_id = ? AND return_condition IS NULL',
        [$borrowing['borrowing_id']])->fetchColumn();
    if ($remaining === 0) {
        query("UPDATE borrowings SET status = 'CLOSED' WHERE borrowing_id = ? AND status = 'ACTIVE'", [$borrowing['borrowing_id']]);
    }
    audit((int) $staff['user_id'], 'borrowing_items', $itemId, 'RETURN_INSPECTION',
        ($condition === 'MISSING' ? 'Recorded ' . $item['asset_tag'] . ' as missing.' : 'Returned ' . $item['asset_tag'] . ' as ' . label($condition) . ($late ? ', after its deadline.' : '.'))
        . ($remaining === 0 ? ' Borrowing closed.' : ''));
    return $remaining;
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

// Borrowing time of one item, in seconds: pickup to return for returned items, pickup to now for items still on
// loan, and nothing for missing items (they have no return time) or items never collected.
const BORROWED_SECONDS = "CASE WHEN i.pickup_at IS NULL OR i.return_condition = 'MISSING' THEN 0
    WHEN i.returned_at IS NOT NULL THEN TIMESTAMPDIFF(SECOND, i.pickup_at, i.returned_at)
    ELSE GREATEST(TIMESTAMPDIFF(SECOND, i.pickup_at, NOW()), 0) END";

// The reporting period from a query string: whole days, at most two years, defaulting to the last 12 months.
function report_period(array $source): array
{
    $defaultFrom = date('Y-m-01', strtotime('first day of -11 month'));
    $defaultTo = date('Y-m-d');
    $from = input('from', $source) ?: $defaultFrom;
    $to = input('to', $source) ?: $defaultTo;
    $valid = fn (string $day): bool => ($parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $day)) && $parsed->format('Y-m-d') === $day;
    $error = '';
    if (!$valid($from) || !$valid($to)) {
        $error = 'Enter the reporting period as two valid dates.';
    } elseif ($from > $to) {
        $error = 'The start of the reporting period must be on or before its end.';
    } elseif (strtotime($to) - strtotime($from) > 731 * 86400) {
        $error = 'Choose a reporting period of up to two years.';
    }
    if ($error) {
        [$from, $to] = [$defaultFrom, $defaultTo];
    }
    return ['from' => $from, 'to' => $to, 'end' => date('Y-m-d', strtotime($to . ' +1 day')), 'error' => $error];
}

// FR307 student dashboard data. Period figures cover requests made in [from, end); custody lists are as of now.
function student_borrowing_report(int $studentId, array $period): array
{
    $range = [$studentId, $period['from'] . ' 00:00:00', $period['end'] . ' 00:00:00'];

    // S1, single table: requests by status.
    $byStatus = query('SELECT status, COUNT(*) AS requests FROM borrowings
        WHERE student_id = ? AND created_at >= ? AND created_at < ? GROUP BY status ORDER BY requests DESC, status', $range)
        ->fetchAll(PDO::FETCH_KEY_PAIR);

    // S2, single table: requests made in each month of the period, with empty months shown as zero.
    $months = [];
    for ($month = date('Y-m', strtotime($period['from'])); $month <= date('Y-m', strtotime($period['to']));
        $month = date('Y-m', strtotime($month . '-01 +1 month'))) {
        $months[$month] = 0;
    }
    foreach (query("SELECT DATE_FORMAT(created_at, '%Y-%m') AS month, COUNT(*) AS requests FROM borrowings
        WHERE student_id = ? AND created_at >= ? AND created_at < ? GROUP BY month", $range)->fetchAll() as $row) {
        $months[$row['month']] = (int) $row['requests'];
    }

    // J3, join: items and borrowing hours per equipment category (COUNT and SUM).
    $byCategory = query('SELECT m.category, COUNT(*) AS items, ROUND(SUM(' . BORROWED_SECONDS . ') / 3600, 2) AS hours
        FROM borrowing_items i JOIN borrowings b ON b.borrowing_id = i.borrowing_id
        JOIN equipment e ON e.equipment_id = i.equipment_id JOIN equipment_models m ON m.model_id = e.model_id
        WHERE b.student_id = ? AND b.created_at >= ? AND b.created_at < ?
        GROUP BY m.category ORDER BY hours DESC, items DESC, m.category', $range)->fetchAll();

    // Totals for the period (COUNT and SUM over borrowings joined with their items).
    $totals = query("SELECT COUNT(DISTINCT b.borrowing_id) AS requests, COUNT(i.borrowing_item_id) AS items,
        COUNT(CASE WHEN i.pickup_at IS NOT NULL THEN 1 END) AS collected,
        COALESCE(SUM(" . BORROWED_SECONDS . "), 0) / 3600 AS hours
        FROM borrowings b JOIN borrowing_items i ON i.borrowing_id = b.borrowing_id
        WHERE b.student_id = ? AND b.created_at >= ? AND b.created_at < ?", $range)->fetch();

    // J1, join: every item in the student's custody now, with its deadline and home laboratory.
    $custody = query("SELECT b.qr_reference, m.model_name, m.category, e.asset_tag, l.lab_name, i.pickup_at, i.expected_return_at,
        TIMESTAMPDIFF(MINUTE, NOW(), i.expected_return_at) AS minutes_left
        FROM borrowing_items i JOIN borrowings b ON b.borrowing_id = i.borrowing_id
        JOIN equipment e ON e.equipment_id = i.equipment_id JOIN equipment_models m ON m.model_id = e.model_id
        JOIN labs l ON l.lab_id = e.lab_id
        WHERE b.student_id = ? AND b.status = 'ACTIVE' AND i.pickup_at IS NOT NULL AND i.return_condition IS NULL
        ORDER BY i.expected_return_at, e.asset_tag", [$studentId])->fetchAll();

    // J2, join: the overdue subset, with how long each item has been overdue.
    $overdue = query("SELECT b.qr_reference, m.model_name, e.asset_tag, i.expected_return_at,
        TIMESTAMPDIFF(MINUTE, i.expected_return_at, NOW()) AS minutes_overdue
        FROM borrowing_items i JOIN borrowings b ON b.borrowing_id = i.borrowing_id
        JOIN equipment e ON e.equipment_id = i.equipment_id JOIN equipment_models m ON m.model_id = e.model_id
        WHERE b.student_id = ? AND b.status = 'ACTIVE' AND i.pickup_at IS NOT NULL AND i.return_condition IS NULL
            AND i.expected_return_at < NOW()
        ORDER BY minutes_overdue DESC, e.asset_tag", [$studentId])->fetchAll();

    // J4, join: inspected items in the period, newest first, with their recorded condition (borrowing history).
    $returns = query("SELECT b.qr_reference, m.model_name, e.asset_tag, i.pickup_at, i.returned_at, i.expected_return_at,
        i.return_condition, ROUND((" . BORROWED_SECONDS . ") / 3600, 2) AS hours,
        (i.returned_at IS NOT NULL AND i.returned_at > i.expected_return_at) AS late
        FROM borrowing_items i JOIN borrowings b ON b.borrowing_id = i.borrowing_id
        JOIN equipment e ON e.equipment_id = i.equipment_id JOIN equipment_models m ON m.model_id = e.model_id
        WHERE b.student_id = ? AND b.created_at >= ? AND b.created_at < ? AND i.return_condition IS NOT NULL
        ORDER BY COALESCE(i.returned_at, i.pickup_at) DESC LIMIT 10", $range)->fetchAll();

    return compact('byStatus', 'months', 'byCategory', 'totals', 'custody', 'overdue', 'returns');
}

// A duration in minutes as "2 d 3 h", "4 h 10 min" or "25 min".
function minutes_label(int $minutes): string
{
    $minutes = abs($minutes);
    $days = intdiv($minutes, 1440);
    $hours = intdiv($minutes % 1440, 60);
    return $days ? "$days d $hours h" : ($hours ? "$hours h " . ($minutes % 60) . ' min' : ($minutes % 60) . ' min');
}
