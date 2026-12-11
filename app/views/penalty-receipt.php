<?php
$receiptUrl = page_url('penalties', ['reference' => $receipt['qr_reference']]);
page_heading('Penalty receipt', $receipt['qr_reference'], page_url('penalties'), 'Back to penalties');
?>
<?php require __DIR__ . '/notice.php' ?>
<section class="panel panel-padding penalty-receipt" aria-label="Receipt details">
    <div>
        <h2><?= e(label($receipt['violation_type'])) ?> <?= badge($receipt['status']) ?></h2>
        <p><?= e($receipt['description']) ?></p>
        <dl class="receipt-facts">
            <div><dt>Student</dt><dd><?= e($receipt['full_name'] . ' (' . $receipt['university_id'] . ')') ?></dd></div>
            <div><dt>Incident date</dt><dd><?= e(date_label($receipt['occurred_at'])) ?></dd></div>
            <div><dt>Fine</dt><dd><?= e(money($receipt['fine_amount'])) ?></dd></div>
            <div><dt>Demerit points</dt><dd><?= e($receipt['demerit_points']) ?></dd></div>
            <div><dt>Due date</dt><dd><?= e(date_label($receipt['due_date'], 'd M Y')) ?></dd></div>
            <?php if ($receipt['payment_receipt'] !== null): ?>
                <div><dt>Payment reference</dt><dd><?= e($receipt['payment_receipt']) ?></dd></div>
                <div><dt>Payment recorded</dt><dd><?= e(money($receipt['paid_amount'])) ?> · <?= e(date_label($receipt['paid_at'])) ?></dd></div>
            <?php endif ?>
            <?php if ($receipt['status'] === 'VOID'): ?>
                <div><dt>Voided</dt><dd><?= e(date_label($receipt['voided_at'])) ?></dd></div>
                <div><dt>Void reason</dt><dd><?= e($receipt['void_reason']) ?></dd></div>
            <?php endif ?>
        </dl>
        <?php if ($staff && $receipt['status'] !== 'VOID'): ?>
            <div class="button-group">
                <?php if ($receipt['status'] === 'ISSUED'): ?>
                    <a class="button" href="<?= e(page_url('penalties', ['action' => 'payment', 'penalty_id' => $receipt['penalty_id']])) ?>">Record payment</a>
                <?php endif ?>
                <a class="button button-secondary" href="<?= e(page_url('penalties', ['action' => 'void', 'penalty_id' => $receipt['penalty_id']])) ?>">Void penalty</a>
            </div>
        <?php endif ?>
    </div>
    <div class="receipt-qr">
        <canvas id="receipt-qr" hidden role="img" aria-label="QR code for this penalty receipt"></canvas>
        <a id="receipt-link" class="text-link" href="<?= e($receiptUrl) ?>">Receipt link</a>
    </div>
</section>
<script type="module" src="assets/penalty-receipt.js"></script>
