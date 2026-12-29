<?php
declare(strict_types=1);

// Module 2: labs, rooms, workstations (FR201) and closures (FR202). Lab Administrators only.
const CLOSURE_CANCEL_NOTE = 'Cancelled by the Lab Administrator for a laboratory closure';

function manage_venues(array $admin): void
{
    require_role($admin, ['LAB_ADMIN']);
    $action = choice('action', ['create_lab', 'update_lab', 'archive_lab', 'restore_lab', 'delete_lab', 'create_room', 'create_workstation',
        'update_space', 'archive_space', 'restore_space', 'delete_space', 'save_closure', 'cancel_closure', 'delete_closure']);
    $needsId = $action !== 'create_lab' && ($action !== 'save_closure' || array_key_exists('id', $_POST));
    $id = $needsId ? filter_var(input('id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : 0;
    if ($id === false) {
        throw new FormError('Select a valid laboratory, space or closure.');
    }
    try {
        [$message, $target] = transaction(function () use ($admin, $action, $id): array {
            locked_user($admin);
            return match (true) {
                str_ends_with($action, '_lab') => lab_action($admin, $action, $id),
                str_ends_with($action, '_closure') => closure_action($admin, $action, $id),
                default => space_action($admin, $action, $id),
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

// A location names one place, so two active laboratories cannot share it. An archived laboratory frees its place.
function assert_free_location(string $location, int $labId): void
{
    if (query("SELECT 1 FROM labs WHERE location = ? AND lab_id <> ? AND status = 'ACTIVE' LIMIT 1", [$location, $labId])->fetchColumn()) {
        throw new FormError('Another laboratory already uses this location. Add the room number, for example Level 3 · Room 05.');
    }
}

// Active can be booked. Inactive stays in the list but cannot be booked for now. Archived is separate: it has its own
// button and tab, and is kept only for its history.
const VENUE_STATUSES = ['ACTIVE' => 'Active', 'INACTIVE' => 'Inactive'];
const INACTIVE_REASON = 'Set to Inactive';

function assert_no_upcoming_bookings(array $spaceIds, string $kind): void
{
    if ($count = upcoming_space_bookings($spaceIds)) {
        throw new FormError("This $kind has $count upcoming booking(s). Schedule a closure to cancel them first.");
    }
}

function space_is_inactive(int $spaceId): bool
{
    return (bool) query("SELECT 1 FROM lab_closures WHERE space_id = ? AND status = 'ACTIVE' AND end_at = ? LIMIT 1", [$spaceId, OPEN_ENDED])->fetchColumn();
}

// Inactive starts a closure with no end date. Active ends it now. Returns whether the status changed.
function set_space_inactive(int $spaceId, bool $inactive): bool
{
    if (space_is_inactive($spaceId) === $inactive) {
        return false;
    }
    if ($inactive) {
        query('INSERT INTO lab_closures (space_id, start_at, end_at, reason) VALUES (?, NOW(), ?, ?)', [$spaceId, OPEN_ENDED, INACTIVE_REASON]);
    } else {
        query("UPDATE lab_closures SET end_at = GREATEST(NOW(), start_at + INTERVAL 1 SECOND)
            WHERE space_id = ? AND status = 'ACTIVE' AND end_at = ?", [$spaceId, OPEN_ENDED]);
    }
    return true;
}

// The badge for a room or workstation row that was read with SPACE_INACTIVE as "inactive".
function space_status(array $space): string
{
    return $space['status'] === 'ARCHIVED' ? 'ARCHIVED' : ($space['inactive'] ? 'INACTIVE' : 'ACTIVE');
}

// A laboratory has one active whole room. Making that room inactive makes the laboratory inactive.
function lab_room(int $labId): int
{
    return (int) query("SELECT space_id FROM lab_spaces WHERE lab_id = ? AND space_type = 'ROOM' AND status = 'ACTIVE' LIMIT 1", [$labId])->fetchColumn();
}

function lab_action(array $admin, string $action, int $id): array
{
    $actor = (int) $admin['user_id'];
    $name = fn (): string => field('lab_name', 'Laboratory name', 100);
    $location = fn (): string => preg_replace('/\s+/u', ' ', field('location', 'Location', 150));
    if ($action === 'create_lab') {
        [$labName, $place, $roomName] = [$name(), $location(), field('space_name', 'Room name', 100)];
        $capacity = capacity_input('Room');
        assert_free_location($place, 0);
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
        if ($lab['status'] === 'ARCHIVED') {
            throw new FormError('This laboratory is archived. Restore it before changing it.');
        }
        if ($place !== $lab['location']) {
            assert_free_location($place, $id);
        }
        $changed = false;
        if ($room = lab_room($id)) {
            $inactive = choice('status', array_keys(VENUE_STATUSES)) === 'INACTIVE';
            if ($inactive && !space_is_inactive($room)) {
                assert_no_upcoming_bookings(array_map('intval', $spaces), 'laboratory');
            }
            $changed = set_space_inactive($room, $inactive);
        }
        query('UPDATE labs SET lab_name = ?, location = ? WHERE lab_id = ?', [$labName, $place, $id]);
        audit($actor, 'labs', $id, 'UPDATE_LAB', sprintf('Changed %s (%s) to %s (%s).', $lab['lab_name'], $lab['location'], $labName, $place)
            . ($changed ? ($inactive ? ' Set to Inactive.' : ' Set to Active.') : ''));
        return [!$changed ? 'Laboratory details saved.' : ($inactive ? 'Laboratory is inactive. It cannot be booked for now.'
            : 'Laboratory is active. It can be booked again.'), ['lab' => $id]];
    }
    if ($action === 'archive_lab') {
        if ($lab['status'] === 'ARCHIVED') {
            throw new FormError('This laboratory is already archived.');
        }
        assert_no_upcoming_bookings(array_map('intval', $spaces), 'laboratory');
        $units = (int) query("SELECT COUNT(*) FROM equipment WHERE lab_id = ? AND service_status <> 'ARCHIVED'", [$id])->fetchColumn();
        if ($units) {
            throw new FormError("$units equipment unit(s) still use this laboratory as their home. Move or archive them first.");
        }
        $reason = field('reason', 'Archive reason', 255);
        set_space_inactive(lab_room($id), false);
        query("UPDATE labs SET status = 'ARCHIVED' WHERE lab_id = ?", [$id]);
        audit($actor, 'labs', $id, 'ARCHIVE_LAB', 'Archived ' . $lab['lab_name'] . ': ' . $reason);
        return ['Laboratory archived. Find it in the Archived tab.', ['lab' => $id]];
    }
    if ($action === 'restore_lab') {
        if ($lab['status'] !== 'ARCHIVED') {
            throw new FormError('This laboratory is not archived.');
        }
        assert_free_location($lab['location'], $id);
        query("UPDATE labs SET status = 'ACTIVE' WHERE lab_id = ?", [$id]);
        audit($actor, 'labs', $id, 'RESTORE_LAB', 'Restored ' . $lab['lab_name'] . '.');
        return ['Laboratory restored. It is active again.', ['lab' => $id]];
    }
    if ($spaces || query('SELECT 1 FROM equipment WHERE lab_id = ? LIMIT 1', [$id])->fetchColumn()) {
        throw new FormError('This laboratory still has spaces or equipment records. Archive it instead.');
    }
    query('DELETE FROM labs WHERE lab_id = ?', [$id]);
    audit($actor, 'labs', $id, 'DELETE_LAB', 'Deleted unused laboratory ' . $lab['lab_name'] . '.');
    return ['Unused laboratory deleted.', []];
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
        $spaceName = field('space_name', $kind . ' name', 100);
        $capacity = capacity_input($kind);
        if ($space['status'] === 'ARCHIVED') {
            throw new FormError('This space is archived. Restore it before changing it.');
        }
        $inactive = choice('status', array_keys(VENUE_STATUSES)) === 'INACTIVE';
        if ($inactive && !space_is_inactive($id)) {
            // The workstations of an inactive room cannot be used either, so their bookings count too.
            assert_no_upcoming_bookings([$id, ...$children], strtolower($kind));
        }
        $changed = set_space_inactive($id, $inactive);
        query('UPDATE lab_spaces SET space_name = ?, capacity = ? WHERE space_id = ?', [$spaceName, $capacity, $id]);
        audit($actor, 'lab_spaces', $id, 'UPDATE_SPACE', sprintf('Changed %s (capacity %d) to %s (capacity %d).',
            $space['space_name'], $space['capacity'], $spaceName, $capacity) . ($changed ? ($inactive ? ' Set to Inactive.' : ' Set to Active.') : ''));
        return [$kind . (!$changed ? ' details saved.' : ($inactive ? ' is inactive. It cannot be booked for now.' : ' is active. It can be booked again.')), ['space' => $id]];
    }
    if ($action === 'archive_space') {
        if ($space['status'] === 'ARCHIVED') {
            throw new FormError('This space is already archived.');
        }
        assert_no_upcoming_bookings([$id, ...$children], strtolower($kind));
        $reason = field('reason', 'Archive reason', 255);
        set_space_inactive($id, false);
        query("UPDATE lab_spaces SET status = 'ARCHIVED' WHERE space_id = ?", [$id]);
        audit($actor, 'lab_spaces', $id, 'ARCHIVE_SPACE', 'Archived ' . $space['space_name'] . ': ' . $reason);
        return [$kind . ' archived. Find it in the Archived tab.', ['space' => $id]];
    }
    if ($action === 'restore_space') {
        if ($space['status'] !== 'ARCHIVED') {
            throw new FormError('This space is not archived.');
        }
        if ($kind === 'Room' && lab_room((int) $space['lab_id'])) {
            throw new FormError('This laboratory already has another active room. Archive that room first.');
        }
        query("UPDATE lab_spaces SET status = 'ACTIVE' WHERE space_id = ?", [$id]);
        audit($actor, 'lab_spaces', $id, 'RESTORE_SPACE', 'Restored ' . $space['space_name'] . '.');
        return [$kind . ' restored. It is active again.', ['space' => $id]];
    }
    $used = query('SELECT (SELECT COUNT(*) FROM lab_bookings WHERE space_id = ?) + (SELECT COUNT(*) FROM lab_closures WHERE space_id = ? AND reason <> ?)',
        [$id, $id, INACTIVE_REASON])->fetchColumn();
    if ($used || $children) {
        throw new FormError('This space has bookings, closures or workstations on record. Archive it instead.');
    }
    query('DELETE FROM lab_closures WHERE space_id = ?', [$id]);
    query('DELETE FROM lab_spaces WHERE space_id = ?', [$id]);
    audit($actor, 'lab_spaces', $id, 'DELETE_SPACE', 'Deleted unused ' . strtolower($kind) . ' ' . $space['space_name'] . '.');
    return ['Unused ' . strtolower($kind) . ' deleted.', ['lab' => $space['lab_id']]];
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

function can_delete_cancelled_closure(array $closure): bool
{
    if ($closure['status'] !== 'CANCELLED') {
        return false;
    }

    $id = (int) $closure['closure_id'];
    $history = query("SELECT action, description, created_at FROM audit_logs
        WHERE table_name = 'lab_closures' AND record_id = ? ORDER BY audit_id", [$id])->fetchAll();
    $cancellation = array_pop($history);
    if (($cancellation['action'] ?? '') !== 'CANCEL_CLOSURE' || !$history) {
        return false;
    }

    // Each saved period must have been replaced or cancelled before it began and affected zero bookings.
    $timestamp = '(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})';
    $period = null;
    foreach ($history as $index => $event) {
        if ($event['action'] !== ($index === 0 ? 'CREATE_CLOSURE' : 'UPDATE_CLOSURE')
            || ($period && $event['created_at'] >= $period[0])
            || !str_ends_with($event['description'], '. 0 booking(s) cancelled.')
            || preg_match_all("/ $timestamp to $timestamp: /", $event['description'], $matches, PREG_SET_ORDER) !== 1) {
            return false;
        }
        $period = [$matches[0][1], $matches[0][2]];
    }

    return $period === [$closure['start_at'], $closure['end_at']]
        && $cancellation['created_at'] < $closure['start_at']
        && !query("SELECT 1 FROM audit_logs WHERE table_name = 'lab_bookings' AND action = 'CANCEL_FOR_CLOSURE'
            AND description = ? LIMIT 1", ["Cancelled for closure $id."])->fetchColumn();
}

function closure_action(array $admin, string $action, int $id): array
{
    $actor = (int) $admin['user_id'];
    $closure = null;
    if ($id) {
        $closure = query('SELECT * FROM lab_closures WHERE closure_id = ? FOR UPDATE', [$id])->fetch();
        if (!$closure || $closure['end_at'] === OPEN_ENDED) {
            throw new HttpError('This closure could not be found.', 404);
        }
    }
    if ($action === 'delete_closure') {
        if (input('confirm_delete') !== '1') {
            throw new FormError('Confirm that you want to permanently delete this closure.');
        }
        if (!$closure || !can_delete_cancelled_closure($closure)) {
            throw new FormError('Only cancelled closures with audit history showing they never began or affected bookings can be deleted.');
        }
        query("DELETE FROM lab_closures WHERE closure_id = ? AND status = 'CANCELLED'", [$id]);
        audit($actor, 'lab_closures', $id, 'DELETE_CLOSURE', 'Permanently deleted unused closure: ' . $closure['reason']);
        return ['Cancelled closure permanently deleted.', ['view' => 'closures']];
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
    $spaceId = filter_var(input('space_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $roomId = $spaceId === false ? false : query('SELECT COALESCE(parent_room_id, space_id) FROM lab_spaces WHERE space_id = ?', [$spaceId])->fetchColumn();
    if ($roomId === false) {
        throw new FormError('Choose an active room or workstation.');
    }
    // Use the same room lock as booking writers, then recheck the space, room and lab under lock.
    query('SELECT space_id FROM lab_spaces WHERE space_id = ? FOR UPDATE', [$roomId])->fetchColumn();
    $space = query("SELECT s.space_id, s.parent_room_id, s.space_type, s.space_name FROM lab_spaces s
        JOIN labs l ON l.lab_id = s.lab_id JOIN lab_spaces room ON room.space_id = COALESCE(s.parent_room_id, s.space_id)
        WHERE s.space_id = ? AND room.space_id = ? AND room.space_type = 'ROOM'
        AND s.status = 'ACTIVE' AND room.status = 'ACTIVE' AND l.status = 'ACTIVE' FOR UPDATE", [$spaceId, $roomId])->fetch();
    if (!$space) {
        throw new FormError('Choose an active room or workstation.');
    }
    $conflicts = closure_conflicts($space, $interval);
    if (in_array('CHECKED_IN', array_column($conflicts, 'status'), true)) {
        throw new FormError('Someone is checked in to this space during the closure. End that session before closing the space.');
    }
    $ids = array_map('intval', array_column($conflicts, 'booking_id'));
    $confirmed = array_map('intval', array_filter(explode(',', input('confirm_ids')), 'ctype_digit'));
    sort($ids, SORT_NUMERIC);
    sort($confirmed, SORT_NUMERIC);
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
