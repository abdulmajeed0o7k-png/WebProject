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
    $staff ? 'Look up borrowing references and inspect pickup and return records.' : 'See the status, return deadline and reference for each equipment request.',
    page_url('equipment'), $staff ? 'Inventory' : 'Browse equipment');
?>
<?php require __DIR__ . '/notice.php' ?>
<?php if ($staff): ?>
    <form method="get" action="index.php" class="panel filters compact-filter">
        <input type="hidden" name="page" value="loans">
        <div><label for="reference">Borrowing reference</label><input id="reference" name="reference" value="<?= e($ref) ?>" placeholder="e.g. BR-DEMO-1101"></div><button type="submit" class="button">Find record</button>
    </form>
<?php endif ?>
<?php if ($ref): ?><p><a class="text-link" href="<?= e(page_url('loans')) ?>">All borrowing requests</a></p><?php endif ?>
<?php if (!$requests): ?><div class="panel"><?php empty_state('No matching borrowing requests.'); ?></div><?php endif ?>
<?php foreach ($requests as $id => $items): $request = $items[0]; ?>
    <section class="panel loan-card">
        <div class="loan-header">
            <div><h2><a class="text-link" href="<?= e(page_url('loans', ['reference' => $request['qr_reference']])) ?>"><?= e($request['qr_reference']) ?></a></h2>
                <p><?= e($request['purpose']) ?><?= $staff ? ' · ' . e($request['full_name']) . ' (' . e($request['university_id']) . ')' : '' ?></p></div>
            <?= badge($request['status']) ?>
        </div>
        <div class="table-wrap"><table>
            <thead><tr><th scope="col">Unit</th><th scope="col">Pickup</th><th scope="col">Return deadline</th><th scope="col">Returned</th><th scope="col">Condition</th></tr></thead>
            <tbody><?php foreach ($items as $item): ?>
                <tr><td><strong><?= e($item['model_name']) ?></strong><small><?= e($item['asset_tag']) ?></small></td>
                    <td><?= e(date_label($item['pickup_at'])) ?></td>
                    <td><?= e(date_label($item['expected_return_at'] ?: $request['requested_end_at'])) ?>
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
        <?php if (!$staff && $request['status'] === 'CONFIRMED'): ?>
            <form class="loan-footer" method="post" action="<?= e(page_url('loans')) ?>">
                <?php csrf_field() ?><input type="hidden" name="borrowing_id" value="<?= e($id) ?>">
                <button type="submit" class="button button-secondary">Cancel request</button>
            </form>
        <?php endif ?>
    </section>
<?php endforeach ?>
