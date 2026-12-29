<?php
require_once __DIR__ . '/module1_ui.php';
$action = input('action', $_GET);
$creating = $action === 'new';
$accountId = (int) input('id', $_GET);
$account = $accountId ? query('SELECT user_id, university_id, full_name, email, role, account_status, phone, programme, emergency_contact, created_at
    FROM users WHERE user_id = ?', [$accountId])->fetch() : null;
if ($accountId && !$account) {
    throw new HttpError('This account could not be found.', 404);
}
$statuses = ['PENDING', 'ACTIVE', 'REJECTED', 'DEACTIVATED'];
$formOpen = $creating || $account;
module1_heading('User accounts', 'Review student registrations and manage access for all portal roles.',
    page_url('accounts', $formOpen ? [] : ['action' => 'new']), $formOpen ? 'All accounts' : 'Create account', !$formOpen);
module1_alerts($error, $message);
?>
<?php if ($formOpen): ?>
    <?php
    $textField = function (string $key, string $name, int $limit, bool $required = true, string $type = 'text') use ($account): void {
        $value = is_array($_POST[$key] ?? null) ? '' : ($_POST[$key] ?? $account[$key] ?? ''); ?>
        <label class="form-label" for="<?= e($key) ?>"><?= e($name) ?></label>
        <input class="form-control" type="<?= e($type) ?>" id="<?= e($key) ?>" name="<?= e($key) ?>" value="<?= e($value) ?>"
            maxlength="<?= e($limit) ?>"<?= $required ? ' required' : '' ?>>
    <?php };
    ?>
    <div class="row"><div class="col-xl-9">
    <section class="card"><div class="card-body p-md-4">
        <h2 class="card-title mb-3"><?= $creating ? 'Create an active account' : 'Review account' ?></h2>
        <?php if ($account && (int) $account['user_id'] === (int) $user['user_id']): ?>
            <p class="card-text">Another System Administrator can make changes to your account access.</p>
        <?php else: ?>
            <form action="<?= e(page_url('accounts', $creating ? ['action' => 'new'] : ['id' => $accountId])) ?>" method="post" class="stack-form mt-0">
                <?php csrf_field() ?>
                <input type="hidden" name="action" value="<?= $creating ? 'create' : 'update' ?>">
                <div class="row g-3">
                    <div class="col-md-6"><?php $textField('university_id', 'University ID', 20) ?></div>
                    <div class="col-md-6"><?php $textField('full_name', 'Full name', 100) ?></div>
                    <div class="col-md-6"><?php $textField('email', 'Email address', 100, true, 'email') ?></div>
                    <div class="col-md-6"><label class="form-label" for="role">Role</label>
                        <select class="form-select" id="role" name="role">
                            <?php foreach (ROLES as $key => $roleLabel): ?>
                                <option value="<?= e($key) ?>" <?= ($_POST['role'] ?? $account['role'] ?? 'STUDENT') === $key ? 'selected' : '' ?>><?= e($roleLabel) ?></option>
                            <?php endforeach ?>
                        </select></div>
                    <?php if ($creating): ?>
                        <div class="col-md-6"><?php password_field('password', 'Initial password', 'new-password', 'At least 8 characters') ?></div>
                        <div class="col-md-6"><?php password_field('confirm_password', 'Confirm password', 'new-password') ?></div>
                    <?php else: ?>
                        <div class="col-md-6"><label class="form-label" for="account_status">Account status</label>
                            <select class="form-select" id="account_status" name="account_status">
                                <?php foreach ($statuses as $status): ?>
                                    <option value="<?= e($status) ?>" <?= ($_POST['account_status'] ?? $account['account_status']) === $status ? 'selected' : '' ?>>
                                        <?= e($status === 'ACTIVE' ? 'Active (approved)' : label($status)) ?>
                                    </option>
                                <?php endforeach ?>
                            </select></div>
                    <?php endif ?>
                    <div class="col-12"><h3 class="border-top pt-3 mb-0">Profile details <span class="fw-normal text-body-secondary">(optional)</span></h3></div>
                    <div class="col-md-6"><?php $textField('phone', 'Phone number', 20, false, 'tel') ?></div>
                    <div class="col-md-6"><?php $textField('programme', 'Academic programme', 100, false) ?></div>
                    <div class="col-12"><?php $textField('emergency_contact', 'Emergency contact name and number', 150, false) ?></div>
                    <div class="col-12"><button type="submit" class="btn btn-primary"><?= $creating ? 'Create account' : 'Save account' ?></button></div>
                </div>
            </form>
        <?php endif ?>
    </div></section>
    <?php if ($account && $account['account_status'] === 'ACTIVE' && (int) $account['user_id'] !== (int) $user['user_id']): ?>
        <?php
        $resetLink = ($_SESSION['reset_link']['id'] ?? 0) === $accountId ? $_SESSION['reset_link']['url'] : '';
        unset($_SESSION['reset_link']); // The link is shown only once.
        ?>
        <section class="card mt-3" id="password-reset" aria-labelledby="password-heading"><div class="card-body p-md-4">
            <h2 class="card-title mb-2" id="password-heading">Password reset</h2>
            <?php if ($resetLink !== ''): ?>
                <label class="form-label" for="reset-link">Reset link for <?= e($account['full_name']) ?></label>
                <div class="input-group"><input class="form-control font-monospace" id="reset-link" readonly value="<?= e($resetLink) ?>">
                    <button type="button" class="btn btn-primary" data-copy="reset-link">Copy link</button></div>
                <p class="form-text">Give it only to this person. It works once, for <?= e(RESET_LINK_MINUTES) ?> minutes, and is not shown again.</p>
                <?php
                $gmail = 'https://mail.google.com/mail/?' . http_build_query(['view' => 'cm', 'fs' => '1', 'to' => $account['email'], 'su' => 'MyFKLab password reset',
                    'body' => 'Hello ' . $account['full_name'] . ",\n\nOpen this link within " . RESET_LINK_MINUTES . " minutes to choose a new MyFKLab password:\n\n" . $resetLink
                        . "\n\nThe link works once. If you did not ask for it, ignore this email.\n\nMyFKLab System Administrator"], '', '&', PHP_QUERY_RFC3986);
                ?>
                <a class="btn btn-outline-primary mt-2" href="<?= e($gmail) ?>" target="_blank" rel="noopener noreferrer">Write the email in Gmail</a>
            <?php else: ?>
                <?php $asked = in_array($accountId, password_requests(), true); ?>
                <?php if ($asked): ?><div class="alert alert-warning mb-3" role="status"><?= icon('lock', 18) ?><span>This person asked for a password reset.</span></div><?php endif ?>
                <p class="card-text mb-3">Confirm who the person is first. Then create a link that lets them choose a new password. You never see their password.</p>
                <form method="post" action="<?= e(page_url('accounts', ['id' => $accountId])) ?>" class="d-flex flex-wrap gap-2">
                    <?php csrf_field() ?>
                    <button type="submit" name="action" value="reset_link" class="btn <?= $asked ? 'btn-primary' : 'btn-outline-primary' ?>"><?= $asked ? 'Approve and create reset link' : 'Create reset link' ?></button>
                    <?php if ($asked): ?><button type="submit" name="action" value="reject_reset" class="btn btn-outline-danger">Reject</button><?php endif ?>
                </form>
            <?php endif ?>
        </div></section>
    <?php endif ?>
    <?php if ($account && (int) $account['user_id'] !== (int) $user['user_id']): ?>
        <?php $dependencies = account_dependencies((int) $account['user_id']); ?>
        <section class="card border-danger-subtle mt-3" aria-labelledby="delete-account-heading"><div class="card-body p-md-4">
            <h2 class="card-title mb-2" id="delete-account-heading">Delete account</h2>
            <?php if ($dependencies): ?>
                <p class="card-text">This account cannot be deleted because it has <?= e(implode(', ', $dependencies)) ?>.
                    To remove access while keeping that history, set the account status to <strong>Deactivated</strong> and save.</p>
            <?php else: ?>
                <p class="card-text">This account has no bookings, borrowing, clearance, penalty or activity records, so it can be permanently deleted.</p>
                <button type="button" class="btn btn-outline-danger mt-3" data-dialog="delete-account">Delete account</button>
                <dialog class="form-dialog" id="delete-account" aria-labelledby="delete-account-title">
                    <div class="dialog-head modal-header"><h2 class="modal-title" id="delete-account-title">Delete this account?</h2>
                        <button type="button" class="btn-close dialog-close m-0" aria-label="Close"></button></div>
                    <div class="dialog-body modal-body">
                        <p class="text-body-secondary mb-3"><?= e($account['full_name'] . ' · ' . $account['university_id'] . ' · ' . ROLES[$account['role']]) ?></p>
                        <form method="post" action="<?= e(page_url('accounts', ['id' => $accountId])) ?>">
                            <?php csrf_field() ?><input type="hidden" name="action" value="delete">
                            <p class="mb-3">The account is removed permanently and cannot be restored. The deletion is recorded in the audit log.</p>
                            <div class="dialog-actions d-flex justify-content-end gap-2"><button type="submit" class="btn btn-danger">Delete permanently</button></div>
                        </form>
                    </div>
                </dialog>
            <?php endif ?>
        </div></section>
    <?php endif ?>
    </div></div>
<?php else: ?>
    <?php
    $status = in_array(input('status', $_GET), $statuses, true) ? input('status', $_GET) : '';
    $role = isset(ROLES[input('role', $_GET)]) ? input('role', $_GET) : '';
    $search = trim(mb_substr(input('q', $_GET), 0, 100));
    $searching = $search !== '' || $role !== '';
    $where = [];
    $params = [];
    if ($status !== '') {
        $where[] = 'account_status = ?';
        $params[] = $status;
    }
    if ($role !== '') {
        $where[] = 'role = ?';
        $params[] = $role;
    }
    if ($search !== '') {
        $where[] = '(full_name LIKE ? OR university_id LIKE ? OR email LIKE ?)';
        array_push($params, ...array_fill(0, 3, like_pattern($search)));
    }
    $accounts = query('SELECT user_id, university_id, full_name, email, role, account_status FROM users '
        . ($where ? 'WHERE ' . implode(' AND ', $where) : '') . "
        ORDER BY account_status = 'PENDING' DESC, created_at DESC, full_name", $params)->fetchAll();
    // Each tab keeps the current search.
    $tabLink = fn (string $item): string => page_url('accounts', array_filter(['status' => $item, 'q' => $search, 'role' => $role], 'strlen'));
    $tabs = [];
    foreach (['' => 'All accounts', 'PENDING' => 'Pending', 'ACTIVE' => 'Active', 'REJECTED' => 'Rejected', 'DEACTIVATED' => 'Deactivated'] as $item => $name) {
        $tabs[$tabLink($item)] = $name;
    }
    module1_tabs($tabs, $tabLink($status), 'Filter accounts');
    $waiting = password_requests();
    ?>
    <?php if ($waiting): ?>
        <div class="alert alert-warning" role="status"><?= icon('lock', 18) ?><div><strong>Password reset requests</strong>
            <ul class="mb-0 ps-3"><?php foreach (query('SELECT user_id, full_name, university_id FROM users WHERE user_id IN (' . implode(',', $waiting) . ') ORDER BY full_name')->fetchAll() as $row): ?>
                <li><a class="alert-link" href="<?= e(page_url('accounts', ['id' => $row['user_id']]) . '#password-reset') ?>"><?= e($row['full_name'] . ' (' . $row['university_id'] . ')') ?></a></li>
            <?php endforeach ?></ul></div></div>
    <?php endif ?>
    <form method="get" action="index.php" class="card card-body flex-grow-0 mb-3 d-print-none" role="search" aria-label="Search accounts">
        <input type="hidden" name="page" value="accounts">
        <?php if ($status !== ''): ?><input type="hidden" name="status" value="<?= e($status) ?>"><?php endif ?>
        <div class="row g-3 align-items-end">
            <div class="col-md-6"><label class="form-label" for="q">Name, university ID or email</label>
                <input class="form-control" type="search" id="q" name="q" maxlength="100" value="<?= e($search) ?>"></div>
            <div class="col-md-4"><label class="form-label" for="role">Role</label>
                <select class="form-select" id="role" name="role"><option value="">All roles</option>
                    <?php foreach (ROLES as $key => $roleLabel): ?><option value="<?= e($key) ?>" <?= $role === $key ? 'selected' : '' ?>><?= e($roleLabel) ?></option><?php endforeach ?></select></div>
            <div class="col-md-2"><button type="submit" class="btn btn-outline-primary w-100">Search</button></div>
        </div>
    </form>
    <?php module1_results(count($accounts), 'account', $searching, page_url('accounts', $status !== '' ? ['status' => $status] : [])) ?>
    <div class="card table-responsive table-wrap">
        <?php if (!$accounts) empty_state($searching ? 'No accounts match this search' . ($status !== '' ? ' in the ' . strtolower(label($status)) . ' tab' : '') . '. Try another keyword or role.'
            : 'No accounts match this status.'); ?>
        <?php if ($accounts): ?><table class="table table-hover align-middle">
            <thead><tr><th scope="col">Name</th><th scope="col">University ID</th><th scope="col">Role</th><th scope="col">Status</th><th scope="col">Account</th></tr></thead>
            <tbody><?php foreach ($accounts as $row): ?><tr>
                <td><strong><?= e($row['full_name']) ?></strong><small class="text-break"><?= e($row['email']) ?></small></td>
                <td><?= e($row['university_id']) ?></td><td><?= e(ROLES[$row['role']]) ?></td><td><?= badge($row['account_status']) ?></td>
                <td><a class="text-link fw-semibold" href="<?= e(page_url('accounts', ['id' => $row['user_id']])) ?>"><?= $row['account_status'] === 'PENDING' ? 'Review' : 'View' ?></a></td>
            </tr><?php endforeach ?></tbody>
        </table><?php endif ?>
    </div>
<?php endif ?>
