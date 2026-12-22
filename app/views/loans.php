<?php
$staff = $user['role'] === 'TECHNICAL_STAFF';
$rows = borrowing_rows($user);
$ref = input('reference', $_GET);
if ($ref !== '') {
    $rows = array_filter($rows, fn(array $row): bool => strcasecmp($row['qr_reference'], $ref) === 0);
    if (!$rows && !$staff) {
        throw new HttpError('This borrowing request could not be found.', 404);
    }
}
$requests = [];
foreach ($rows as $row) {
    $requests[$row['borrowing_id']][] = $row;
}
page_heading($staff ? 'Borrowing records' : 'My borrowing requests',
    $staff ? 'Enter a borrowing reference to record pickup or return.' : 'Open a borrowing reference to see its status, return deadline and QR code.',
    page_url('equipment'), $staff ? 'Inventory' : 'Browse equipment');
?>
<?php require __DIR__ . '/notice.php' ?>
<?php if ($staff): ?>
    <form method="get" action="index.php" class="panel filters compact-filter">
        <input type="hidden" name="page" value="loans">
        <div><label for="reference">Borrowing reference</label><input id="reference" name="reference" value="<?= e($ref) ?>" placeholder="e.g. BR-DEMO-1101" maxlength="64"></div>
        <button type="submit" class="button">Find record</button>
    </form>
<?php endif ?>
<?php if ($ref): ?><p><a class="text-link" href="<?= e(page_url('loans')) ?>">All borrowing requests</a></p><?php endif ?>
<?php if (!$requests): ?><div class="panel"><?php empty_state('No matching borrowing requests.'); ?></div><?php endif ?>
<?php foreach ($requests as $id => $items): $request = $items[0]; ?>
    <section class="panel loan-card">
        <div class="loan-header">
            <div><h2><a class="text-link ref" href="<?= e(page_url('loans', ['reference' => $request['qr_reference']])) ?>"><?= e($request['qr_reference']) ?></a></h2>
                <p><?= e($request['purpose']) ?><?= $staff ? ' · ' . e($request['full_name']) . ' (' . e($request['university_id']) . ')' : '' ?></p></div>
            <?= badge($request['status']) ?>
        </div>
        <?php if (!$staff && $ref !== '' && $request['status'] !== 'CANCELLED'): ?>
            <div class="loan-footer">
                <?php qr_code(page_url('loans', ['reference' => $request['qr_reference']]), $request['qr_reference'], 'Borrowing QR reference'); ?>
            </div>
        <?php endif ?>
        <div class="table-wrap"><table>
            <thead><tr><th scope="col">Unit</th><th scope="col">Pickup</th><th scope="col">Requested return</th><th scope="col">Return deadline</th><th scope="col">Returned</th><th scope="col">Condition</th></tr></thead>
            <tbody><?php foreach ($items as $item): ?>
                <tr><td><strong><?= e($item['model_name']) ?></strong><small class="ref"><?= e($item['asset_tag']) ?></small></td>
                    <td><?= e(date_label($item['pickup_at'])) ?></td>
                    <td><?= e(date_label($request['requested_end_at'])) ?></td>
                    <td><?= e(date_label($item['expected_return_at'])) ?>
                        <?php if ($item['expected_return_at'] && $item['expected_return_at'] !== $request['requested_end_at']): ?>
                            <small>Revised at checkout</small>
                        <?php endif ?>
                        <?php if ($item['pickup_at'] && !$item['return_condition'] && $item['expected_return_at'] < date('Y-m-d H:i:s')): ?>
                            <small><?= badge('OVERDUE') ?></small>
                        <?php endif ?>
                    </td>
                    <td><?= e(date_label($item['returned_at'])) ?></td>
                    <td><?= $item['return_condition'] ? badge($item['return_condition']) : '—' ?>
                        <?php if ($item['inspection_note']): ?><small><?= e($item['inspection_note']) ?></small><?php endif ?></td>
                </tr>
            <?php endforeach ?></tbody>
        </table></div>
        <?php if ($staff && $request['status'] === 'CONFIRMED'): ?>
            <div class="loan-footer staff-actions">
                <details>
                    <summary>Correct requested period before pickup</summary>
                    <form method="post" action="<?= e(page_url('loans')) ?>" class="stack-form inline-form">
                        <?php csrf_field() ?><input type="hidden" name="action" value="update_request">
                        <input type="hidden" name="reference" value="<?= e($request['qr_reference']) ?>">
                        <div class="form-row"><div><label for="start-<?= e($id) ?>">Requested pickup</label>
                            <input type="datetime-local" id="start-<?= e($id) ?>" name="start" required value="<?= e(date('Y-m-d\\TH:i', strtotime($request['requested_start_at']))) ?>"></div>
                            <div><label for="end-<?= e($id) ?>">Requested return</label>
                            <input type="datetime-local" id="end-<?= e($id) ?>" name="end" required value="<?= e(date('Y-m-d\\TH:i', strtotime($request['requested_end_at']))) ?>"></div></div>
                        <div><button type="submit" class="button button-secondary">Save correction</button></div>
                    </form>
                </details>
                <form method="post" action="<?= e(page_url('loans')) ?>" class="stack-form inline-form">
                    <?php csrf_field() ?><input type="hidden" name="action" value="checkout">
                    <input type="hidden" name="reference" value="<?= e($request['qr_reference']) ?>">
                    <label for="deadline-<?= e($id) ?>">Expected return date and time</label>
                    <input type="datetime-local" id="deadline-<?= e($id) ?>" name="expected_return" required value="<?= e(date('Y-m-d\\TH:i', strtotime($request['requested_end_at']))) ?>">
                    <small>Requested return: <?= e(date_label($request['requested_end_at'])) ?></small>
                    <label class="checkbox-label"><input type="checkbox" name="deadline_agreed" value="1">
                        The student has agreed in person to the revised deadline (required only if it differs from the requested return time)</label>
                    <div><button type="submit" class="button">Record equipment checkout</button></div>
                </form>
            </div>
        <?php elseif ($staff && $request['status'] === 'ACTIVE'): ?>
            <div class="loan-footer staff-actions">
                <h3>Return and inspect equipment</h3>
                <?php foreach ($items as $item): if ($item['return_condition']): continue; endif ?>
                    <form method="post" action="<?= e(page_url('loans')) ?>" class="stack-form inline-form">
                        <?php csrf_field() ?><input type="hidden" name="action" value="inspect_return">
                        <input type="hidden" name="reference" value="<?= e($request['qr_reference']) ?>">
                        <input type="hidden" name="borrowing_item_id" value="<?= e($item['borrowing_item_id']) ?>">
                        <strong><?= e($item['model_name']) ?> - <?= e($item['asset_tag']) ?></strong>
                        <div class="form-row"><div><label for="condition-<?= e($item['borrowing_item_id']) ?>">Return condition</label>
                            <select id="condition-<?= e($item['borrowing_item_id']) ?>" name="return_condition"><option value="GOOD">Good</option>
                                <option value="MINOR_DAMAGE">Minor damage</option><option value="SEVERE_DAMAGE">Severe damage</option><option value="MISSING">Missing</option></select></div>
                            <div><label for="note-<?= e($item['borrowing_item_id']) ?>">Inspection note</label>
                            <input id="note-<?= e($item['borrowing_item_id']) ?>" name="inspection_note" maxlength="1000" placeholder="Required for damaged or missing equipment"></div></div>
                        <div><button type="submit" class="button">Save inspection</button></div>
                    </form>
                <?php endforeach ?>
            </div>
        <?php endif ?>
        <?php if (!$staff && $request['status'] === 'CONFIRMED'): ?>
            <div class="loan-footer">
                <details>
                    <summary>Edit purpose</summary>
                    <form method="post" action="<?= e(page_url('loans')) ?>" class="stack-form inline-form">
                        <?php csrf_field() ?><input type="hidden" name="action" value="update_purpose">
                        <input type="hidden" name="borrowing_id" value="<?= e($id) ?>">
                        <label for="purpose-<?= e($id) ?>">Purpose</label>
                        <textarea id="purpose-<?= e($id) ?>" name="purpose" rows="2" maxlength="500" required><?= e($request['purpose']) ?></textarea>
                        <div><button type="submit" class="button button-secondary">Save purpose</button></div>
                    </form>
                </details>
            </div>
            <form class="loan-footer" method="post" action="<?= e(page_url('loans')) ?>">
                <?php csrf_field() ?><input type="hidden" name="borrowing_id" value="<?= e($id) ?>">
                <button type="submit" class="button button-secondary">Cancel request</button>
            </form>
        <?php elseif (!$staff && $request['status'] === 'CANCELLED'): ?>
            <form class="loan-footer" method="post" action="<?= e(page_url('loans')) ?>" onsubmit="return confirm('Permanently delete this cancelled request and its item records?');">
                <?php csrf_field() ?><input type="hidden" name="action" value="delete_cancelled"><input type="hidden" name="borrowing_id" value="<?= e($id) ?>">
                <button type="submit" class="button button-danger">Delete permanently</button>
            </form>
        <?php endif ?>
    </section>
<?php endforeach ?>
