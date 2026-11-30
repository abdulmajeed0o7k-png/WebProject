<?php
$action = input('action', $_GET);
$creating = $action === 'new';
$accountId = (int) input('id', $_GET);
$account = $accountId ? query('SELECT user_id, university_id, full_name, email, role, account_status, created_at FROM users WHERE user_id = ?', [$accountId])->fetch() : null;
if ($accountId && !$account) {
    throw new HttpError('This account could not be found.', 404);
}
$statuses = ['PENDING', 'ACTIVE', 'REJECTED', 'DEACTIVATED'];
?>
<?php page_heading('User accounts', 'Review student registrations and manage access for all portal roles.',
    page_url('accounts', $creating || $account ? [] : ['action' => 'new']), $creating || $account ? 'All accounts' : 'Create account'); ?>
<?php require __DIR__ . '/notice.php' ?>
<?php if ($creating || $account): ?>
    <section class="panel panel-padding form-panel">
        <h2><?= $creating ? 'Create an active account' : 'Review account' ?></h2>
        <?php if ($account && (int) $account['user_id'] === (int) $user['user_id']): ?>
            <p>Another System Administrator can make changes to your account access.</p>
        <?php else: ?>
            <form action="<?= e(page_url('accounts', $creating ? ['action' => 'new'] : ['id' => $accountId])) ?>" method="post" class="stack-form">
                <?php csrf_field() ?>
                <input type="hidden" name="action" value="<?= $creating ? 'create' : 'update' ?>">
                <?php foreach (['university_id' => ['University ID', 20], 'full_name' => ['Full name', 100], 'email' => ['Email address', 100]] as $key => [$fieldLabel, $limit]): ?>
                    <label for="<?= e($key) ?>"><?= e($fieldLabel) ?></label>
                    <input type="<?= $key === 'email' ? 'email' : 'text' ?>" id="<?= e($key) ?>" name="<?= e($key) ?>"
                        value="<?= e(is_array($_POST[$key] ?? null) ? '' : ($_POST[$key] ?? $account[$key] ?? '')) ?>"
                        maxlength="<?= e($limit) ?>" required>
                <?php endforeach ?>
                <label for="role">Role</label>
                <select id="role" name="role">
                    <?php foreach (ROLES as $key => $roleLabel): ?>
                        <option value="<?= e($key) ?>" <?= ($_POST['role'] ?? $account['role'] ?? 'STUDENT') === $key ? 'selected' : '' ?>><?= e($roleLabel) ?></option>
                    <?php endforeach ?>
                </select>
                <?php if ($creating): ?>
                    <?php password_field('password', 'Initial password', 'new-password', 'At least 8 characters') ?>
                    <?php password_field('confirm_password', 'Confirm password', 'new-password') ?>
                <?php else: ?>
                    <label for="account_status">Account status</label>
                    <select id="account_status" name="account_status">
                        <?php foreach ($statuses as $status): ?>
                            <option value="<?= e($status) ?>" <?= ($_POST['account_status'] ?? $account['account_status']) === $status ? 'selected' : '' ?>>
                                <?= e($status === 'ACTIVE' ? 'Active (approved)' : label($status)) ?>
                            </option>
                        <?php endforeach ?>
                    </select>
                <?php endif ?>
                <div><button type="submit" class="button"><?= $creating ? 'Create account' : 'Save account' ?></button></div>
            </form>
        <?php endif ?>
    </section>
<?php else: ?>
    <?php
    $status = input('status', $_GET);
    $where = in_array($status, $statuses, true) ? 'WHERE account_status = ?' : '';
    $accounts = query("SELECT user_id, university_id, full_name, email, role, account_status FROM users $where
        ORDER BY account_status = 'PENDING' DESC, created_at DESC, full_name", $where ? [$status] : [])->fetchAll();
    ?>
    <div class="tabs" aria-label="Filter accounts">
        <?php foreach (['' => 'All accounts', 'PENDING' => 'Pending', 'ACTIVE' => 'Active', 'REJECTED' => 'Rejected', 'DEACTIVATED' => 'Deactivated'] as $item => $name): ?>
            <a class="<?= $status === $item ? 'tab-selected' : '' ?>" href="<?= e(page_url('accounts', $item ? ['status' => $item] : [])) ?>"><?= e($name) ?></a>
        <?php endforeach ?>
    </div>
    <div class="panel table-wrap">
        <?php if (!$accounts) empty_state('No accounts match this status.'); ?>
        <?php if ($accounts): ?><table>
            <thead><tr><th scope="col">Name</th><th scope="col">University ID</th><th scope="col">Role</th><th scope="col">Status</th><th scope="col">Account</th></tr></thead>
            <tbody><?php foreach ($accounts as $row): ?><tr>
                <td><strong><?= e($row['full_name']) ?></strong><small><?= e($row['email']) ?></small></td>
                <td><?= e($row['university_id']) ?></td><td><?= e(ROLES[$row['role']]) ?></td><td><?= badge($row['account_status']) ?></td>
                <td><a class="text-link" href="<?= e(page_url('accounts', ['id' => $row['user_id']])) ?>"><?= $row['account_status'] === 'PENDING' ? 'Review' : 'View' ?></a></td>
            </tr><?php endforeach ?></tbody>
        </table><?php endif ?>
    </div>
<?php endif ?>
