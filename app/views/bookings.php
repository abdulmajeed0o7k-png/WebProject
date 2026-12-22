<?php
$admin = $user['role'] === 'LAB_ADMIN';
$rows = reservation_rows($user);
$ref = input('reference', $_GET);
if ($ref !== '') {
    $rows = array_filter($rows, fn(array $row): bool => strcasecmp($row['qr_reference'], $ref) === 0);
    if (!$rows) {
        throw new HttpError('This reservation could not be found.', 404);
    }
}
$now = date('Y-m-d H:i:s');
page_heading($admin ? 'Laboratory reservations' : 'My bookings',
    $admin ? 'Monitor reservations and recorded attendance across all laboratories.' : 'View your reservations, booking references and attendance.',
    page_url('spaces'), $admin ? 'Labs and spaces' : 'Find a space');
?>
<?php require __DIR__ . '/notice.php' ?>
<?php if ($ref): ?>
    <p><a class="text-link" href="<?= e(page_url('bookings')) ?>">View all bookings</a></p>
    <?php $booked = current($rows); ?>
    <section class="panel panel-padding detail-grid booking-reference">
        <div><h2><?= e($booked['space_name']) ?> <?= badge($booked['status']) ?></h2>
            <dl class="record-meta">
                <div><dt>Booked by</dt><dd><?= e($booked['full_name']) ?></dd></div>
                <div><dt>Laboratory</dt><dd><?= e($booked['lab_name']) ?></dd></div>
                <div><dt>Expected duration</dt><dd><?= e(date_label($booked['start_at'])) ?> to <?= e(date_label($booked['end_at'], 'g:i A')) ?>
                    (<?= e(number_format((strtotime($booked['end_at']) - strtotime($booked['start_at'])) / 3600, 1)) ?> hours)</dd></div>
            </dl>
            <p class="form-hint">Enter the reference on the bookings page to open this booking and check in.</p></div>
        <?php if ($booked['status'] !== 'CANCELLED') qr_code(page_url('bookings', ['reference' => $booked['qr_reference']]), $booked['qr_reference'], 'Booking QR reference'); ?>
    </section>
<?php else: ?>
    <form method="get" action="index.php" class="panel filters compact-filter">
        <input type="hidden" name="page" value="bookings">
        <div><label for="reference">Booking reference</label><input id="reference" name="reference" maxlength="64" required placeholder="e.g. BK-DEMO-1001"></div>
        <button type="submit" class="button">Open booking</button>
    </form>
<?php endif ?>
<div class="panel table-wrap">
    <?php if (!$rows) empty_state('No laboratory bookings have been recorded.'); ?>
    <?php if ($rows): ?><table>
        <thead><tr><th scope="col">Space</th><?php if ($admin): ?><th scope="col">Booked by</th><?php endif ?>
            <th scope="col">Schedule</th><th scope="col">Reference</th><th scope="col">Status</th><th scope="col"><?= !$admin ? 'Actions' : 'Attendance' ?></th></tr></thead>
        <tbody><?php foreach ($rows as $row): ?><tr>
            <td><strong><?= e($row['space_name']) ?></strong><small><?= e($row['lab_name']) ?></small><?= $ref ? '<small>' . e($row['purpose']) . '</small>' : '' ?></td>
            <?php if ($admin): ?><td><?= e($row['full_name']) ?></td><?php endif ?>
            <td><?= e(date_label($row['start_at'])) ?><small>Ends <?= e(date_label($row['end_at'])) ?></small></td>
            <td><a class="text-link ref" href="<?= e(page_url('bookings', ['reference' => $row['qr_reference']])) ?>"><?= e($row['qr_reference']) ?></a></td>
            <td><?= badge($row['status']) ?>
                <?php if ($row['cancellation_reason']): ?><small><?= e($row['cancellation_reason']) ?></small><?php endif ?></td>
            <td>
                <?php if (!$admin && $row['status'] === 'CONFIRMED' && $row['start_at'] > $now): ?>
                    <div class="table-actions"><a class="text-link" href="<?= e(page_url('spaces', ['edit' => $row['booking_id']])) ?>">Edit</a>
                        <form method="post" action="<?= e(page_url('bookings')) ?>">
                            <?php csrf_field() ?><input type="hidden" name="booking_id" value="<?= e($row['booking_id']) ?>">
                            <button type="submit" name="action" value="cancel" class="text-button text-danger">Cancel</button>
                        </form></div>
                <?php elseif (!$admin && ($row['status'] === 'CHECKED_IN' || ($row['status'] === 'CONFIRMED' && $row['start_at'] <= $now && $row['end_at'] > $now))): ?>
                    <form method="post" action="<?= e(page_url('bookings')) ?>"><?php csrf_field() ?>
                        <input type="hidden" name="booking_id" value="<?= e($row['booking_id']) ?>">
                        <button type="submit" name="action" value="<?= $row['status'] === 'CHECKED_IN' ? 'check_out' : 'check_in' ?>"
                            class="button button-small"><?= $row['status'] === 'CHECKED_IN' ? 'Check out' : 'Check in' ?></button>
                    </form>
                <?php elseif (!$admin && can_delete_cancelled_booking($row)): ?>
                    <details>
                        <summary>Delete cancelled booking</summary>
                        <form method="post" action="<?= e(page_url('bookings', $ref ? ['reference' => $ref] : [])) ?>" class="stack-form">
                            <?php csrf_field() ?><input type="hidden" name="booking_id" value="<?= e($row['booking_id']) ?>">
                            <label class="checkbox-label"><input type="checkbox" name="confirm_delete" value="1" required>
                                Permanently delete this booking</label>
                            <div><button type="submit" name="action" value="delete_cancelled" class="button button-danger">Delete permanently</button></div>
                        </form>
                    </details>
                <?php elseif ($row['check_in_at']): ?>
                    <?= e(date_label($row['check_in_at'])) ?><small>Check-out <?= e(date_label($row['check_out_at'])) ?></small>
                <?php else: ?>—<?php endif ?>
            </td>
        </tr><?php endforeach ?></tbody>
    </table><?php endif ?>
</div>
<?php if ($admin && !$ref): ?>
    <?php $occupancy = query("SELECT l.lab_name, SUM(TIMESTAMPDIFF(MINUTE, b.check_in_at, b.check_out_at)) AS minutes
        FROM lab_bookings b JOIN lab_spaces s USING (space_id) JOIN labs l USING (lab_id)
        WHERE b.status = 'COMPLETED' GROUP BY l.lab_id, l.lab_name ORDER BY minutes DESC")->fetchAll(); ?>
    <section class="section-block"><div class="section-header"><h2>Completed occupancy</h2></div>
        <div class="panel table-wrap">
            <?php if (!$occupancy) empty_state('No completed sessions have been recorded.'); ?>
            <?php if ($occupancy): ?><table>
                <thead><tr><th scope="col">Laboratory</th><th scope="col">Recorded hours</th></tr></thead>
                <tbody><?php foreach ($occupancy as $row): ?><tr><td><?= e($row['lab_name']) ?></td>
                    <td><?= e(number_format($row['minutes'] / 60, 2)) ?></td></tr><?php endforeach ?></tbody>
            </table><?php endif ?>
        </div>
    </section>
<?php endif ?>
