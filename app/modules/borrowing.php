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
