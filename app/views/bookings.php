<?php
// Module 2 bookings (FR205, FR206): the list, the filters and the booking's QR page.
require_once __DIR__ . '/module1_ui.php';
complete_ended_sessions();
$admin = $user['role'] === 'LAB_ADMIN';
$ref = input('reference', $_GET);
$now = date('Y-m-d H:i:s');

// The owner can edit or cancel. The Lab Administrator checks people in and out at the door.
$canEdit = fn (array $row): bool => !$admin && $row['status'] === 'CONFIRMED' && $row['start_at'] > $now;
$openNow = fn (array $row): bool => $row['status'] === 'CONFIRMED' && $row['start_at'] <= $now && $row['end_at'] > $now;
$canAttend = fn (array $row): bool => $admin && ($openNow($row) || $row['status'] === 'CHECKED_IN');
$actions = function (array $row) use ($admin, $ref, $canEdit, $canAttend): void {
    $target = page_url('bookings', $ref !== '' ? ['reference' => $ref] : []); ?>
    <?php if ($canEdit($row)): ?>
        <form method="post" action="<?= e($target) ?>" class="d-flex flex-wrap gap-2">
            <?php csrf_field() ?><input type="hidden" name="booking_id" value="<?= e($row['booking_id']) ?>">
            <a class="btn btn-outline-primary btn-sm" href="<?= e(page_url('spaces', ['edit' => $row['booking_id']])) ?>">Edit</a>
            <button type="submit" name="action" value="cancel" class="btn btn-outline-danger btn-sm">Cancel</button>
        </form>
    <?php elseif ($canAttend($row)): ?>
        <?php $out = $row['status'] === 'CHECKED_IN'; ?>
        <form method="post" action="<?= e($target) ?>"><?php csrf_field() ?>
            <input type="hidden" name="booking_id" value="<?= e($row['booking_id']) ?>">
            <button type="submit" name="action" value="<?= $out ? 'check_out' : 'check_in' ?>" class="btn btn-primary<?= $ref === '' ? ' btn-sm' : '' ?>"><?= $out ? 'Check out' : 'Check in' ?></button>
        </form>
    <?php elseif (!$admin && can_delete_cancelled_booking($row)): ?>
        <details>
            <summary class="text-link fw-semibold">Delete cancelled booking</summary>
            <form method="post" action="<?= e($target) ?>" class="stack-form mt-2">
                <?php csrf_field() ?><input type="hidden" name="booking_id" value="<?= e($row['booking_id']) ?>">
                <div class="form-check mb-2"><input class="form-check-input" type="checkbox" id="delete-<?= e($row['booking_id']) ?>" name="confirm_delete" value="1" required>
                    <label class="form-check-label" for="delete-<?= e($row['booking_id']) ?>">Permanently delete this booking</label></div>
                <div><button type="submit" name="action" value="delete_cancelled" class="btn btn-danger btn-sm">Delete permanently</button></div>
            </form>
        </details>
    <?php else: ?>—<?php endif ?>
<?php };
?>
<?php if ($ref !== ''): ?>
    <?php
    $row = mb_check_encoding($ref, 'UTF-8') ? (reservation_rows($user, false, ['reference' => $ref])[0] ?? null) : null;
    if (!$row) {
        throw new HttpError('This reservation could not be found.', 404);
    }
    module1_heading('Booking ' . $row['qr_reference'], $row['space_name'] . ', ' . $row['lab_name'], page_url('bookings'), $admin ? 'All reservations' : 'My bookings');
    module1_alerts($error, $message);
    $days = substr($row['start_at'], 0, 10) === substr($row['end_at'], 0, 10) ? 'g:i A' : 'd M Y, g:i A';
    ?>
    <div class="row g-3">
        <section class="col-lg-7"><div class="card h-100"><div class="card-body p-md-4">
            <h2 class="card-title mb-2">Booking details</h2>
            <?php module1_details([
                'Booking ID' => e($row['booking_id']) . ' <span class="ref font-monospace d-block">' . e($row['qr_reference']) . '</span>',
                'Booked by' => e($row['full_name']) . '<small class="d-block fw-normal text-body-secondary">' . e($row['university_id']) . '</small>',
                'Lab and space' => e($row['lab_name']) . ', ' . e($row['space_name']) . '<small class="d-block fw-normal text-body-secondary">' . e($row['location']) . '</small>',
                'Scheduled start' => e(date_label($row['start_at'])),
                'Scheduled end' => e(date_label($row['end_at'])),
                'Expected duration' => e(booking_hours($row['start_at'], $row['end_at'])),
                'Purpose' => e($row['purpose']),
                'Status' => booking_badge($row) . ($row['cancellation_reason'] ? '<small class="d-block fw-normal text-body-secondary mt-1">' . e($row['cancellation_reason']) . '</small>' : ''),
                'Check-in time' => e(date_label($row['check_in_at'])),
                'Check-out time' => e(date_label($row['check_out_at'])),
            ]) ?>
        </div></div></section>
        <section class="col-lg-5"><div class="card h-100"><div class="card-body p-md-4 d-flex flex-column align-items-center justify-content-center gap-4">
            <?php if ($row['status'] !== 'CANCELLED') qr_code(page_url('bookings', ['reference' => $row['qr_reference']]), $row['qr_reference'], 'Scan this code to open the booking.'); ?>
            <?php
            $opens = date_label($row['start_at']);
            $ends = date_label($row['end_at'], $days);
            $early = $row['status'] === 'CONFIRMED' && $row['start_at'] > $now;
            $hint = match (true) {
                $early => $admin ? "Check-in opens at $opens." : "Show this QR code to the Lab Administrator at the door. Check-in opens at $opens.",
                $openNow($row) => $admin ? 'Check that this is the person who booked, then check them in.' : "Show this QR code to the Lab Administrator to check in before $ends.",
                $row['status'] === 'CHECKED_IN' => $admin ? "The system checks them out at $ends if nobody does it before." : "You are checked in. Show this QR code again when you leave. The session ends at $ends.",
                default => '',
            };
            ?>
            <div class="d-grid gap-3 text-center d-print-none">
                <?php if ($hint !== ''): ?><p class="mb-0 text-body-secondary"><?= e($hint) ?></p><?php endif ?>
                <?php if ($canEdit($row) || $canAttend($row) || (!$admin && can_delete_cancelled_booking($row))): ?><div class="d-flex justify-content-center"><?php $actions($row) ?></div><?php endif ?>
            </div>
        </div></div></section>
    </div>
<?php else: ?>
    <?php
    $status = isset(BOOKING_FILTERS[input('status', $_GET)]) ? input('status', $_GET) : '';
    $filters = ['status' => $status];
    $dateError = '';
    if ($admin) {
        $filters += ['q' => mb_substr(input('q', $_GET), 0, 100), 'lab' => input('lab', $_GET), 'date' => input('date', $_GET)];
        $day = DateTimeImmutable::createFromFormat('!Y-m-d', $filters['date']);
        if ($filters['date'] !== '' && (!$day || $day->format('Y-m-d') !== $filters['date'])) {
            $dateError = 'Choose a valid date.';
            $filters['date'] = '';
        }
        if (!mb_check_encoding($filters['q'], 'UTF-8')) {
            $filters['q'] = '';
        }
    }
    $rows = reservation_rows($user, false, $filters);
    $searching = (bool) array_filter($filters, fn (string $value): bool => $value !== '');
    module1_heading($admin ? 'Laboratory reservations' : 'My bookings',
        $admin ? 'Scan a booking QR code, or find the booking here, to check people in and out.' : 'Your lab bookings, QR codes and attendance.',
        page_url('spaces'), $admin ? 'Labs and spaces' : 'Book a lab', !$admin);
    module1_alerts($error ?: $dateError, $message);
    ?>
    <?php if ($admin): ?>
        <form method="get" action="index.php" class="card card-body flex-grow-0 mb-3 d-print-none">
            <input type="hidden" name="page" value="bookings">
            <div class="row g-3 align-items-end">
                <div class="col-md-6 col-xl"><label class="form-label" for="q">Reference, name or ID</label>
                    <input class="form-control" type="search" id="q" name="q" maxlength="100" value="<?= e($filters['q']) ?>" placeholder="e.g. BK-DEMO-1001"></div>
                <div class="col-md-6 col-xl-3"><label class="form-label" for="lab">Laboratory</label>
                    <select class="form-select" id="lab" name="lab"><option value="">All laboratories</option>
                        <?php foreach (query('SELECT lab_id, lab_name FROM labs ORDER BY lab_name')->fetchAll() as $lab): ?>
                            <option value="<?= e($lab['lab_id']) ?>" <?= (string) $lab['lab_id'] === $filters['lab'] ? 'selected' : '' ?>><?= e($lab['lab_name']) ?></option>
                        <?php endforeach ?></select></div>
                <div class="col-sm-6 col-md-4 col-xl-2"><label class="form-label" for="date">Date</label>
                    <input class="form-control" type="date" id="date" name="date" value="<?= e($filters['date']) ?>"></div>
                <div class="col-sm-6 col-md-4 col-xl-2"><label class="form-label" for="status">Status</label>
                    <select class="form-select" id="status" name="status"><option value="">All statuses</option>
                        <?php foreach (['CONFIRMED', 'CHECKED_IN', 'COMPLETED', 'MISSED', 'CANCELLED'] as $option): ?>
                            <option value="<?= e($option) ?>" <?= $status === $option ? 'selected' : '' ?>><?= e(label($option)) ?></option>
                        <?php endforeach ?></select></div>
                <div class="col-md-4 col-xl-auto"><button type="submit" class="btn btn-primary w-100">Search</button></div>
            </div>
        </form>
        <?php module1_results(count($rows), 'booking', $searching, page_url('bookings')) ?>
    <?php else: ?>
        <?php
        $tabs = [];
        foreach (['' => 'All', 'UPCOMING' => 'Upcoming', 'COMPLETED' => 'Past', 'MISSED' => 'Missed', 'CANCELLED' => 'Cancelled'] as $key => $name) {
            $tabs[page_url('bookings', $key ? ['status' => $key] : [])] = $name;
        }
        module1_tabs($tabs, page_url('bookings', $status ? ['status' => $status] : []), 'Filter my bookings');
        ?>
        <form method="get" action="index.php" class="row g-2 align-items-end mb-3 d-print-none">
            <input type="hidden" name="page" value="bookings">
            <div class="col-sm-7 col-lg-4"><label class="form-label" for="reference">Booking reference</label>
                <input class="form-control" id="reference" name="reference" maxlength="64" required placeholder="e.g. BK-DEMO-1001"></div>
            <div class="col-sm-auto"><button type="submit" class="btn btn-outline-primary">Open booking</button></div>
        </form>
        <?php module1_results(count($rows), 'booking', false, '') ?>
    <?php endif ?>
    <section class="card table-responsive table-wrap" aria-label="Bookings">
        <?php if (!$rows) empty_state($searching ? 'No bookings match your choice.' : 'No laboratory bookings have been recorded.'); ?>
        <?php if ($rows): ?><table class="table table-hover align-middle">
            <thead><tr><th scope="col">Space</th><?php if ($admin): ?><th scope="col">Booked by</th><?php endif ?>
                <th scope="col">Schedule</th><th scope="col">Reference</th><th scope="col">Status</th><th scope="col"><?= $admin ? 'Attendance' : 'Actions' ?></th></tr></thead>
            <tbody><?php foreach ($rows as $row): ?><tr>
                <td><strong><?= e($row['space_name']) ?></strong><small><?= e($row['lab_name']) ?></small></td>
                <?php if ($admin): ?><td><?= e($row['full_name']) ?><small><?= e($row['university_id']) ?></small></td><?php endif ?>
                <td><?= e(date_label($row['start_at'])) ?><small>Ends <?= e(date_label($row['end_at'])) ?></small></td>
                <td><a class="text-link ref fw-semibold" href="<?= e(page_url('bookings', ['reference' => $row['qr_reference']])) ?>"><?= e($row['qr_reference']) ?></a></td>
                <td><?= booking_badge($row) ?><?php if ($row['cancellation_reason']): ?><small><?= e($row['cancellation_reason']) ?></small><?php endif ?></td>
                <td><?php if ($row['check_in_at'] && ($admin || $row['status'] === 'COMPLETED')): ?>
                        In <?= e(date_label($row['check_in_at'])) ?><small class="mb-2">Out <?= e(date_label($row['check_out_at'])) ?></small>
                        <?php if ($canAttend($row)) $actions($row) ?>
                    <?php else: ?><?php $actions($row) ?><?php endif ?></td>
            </tr><?php endforeach ?></tbody>
        </table><?php endif ?>
    </section>
<?php endif ?>
