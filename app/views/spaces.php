<?php
// Module 2 booking page (FR203, FR204): search, space cards, booking time and booking summary.
require_once __DIR__ . '/module1_ui.php';
complete_ended_sessions();

$admin = $user['role'] === 'LAB_ADMIN';
$editId = $admin ? 0 : (int) input('edit', $_GET);
$chosenId = $admin ? 0 : (int) input('space', $_GET);
$time = ['date' => input('date', $_GET), 'start' => input('start', $_GET), 'end' => input('end', $_GET)];

// Changing a booking uses the same page. It opens with the booking's own time and space.
$booking = null;
if ($editId) {
    $booking = query("SELECT * FROM lab_bookings WHERE booking_id = ? AND user_id = ? AND status = 'CONFIRMED' AND start_at > NOW()",
        [$editId, $user['user_id']])->fetch();
    if (!$booking) {
        throw new HttpError('This booking is unavailable or can no longer be edited.', 404);
    }
    $chosenId = $chosenId ?: (int) $booking['space_id'];
    if (!isset($_GET['date'])) {
        $time = ['date' => date_label($booking['start_at'], 'Y-m-d'), 'start' => date_label($booking['start_at'], 'H:i'), 'end' => date_label($booking['end_at'], 'H:i')];
    }
}

$slot = null;
$timeError = '';
try {
    $slot = booking_slot($time);
} catch (FormError $issue) {
    $timeError = $issue->getMessage();
}

$space = null;
if ($chosenId) {
    $matches = array_filter(listed_spaces(), fn (array $row): bool => (int) $row['space_id'] === $chosenId);
    $space = current($matches) ?: null;
    if (!$space) {
        throw new HttpError('This laboratory space could not be found.', 404);
    }
}
$typeName = fn (array $row): string => $row['space_type'] === 'ROOM' ? 'Room' : 'Workstation';
$summary = $space && $slot && (!$booking || input('view', $_GET) === 'summary');

$timeFields = function (string $columns) use ($time): void { ?>
    <div class="<?= e($columns) ?>"><label class="form-label" for="date">Date</label>
        <input class="form-control" type="date" id="date" name="date" min="<?= e(date('Y-m-d')) ?>" value="<?= e($time['date']) ?>"></div>
    <div class="col-6 <?= e($columns) ?>"><label class="form-label" for="start">Start time</label>
        <input class="form-control" type="time" id="start" name="start" value="<?= e($time['start']) ?>"></div>
    <div class="col-6 <?= e($columns) ?>"><label class="form-label" for="end">End time</label>
        <input class="form-control" type="time" id="end" name="end" value="<?= e($time['end']) ?>"></div>
<?php };
$timeRule = 'A booking is on one day, from 30 minutes up to 8 hours.';
?>
<?php if ($summary): ?>
    <?php
    $free = space_available($space, $slot, $editId);
    $restricted = has_restriction((int) $user['user_id'], 'booking', $slot);
    $keep = array_filter([...$time, 'edit' => $editId ?: '']);
    $back = page_url('spaces', $booking ? $keep + ['space' => $chosenId] : $keep);
    module1_heading($booking ? 'Check your changes' : 'Check your booking', 'Read the summary, enter the purpose and confirm.', $back, $booking ? 'Change space or time' : 'Back to spaces');
    module1_alerts($error, $message);
    ?>
    <div class="row g-3">
        <section class="col-lg-7"><div class="card h-100"><div class="card-body p-md-4">
            <h2 class="card-title mb-2">Booking summary</h2>
            <?php module1_details([
                'Laboratory' => e($space['lab_name']),
                'Space' => e($space['space_name']),
                'Resource type' => e($typeName($space)),
                'Location' => e($space['location']),
                'Capacity' => e($space['capacity'] . ((int) $space['capacity'] === 1 ? ' person' : ' people')),
                'Date' => e(date_label($slot[0], 'l, j F Y')),
                'Start' => e(date_label($slot[0], 'g:i A')),
                'End' => e(date_label($slot[1], 'g:i A')),
                'Duration' => e(booking_hours(...$slot)),
                'Availability' => $free ? badge('AVAILABLE') : badge('REJECTED', 'Not available'),
            ]) ?>
        </div></div></section>
        <section class="col-lg-5"><div class="card h-100"><div class="card-body p-md-4">
            <h2 class="card-title mb-2"><?= $booking ? 'Save changes' : 'Confirm' ?></h2>
            <?php if ($restricted): ?>
                <div class="alert alert-danger mb-0" role="alert"><?= icon('alert', 18) ?><span>Your account has a laboratory restriction at this time, so you cannot book. Contact the Lab Administrator for help.</span></div>
            <?php elseif (!$free): ?>
                <div class="alert alert-warning mb-3" role="alert"><?= icon('alert', 18) ?><span>This space is not available for this time. Choose another space or time.</span></div>
                <a class="btn btn-primary" href="<?= e($back) ?>"><?= $booking ? 'Change space or time' : 'See free spaces' ?></a>
            <?php else: ?>
                <form method="post" action="<?= e(page_url('spaces', $keep + ['space' => $chosenId, 'view' => 'summary'])) ?>" class="stack-form mt-0">
                    <?php csrf_field() ?>
                    <input type="hidden" name="space_id" value="<?= e($chosenId) ?>">
                    <input type="hidden" name="start" value="<?= e(date_label($slot[0], 'Y-m-d\TH:i')) ?>">
                    <input type="hidden" name="end" value="<?= e(date_label($slot[1], 'Y-m-d\TH:i')) ?>">
                    <?php if ($booking): ?><input type="hidden" name="booking_id" value="<?= e($editId) ?>"><?php endif ?>
                    <label class="form-label" for="purpose">Purpose</label>
                    <textarea class="form-control" id="purpose" name="purpose" maxlength="255" rows="4" required placeholder="e.g. Group project meeting"><?= e(input('purpose') ?: ($booking['purpose'] ?? '')) ?></textarea>
                    <p class="form-text mt-0 mb-3">Show your booking QR code to the Lab Administrator at the door to check in.</p>
                    <div><button type="submit" class="btn btn-primary"><?= $booking ? 'Save changes' : 'Confirm booking' ?></button></div>
                </form>
            <?php endif ?>
        </div></div></section>
    </div>
<?php elseif ($space): ?>
    <?php // No time yet, or an existing booking to change: choose the time, then see the summary. ?>
    <?php module1_heading($booking ? 'Change booking' : 'Choose a time', $booking ? 'Change the space or the time. Nothing changes until you save.' : 'Choose when you want to use this space.',
        page_url($booking ? 'bookings' : 'spaces'), $booking ? 'My bookings' : 'Back to spaces');
    module1_alerts($error ?: $timeError, $message); ?>
    <div class="row"><div class="col-lg-9 col-xl-8"><section class="card"><div class="card-body p-md-4">
        <?php if (!$booking): ?>
            <div class="d-flex align-items-center gap-3 mb-4"><span class="tile-icon tile-teal"><?= icon($space['space_type'] === 'ROOM' ? 'flask' : 'monitor', 22) ?></span>
                <div><h2 class="card-title mb-0"><?= e($space['space_name']) ?></h2><p class="text-body-secondary mb-0"><?= e($space['lab_name'] . ', ' . $space['location']) ?></p></div></div>
        <?php endif ?>
        <form method="get" action="index.php" data-booking-times>
            <input type="hidden" name="page" value="spaces"><input type="hidden" name="view" value="summary">
            <?php if ($booking): ?><input type="hidden" name="edit" value="<?= e($editId) ?>"><?php else: ?><input type="hidden" name="space" value="<?= e($chosenId) ?>"><?php endif ?>
            <div class="row g-3">
                <?php if ($booking): ?>
                    <div class="col-12"><label class="form-label" for="space">Laboratory and space</label>
                        <select class="form-select" id="space" name="space" required>
                            <?php foreach (listed_spaces() as $row): ?><option value="<?= e($row['space_id']) ?>" <?= (int) $row['space_id'] === $chosenId ? 'selected' : '' ?>><?= e($row['lab_name'] . ', ' . $row['space_name']) ?></option><?php endforeach ?></select></div>
                <?php endif ?>
                <?php $timeFields('col-sm-4') ?>
            </div>
            <p class="form-text" data-duration><?= e($timeRule) ?></p>
            <button type="submit" class="btn btn-primary mt-2">Continue</button>
        </form>
    </div></section></div></div>
    <script defer src="assets/booking.js"></script>
<?php else: ?>
    <?php
    $labs = active_labs();
    $spaces = $timeError === '' ? listed_spaces($_GET, $slot) : [];
    module1_heading($admin ? 'Labs and spaces' : 'Lab reservations',
        $admin ? 'See laboratory spaces, free times and closures.' : 'Find a free room or workstation and reserve it for your lab session.',
        page_url('bookings'), $admin ? 'View reservations' : 'My bookings');
    module1_alerts($error ?: $timeError, $message);
    ?>
    <form method="get" action="index.php" class="card card-body flex-grow-0 mb-4" data-booking-times>
        <input type="hidden" name="page" value="spaces">
        <div class="row g-3 align-items-end">
            <?php $timeFields('col-sm-4 col-xl-2') ?>
            <div class="col-sm-6 col-xl"><label class="form-label" for="lab">Laboratory</label>
                <select class="form-select" id="lab" name="lab"><option value="">All laboratories</option>
                    <?php foreach ($labs as $lab): ?><option value="<?= e($lab['lab_id']) ?>" <?= (string) $lab['lab_id'] === input('lab', $_GET) ? 'selected' : '' ?>><?= e($lab['lab_name']) ?></option><?php endforeach ?></select></div>
            <div class="col-sm-6 col-xl-2"><label class="form-label" for="type">Resource type</label>
                <select class="form-select" id="type" name="type"><option value="">All types</option>
                    <?php foreach (['ROOM' => 'Room', 'WORKSTATION' => 'Workstation'] as $key => $name): ?><option value="<?= e($key) ?>" <?= $key === input('type', $_GET) ? 'selected' : '' ?>><?= e($name) ?></option><?php endforeach ?></select></div>
            <div class="col-12 col-xl-auto"><button type="submit" class="btn btn-primary w-100">Search</button></div>
        </div>
        <p class="form-text mb-0" data-duration><?= e($timeRule) ?></p>
    </form>
    <section class="mb-4" aria-labelledby="spaces-heading">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <h2 class="mb-0" id="spaces-heading"><?= $slot ? 'Free on ' . e(date_label($slot[0], 'j M Y, g:i A') . ' to ' . date_label($slot[1], 'g:i A')) : 'Laboratory spaces' ?></h2>
            <span class="text-body-secondary" role="status"><?= count($spaces) ?> space<?= count($spaces) === 1 ? '' : 's' ?></span></div>
        <?php if (!$spaces && $timeError === ''): ?><div class="card"><?php empty_state('No matching slots. Try another time, laboratory or resource type.'); ?></div><?php endif ?>
        <div class="row row-cols-1 row-cols-sm-2 row-cols-xl-3 g-3">
            <?php foreach ($spaces as $row): ?>
                <div class="col"><article class="card h-100"><div class="card-body d-flex flex-column">
                    <div class="d-flex justify-content-between align-items-start mb-3"><span class="tile-icon tile-teal"><?= icon($row['space_type'] === 'ROOM' ? 'flask' : 'monitor', 22) ?></span>
                        <?= $slot ? badge('AVAILABLE') : badge($row['space_type']) ?></div>
                    <h3 class="card-title"><?= e($row['space_name']) ?></h3><p class="card-text mb-3"><?= e($row['lab_name']) ?></p>
                    <ul class="list-unstyled small text-body-secondary mb-3"><li><?= icon('pin', 16) ?> <?= e($row['location']) ?></li>
                        <li><?= icon('users', 16) ?> Capacity <?= e($row['capacity']) ?></li></ul>
                    <?php $words = $row['space_name'] . ', ' . $row['lab_name']; ?>
                    <?php if ($admin): ?><a class="btn btn-outline-primary mt-auto" href="<?= e(page_url('venues', ['space' => $row['space_id']])) ?>" aria-label="<?= e('Manage ' . $words) ?>">Manage</a>
                    <?php else: ?><a class="btn btn-outline-primary mt-auto" href="<?= e(page_url('spaces', ['space' => $row['space_id']] + ($slot ? $time : []))) ?>" aria-label="<?= e('Select ' . $words) ?>">Select space</a><?php endif ?>
                </div></article></div>
            <?php endforeach ?>
        </div>
    </section>
    <script defer src="assets/booking.js"></script>
    <?php if ($admin): ?>
        <?php $closures = query("SELECT c.*, s.space_name, l.lab_name FROM lab_closures c JOIN lab_spaces s USING (space_id)
            JOIN labs l USING (lab_id) WHERE c.status = 'ACTIVE' AND c.end_at >= NOW() AND c.end_at <> ? ORDER BY c.start_at", [OPEN_ENDED])->fetchAll(); ?>
        <section class="mt-4"><div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2"><h2 class="mb-0">Scheduled closures</h2>
            <a class="text-link fw-semibold" href="<?= e(page_url('venues', ['view' => 'closures'])) ?>">Manage closures</a></div>
            <div class="card table-responsive table-wrap">
                <?php if (!$closures) empty_state('There are no upcoming closures.'); ?>
                <?php if ($closures): ?><table class="table table-hover align-middle">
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
