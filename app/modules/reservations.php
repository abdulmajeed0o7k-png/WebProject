<?php
declare(strict_types=1);

const BOOKING_OWNER_CANCEL_NOTE = 'Cancelled by the account holder';

function reservation_rows(array $user, bool $upcoming = false): array
{
    $params = [];
    $where = [];
    if ($user['role'] !== 'LAB_ADMIN') {
        $where[] = 'b.user_id = ?';
        $params[] = $user['user_id'];
    }
    if ($upcoming) {
        $where[] = "b.status IN ('CONFIRMED','CHECKED_IN') AND b.end_at >= NOW()";
    }
    $filter = $where ? 'WHERE ' . implode(' AND ', $where) : '';
    $sort = $upcoming ? 'ASC' : 'DESC';
    return query("SELECT b.*, s.space_name, s.space_type, l.lab_name, u.full_name FROM lab_bookings b
        JOIN lab_spaces s USING (space_id) JOIN labs l USING (lab_id) JOIN users u USING (user_id)
        $filter ORDER BY b.start_at $sort", $params)->fetchAll();
}

function listed_spaces(array $filters = [], ?array $interval = null): array
{
    $sql = "SELECT s.*, l.lab_name, l.location FROM lab_spaces s JOIN labs l USING (lab_id)
        LEFT JOIN lab_spaces room ON s.parent_room_id = room.space_id
        WHERE s.status = 'ACTIVE' AND l.status = 'ACTIVE'
        AND (room.space_id IS NULL OR room.status = 'ACTIVE')";
    $params = [];
    if ($lab = input('lab', $filters)) {
        $sql .= ' AND s.lab_id = ?';
        $params[] = $lab;
    }
    if ($type = input('type', $filters)) {
        $sql .= ' AND s.space_type = ?';
        $params[] = $type;
    }
    $spaces = query($sql . ' ORDER BY l.lab_name, s.space_type, s.space_name', $params)->fetchAll();
    if ($interval) {
        $spaces = array_values(array_filter($spaces, fn(array $space): bool => space_available($space, $interval)));
    }
    return $spaces;
}

function space_available(array $space, array $interval, int $exclude = 0): bool
{
    [$scope, $ids] = overlapping_space_scope($space);
    $clash = query("SELECT 1 FROM lab_closures c JOIN lab_spaces s USING (space_id)
        WHERE $scope AND c.status = 'ACTIVE' AND c.start_at < ? AND c.end_at > ? LIMIT 1",
        [...$ids, $interval[1], $interval[0]])->fetchColumn();
    if ($clash) {
        return false;
    }
    return !query("SELECT 1 FROM lab_bookings b JOIN lab_spaces s USING (space_id)
        WHERE $scope AND b.booking_id <> ? AND b.status IN ('CONFIRMED','CHECKED_IN')
        AND b.start_at < ? AND b.end_at > ? LIMIT 1",
        [...$ids, $exclude, $interval[1], $interval[0]])->fetchColumn();
}

function overlapping_space_scope(array $space): array
{
    $spaceId = (int) $space['space_id'];
    $roomId = (int) ($space['parent_room_id'] ?? $spaceId);
    $scope = $space['space_type'] === 'ROOM'
        ? '(s.space_id = ? OR s.parent_room_id = ?)'
        : '(s.space_id = ? OR s.space_id = ?)';
    return [$scope, [$spaceId, $roomId]];
}

function save_booking(array $user): void
{
    $slot = resource_interval($_POST);
    $purpose = field('purpose', 'Purpose', 255);
    $spaceId = filter_var(input('space_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $editId = array_key_exists('booking_id', $_POST)
        ? filter_var(input('booking_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
        : 0;
    if ($spaceId === false || $editId === false) {
        throw new FormError('Select a valid space and booking.');
    }
    transaction(function () use ($user, $slot, $purpose, $spaceId, $editId): void {
        locked_user($user);
        $space = query('SELECT space_id, parent_room_id, space_type FROM lab_spaces WHERE space_id = ?', [$spaceId])->fetch();
        if (!$space) {
            throw new FormError('Select an existing room or workstation.');
        }
        // All writes for a room and its workstations serialize on the same room row.
        query('SELECT space_id FROM lab_spaces WHERE space_id = ? FOR UPDATE', [$space['parent_room_id'] ?? $spaceId]);
        $space = query("SELECT s.space_id, s.parent_room_id, s.space_type FROM lab_spaces s
            JOIN labs l USING (lab_id) LEFT JOIN lab_spaces room ON room.space_id = s.parent_room_id
            WHERE s.space_id = ? AND s.status = 'ACTIVE' AND l.status = 'ACTIVE'
            AND (room.space_id IS NULL OR room.status = 'ACTIVE') FOR UPDATE", [$spaceId])->fetch();
        if (!$space || !space_available($space, $slot, $editId)) {
            throw new FormError('That space is unavailable for the selected time.');
        }
        if (has_restriction((int) $user['user_id'], 'booking', $slot)) {
            throw new FormError('A laboratory restriction prevents this reservation.');
        }
        if ($editId) {
            $updated = query("UPDATE lab_bookings SET start_at = ?, end_at = ?, purpose = ?
                WHERE booking_id = ? AND user_id = ? AND space_id = ? AND status = 'CONFIRMED' AND start_at > NOW()",
                [...$slot, $purpose, $editId, $user['user_id'], $spaceId]);
            if (!$updated->rowCount()) {
                throw new FormError('This booking is no longer editable or there are no changes to save.');
            }
        } else {
            query('INSERT INTO lab_bookings (user_id, space_id, start_at, end_at, purpose, qr_reference) VALUES (?,?,?,?,?,?)',
                [$user['user_id'], $spaceId, ...$slot, $purpose, resource_reference('BK')]);
        }
    });
    set_flash($editId ? 'Reservation updated.' : 'Your laboratory reservation is confirmed.');
    redirect('bookings');
}

function update_booking_session(array $user): void
{
    $id = filter_var(input('booking_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($id === false) {
        throw new FormError('Select a valid booking.');
    }
    $action = choice('action', ['cancel', 'check_in', 'check_out', 'delete_cancelled']);
    if ($action === 'delete_cancelled') {
        if (input('confirm_delete') !== '1') {
            throw new FormError('Confirm that you want to permanently delete this reservation.');
        }
        delete_cancelled_booking($user, $id);
        set_flash('Cancelled reservation permanently deleted.');
        redirect('bookings');
    }

    $change = match ($action) {
        'cancel' => ["status = 'CANCELLED', cancellation_reason = '" . BOOKING_OWNER_CANCEL_NOTE . "'",
            "status = 'CONFIRMED' AND start_at > NOW()", 'Reservation cancelled.'],
        'check_in' => ["status = 'CHECKED_IN', check_in_at = NOW()",
            "status = 'CONFIRMED' AND NOW() >= start_at AND NOW() < end_at", 'You are checked in.'],
        'check_out' => ["status = 'COMPLETED', check_out_at = NOW()", "status = 'CHECKED_IN'", 'You are checked out.'],
    };
    transaction(function () use ($user, $id, $action, $change): void {
        locked_user($user);
        if ($action === 'check_in') {
            $booking = query("SELECT s.space_id, s.parent_room_id, s.space_type, b.end_at
                FROM lab_bookings b JOIN lab_spaces s USING (space_id) WHERE b.booking_id = ? AND b.user_id = ?
                AND b.status = 'CONFIRMED' AND NOW() >= b.start_at AND NOW() < b.end_at", [$id, $user['user_id']])->fetch();
            if (!$booking) {
                throw new FormError('This reservation is outside its check-in window.');
            }
            query('SELECT space_id FROM lab_spaces WHERE space_id = ? FOR UPDATE',
                [$booking['parent_room_id'] ?? $booking['space_id']]);
            if (has_restriction((int) $user['user_id'], 'booking', [date('Y-m-d H:i:s'), $booking['end_at']])) {
                throw new FormError('A laboratory restriction prevents check-in.');
            }
            [$scope, $ids] = overlapping_space_scope($booking);
            if (query("SELECT 1 FROM lab_bookings b JOIN lab_spaces s USING (space_id)
                WHERE $scope AND b.status = 'CHECKED_IN' LIMIT 1", $ids)->fetchColumn()) {
                throw new FormError('Another session is still checked in to this space.');
            }
        }
        $updated = query("UPDATE lab_bookings SET {$change[0]} WHERE booking_id = ? AND user_id = ? AND {$change[1]}",
            [$id, $user['user_id']]);
        if (!$updated->rowCount()) {
            throw new FormError('This reservation cannot be changed at its current time or status.');
        }
    });
    set_flash($change[2]);
    redirect('bookings');
}

function can_delete_cancelled_booking(array $booking): bool
{
    return $booking['status'] === 'CANCELLED'
        && $booking['cancellation_reason'] === BOOKING_OWNER_CANCEL_NOTE
        && $booking['check_in_at'] === null
        && $booking['check_out_at'] === null;
}

function delete_cancelled_booking(array $user, int $bookingId): void
{
    require_role($user, BOOKERS);
    transaction(function () use ($user, $bookingId): void {
        locked_user($user);
        $booking = query('SELECT status, cancellation_reason, check_in_at, check_out_at, qr_reference
            FROM lab_bookings WHERE booking_id = ? AND user_id = ? FOR UPDATE', [$bookingId, $user['user_id']])->fetch();
        if (!$booking || !can_delete_cancelled_booking($booking)) {
            throw new FormError('You can permanently delete only a reservation you cancelled before check-in.');
        }

        query('DELETE FROM lab_bookings WHERE booking_id = ? AND user_id = ?', [$bookingId, $user['user_id']]);
        audit((int) $user['user_id'], 'lab_bookings', $bookingId, 'DELETE_BOOKING',
            'Permanently deleted cancelled reservation ' . $booking['qr_reference'] . '.');
    });
}
