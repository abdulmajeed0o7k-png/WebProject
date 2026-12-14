<?php
declare(strict_types=1);

// Module 2: labs, rooms, workstations (FR201) and closures (FR202). Lab Administrators only.
const CLOSURE_CANCEL_NOTE = 'Cancelled by the Lab Administrator for a laboratory closure';

function manage_venues(array $admin): void
{
    require_role($admin, ['LAB_ADMIN']);
    $action = choice('action', ['create_lab', 'update_lab', 'archive_lab', 'delete_lab', 'create_room', 'create_workstation',
        'update_space', 'archive_space', 'delete_space', 'save_closure', 'cancel_closure']);
    try {
        [$message, $target] = transaction(function () use ($admin, $action): array {
            locked_user($admin);
            return match (true) {
                str_ends_with($action, '_lab') => lab_action($admin, $action, (int) input('id')),
                str_ends_with($action, '_closure') => closure_action($admin, $action, (int) input('id')),
                default => space_action($admin, $action, (int) input('id')),
            };
        });
    } catch (PDOException $error) {
        if (is_duplicate($error)) {
            throw new FormError('That name is already used. Laboratory names and space names within a lab must be unique.');
        }
        throw $error;
    }
    set_flash($message);
    redirect('venues', $target);
}

function capacity_input(string $label): int
{
    $value = input('capacity');
    if (!ctype_digit($value) || (int) $value < 1 || (int) $value > 1000) {
        throw new FormError($label . ' capacity must be a whole number from 1 to 1000.');
    }
    return (int) $value;
}

// Upcoming bookings that still hold a space, for a room including its workstations.
function upcoming_space_bookings(array $spaceIds): int
{
    if (!$spaceIds) {
        return 0;
    }
    $marks = implode(', ', array_fill(0, count($spaceIds), '?'));
    return (int) query("SELECT COUNT(*) FROM lab_bookings WHERE space_id IN ($marks)
        AND status IN ('CONFIRMED','CHECKED_IN') AND end_at > NOW()", $spaceIds)->fetchColumn();
}

function lab_action(array $admin, string $action, int $id): array
{
    $actor = (int) $admin['user_id'];
    $name = fn (): string => field('lab_name', 'Laboratory name', 100);
    $location = fn (): string => field('location', 'Location', 150);
    if ($action === 'create_lab') {
        [$labName, $place, $roomName] = [$name(), $location(), field('space_name', 'Room name', 100)];
        $capacity = capacity_input('Room');
        query('INSERT INTO labs (lab_name, location) VALUES (?, ?)', [$labName, $place]);
        $id = (int) db()->lastInsertId();
        query("INSERT INTO lab_spaces (lab_id, space_name, space_type, capacity) VALUES (?, ?, 'ROOM', ?)", [$id, $roomName, $capacity]);
        $roomId = (int) db()->lastInsertId();
        audit($actor, 'labs', $id, 'CREATE_LAB', "Created $labName with room $roomName (space $roomId).");
        return ['Laboratory and its room created.', ['lab' => $id]];
    }
    $lab = query('SELECT * FROM labs WHERE lab_id = ? FOR UPDATE', [$id])->fetch();
    if (!$lab) {
        throw new HttpError('This laboratory could not be found.', 404);
    }
    $spaces = query('SELECT space_id FROM lab_spaces WHERE lab_id = ? ORDER BY space_id FOR UPDATE', [$id])->fetchAll(PDO::FETCH_COLUMN);
    if ($action === 'update_lab') {
        [$labName, $place] = [$name(), $location()];
        query('UPDATE labs SET lab_name = ?, location = ? WHERE lab_id = ?', [$labName, $place, $id]);
        audit($actor, 'labs', $id, 'UPDATE_LAB', sprintf('Changed %s (%s) to %s (%s).', $lab['lab_name'], $lab['location'], $labName, $place));
        return ['Laboratory details saved.', ['lab' => $id]];
    }
    if ($action === 'delete_lab') {
        if ($spaces || query('SELECT 1 FROM equipment WHERE lab_id = ? LIMIT 1', [$id])->fetchColumn()) {
            throw new FormError('This laboratory still has spaces or equipment records. Archive it instead.');
        }
        query('DELETE FROM labs WHERE lab_id = ?', [$id]);
        audit($actor, 'labs', $id, 'DELETE_LAB', 'Deleted unused laboratory ' . $lab['lab_name'] . '.');
        return ['Unused laboratory deleted.', []];
    }
    if ($lab['status'] === 'ARCHIVED') {
        throw new FormError('This laboratory is already archived.');
    }
    if ($count = upcoming_space_bookings(array_map('intval', $spaces))) {
        throw new FormError("This laboratory has $count upcoming booking(s). Schedule a closure to cancel them before archiving.");
    }
    $units = (int) query("SELECT COUNT(*) FROM equipment WHERE lab_id = ? AND service_status <> 'ARCHIVED'", [$id])->fetchColumn();
    if ($units) {
        throw new FormError("$units equipment unit(s) still use this laboratory as their home. Move or archive them first.");
    }
    query("UPDATE labs SET status = 'ARCHIVED' WHERE lab_id = ?", [$id]);
    audit($actor, 'labs', $id, 'ARCHIVE_LAB', 'Archived ' . $lab['lab_name'] . ': ' . field('reason', 'Archive reason', 255));
    return ['Laboratory archived. Its spaces are no longer offered and its history is kept.', ['lab' => $id]];
}

function space_action(array $admin, string $action, int $id): array
{
    $actor = (int) $admin['user_id'];
    if ($action === 'create_room') {
        $lab = query("SELECT lab_id, lab_name FROM labs WHERE lab_id = ? AND status = 'ACTIVE' FOR UPDATE", [$id])->fetch();
        if (!$lab) {
            throw new FormError('Choose an active laboratory for the room.');
        }
        // The venue rule in the proposal: one active whole-room space per laboratory.
        if (query("SELECT 1 FROM lab_spaces WHERE lab_id = ? AND space_type = 'ROOM' AND status = 'ACTIVE'", [$id])->fetchColumn()) {
            throw new FormError('This laboratory already has an active room. Archive it before adding another.');
        }
        $spaceName = field('space_name', 'Room name', 100);
        query("INSERT INTO lab_spaces (lab_id, space_name, space_type, capacity) VALUES (?, ?, 'ROOM', ?)", [$id, $spaceName, capacity_input('Room')]);
        $spaceId = (int) db()->lastInsertId();
        audit($actor, 'lab_spaces', $spaceId, 'CREATE_ROOM', "Created room $spaceName in " . $lab['lab_name'] . '.');
        return ['Room created.', ['space' => $spaceId]];
    }
    if ($action === 'create_workstation') {
        $room = query("SELECT s.space_id, s.lab_id, s.space_name FROM lab_spaces s JOIN labs l USING (lab_id)
            WHERE s.space_id = ? AND s.space_type = 'ROOM' AND s.status = 'ACTIVE' AND l.status = 'ACTIVE' FOR UPDATE", [$id])->fetch();
        if (!$room) {
            throw new FormError('Workstations must be added to an active room.');
        }
        $spaceName = field('space_name', 'Workstation name', 100);
        // The composite foreign key also requires the room and workstation to share a laboratory.
        query("INSERT INTO lab_spaces (lab_id, parent_room_id, space_name, space_type, capacity) VALUES (?, ?, ?, 'WORKSTATION', ?)",
            [$room['lab_id'], $room['space_id'], $spaceName, capacity_input('Workstation')]);
        $spaceId = (int) db()->lastInsertId();
        audit($actor, 'lab_spaces', $spaceId, 'CREATE_WORKSTATION', "Created workstation $spaceName in room " . $room['space_name'] . '.');
        return ['Workstation created.', ['space' => $spaceId]];
    }
    $space = query('SELECT * FROM lab_spaces WHERE space_id = ?', [$id])->fetch();
    if (!$space) {
        throw new HttpError('This space could not be found.', 404);
    }
    // Same lock order as booking writes: the room row first, then its workstations.
    $roomId = (int) ($space['parent_room_id'] ?? $id);
    query('SELECT space_id FROM lab_spaces WHERE space_id = ? FOR UPDATE', [$roomId]);
    $children = $space['space_type'] === 'ROOM'
        ? array_map('intval', query('SELECT space_id FROM lab_spaces WHERE parent_room_id = ? ORDER BY space_id FOR UPDATE', [$id])->fetchAll(PDO::FETCH_COLUMN))
        : [];
    $kind = $space['space_type'] === 'ROOM' ? 'Room' : 'Workstation';
    if ($action === 'update_space') {
        if ($space['status'] === 'ARCHIVED') {
            throw new FormError('Archived spaces are kept for history and cannot be changed.');
        }
        $spaceName = field('space_name', $kind . ' name', 100);
        $capacity = capacity_input($kind);
        query('UPDATE lab_spaces SET space_name = ?, capacity = ? WHERE space_id = ?', [$spaceName, $capacity, $id]);
        audit($actor, 'lab_spaces', $id, 'UPDATE_SPACE', sprintf('Changed %s (capacity %d) to %s (capacity %d).',
            $space['space_name'], $space['capacity'], $spaceName, $capacity));
        return [$kind . ' details saved.', ['space' => $id]];
    }
    if ($action === 'delete_space') {
        $used = query('SELECT (SELECT COUNT(*) FROM lab_bookings WHERE space_id = ?) + (SELECT COUNT(*) FROM lab_closures WHERE space_id = ?)',
            [$id, $id])->fetchColumn();
        if ($used || $children) {
            throw new FormError('This space has bookings, closures or workstations on record. Archive it instead.');
        }
        query('DELETE FROM lab_spaces WHERE space_id = ?', [$id]);
        audit($actor, 'lab_spaces', $id, 'DELETE_SPACE', 'Deleted unused ' . strtolower($kind) . ' ' . $space['space_name'] . '.');
        return ['Unused ' . strtolower($kind) . ' deleted.', ['lab' => $space['lab_id']]];
    }
    if ($space['status'] === 'ARCHIVED') {
        throw new FormError('This space is already archived.');
    }
    $affected = [$id, ...$children];
    if ($count = upcoming_space_bookings($affected)) {
        throw new FormError("This " . strtolower($kind) . " has $count upcoming booking(s). Schedule a closure to cancel them before archiving.");
    }
    $reason = field('reason', 'Archive reason', 255);
    $marks = implode(', ', array_fill(0, count($affected), '?'));
    query("UPDATE lab_spaces SET status = 'ARCHIVED' WHERE space_id IN ($marks)", $affected);
    audit($actor, 'lab_spaces', $id, 'ARCHIVE_SPACE', 'Archived ' . $space['space_name']
        . ($children ? ' and ' . count($children) . ' workstation(s)' : '') . ': ' . $reason);
    return [$kind . ' archived' . ($children ? ' with its workstations' : '') . '. Booking history is kept.', ['space' => $id]];
}

// Bookings that overlap a closure, using the same room and workstation scope as the availability check.
function closure_conflicts(array $space, array $interval): array
{
    [$scope, $ids] = overlapping_space_scope($space);
    return query("SELECT b.booking_id, b.qr_reference, b.start_at, b.end_at, b.status, s.space_name, u.full_name, u.university_id
        FROM lab_bookings b JOIN lab_spaces s USING (space_id) JOIN users u USING (user_id)
        WHERE $scope AND b.status IN ('CONFIRMED','CHECKED_IN') AND b.start_at < ? AND b.end_at > ?
        ORDER BY b.start_at, b.booking_id FOR UPDATE", [...$ids, $interval[1], $interval[0]])->fetchAll();
}

// Holds bookings found during a closure attempt so the page can ask the administrator to confirm.
function closure_preview(?array $rows = null): array
{
    static $preview = [];
    if ($rows !== null) {
        $preview = $rows;
    }
    return $preview;
}

function closure_action(array $admin, string $action, int $id): array
{
    $actor = (int) $admin['user_id'];
    $closure = null;
    if ($id) {
        $closure = query('SELECT * FROM lab_closures WHERE closure_id = ? FOR UPDATE', [$id])->fetch();
        if (!$closure) {
            throw new HttpError('This closure could not be found.', 404);
        }
    }
    if ($action === 'cancel_closure') {
        if (!$closure || $closure['status'] !== 'ACTIVE' || $closure['end_at'] <= date('Y-m-d H:i:s')) {
            throw new FormError('Only an active closure that has not ended can be cancelled.');
        }
        query("UPDATE lab_closures SET status = 'CANCELLED' WHERE closure_id = ?", [$id]);
        audit($actor, 'lab_closures', $id, 'CANCEL_CLOSURE', 'Cancelled closure: ' . field('reason', 'Cancellation reason', 255));
        return ['Closure cancelled. Bookings already cancelled for it stay cancelled.', ['view' => 'closures']];
    }
    if ($closure && ($closure['status'] !== 'ACTIVE' || $closure['start_at'] <= date('Y-m-d H:i:s'))) {
        throw new FormError('Only an active closure that has not started can be edited.');
    }
    $interval = resource_interval($_POST);
    $reason = field('reason', 'Closure reason', 255);
    $space = query("SELECT s.space_id, s.parent_room_id, s.space_type, s.space_name, l.lab_name FROM lab_spaces s
        JOIN labs l USING (lab_id) WHERE s.space_id = ? AND s.status = 'ACTIVE' AND l.status = 'ACTIVE'", [(int) input('space_id')])->fetch();
    if (!$space) {
        throw new FormError('Choose an active room or workstation.');
    }
    // Lock the room row used by booking writers so no booking can slip in while the closure is saved.
    query('SELECT space_id FROM lab_spaces WHERE space_id = ? FOR UPDATE', [$space['parent_room_id'] ?? $space['space_id']]);
    $conflicts = closure_conflicts($space, $interval);
    if (in_array('CHECKED_IN', array_column($conflicts, 'status'), true)) {
        throw new FormError('Someone is checked in to this space during the closure. End that session before closing the space.');
    }
    $ids = array_map('intval', array_column($conflicts, 'booking_id'));
    $confirmed = array_map('intval', array_filter(explode(',', input('confirm_ids')), 'ctype_digit'));
    sort($confirmed);
    if ($ids && $ids !== $confirmed) {
        closure_preview($conflicts);
        throw new FormError(count($ids) . ' booking(s) overlap this closure. Review them below and confirm to cancel them with the closure.');
    }
    if ($closure) {
        query('UPDATE lab_closures SET space_id = ?, start_at = ?, end_at = ?, reason = ? WHERE closure_id = ?',
            [$space['space_id'], ...$interval, $reason, $id]);
    } else {
        query('INSERT INTO lab_closures (space_id, start_at, end_at, reason) VALUES (?, ?, ?, ?)', [$space['space_id'], ...$interval, $reason]);
        $id = (int) db()->lastInsertId();
    }
    $note = mb_substr(CLOSURE_CANCEL_NOTE . ': ' . $reason, 0, 255);
    foreach ($ids as $bookingId) {
        query("UPDATE lab_bookings SET status = 'CANCELLED', cancellation_reason = ? WHERE booking_id = ? AND status = 'CONFIRMED'", [$note, $bookingId]);
        audit($actor, 'lab_bookings', $bookingId, 'CANCEL_FOR_CLOSURE', "Cancelled for closure $id.");
    }
    audit($actor, 'lab_closures', $id, $closure ? 'UPDATE_CLOSURE' : 'CREATE_CLOSURE', sprintf('%s %s to %s: %s. %d booking(s) cancelled.',
        $space['space_name'], $interval[0], $interval[1], $reason, count($ids)));
    return [($closure ? 'Closure updated.' : 'Closure scheduled.') . ($ids ? ' ' . count($ids) . ' booking(s) were cancelled and their owners will see the reason in My bookings.' : ''),
        ['view' => 'closures']];
}
