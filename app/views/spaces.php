<?php
$admin = $user['role'] === 'LAB_ADMIN';
$chosenId = (int) input('space', $_GET);
$editId = (int) input('edit', $_GET);
$slot = null;
$filterError = '';
$booking = null;
try {
    $slot = resource_interval($_GET, true);
} catch (FormError $filterIssue) {
    $filterError = $filterIssue->getMessage();
}
$labs = active_labs();

if (!$admin && $editId) {
    $booking = query("SELECT b.*, s.space_name, l.lab_name FROM lab_bookings b JOIN lab_spaces s USING (space_id)
        JOIN labs l USING (lab_id) WHERE b.booking_id = ? AND b.user_id = ? AND b.status = 'CONFIRMED'
        AND b.start_at > NOW()", [$editId, $user['user_id']])->fetch();
    if (!$booking) {
        throw new HttpError('This booking is unavailable or can no longer be edited.', 404);
    }
}
$spaces = listed_spaces($_GET, $slot);
$selected = null;
if (!$admin && $chosenId && !$booking) {
    $selected = query("SELECT s.space_id, s.space_name, l.lab_name FROM lab_spaces s JOIN labs l USING (lab_id)
        WHERE s.space_id = ? AND s.status = 'ACTIVE' AND l.status = 'ACTIVE'", [$chosenId])->fetch();
    if (!$selected) {
        throw new HttpError('This laboratory space could not be found.', 404);
    }
}
?>
<?php page_heading($admin ? 'Labs and spaces' : 'Lab reservations',
    $admin ? 'Browse laboratory resources, closures and booking activity.' : 'Find a room or workstation and reserve a suitable time for your lab session.',
    page_url('bookings'), $admin ? 'View reservations' : 'My bookings'); ?>
<?php require __DIR__ . '/notice.php' ?>
<?php if ($selected || $booking): ?>
    <?php $space = $booking ?: $selected; ?>
    <section class="panel panel-padding form-panel">
        <div class="panel-heading"><span class="tile-icon tile-teal"><?= icon('calendar', 22) ?></span>
            <div><h2><?= e($space['space_name']) ?></h2><p><?= e($space['lab_name']) ?></p></div></div>
        <form method="post" action="<?= e(page_url('spaces', $booking ? ['edit' => $editId] : ['space' => $chosenId])) ?>" class="stack-form">
            <?php csrf_field() ?>
            <input type="hidden" name="space_id" value="<?= e($space['space_id']) ?>">
            <?php if ($booking): ?><input type="hidden" name="booking_id" value="<?= e($editId) ?>"><?php endif ?>
            <label for="start">Start date and time</label>
            <input type="datetime-local" name="start" id="start" required value="<?= e(input('start') ?: input('start', $_GET) ?: ($booking ? date_label($booking['start_at'], 'Y-m-d\TH:i') : '')) ?>">
            <label for="end">End date and time</label>
            <input type="datetime-local" name="end" id="end" required value="<?= e(input('end') ?: input('end', $_GET) ?: ($booking ? date_label($booking['end_at'], 'Y-m-d\TH:i') : '')) ?>">
            <label for="purpose">Purpose</label>
            <textarea id="purpose" name="purpose" maxlength="255" rows="3" required><?= e(input('purpose') ?: ($booking['purpose'] ?? '')) ?></textarea>
            <div class="button-group"><button type="submit" class="button"><?= $booking ? 'Save booking' : 'Confirm reservation' ?></button>
                <a class="button button-secondary" href="<?= e(page_url($booking ? 'bookings' : 'spaces')) ?>">Back</a></div>
        </form>
    </section>
<?php else: ?>
    <form method="get" action="index.php" class="panel filters">
        <input type="hidden" name="page" value="spaces">
        <div><label for="lab">Laboratory</label><select id="lab" name="lab">
            <option value="">All laboratories</option>
            <?php foreach ($labs as $lab): ?><option value="<?= e($lab['lab_id']) ?>"
                <?= (string) $lab['lab_id'] === input('lab', $_GET) ? 'selected' : '' ?>><?= e($lab['lab_name']) ?></option><?php endforeach ?>
        </select></div>
        <div><label for="type">Space type</label><select id="type" name="type">
            <option value="">All space types</option>
            <?php foreach (['ROOM' => 'Room', 'WORKSTATION' => 'Workstation'] as $key => $name): ?>
                <option value="<?= e($key) ?>" <?= $key === input('type', $_GET) ? 'selected' : '' ?>><?= e($name) ?></option>
            <?php endforeach ?>
        </select></div>
        <div><label for="start">Start</label><input type="datetime-local" id="start" name="start" value="<?= e(input('start', $_GET)) ?>"></div>
        <div><label for="end">End</label><input type="datetime-local" id="end" name="end" value="<?= e(input('end', $_GET)) ?>"></div>
        <button type="submit" class="button">Search</button>
    </form>
    <?php if ($filterError): ?><p class="notice notice-error" role="alert"><?= e($filterError) ?></p><?php endif ?>
    <section class="section-block">
        <div class="section-header"><h2><?= $slot ? 'Available spaces' : 'Laboratory spaces' ?></h2><span><?= count($spaces) ?> results</span></div>
        <?php if (!$spaces) empty_state('No spaces match your search. Try a different time or laboratory.'); ?>
        <div class="resource-grid">
            <?php foreach ($spaces as $space): ?>
                <article class="panel resource-card">
                    <div class="resource-top"><span class="tile-icon tile-teal"><?= icon($space['space_type'] === 'ROOM' ? 'flask' : 'monitor', 22) ?></span>
                        <?= $slot ? badge('AVAILABLE') : badge($space['space_type']) ?></div>
                    <h3><?= e($space['space_name']) ?></h3><p><?= e($space['lab_name']) ?></p>
                    <ul class="resource-meta"><li><?= icon('pin', 16) ?> <?= e($space['location']) ?></li>
                        <li><?= icon('users', 16) ?> Capacity <?= e($space['capacity']) ?></li></ul>
                    <?php if (!$admin): ?>
                        <a class="button button-secondary" href="<?= e(page_url('spaces', ['space' => $space['space_id'],
                            'start' => $slot ? input('start', $_GET) : '', 'end' => $slot ? input('end', $_GET) : ''])) ?>">Select space</a>
                    <?php endif ?>
                </article>
            <?php endforeach ?>
        </div>
    </section>
    <?php if ($admin): ?>
        <?php $closures = query("SELECT c.*, s.space_name, l.lab_name FROM lab_closures c JOIN lab_spaces s USING (space_id)
            JOIN labs l USING (lab_id) WHERE c.status = 'ACTIVE' AND c.end_at >= NOW() ORDER BY c.start_at")->fetchAll(); ?>
        <section class="section-block"><div class="section-header"><h2>Scheduled closures</h2>
            <a class="text-link" href="<?= e(page_url('venues', ['view' => 'closures'])) ?>">Manage closures</a></div>
            <div class="panel table-wrap">
                <?php if (!$closures) empty_state('There are no upcoming closures.'); ?>
                <?php if ($closures): ?><table>
                    <thead><tr><th scope="col">Space</th><th scope="col">Start</th><th scope="col">End</th><th scope="col">Reason</th></tr></thead>
                    <tbody><?php foreach ($closures as $closure): ?><tr>
                        <td><strong><?= e($closure['space_name']) ?></strong><small><?= e($closure['lab_name']) ?></small></td>
                        <td><?= e(date_label($closure['start_at'])) ?></td><td><?= e(date_label($closure['end_at'])) ?></td><td><?= e($closure['reason']) ?></td>
                    </tr><?php endforeach ?></tbody>
                </table><?php endif ?>
            </div>
        </section>
    <?php endif ?>
<?php endif ?>
