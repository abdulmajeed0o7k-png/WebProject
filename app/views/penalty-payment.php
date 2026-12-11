<?php
$penaltyId = requested_penalty_id();
$penalty = query('SELECT p.qr_reference, p.fine_amount, p.status, u.full_name, u.university_id
    FROM penalties p JOIN violations v USING (violation_id) JOIN users u USING (user_id)
    WHERE p.penalty_id = ?', [$penaltyId])->fetch();
if (!$penalty) {
    throw new HttpError('This penalty could not be found.', 404);
}

page_heading('Record payment', $penalty['full_name'] . ' (' . $penalty['university_id'] . ')',
    page_url('penalties'), 'Back to penalties');
?>
<?php require __DIR__ . '/notice.php' ?>
<section class="panel panel-padding form-panel" aria-label="Payment details">
    <p>Penalty <strong><?= e($penalty['qr_reference']) ?></strong> <?= badge($penalty['status']) ?></p>
    <p>Full fine amount <strong><?= e(money($penalty['fine_amount'])) ?></strong></p>
    <?php if ($penalty['status'] === 'ISSUED'): ?>
        <p>Verify that the full amount was received before recording the receipt.</p>
        <form action="<?= e(page_url('penalties', ['action' => 'payment', 'penalty_id' => $penaltyId])) ?>" method="post" class="stack-form">
            <?php csrf_field() ?>
            <label for="payment_receipt">Receipt reference</label>
            <input id="payment_receipt" name="payment_receipt" value="<?= e(input('payment_receipt')) ?>" maxlength="100" required>
            <div><button type="submit" class="button">Record payment</button></div>
        </form>
    <?php elseif ($error === ''): ?>
        <p>Only an unpaid, issued penalty can receive a payment.</p>
    <?php endif ?>
</section>
