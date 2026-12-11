<?php
$dismissing = $action === 'dismiss';
if ($dismissing) {
    $id = requested_incident_id();
    $record = query('SELECT v.status, v.violation_type, v.description, u.full_name, u.university_id, p.penalty_id
        FROM violations v JOIN users u USING (user_id) LEFT JOIN penalties p USING (violation_id)
        WHERE v.violation_id = ?', [$id])->fetch();
    $idField = 'violation_id';
    $title = 'Dismiss incident';
    $reasonLabel = 'Dismissal reason';
    $unavailable = 'Only an open incident without a penalty can be dismissed.';
} else {
    $id = requested_penalty_id();
    $record = query('SELECT p.status, p.fine_amount, p.qr_reference, p.payment_receipt, v.violation_type, v.description,
        u.full_name, u.university_id FROM penalties p JOIN violations v USING (violation_id) JOIN users u USING (user_id)
        WHERE p.penalty_id = ?', [$id])->fetch();
    $idField = 'penalty_id';
    $title = 'Void penalty';
    $reasonLabel = 'Void reason';
    $unavailable = 'This penalty is already void.';
}
if (!$record) {
    throw new HttpError($dismissing ? 'This incident could not be found.' : 'This penalty could not be found.', 404);
}
$canSubmit = $dismissing ? $record['status'] === 'OPEN' && $record['penalty_id'] === null : $record['status'] !== 'VOID';
page_heading($title, $record['full_name'] . ' (' . $record['university_id'] . ')',
    page_url('penalties'), 'Back to penalties');
?>
<?php require __DIR__ . '/notice.php' ?>
<section class="panel panel-padding form-panel" aria-label="<?= e($title) ?>">
    <p><strong><?= e(label($record['violation_type'])) ?></strong> <?= badge($record['status']) ?></p>
    <p><?= e($record['description']) ?></p>
    <?php if (!$dismissing): ?>
        <p>Penalty <?= e($record['qr_reference']) ?> · <?= e(money($record['fine_amount'])) ?></p>
        <?php if ($record['payment_receipt']): ?>
            <p>Payment receipt <?= e($record['payment_receipt']) ?> stays in the penalty history.</p>
        <?php endif ?>
    <?php endif ?>
    <?php if ($canSubmit): ?>
        <form action="<?= e(page_url('penalties', ['action' => $action, $idField => $id])) ?>" method="post" class="stack-form">
            <?php csrf_field() ?>
            <label for="reason"><?= e($reasonLabel) ?></label>
            <textarea id="reason" name="reason" rows="4" maxlength="4000" required><?= e(input('reason')) ?></textarea>
            <div><button type="submit" class="button"><?= e($title) ?></button></div>
        </form>
    <?php elseif ($error === ''): ?>
        <p><?= e($unavailable) ?></p>
    <?php endif ?>
</section>
