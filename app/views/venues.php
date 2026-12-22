<?php
// Module 2 venue administration (FR201, FR202) for the Lab Administrator.
$view = input('view', $_GET);
$labId = (int) input('lab', $_GET);
$spaceId = (int) input('space', $_GET);
$closureId = (int) input('closure', $_GET);
$posted = fn (string $key, string $fallback = ''): string => is_string($_POST[$key] ?? null) ? $_POST[$key] : $fallback;
$reasonForm = function (string $action, int $id, string $button, string $prompt, string $target) : void { ?>
    <form method="post" action="<?= e($target) ?>" class="stack-form">
        <?php csrf_field() ?><input type="hidden" name="action" value="<?= e($action) ?>"><input type="hidden" name="id" value="<?= e($id) ?>">
        <?php if ($prompt !== ''): ?><label for="<?= e($action) ?>-reason"><?= e($prompt) ?></label><input id="<?= e($action) ?>-reason" name="reason" maxlength="255" required><?php endif ?>
        <div><button type="submit" class="button button-secondary"><?= e($button) ?></button></div>
    </form>
<?php };
$spaceTable = function (array $spaces): void { ?>
    <div class="panel table-wrap">
        <?php if (!$spaces) empty_state('No spaces have been added to this laboratory.'); ?>
        <?php if ($spaces): ?><table>
            <thead><tr><th scope="col">Space</th><th scope="col">Type</th><th scope="col">Capacity</th><th scope="col">Status</th><th scope="col">Record</th></tr></thead>
            <tbody><?php foreach ($spaces as $row): ?><tr>
                <td><strong><?= e($row['space_name']) ?></strong><?php if ($row['room_name']): ?><small>In <?= e($row['room_name']) ?></small><?php endif ?></td>
                <td><?= e(label($row['space_type'])) ?></td><td><?= e($row['capacity']) ?></td><td><?= badge($row['status']) ?></td>
                <td><a class="text-link" href="<?= e(page_url('venues', ['space' => $row['space_id']])) ?>">Manage</a></td>
            </tr><?php endforeach ?></tbody>
        </table><?php endif ?>
    </div>
<?php };
$tabs = function (string $current): void { ?>
    <div class="tabs"><a class="<?= $current === 'labs' ? 'tab-selected' : '' ?>" href="<?= e(page_url('venues')) ?>">Laboratories</a>
        <a class="<?= $current === 'closures' ? 'tab-selected' : '' ?>" href="<?= e(page_url('venues', ['view' => 'closures'])) ?>">Closures</a>
        <a href="<?= e(page_url('bookings')) ?>">Reservations</a></div>
<?php };
?>
<?php if ($view === 'closures' || $closureId || $view === 'new-closure'): ?>
    <?php
    $closure = $closureId ? query('SELECT c.*, s.space_name, l.lab_name FROM lab_closures c JOIN lab_spaces s USING (space_id)
        JOIN labs l USING (lab_id) WHERE c.closure_id = ?', [$closureId])->fetch() : null;
    if ($closureId && !$closure) {
        throw new HttpError('This closure could not be found.', 404);
    }
    $now = date('Y-m-d H:i:s');
    $editable = !$closure || ($closure['status'] === 'ACTIVE' && $closure['start_at'] > $now);
    $showForm = $view === 'new-closure' || $closure;
    page_heading('Laboratory closures', 'Close a room or workstation for events, maintenance or updates. Overlapping bookings are cancelled only after you confirm.',
        $showForm ? null : page_url('venues', ['view' => 'new-closure']), $showForm ? null : 'Schedule closure');
    ?>
    <?php require __DIR__ . '/notice.php' ?>
    <?php $tabs('closures') ?>
    <?php if ($showForm): ?>
        <?php
        $spaces = query("SELECT s.space_id, s.space_name, s.space_type, l.lab_name FROM lab_spaces s JOIN labs l USING (lab_id)
            LEFT JOIN lab_spaces room ON room.space_id = s.parent_room_id WHERE s.status = 'ACTIVE' AND l.status = 'ACTIVE'
            AND (room.space_id IS NULL OR room.status = 'ACTIVE') ORDER BY l.lab_name, s.space_type, s.space_name")->fetchAll();
        $conflicts = closure_preview();
        $target = page_url('venues', $closure ? ['closure' => $closureId] : ['view' => 'new-closure']);
        ?>
        <div class="detail-grid">
            <section class="panel panel-padding">
                <h2><?= $closure ? 'Closure for ' . e($closure['space_name']) : 'Schedule a closure' ?> <?= $closure ? badge($closure['status']) : '' ?></h2>
                <?php if ($closure && !$editable): ?>
                    <dl class="record-meta">
                        <div><dt>Space</dt><dd><?= e($closure['space_name']) ?> · <?= e($closure['lab_name']) ?></dd></div>
                        <div><dt>Period</dt><dd><?= e(date_label($closure['start_at'])) ?> to <?= e(date_label($closure['end_at'])) ?></dd></div>
                        <div><dt>Reason</dt><dd><?= e($closure['reason']) ?></dd></div>
                    </dl>
                    <p class="form-hint">This closure has started or was cancelled, so its details can no longer be edited.</p>
                <?php else: ?>
                    <form method="post" action="<?= e($target) ?>" class="stack-form">
                        <?php csrf_field() ?><input type="hidden" name="action" value="save_closure">
                        <?php if ($closure): ?><input type="hidden" name="id" value="<?= e($closureId) ?>"><?php endif ?>
                        <?php if ($conflicts): ?><input type="hidden" name="confirm_ids" value="<?= e(implode(',', array_column($conflicts, 'booking_id'))) ?>"><?php endif ?>
                        <label for="space_id">Room or workstation</label>
                        <select id="space_id" name="space_id" required><option value="">Choose a space</option>
                            <?php foreach ($spaces as $option): ?><option value="<?= e($option['space_id']) ?>" <?= $posted('space_id', (string) ($closure['space_id'] ?? '')) === (string) $option['space_id'] ? 'selected' : '' ?>>
                                <?= e($option['lab_name'] . ' · ' . $option['space_name'] . ($option['space_type'] === 'ROOM' ? ' (whole room)' : '')) ?></option><?php endforeach ?>
                        </select>
                        <div class="form-row">
                            <div><label for="start">Closure start</label><input type="datetime-local" id="start" name="start" required value="<?= e($posted('start', $closure ? date_label($closure['start_at'], 'Y-m-d\TH:i') : '')) ?>"></div>
                            <div><label for="end">Closure end</label><input type="datetime-local" id="end" name="end" required value="<?= e($posted('end', $closure ? date_label($closure['end_at'], 'Y-m-d\TH:i') : '')) ?>"></div>
                        </div>
                        <label for="reason">Reason</label>
                        <input id="reason" name="reason" maxlength="255" required value="<?= e($posted('reason', $closure['reason'] ?? '')) ?>" placeholder="Faculty event, maintenance or software update">
                        <p class="form-hint">A whole-room closure also blocks its workstations. A workstation closure blocks only that workstation and whole-room bookings.</p>
                        <div class="button-group"><button type="submit" class="button"><?= $conflicts ? 'Confirm closure and cancel ' . count($conflicts) . ' booking(s)' : ($closure ? 'Save closure' : 'Schedule closure') ?></button>
                            <a class="button button-secondary" href="<?= e(page_url('venues', ['view' => 'closures'])) ?>">Back</a></div>
                    </form>
                <?php endif ?>
            </section>
            <?php if ($closure && $closure['status'] === 'ACTIVE' && $closure['end_at'] > $now): ?>
                <section class="panel panel-padding"><h2>Cancel closure</h2>
                    <p>The space becomes bookable again. Bookings already cancelled for this closure stay cancelled.</p>
                    <?php $reasonForm('cancel_closure', $closureId, 'Cancel closure', 'Reason for cancelling', page_url('venues', ['closure' => $closureId])); ?></section>
            <?php elseif ($closure && $closure['status'] === 'CANCELLED'): ?>
                <section class="panel panel-padding"><h2>Delete cancelled closure</h2>
                    <?php if (can_delete_cancelled_closure($closure)): ?>
                        <form method="post" action="<?= e($target) ?>" class="stack-form">
                            <?php csrf_field() ?><input type="hidden" name="action" value="delete_closure"><input type="hidden" name="id" value="<?= e($closureId) ?>">
                            <label class="checkbox-label"><input type="checkbox" name="confirm_delete" value="1" required> Permanently delete this closure</label>
                            <div><button type="submit" class="button button-danger">Delete permanently</button></div>
                        </form>
                    <?php else: ?>
                        <p class="form-hint">Only cancelled closures with audit history showing they never began or affected bookings can be deleted.</p>
                    <?php endif ?>
                </section>
            <?php endif ?>
        </div>
        <?php if ($conflicts): ?>
            <section class="section-block"><div class="section-header"><h2>Bookings affected by this closure</h2></div>
                <div class="panel table-wrap"><table>
                    <thead><tr><th scope="col">Reference</th><th scope="col">Booked by</th><th scope="col">Space</th><th scope="col">Schedule</th></tr></thead>
                    <tbody><?php foreach ($conflicts as $row): ?><tr><td><span class="ref"><?= e($row['qr_reference']) ?></span></td>
                        <td><?= e($row['full_name']) ?><small><?= e($row['university_id']) ?></small></td><td><?= e($row['space_name']) ?></td>
                        <td><?= e(date_label($row['start_at'])) ?><small>Ends <?= e(date_label($row['end_at'])) ?></small></td></tr><?php endforeach ?></tbody>
                </table></div>
            </section>
        <?php endif ?>
    <?php else: ?>
        <?php $closures = query("SELECT c.*, s.space_name, s.space_type, l.lab_name FROM lab_closures c JOIN lab_spaces s USING (space_id)
            JOIN labs l USING (lab_id) ORDER BY c.status = 'ACTIVE' AND c.end_at > NOW() DESC, c.start_at DESC")->fetchAll(); ?>
        <div class="panel table-wrap">
            <?php if (!$closures) empty_state('No closures have been scheduled.'); ?>
            <?php if ($closures): ?><table>
                <thead><tr><th scope="col">Space</th><th scope="col">Start</th><th scope="col">End</th><th scope="col">Reason</th><th scope="col">Status</th><th scope="col">Record</th></tr></thead>
                <tbody><?php foreach ($closures as $row): ?><tr>
                    <td><strong><?= e($row['space_name']) ?></strong><small><?= e($row['lab_name']) ?> · <?= e(label($row['space_type'])) ?></small></td>
                    <td><?= e(date_label($row['start_at'])) ?></td><td><?= e(date_label($row['end_at'])) ?></td><td><?= e($row['reason']) ?></td>
                    <td><?= $row['status'] === 'ACTIVE' && $row['end_at'] <= $now ? badge('COMPLETED', 'Ended') : badge($row['status']) ?></td>
                    <td><a class="text-link" href="<?= e(page_url('venues', ['closure' => $row['closure_id']])) ?>"><?= $row['status'] === 'ACTIVE' && $row['end_at'] > $now ? 'Manage' : 'View' ?></a></td>
                </tr><?php endforeach ?></tbody>
            </table><?php endif ?>
        </div>
    <?php endif ?>
<?php elseif ($spaceId): ?>
    <?php
    $space = query('SELECT s.*, l.lab_name, l.status AS lab_status, room.space_name AS room_name FROM lab_spaces s JOIN labs l USING (lab_id)
        LEFT JOIN lab_spaces room ON room.space_id = s.parent_room_id WHERE s.space_id = ?', [$spaceId])->fetch();
    if (!$space) {
        throw new HttpError('This space could not be found.', 404);
    }
    $kind = $space['space_type'] === 'ROOM' ? 'Room' : 'Workstation';
    $target = page_url('venues', ['space' => $spaceId]);
    page_heading($space['space_name'], $kind . ' · ' . $space['lab_name'], page_url('venues', ['lab' => $space['lab_id']]), 'Back to laboratory');
    ?>
    <?php require __DIR__ . '/notice.php' ?>
    <div class="detail-grid">
        <section class="panel panel-padding">
            <h2><?= e($kind) ?> details <?= badge($space['status']) ?></h2>
            <dl class="record-meta">
                <div><dt>Laboratory</dt><dd><?= e($space['lab_name']) ?></dd></div>
                <?php if ($space['room_name']): ?><div><dt>Parent room</dt><dd><?= e($space['room_name']) ?></dd></div><?php endif ?>
                <div><dt>Capacity</dt><dd><?= e($space['capacity']) ?></dd></div>
                <div><dt>Upcoming bookings</dt><dd><?= e(upcoming_space_bookings([$spaceId])) ?></dd></div>
            </dl>
            <?php if ($space['status'] === 'ACTIVE'): ?>
                <form method="post" action="<?= e($target) ?>" class="stack-form">
                    <?php csrf_field() ?><input type="hidden" name="action" value="update_space"><input type="hidden" name="id" value="<?= e($spaceId) ?>">
                    <div class="form-row">
                        <div><label for="space_name"><?= e($kind) ?> name</label><input id="space_name" name="space_name" maxlength="100" required value="<?= e($posted('space_name', $space['space_name'])) ?>"></div>
                        <div><label for="capacity">Capacity</label><input type="number" id="capacity" name="capacity" min="1" max="1000" required value="<?= e($posted('capacity', (string) $space['capacity'])) ?>"></div>
                    </div>
                    <div><button type="submit" class="button">Save <?= e(strtolower($kind)) ?></button></div>
                </form>
            <?php endif ?>
        </section>
        <?php if ($space['status'] === 'ACTIVE'): ?>
            <section class="panel panel-padding"><h2>Archive <?= e(strtolower($kind)) ?></h2>
                <p><?= $kind === 'Room' ? 'Archiving the room also archives its workstations.' : 'Only this workstation is archived.' ?> Spaces with upcoming bookings must be closed first.</p>
                <?php $reasonForm('archive_space', $spaceId, 'Archive ' . strtolower($kind), 'Reason for archiving', $target); ?>
                <h3>Delete</h3><p class="form-hint">A space with no bookings, closures or workstations can be removed permanently.</p>
                <?php $reasonForm('delete_space', $spaceId, 'Delete unused ' . strtolower($kind), '', $target); ?>
            </section>
        <?php endif ?>
    </div>
    <?php if ($kind === 'Room'): ?>
        <?php $workstations = query('SELECT s.*, NULL AS room_name FROM lab_spaces s WHERE s.parent_room_id = ? ORDER BY s.status, s.space_name', [$spaceId])->fetchAll(); ?>
        <section class="section-block"><div class="section-header"><h2>Workstations in this room</h2></div>
            <?php $spaceTable($workstations) ?>
            <?php if ($space['status'] === 'ACTIVE' && $space['lab_status'] === 'ACTIVE'): ?>
                <div class="panel panel-padding form-panel section-block"><h3>Add a workstation</h3>
                    <form method="post" action="<?= e($target) ?>" class="stack-form">
                        <?php csrf_field() ?><input type="hidden" name="action" value="create_workstation"><input type="hidden" name="id" value="<?= e($spaceId) ?>">
                        <div class="form-row">
                            <div><label for="ws_name">Workstation name</label><input id="ws_name" name="space_name" maxlength="100" required placeholder="e.g. Workstation 03"></div>
                            <div><label for="ws_capacity">Capacity</label><input type="number" id="ws_capacity" name="capacity" min="1" max="1000" required value="1"></div>
                        </div>
                        <div><button type="submit" class="button">Add workstation</button></div>
                    </form></div>
            <?php endif ?>
        </section>
    <?php endif ?>
    <?php $history = record_history('lab_spaces', $spaceId); ?>
    <section class="section-block"><div class="section-header"><h2>Record history</h2></div>
        <div class="panel table-wrap"><?php if (!$history) empty_state('No changes have been recorded in the portal yet.'); ?>
            <?php if ($history): ?><table><thead><tr><th scope="col">When</th><th scope="col">By</th><th scope="col">Details</th></tr></thead>
                <tbody><?php foreach ($history as $event): ?><tr><td><?= e(date_label($event['created_at'])) ?></td><td><?= e($event['full_name'] ?? 'System') ?></td><td><?= e($event['description']) ?></td></tr><?php endforeach ?></tbody></table><?php endif ?>
        </div></section>
<?php elseif ($labId): ?>
    <?php
    $lab = query('SELECT * FROM labs WHERE lab_id = ?', [$labId])->fetch();
    if (!$lab) {
        throw new HttpError('This laboratory could not be found.', 404);
    }
    $spaces = query('SELECT s.*, room.space_name AS room_name FROM lab_spaces s LEFT JOIN lab_spaces room ON room.space_id = s.parent_room_id
        WHERE s.lab_id = ? ORDER BY s.status, s.space_type, s.space_name', [$labId])->fetchAll();
    $hasRoom = in_array(true, array_map(fn (array $s): bool => $s['space_type'] === 'ROOM' && $s['status'] === 'ACTIVE', $spaces), true);
    $target = page_url('venues', ['lab' => $labId]);
    page_heading($lab['lab_name'], $lab['location'], page_url('venues'), 'All laboratories');
    ?>
    <?php require __DIR__ . '/notice.php' ?>
    <div class="detail-grid">
        <section class="panel panel-padding"><h2>Laboratory details <?= badge($lab['status']) ?></h2>
            <?php if ($lab['status'] === 'ACTIVE'): ?>
                <form method="post" action="<?= e($target) ?>" class="stack-form">
                    <?php csrf_field() ?><input type="hidden" name="action" value="update_lab"><input type="hidden" name="id" value="<?= e($labId) ?>">
                    <label for="lab_name">Laboratory name</label><input id="lab_name" name="lab_name" maxlength="100" required value="<?= e($posted('lab_name', $lab['lab_name'])) ?>">
                    <label for="location">Location</label><input id="location" name="location" maxlength="150" required value="<?= e($posted('location', $lab['location'])) ?>">
                    <div><button type="submit" class="button">Save laboratory</button></div>
                </form>
            <?php else: ?><p>This laboratory is archived. Its spaces are not offered for booking and its records are kept.</p><?php endif ?>
        </section>
        <section class="panel panel-padding">
            <?php if ($lab['status'] === 'ACTIVE' && !$hasRoom): ?>
                <h2>Add the whole room</h2>
                <form method="post" action="<?= e($target) ?>" class="stack-form">
                    <?php csrf_field() ?><input type="hidden" name="action" value="create_room"><input type="hidden" name="id" value="<?= e($labId) ?>">
                    <label for="room_name">Room name</label><input id="room_name" name="space_name" maxlength="100" required>
                    <label for="room_capacity">Capacity</label><input type="number" id="room_capacity" name="capacity" min="1" max="1000" required>
                    <div><button type="submit" class="button">Add room</button></div>
                </form>
            <?php endif ?>
            <?php if ($lab['status'] === 'ACTIVE'): ?>
                <h2>Archive laboratory</h2><p>Archiving needs no upcoming bookings and no current equipment based in this laboratory.</p>
                <?php $reasonForm('archive_lab', $labId, 'Archive laboratory', 'Reason for archiving', $target); ?>
            <?php endif ?>
            <?php if (!$spaces): ?><h3>Delete</h3><p class="form-hint">A laboratory with no spaces or equipment can be removed permanently.</p>
                <?php $reasonForm('delete_lab', $labId, 'Delete unused laboratory', '', $target); ?><?php endif ?>
        </section>
    </div>
    <section class="section-block"><div class="section-header"><h2>Spaces</h2><span><?= count($spaces) ?> spaces</span></div><?php $spaceTable($spaces) ?></section>
<?php else: ?>
    <?php
    $labs = query("SELECT l.*, SUM(s.space_type = 'ROOM' AND s.status = 'ACTIVE') AS rooms,
        SUM(s.space_type = 'WORKSTATION' AND s.status = 'ACTIVE') AS workstations
        FROM labs l LEFT JOIN lab_spaces s USING (lab_id) GROUP BY l.lab_id ORDER BY l.status, l.lab_name")->fetchAll();
    $creating = $view === 'new-lab';
    page_heading('Labs and spaces', 'Create and maintain laboratories, their whole-room spaces and workstations.',
        $creating ? null : page_url('venues', ['view' => 'new-lab']), $creating ? null : 'Add laboratory');
    ?>
    <?php require __DIR__ . '/notice.php' ?>
    <?php $tabs('labs') ?>
    <?php if ($creating): ?>
        <section class="panel panel-padding form-panel"><h2>Add a laboratory</h2>
            <p>The laboratory and its whole-room space are created together.</p>
            <form method="post" action="<?= e(page_url('venues', ['view' => 'new-lab'])) ?>" class="stack-form">
                <?php csrf_field() ?><input type="hidden" name="action" value="create_lab">
                <label for="lab_name">Laboratory name</label><input id="lab_name" name="lab_name" maxlength="100" required value="<?= e($posted('lab_name')) ?>">
                <label for="location">Location</label><input id="location" name="location" maxlength="150" required value="<?= e($posted('location')) ?>" placeholder="FK Building · Level 3">
                <div class="form-row">
                    <div><label for="space_name">Room name</label><input id="space_name" name="space_name" maxlength="100" required value="<?= e($posted('space_name')) ?>"></div>
                    <div><label for="capacity">Room capacity</label><input type="number" id="capacity" name="capacity" min="1" max="1000" required value="<?= e($posted('capacity')) ?>"></div>
                </div>
                <div class="button-group"><button type="submit" class="button">Create laboratory</button>
                    <a class="button button-secondary" href="<?= e(page_url('venues')) ?>">Cancel</a></div>
            </form></section>
    <?php else: ?>
        <div class="panel table-wrap">
            <?php if (!$labs) empty_state('No laboratories have been added.'); ?>
            <?php if ($labs): ?><table>
                <thead><tr><th scope="col">Laboratory</th><th scope="col">Rooms</th><th scope="col">Workstations</th><th scope="col">Status</th><th scope="col">Record</th></tr></thead>
                <tbody><?php foreach ($labs as $row): ?><tr>
                    <td><strong><?= e($row['lab_name']) ?></strong><small><?= e($row['location']) ?></small></td>
                    <td><?= e((int) $row['rooms']) ?></td><td><?= e((int) $row['workstations']) ?></td><td><?= badge($row['status']) ?></td>
                    <td><a class="text-link" href="<?= e(page_url('venues', ['lab' => $row['lab_id']])) ?>">Manage</a></td>
                </tr><?php endforeach ?></tbody>
            </table><?php endif ?>
        </div>
    <?php endif ?>
<?php endif ?>
