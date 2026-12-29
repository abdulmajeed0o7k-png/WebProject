<?php
declare(strict_types=1);

const BOOKING_OWNER_CANCEL_NOTE = 'Cancelled by the account holder';

// An Inactive room or workstation has a closure with no end date. SPACE_INACTIVE is true for a space "s" that is
// inactive itself or whose room is inactive.
const OPEN_ENDED = '9999-12-31 23:59:59';
const SPACE_INACTIVE = "EXISTS (SELECT 1 FROM lab_closures off WHERE off.space_id IN (s.space_id, s.parent_room_id)
    AND off.status = 'ACTIVE' AND off.end_at = '" . OPEN_ENDED . "')";

// The status filters. "Missed" is only a label: a confirmed booking that ended with no check-in.
const BOOKING_FILTERS = [
    'UPCOMING' => "b.status IN ('CONFIRMED','CHECKED_IN') AND b.end_at > NOW()",
    'CONFIRMED' => "b.status = 'CONFIRMED' AND b.end_at > NOW()",
    'CHECKED_IN' => "b.status = 'CHECKED_IN'",
    'COMPLETED' => "b.status = 'COMPLETED'",
    'MISSED' => "b.status = 'CONFIRMED' AND b.end_at <= NOW()",
    'CANCELLED' => "b.status = 'CANCELLED'",
];

function booking_badge(array $booking): string
{
    $missed = $booking['status'] === 'CONFIRMED' && $booking['end_at'] <= date('Y-m-d H:i:s');
    return $missed ? badge('WARNING', 'Missed') : badge($booking['status']);
}

function booking_hours(string $start, string $end): string
{
    $minutes = intdiv(strtotime($end) - strtotime($start), 60);
    $parts = [];
    if ($minutes >= 60) {
        $parts[] = intdiv($minutes, 60) . (intdiv($minutes, 60) === 1 ? ' hour' : ' hours');
    }
    if ($minutes % 60) {
        $parts[] = $minutes % 60 . ' minutes';
    }
    return implode(' ', $parts);
}

// Administrators see every booking. Other users see only their own.
function reservation_rows(array $user, bool $upcoming = false, array $filters = []): array
{
    $params = [];
    $where = [];
    if ($user['role'] !== 'LAB_ADMIN') {
        $where[] = 'b.user_id = ?';
        $params[] = $user['user_id'];
    }
    $status = $upcoming ? 'UPCOMING' : input('status', $filters);
    if (isset(BOOKING_FILTERS[$status])) {
        $where[] = BOOKING_FILTERS[$status];
    }
    if ($reference = input('reference', $filters)) {
        $where[] = 'b.qr_reference = ?';
        $params[] = $reference;
    }
    if (($search = input('q', $filters)) !== '') {
        $where[] = '(b.qr_reference LIKE ? OR u.full_name LIKE ? OR u.university_id LIKE ?)';
        array_push($params, like_pattern($search), like_pattern($search), like_pattern($search));
    }
    if ($lab = input('lab', $filters)) {
        $where[] = 's.lab_id = ?';
        $params[] = $lab;
    }
    if ($date = input('date', $filters)) {
        $where[] = 'DATE(b.start_at) = ?';
        $params[] = $date;
    }
    $filter = $where ? 'WHERE ' . implode(' AND ', $where) : '';
    $sort = $status === 'UPCOMING' ? 'ASC' : 'DESC';
    return query("SELECT b.*, s.space_name, s.space_type, l.lab_name, l.location, u.full_name, u.university_id FROM lab_bookings b
        JOIN lab_spaces s USING (space_id) JOIN labs l USING (lab_id) JOIN users u USING (user_id)
        $filter ORDER BY b.start_at $sort, b.booking_id $sort", $params)->fetchAll();
}

// Checks out sessions whose end time has passed, so a forgotten check-out does not keep the space locked.
function complete_ended_sessions(): void
{
    $ended = query("SELECT booking_id FROM lab_bookings WHERE status = 'CHECKED_IN' AND end_at <= NOW()")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($ended as $id) {
        query("UPDATE lab_bookings SET status = 'COMPLETED', check_out_at = end_at
            WHERE booking_id = ? AND status = 'CHECKED_IN'", [$id]);
    }
}

// Reads the date, start time and end time from the search form. Returns null when no time is chosen.
function booking_slot(array $source): ?array
{
    [$date, $start, $end] = [input('date', $source), input('start', $source), input('end', $source)];
    if ($date === '' && $start === '' && $end === '') {
        return null;
    }
    if ($date === '' || $start === '' || $end === '') {
        throw new FormError('Choose the date, the start time and the end time.');
    }
    return checked_booking_length(resource_interval(['start' => $date . 'T' . $start, 'end' => $date . 'T' . $end]));
}

// Only laboratory bookings use this rule. Closures and equipment borrowing may be longer.
function checked_booking_length(array $slot): array
{
    if (substr($slot[0], 0, 10) !== substr($slot[1], 0, 10)) {
        throw new FormError('A booking must start and end on the same day.');
    }
    $minutes = (strtotime($slot[1]) - strtotime($slot[0])) / 60;
    if ($minutes < 30 || $minutes > 480) {
        throw new FormError('A booking must be between 30 minutes and 8 hours long.');
    }
    return $slot;
}

// Active rooms and workstations that match the search. With a time, only the free ones are listed.
function listed_spaces(array $filters = [], ?array $interval = null): array
{
    $sql = "SELECT s.*, l.lab_name, l.location FROM lab_spaces s JOIN labs l USING (lab_id)
        LEFT JOIN lab_spaces room ON s.parent_room_id = room.space_id
        WHERE s.status = 'ACTIVE' AND l.status = 'ACTIVE'
        AND (room.space_id IS NULL OR room.status = 'ACTIVE') AND NOT " . SPACE_INACTIVE;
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
    // One inactive workstation does not stop people from booking the whole room.
    $clash = query("SELECT 1 FROM lab_closures c JOIN lab_spaces s USING (space_id)
        WHERE $scope AND c.status = 'ACTIVE' AND c.start_at < ? AND c.end_at > ?
        AND (c.end_at <> ? OR s.space_id = ? OR s.space_type = 'ROOM') LIMIT 1",
        [...$ids, $interval[1], $interval[0], OPEN_ENDED, $space['space_id']])->fetchColumn();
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
    $slot = checked_booking_length(resource_interval($_POST));
    $purpose = field('purpose', 'Purpose', 255);
    $spaceId = filter_var(input('space_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $editId = array_key_exists('booking_id', $_POST)
        ? filter_var(input('booking_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
        : 0;
    if ($spaceId === false || $editId === false) {
        throw new FormError('Select a valid space and booking.');
    }
    $reference = transaction(function () use ($user, $slot, $purpose, $spaceId, $editId): string {
        locked_user($user);
        $space = query('SELECT space_id, parent_room_id, space_type FROM lab_spaces WHERE space_id = ?', [$spaceId])->fetch();
        if (!$space) {
            throw new FormError('Select an existing room or workstation.');
        }
        $rooms = [(int) ($space['parent_room_id'] ?? $spaceId)];
        $reference = '';
        if ($editId) {
            $current = query('SELECT b.qr_reference, COALESCE(s.parent_room_id, s.space_id) AS room_id FROM lab_bookings b
                JOIN lab_spaces s USING (space_id) WHERE b.booking_id = ? AND b.user_id = ?', [$editId, $user['user_id']])->fetch();
            if (!$current) {
                throw new FormError('Select one of your own bookings.');
            }
            $reference = $current['qr_reference'];
            $rooms[] = (int) $current['room_id'];
        }
        // All writes for a room and its workstations serialize on the same room row.
        // A move locks the old and the new room, lowest ID first, so two moves cannot block each other.
        $rooms = array_unique($rooms);
        sort($rooms);
        foreach ($rooms as $roomId) {
            query('SELECT space_id FROM lab_spaces WHERE space_id = ? FOR UPDATE', [$roomId])->fetch();
        }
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
            $updated = query("UPDATE lab_bookings SET space_id = ?, start_at = ?, end_at = ?, purpose = ?
                WHERE booking_id = ? AND user_id = ? AND status = 'CONFIRMED' AND start_at > NOW()",
                [$spaceId, ...$slot, $purpose, $editId, $user['user_id']]);
            if (!$updated->rowCount()) {
                throw new FormError('This booking is no longer editable or there are no changes to save.');
            }
        } else {
            $reference = resource_reference('BK');
            query('INSERT INTO lab_bookings (user_id, space_id, start_at, end_at, purpose, qr_reference) VALUES (?,?,?,?,?,?)',
                [$user['user_id'], $spaceId, ...$slot, $purpose, $reference]);
        }
        return $reference;
    });
    set_flash($editId ? 'Reservation updated.' : 'Your laboratory reservation is confirmed.');
    redirect('bookings', ['reference' => $reference]);
}

// The person who booked can cancel. At the door, the Lab Administrator scans the QR code and checks them in and out.
function update_booking_session(array $user): void
{
    complete_ended_sessions();
    $id = filter_var(input('booking_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($id === false) {
        throw new FormError('Select a valid booking.');
    }
    $action = choice('action', ['cancel', 'check_in', 'check_out', 'delete_cancelled']);
    $atDoor = in_array($action, ['check_in', 'check_out'], true);
    require_role($user, $atDoor ? ['LAB_ADMIN'] : BOOKERS);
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
            "status = 'CONFIRMED' AND NOW() >= start_at AND NOW() < end_at", 'is checked in.'],
        'check_out' => ["status = 'COMPLETED', check_out_at = NOW()", "status = 'CHECKED_IN'", 'is checked out.'],
    };
    $booked = query('SELECT b.user_id, b.status, b.qr_reference, u.full_name FROM lab_bookings b JOIN users u USING (user_id) WHERE b.booking_id = ?', [$id])->fetch();
    if (!$booked || (!$atDoor && (int) $booked['user_id'] !== (int) $user['user_id'])) {
        throw new FormError('Select a valid booking.');
    }
    $owner = (int) $booked['user_id'];
    if ($action === 'check_out' && $booked['status'] === 'COMPLETED') {
        set_flash('This session has already ended and is checked out.');
        redirect('bookings', ['reference' => $booked['qr_reference']]);
    }
    transaction(function () use ($user, $owner, $id, $action, $atDoor, $change): void {
        locked_user($user);
        if ($action === 'check_in') {
            if (query('SELECT account_status FROM users WHERE user_id = ? FOR UPDATE', [$owner])->fetchColumn() !== 'ACTIVE') {
                throw new FormError('The account of the person who booked is not active.');
            }
            $booking = query("SELECT s.space_id, s.parent_room_id, s.space_type, b.end_at
                FROM lab_bookings b JOIN lab_spaces s USING (space_id) WHERE b.booking_id = ? AND b.user_id = ?
                AND b.status = 'CONFIRMED' AND NOW() >= b.start_at AND NOW() < b.end_at", [$id, $owner])->fetch();
            if (!$booking) {
                throw new FormError('This reservation is outside its check-in window.');
            }
            query('SELECT space_id FROM lab_spaces WHERE space_id = ? FOR UPDATE',
                [$booking['parent_room_id'] ?? $booking['space_id']]);
            if (has_restriction($owner, 'booking', [date('Y-m-d H:i:s'), $booking['end_at']])) {
                throw new FormError('A laboratory restriction prevents check-in.');
            }
            [$scope, $ids] = overlapping_space_scope($booking);
            if (query("SELECT 1 FROM lab_bookings b JOIN lab_spaces s USING (space_id)
                WHERE $scope AND b.status = 'CHECKED_IN' LIMIT 1", $ids)->fetchColumn()) {
                throw new FormError('Another session is still checked in to this space.');
            }
        }
        $updated = query("UPDATE lab_bookings SET {$change[0]} WHERE booking_id = ? AND user_id = ? AND {$change[1]}",
            [$id, $owner]);
        if (!$updated->rowCount()) {
            throw new FormError('This reservation cannot be changed at its current time or status.');
        }
        if ($atDoor) {
            audit((int) $user['user_id'], 'lab_bookings', $id, strtoupper($action), 'Recorded by the Lab Administrator at the door.');
        }
    });
    set_flash($atDoor ? $booked['full_name'] . ' ' . $change[2] : $change[2]);
    redirect('bookings', ['reference' => $booked['qr_reference']]);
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
