<?php
// Module 2 venue administration (FR201, FR202) for the Lab Administrator.
require_once __DIR__ . '/module1_ui.php';
complete_ended_sessions();
$view = input('view', $_GET);
$labId = (int) input('lab', $_GET);
$spaceId = (int) input('space', $_GET);
$closureId = (int) input('closure', $_GET);
$posted = fn (string $key, string $fallback = ''): string => is_string($_POST[$key] ?? null) ? $_POST[$key] : $fallback;
$reasonForm = function (string $action, int $id, string $button, string $prompt, string $target) : void { ?>
    <form method="post" action="<?= e($target) ?>" class="stack-form mt-3">
        <?php csrf_field() ?><input type="hidden" name="action" value="<?= e($action) ?>"><input type="hidden" name="id" value="<?= e($id) ?>">
        <?php if ($prompt !== ''): ?><label class="form-label" for="<?= e($action) ?>-reason"><?= e($prompt) ?></label><input class="form-control" id="<?= e($action) ?>-reason" name="reason" maxlength="255" required><?php endif ?>
        <div><button type="submit" class="btn <?= match (strtok($action, '_')) { 'delete' => 'btn-outline-danger', 'restore' => 'btn-primary', default => 'btn-outline-primary' } ?>"><?= e($button) ?></button></div>
    </form>
<?php };
$statusField = function (string $current, string $help) use ($posted): void { ?>
    <label class="form-label" for="status">Status</label>
    <select class="form-select" id="status" name="status" aria-describedby="status-help">
        <?php foreach (VENUE_STATUSES as $state => $name): ?><option value="<?= e($state) ?>" <?= $posted('status', $current) === $state ? 'selected' : '' ?>><?= e($name) ?></option><?php endforeach ?>
    </select>
    <p class="form-text" id="status-help"><?= e($help) ?></p>
<?php };
$labTable = function (array $labs): void { ?>
    <div class="card table-responsive table-wrap">
        <table class="table table-hover align-middle">
            <thead><tr><th scope="col">Laboratory</th><th scope="col">Rooms</th><th scope="col">Workstations</th><th scope="col">Status</th><th scope="col">Record</th></tr></thead>
            <tbody><?php foreach ($labs as $row): ?><tr>
                <td><strong><?= e($row['lab_name']) ?></strong><small><?= e($row['location']) ?></small></td>
                <td><?= e((int) $row['rooms']) ?></td><td><?= e((int) $row['workstations']) ?></td><td><?= badge(space_status($row)) ?></td>
                <td><a class="text-link fw-semibold" href="<?= e(page_url('venues', ['lab' => $row['lab_id']])) ?>">Manage</a></td>
            </tr><?php endforeach ?></tbody>
        </table>
    </div>
<?php };
$spaceTable = function (array $spaces): void { ?>
    <div class="card table-responsive table-wrap">
        <?php if (!$spaces) empty_state('No spaces have been added to this laboratory.'); ?>
        <?php if ($spaces): ?><table class="table table-hover align-middle">
            <thead><tr><th scope="col">Space</th><th scope="col">Type</th><th scope="col">Capacity</th><th scope="col">Status</th><th scope="col">Record</th></tr></thead>
            <tbody><?php foreach ($spaces as $row): ?><tr>
                <td><strong><?= e($row['space_name']) ?></strong><?php if ($place = $row['place'] ?? $row['room_name']): ?><small>In <?= e($place) ?></small><?php endif ?></td>
                <td><?= e(label($row['space_type'])) ?></td><td><?= e($row['capacity']) ?></td><td><?= badge(space_status($row)) ?></td>
                <td><a class="text-link fw-semibold" href="<?= e(page_url('venues', ['space' => $row['space_id']])) ?>">Manage</a></td>
            </tr><?php endforeach ?></tbody>
        </table><?php endif ?>
    </div>
<?php };
$tabs = function (string $current): void { ?>
    <?php module1_tabs([page_url('venues') => 'Laboratories', page_url('venues', ['view' => 'closures']) => 'Closures', page_url('bookings') => 'Reservations',
        page_url('venues', ['view' => 'archived']) => 'Archived'], page_url('venues', $current === 'labs' ? [] : ['view' => $current]), 'Venue sections') ?>
<?php };
?>
<?php if ($view === 'closures' || $closureId || $view === 'new-closure'): ?>
    <?php
    $closure = $closureId ? query('SELECT c.*, s.space_name, l.lab_name FROM lab_closures c JOIN lab_spaces s USING (space_id)
        JOIN labs l USING (lab_id) WHERE c.closure_id = ? AND c.end_at <> ?', [$closureId, OPEN_ENDED])->fetch() : null;
    if ($closureId && !$closure) {
        throw new HttpError('This closure could not be found.', 404);
    }
    $now = date('Y-m-d H:i:s');
    $editable = !$closure || ($closure['status'] === 'ACTIVE' && $closure['start_at'] > $now);
    $showForm = $view === 'new-closure' || $closure;
    module1_heading('Laboratory closures', 'Close a room or workstation for events, maintenance or updates. Overlapping bookings are cancelled only after you confirm.',
        $showForm ? null : page_url('venues', ['view' => 'new-closure']), $showForm ? null : 'Schedule closure', true);
    ?>
    <?php module1_alerts($error, $message) ?>
    <?php $tabs('closures') ?>
    <?php if ($showForm): ?>
        <?php
        $spaces = query("SELECT s.space_id, s.space_name, s.space_type, l.lab_name FROM lab_spaces s JOIN labs l USING (lab_id)
            LEFT JOIN lab_spaces room ON room.space_id = s.parent_room_id WHERE s.status = 'ACTIVE' AND l.status = 'ACTIVE'
            AND (room.space_id IS NULL OR room.status = 'ACTIVE') ORDER BY l.lab_name, s.space_type, s.space_name")->fetchAll();
        $conflicts = closure_preview();
        $target = page_url('venues', $closure ? ['closure' => $closureId] : ['view' => 'new-closure']);
        ?>
        <div class="row row-cols-1 row-cols-lg-2 g-3">
            <section class="col"><div class="card card-body h-100 p-md-4">
                <h2><?= $closure ? 'Closure for ' . e($closure['space_name']) : 'Schedule a closure' ?> <?= $closure ? badge($closure['status']) : '' ?></h2>
                <?php if ($closure && !$editable): ?>
                    <?php module1_details([
                        'Space' => e($closure['space_name'] . ', ' . $closure['lab_name']),
                        'Period' => e(date_label($closure['start_at']) . ' to ' . date_label($closure['end_at'])),
                        'Reason' => e($closure['reason']),
                    ]) ?>
                    <p class="form-text">This closure has started or was cancelled, so its details can no longer be edited.</p>
                <?php else: ?>
                    <form method="post" action="<?= e($target) ?>" class="stack-form mt-3">
                        <?php csrf_field() ?><input type="hidden" name="action" value="save_closure">
                        <?php if ($closure): ?><input type="hidden" name="id" value="<?= e($closureId) ?>"><?php endif ?>
                        <?php if ($conflicts): ?><input type="hidden" name="confirm_ids" value="<?= e(implode(',', array_column($conflicts, 'booking_id'))) ?>"><?php endif ?>
                        <label class="form-label" for="space_id">Room or workstation</label>
                        <select class="form-select" id="space_id" name="space_id" required><option value="">Choose a space</option>
                            <?php $group = ''; foreach ($spaces as $option): ?>
                                <?php if ($option['lab_name'] !== $group): ?><?= $group !== '' ? '</optgroup>' : '' ?><optgroup label="<?= e($group = $option['lab_name']) ?>"><?php endif ?>
                                <option value="<?= e($option['space_id']) ?>" <?= $posted('space_id', (string) ($closure['space_id'] ?? '')) === (string) $option['space_id'] ? 'selected' : '' ?>>
                                <?= e($option['space_name'] . ($option['space_type'] === 'ROOM' ? ' (whole room)' : '')) ?></option><?php endforeach ?><?= $group !== '' ? '</optgroup>' : '' ?>
                        </select>
                        <div class="row g-3 mb-3">
                            <div class="col-md-6"><label class="form-label" for="start">Closure start</label><input class="form-control" type="datetime-local" id="start" name="start" required value="<?= e($posted('start', $closure ? date_label($closure['start_at'], 'Y-m-d\TH:i') : '')) ?>"></div>
                            <div class="col-md-6"><label class="form-label" for="end">Closure end</label><input class="form-control" type="datetime-local" id="end" name="end" required value="<?= e($posted('end', $closure ? date_label($closure['end_at'], 'Y-m-d\TH:i') : '')) ?>"></div>
                        </div>
                        <label class="form-label" for="reason">Reason</label>
                        <input class="form-control" id="reason" name="reason" maxlength="255" required value="<?= e($posted('reason', $closure['reason'] ?? '')) ?>" placeholder="Faculty event, maintenance or software update">
                        <p class="form-text">A whole-room closure also blocks its workstations. A workstation closure blocks only that workstation and whole-room bookings.</p>
                        <div class="d-flex flex-wrap gap-2"><button type="submit" class="btn btn-primary"><?= $conflicts ? 'Confirm closure and cancel ' . count($conflicts) . ' booking(s)' : ($closure ? 'Save closure' : 'Schedule closure') ?></button>
                            <a class="btn btn-outline-primary" href="<?= e(page_url('venues', ['view' => 'closures'])) ?>">Back</a></div>
                    </form>
                <?php endif ?>
            </div></section>
            <?php if ($closure && $closure['status'] === 'ACTIVE' && $closure['end_at'] > $now): ?>
                <section class="col"><div class="card card-body h-100 p-md-4"><h2>Cancel closure</h2>
                    <p>The space becomes bookable again. Bookings already cancelled for this closure stay cancelled.</p>
                    <?php $reasonForm('cancel_closure', $closureId, 'Cancel closure', 'Reason for cancelling', page_url('venues', ['closure' => $closureId])); ?></div></section>
            <?php elseif ($closure && $closure['status'] === 'CANCELLED'): ?>
                <section class="col"><div class="card card-body h-100 p-md-4"><h2>Delete cancelled closure</h2>
                    <?php if (can_delete_cancelled_closure($closure)): ?>
                        <form method="post" action="<?= e($target) ?>" class="stack-form mt-3">
                            <?php csrf_field() ?><input type="hidden" name="action" value="delete_closure"><input type="hidden" name="id" value="<?= e($closureId) ?>">
                            <div class="form-check mb-2"><input class="form-check-input" type="checkbox" id="confirm_delete" name="confirm_delete" value="1" required>
                                <label class="form-check-label" for="confirm_delete">Permanently delete this closure</label></div>
                            <div><button type="submit" class="btn btn-danger">Delete permanently</button></div>
                        </form>
                    <?php else: ?>
                        <p class="form-text">Only cancelled closures with audit history showing they never began or affected bookings can be deleted.</p>
                    <?php endif ?>
                </div></section>
            <?php endif ?>
        </div>
        <?php if ($conflicts): ?>
            <section class="mt-4 pt-2"><div class="d-flex justify-content-between align-items-center mb-2"><h2 class="mb-0">Bookings affected by this closure</h2></div>
                <div class="card table-responsive table-wrap"><table class="table table-hover align-middle">
                    <thead><tr><th scope="col">Reference</th><th scope="col">Booked by</th><th scope="col">Space</th><th scope="col">Schedule</th></tr></thead>
                    <tbody><?php foreach ($conflicts as $row): ?><tr><td><span class="ref"><?= e($row['qr_reference']) ?></span></td>
                        <td><?= e($row['full_name']) ?><small><?= e($row['university_id']) ?></small></td><td><?= e($row['space_name']) ?></td>
                        <td><?= e(date_label($row['start_at'])) ?><small>Ends <?= e(date_label($row['end_at'])) ?></small></td></tr><?php endforeach ?></tbody>
                </table></div>
            </section>
        <?php endif ?>
    <?php else: ?>
        <?php $closures = query("SELECT c.*, s.space_name, s.space_type, l.lab_name FROM lab_closures c JOIN lab_spaces s USING (space_id)
            JOIN labs l USING (lab_id) WHERE c.end_at <> ? ORDER BY c.status = 'ACTIVE' AND c.end_at > NOW() DESC, c.start_at DESC", [OPEN_ENDED])->fetchAll(); ?>
        <div class="card table-responsive table-wrap">
            <?php if (!$closures) empty_state('No closures have been scheduled.'); ?>
            <?php if ($closures): ?><table class="table table-hover align-middle">
                <thead><tr><th scope="col">Space</th><th scope="col">Start</th><th scope="col">End</th><th scope="col">Reason</th><th scope="col">Status</th><th scope="col">Record</th></tr></thead>
                <tbody><?php foreach ($closures as $row): ?><tr>
                    <td><strong><?= e($row['space_name']) ?></strong><small><?= e($row['lab_name']) ?> · <?= e(label($row['space_type'])) ?></small></td>
                    <td><?= e(date_label($row['start_at'])) ?></td><td><?= e(date_label($row['end_at'])) ?></td><td><?= e($row['reason']) ?></td>
                    <td><?= $row['status'] === 'ACTIVE' && $row['end_at'] <= $now ? badge('COMPLETED', 'Ended') : badge($row['status']) ?></td>
                    <td><a class="text-link fw-semibold" href="<?= e(page_url('venues', ['closure' => $row['closure_id']])) ?>"><?= $row['status'] === 'ACTIVE' && $row['end_at'] > $now ? 'Manage' : 'View' ?></a></td>
                </tr><?php endforeach ?></tbody>
            </table><?php endif ?>
        </div>
    <?php endif ?>
<?php elseif ($spaceId): ?>
    <?php
    $space = query('SELECT s.*, ' . SPACE_INACTIVE . ' AS inactive, l.lab_name, l.status AS lab_status, room.space_name AS room_name, room.status AS room_status FROM lab_spaces s JOIN labs l USING (lab_id)
        LEFT JOIN lab_spaces room ON room.space_id = s.parent_room_id WHERE s.space_id = ?', [$spaceId])->fetch();
    if (!$space) {
        throw new HttpError('This space could not be found.', 404);
    }
    $kind = $space['space_type'] === 'ROOM' ? 'Room' : 'Workstation';
    $target = page_url('venues', ['space' => $spaceId]);
    module1_heading($space['space_name'], $kind . ' · ' . $space['lab_name'], page_url('venues', ['lab' => $space['lab_id']]), 'Back to laboratory');
    ?>
    <?php module1_alerts($error, $message) ?>
    <div class="row row-cols-1 row-cols-lg-2 g-3">
        <section class="col"><div class="card card-body h-100 p-md-4">
            <h2><?= e($kind) ?> details <?= badge(space_status($space)) ?></h2>
            <?php module1_details(['Laboratory' => e($space['lab_name'])]
                + ($space['room_name'] ? ['Parent room' => e($space['room_name'])] : [])
                + ['Capacity' => e($space['capacity']), 'Upcoming bookings' => e(upcoming_space_bookings([$spaceId]))]) ?>
            <?php
            $roomOff = !$space['parent_room_id'] ? '' : ($space['room_status'] !== 'ACTIVE' ? 'archived' : (space_is_inactive((int) $space['parent_room_id']) ? 'inactive' : ''));
            $blocked = $space['lab_status'] !== 'ACTIVE' ? 'laboratory is archived' : ($roomOff ? "room is $roomOff" : '');
            ?>
            <?php if ($blocked): ?>
                <p class="alert alert-warning mt-3 mb-0">This <?= e(strtolower($kind)) ?> cannot be booked while its <?= e($blocked) ?>.</p>
            <?php endif ?>
            <?php if ($space['status'] === 'ACTIVE'): ?>
                <form method="post" action="<?= e($target) ?>" class="stack-form mt-3">
                    <?php csrf_field() ?><input type="hidden" name="action" value="update_space"><input type="hidden" name="id" value="<?= e($spaceId) ?>">
                    <div class="row g-3">
                        <div class="col-md-6"><label class="form-label" for="space_name"><?= e($kind) ?> name</label><input class="form-control" id="space_name" name="space_name" maxlength="100" required value="<?= e($posted('space_name', $space['space_name'])) ?>"></div>
                        <div class="col-md-6"><label class="form-label" for="capacity">Capacity</label><input class="form-control" type="number" id="capacity" name="capacity" min="1" max="1000" required value="<?= e($posted('capacity', (string) $space['capacity'])) ?>"></div>
                        <div class="col-12"><?php $statusField(space_is_inactive($spaceId) ? 'INACTIVE' : 'ACTIVE', $kind === 'Room'
                            ? 'Inactive means the room and its workstations cannot be booked for now.' : 'Inactive means this workstation cannot be booked for now.') ?></div>
                    </div>
                    <div><button type="submit" class="btn btn-primary">Save <?= e(strtolower($kind)) ?></button></div>
                </form>
            <?php endif ?>
        </div></section>
        <section class="col"><div class="card card-body h-100 p-md-4">
            <?php if ($space['status'] === 'ACTIVE'): ?>
                <h2>Archive <?= e(strtolower($kind)) ?></h2>
                <p>Archive it when it is no longer used. It moves to the Archived tab and its history is kept.<?= $kind === 'Room' ? ' Its workstations cannot be booked either.' : '' ?></p>
                <?php $reasonForm('archive_space', $spaceId, 'Archive ' . strtolower($kind), 'Reason for archiving', $target); ?>
            <?php else: ?>
                <h2>Restore <?= e(strtolower($kind)) ?></h2><p>This <?= e(strtolower($kind)) ?> is archived and kept for its history. Restore it to use it again.</p>
                <?php $reasonForm('restore_space', $spaceId, 'Restore ' . strtolower($kind), '', $target); ?>
            <?php endif ?>
            <h3 class="border-top mt-4 pt-3">Delete</h3><p class="form-text">A space with no bookings, closures or workstations can be removed permanently.</p>
            <?php $reasonForm('delete_space', $spaceId, 'Delete unused ' . strtolower($kind), '', $target); ?>
        </div></section>
    </div>
    <?php if ($kind === 'Room'): ?>
        <?php $workstations = query('SELECT s.*, ' . SPACE_INACTIVE . ' AS inactive, NULL AS room_name FROM lab_spaces s WHERE s.parent_room_id = ? ORDER BY s.status, s.space_name', [$spaceId])->fetchAll(); ?>
        <section class="mt-4 pt-2"><div class="d-flex justify-content-between align-items-center mb-2"><h2 class="mb-0">Workstations in this room</h2></div>
            <?php $spaceTable($workstations) ?>
            <?php if ($space['status'] === 'ACTIVE' && $space['lab_status'] === 'ACTIVE'): ?>
                <div class="card card-body mt-3 p-md-4"><h3>Add a workstation</h3>
                    <form method="post" action="<?= e($target) ?>" class="stack-form mt-3">
                        <?php csrf_field() ?><input type="hidden" name="action" value="create_workstation"><input type="hidden" name="id" value="<?= e($spaceId) ?>">
                        <div class="row g-3 mb-3">
                            <div class="col-md-6"><label class="form-label" for="ws_name">Workstation name</label><input class="form-control" id="ws_name" name="space_name" maxlength="100" required placeholder="e.g. Workstation 03"></div>
                            <div class="col-md-6"><label class="form-label" for="ws_capacity">Capacity</label><input class="form-control" type="number" id="ws_capacity" name="capacity" min="1" max="1000" required value="1"></div>
                        </div>
                        <div><button type="submit" class="btn btn-primary">Add workstation</button></div>
                    </form></div>
            <?php endif ?>
        </section>
    <?php endif ?>
    <?php $history = record_history('lab_spaces', $spaceId); ?>
    <?php module1_history('Record history', $history, 'No changes have been recorded in the portal yet.') ?>
<?php elseif ($labId): ?>
    <?php
    $lab = query('SELECT * FROM labs WHERE lab_id = ?', [$labId])->fetch();
    if (!$lab) {
        throw new HttpError('This laboratory could not be found.', 404);
    }
    $spaces = query('SELECT s.*, ' . SPACE_INACTIVE . ' AS inactive, room.space_name AS room_name FROM lab_spaces s LEFT JOIN lab_spaces room ON room.space_id = s.parent_room_id
        WHERE s.lab_id = ? ORDER BY s.status, s.space_type, s.space_name', [$labId])->fetchAll();
    $hasRoom = in_array(true, array_map(fn (array $s): bool => $s['space_type'] === 'ROOM' && $s['status'] === 'ACTIVE', $spaces), true);
    $target = page_url('venues', ['lab' => $labId]);
    module1_heading($lab['lab_name'], $lab['location'], page_url('venues'), 'All laboratories');
    ?>
    <?php module1_alerts($error, $message) ?>
    <?php $inactive = $hasRoom && space_is_inactive(lab_room($labId)); ?>
    <div class="row row-cols-1 row-cols-lg-2 g-3">
        <section class="col"><div class="card card-body h-100 p-md-4"><h2>Laboratory details <?= badge($lab['status'] === 'ACTIVE' && $inactive ? 'INACTIVE' : $lab['status']) ?></h2>
            <?php if ($lab['status'] === 'ACTIVE'): ?>
                <form method="post" action="<?= e($target) ?>" class="stack-form mt-3">
                    <?php csrf_field() ?><input type="hidden" name="action" value="update_lab"><input type="hidden" name="id" value="<?= e($labId) ?>">
                    <div class="row g-3">
                        <div class="col-12"><label class="form-label" for="lab_name">Laboratory name</label><input class="form-control" id="lab_name" name="lab_name" maxlength="100" required value="<?= e($posted('lab_name', $lab['lab_name'])) ?>"></div>
                        <div class="col-12"><label class="form-label" for="location">Location</label>
                            <input class="form-control" id="location" name="location" maxlength="150" required value="<?= e($posted('location', $lab['location'])) ?>" placeholder="e.g. FK Building · Level 3 · Room 05"></div>
                        <?php if ($hasRoom): ?><div class="col-12"><?php $statusField($inactive ? 'INACTIVE' : 'ACTIVE', 'Inactive means the room and its workstations cannot be booked for now.') ?></div><?php endif ?>
                    </div>
                    <div><button type="submit" class="btn btn-primary">Save laboratory</button></div>
                </form>
            <?php else: ?><p>This laboratory is archived. Its spaces cannot be booked and its records are kept.</p><?php endif ?>
        </div></section>
        <section class="col"><div class="card card-body h-100 p-md-4">
            <?php if ($lab['status'] === 'ACTIVE' && !$hasRoom): ?>
                <h2>Add the whole room</h2>
                <form method="post" action="<?= e($target) ?>" class="stack-form mt-3 mb-4">
                    <?php csrf_field() ?><input type="hidden" name="action" value="create_room"><input type="hidden" name="id" value="<?= e($labId) ?>">
                    <label class="form-label" for="room_name">Room name</label><input class="form-control" id="room_name" name="space_name" maxlength="100" required>
                    <label class="form-label" for="room_capacity">Capacity</label><input class="form-control" type="number" id="room_capacity" name="capacity" min="1" max="1000" required>
                    <div><button type="submit" class="btn btn-primary">Add room</button></div>
                </form>
            <?php endif ?>
            <?php if ($lab['status'] === 'ACTIVE'): ?>
                <h2>Archive laboratory</h2><p>Archive it when it is no longer used. It moves to the Archived tab and its history is kept. It must have no upcoming bookings and no equipment in use.</p>
                <?php $reasonForm('archive_lab', $labId, 'Archive laboratory', 'Reason for archiving', $target); ?>
            <?php else: ?>
                <h2>Restore laboratory</h2><p>Restore it to use the laboratory and its spaces again.</p>
                <?php $reasonForm('restore_lab', $labId, 'Restore laboratory', '', $target); ?>
            <?php endif ?>
            <?php if (!$spaces): ?><h3 class="border-top mt-4 pt-3">Delete</h3><p class="form-text">A laboratory with no spaces or equipment can be removed permanently.</p>
                <?php $reasonForm('delete_lab', $labId, 'Delete unused laboratory', '', $target); ?><?php endif ?>
        </div></section>
    </div>
    <section class="mt-4 pt-2"><div class="d-flex justify-content-between align-items-center mb-2"><h2 class="mb-0">Spaces</h2><span><?= count($spaces) ?> spaces</span></div><?php $spaceTable($spaces) ?></section>
<?php else: ?>
    <?php
    $archived = $view === 'archived';
    $labs = query("SELECT l.*, SUM(s.space_type = 'ROOM' AND s.status = 'ACTIVE') AS rooms,
        SUM(s.space_type = 'WORKSTATION' AND s.status = 'ACTIVE') AS workstations,
        COALESCE(MAX(s.space_type = 'ROOM' AND s.status = 'ACTIVE' AND " . SPACE_INACTIVE . "), 0) AS inactive
        FROM labs l LEFT JOIN lab_spaces s USING (lab_id) WHERE l.status = ? GROUP BY l.lab_id ORDER BY l.lab_name", [$archived ? 'ARCHIVED' : 'ACTIVE'])->fetchAll();
    $creating = $view === 'new-lab';
    module1_heading('Labs and spaces', 'Create and maintain laboratories, their whole-room spaces and workstations.',
        $creating ? null : page_url('venues', ['view' => 'new-lab']), $creating ? null : 'Add laboratory', true);
    ?>
    <?php module1_alerts($error, $message) ?>
    <?php $tabs($archived ? 'archived' : 'labs') ?>
    <?php if ($creating): ?>
        <div class="row"><section class="col-xl-9"><div class="card card-body p-md-4"><h2>Add a laboratory</h2>
            <p>The laboratory and its whole-room space are created together.</p>
            <form method="post" action="<?= e(page_url('venues', ['view' => 'new-lab'])) ?>" class="stack-form mt-3">
                <?php csrf_field() ?><input type="hidden" name="action" value="create_lab">
                <label class="form-label" for="lab_name">Laboratory name</label><input class="form-control" id="lab_name" name="lab_name" maxlength="100" required value="<?= e($posted('lab_name')) ?>">
                <div class="row g-3 mb-3"><div class="col-12"><label class="form-label" for="location">Location</label>
                        <input class="form-control" id="location" name="location" maxlength="150" required value="<?= e($posted('location')) ?>" placeholder="e.g. FK Building · Level 3 · Room 05"></div></div>
                <div class="row g-3 mb-3">
                    <div class="col-md-6"><label class="form-label" for="space_name">Room name</label><input class="form-control" id="space_name" name="space_name" maxlength="100" required value="<?= e($posted('space_name')) ?>"></div>
                    <div class="col-md-6"><label class="form-label" for="capacity">Room capacity</label><input class="form-control" type="number" id="capacity" name="capacity" min="1" max="1000" required value="<?= e($posted('capacity')) ?>"></div>
                </div>
                <div class="d-flex flex-wrap gap-2"><button type="submit" class="btn btn-primary">Create laboratory</button>
                    <a class="btn btn-outline-primary" href="<?= e(page_url('venues')) ?>">Cancel</a></div>
            </form></div></section></div>
    <?php elseif ($archived): ?>
        <?php $spaces = query("SELECT s.*, 0 AS inactive, room.space_name AS room_name, CONCAT_WS(', ', room.space_name, l.lab_name) AS place
            FROM lab_spaces s JOIN labs l USING (lab_id) LEFT JOIN lab_spaces room ON room.space_id = s.parent_room_id
            WHERE s.status = 'ARCHIVED' ORDER BY l.lab_name, s.space_type, s.space_name")->fetchAll(); ?>
        <p class="text-body-secondary mb-4">These are out of use and kept for their history. To use one again, open Manage and choose Restore.</p>
        <section class="mb-4"><h2 class="mb-2">Laboratories</h2>
            <?php $labs ? $labTable($labs) : empty_state('No laboratories are archived.'); ?></section>
        <section><h2 class="mb-2">Rooms and workstations</h2>
            <?php $spaces ? $spaceTable($spaces) : empty_state('No rooms or workstations are archived.'); ?></section>
    <?php else: ?>
        <?php $labs ? $labTable($labs) : empty_state('No active laboratories.'); ?>
    <?php endif ?>
<?php endif ?>
