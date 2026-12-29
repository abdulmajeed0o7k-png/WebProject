<?php // The next three bookings: a person's own, or every booking for the Lab Administrator. ?>
<section class="mt-3" aria-labelledby="upcoming-heading">
    <div class="d-flex justify-content-between align-items-center gap-3 mb-3"><h3 class="h5 mb-0" id="upcoming-heading">Upcoming bookings</h3>
        <a class="text-link fw-semibold" href="<?= e(page_url('bookings')) ?>">View bookings</a></div>
    <div class="card activity-panel">
        <?php if (!$bookingRows) empty_state('There are no upcoming bookings.'); ?>
        <?php foreach (array_slice($bookingRows, 0, 3) as $row): ?>
            <div class="activity-row">
                <div class="activity-date"><strong><?= e(date_label($row['start_at'], 'd')) ?></strong><span><?= e(date_label($row['start_at'], 'M')) ?></span></div>
                <div class="activity-name"><strong><?= e($row['space_name']) ?></strong><p><?= e($row['lab_name']) ?></p></div>
                <span class="activity-time"><?= icon('clock', 16) ?> <?= e(date_label($row['start_at'], 'g:i A')) ?></span>
                <?= badge($row['status']) ?>
            </div>
        <?php endforeach ?>
    </div>
</section>
