<?php
declare(strict_types=1);

// Module 1 passwords: change it in My profile, or reset it when it is forgotten.
// The portal has no email server, so a System Administrator checks who the person is and gives them a one-time link.
// Requests and links are kept in the audit log. Only the hash of a link is stored, never the link itself.
const RESET_LINK_MINUTES = 60;

// Stops someone from sending these forms again and again. Uses the same table as sign-in.
function limit_password_attempts(string $name, int $limit): void
{
    $bucket = intdiv(time(), 600);
    $subject = hash('sha256', 'password|' . $name . '|' . ($_SERVER['REMOTE_ADDR'] ?? 'local'));
    query('INSERT INTO login_throttles (subject_hash, time_bucket) VALUES (?, ?)
        ON DUPLICATE KEY UPDATE attempts = LEAST(attempts + 1, 65535)', [$subject, $bucket]);
    $attempts = (int) query('SELECT attempts FROM login_throttles WHERE subject_hash = ? AND time_bucket = ?', [$subject, $bucket])->fetchColumn();
    if ($attempts > $limit) {
        http_response_code(429);
        throw new FormError('Too many attempts. Try again in a few minutes.');
    }
}

// Forgot password: tells the System Administrator. The answer is the same for every ID, so it does not reveal who has an account.
function request_password_reset(): void
{
    $identifier = input('identifier');
    if ($identifier === '' || strlen($identifier) > 100 || !mb_check_encoding($identifier, 'UTF-8')) {
        throw new FormError('Enter your university ID or email.');
    }
    limit_password_attempts('forgot', 5);
    $column = str_contains($identifier, '@') ? 'email' : 'university_id';
    $id = (int) query("SELECT user_id FROM users WHERE $column = ? AND account_status = 'ACTIVE'", [$identifier])->fetchColumn();
    if ($id && !in_array($id, password_requests(), true)) {
        audit(null, 'users', $id, 'PASSWORD_RESET_REQUEST', 'Asked for a password reset from the sign-in page.');
    }
    set_flash('If this account exists, the System Administrator can now see your request. Contact them to confirm who you are, and they will give you a reset link.');
    redirect('login');
}

// Accounts whose latest password event is a request that nobody has answered yet.
function password_requests(): array
{
    return array_map('intval', query("SELECT a.record_id FROM audit_logs a JOIN users u ON u.user_id = a.record_id
        WHERE a.table_name = 'users' AND a.action = 'PASSWORD_RESET_REQUEST' AND u.account_status = 'ACTIVE'
        AND NOT EXISTS (SELECT 1 FROM audit_logs later WHERE later.table_name = 'users' AND later.record_id = a.record_id
            AND later.audit_id > a.audit_id AND later.action IN ('PASSWORD_RESET_REQUEST','PASSWORD_RESET_LINK','PASSWORD_RESET_REJECTED','PASSWORD_CHANGED'))
        ORDER BY a.audit_id")->fetchAll(PDO::FETCH_COLUMN));
}

// The administrator creates the link. It is shown once, and a new link replaces the older one.
function create_reset_link(array $actor, int $id): void
{
    if ($id === (int) $actor['user_id']) {
        throw new FormError('Change your own password in My profile.');
    }
    $token = bin2hex(random_bytes(32));
    transaction(function () use ($actor, $id, $token): void {
        locked_user($actor);
        $status = query('SELECT account_status FROM users WHERE user_id = ? FOR UPDATE', [$id])->fetchColumn();
        if ($status !== 'ACTIVE') {
            throw new FormError('Only an active account can get a password reset link.');
        }
        audit((int) $actor['user_id'], 'users', $id, 'PASSWORD_RESET_LINK', hash('sha256', $token));
    });
    $scheme = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http';
    $folder = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
    $_SESSION['reset_link'] = ['id' => $id, 'url' => $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $folder . '/'
        . page_url('reset-password', ['id' => $id, 'token' => $token])];
    redirect('accounts', ['id' => $id]);
}

// The administrator refuses a request. The password stays the same, and an unused link stops working.
function reject_password_request(array $actor, int $id): void
{
    transaction(function () use ($actor, $id): void {
        locked_user($actor);
        query('SELECT user_id FROM users WHERE user_id = ? FOR UPDATE', [$id])->fetch();
        if (!in_array($id, password_requests(), true)) {
            throw new FormError('This password request was already answered.');
        }
        audit((int) $actor['user_id'], 'users', $id, 'PASSWORD_RESET_REJECTED', 'Rejected the password reset request.');
    });
    set_flash('Password reset request rejected. The password was not changed.');
    redirect('accounts', ['id' => $id]);
}

// A link works for one hour, once, and only while it is the newest password event of an active account.
function reset_link_valid(int $id, string $token): bool
{
    $latest = query("SELECT a.action, a.description, a.created_at >= NOW() - INTERVAL " . RESET_LINK_MINUTES . " MINUTE AS fresh
        FROM audit_logs a JOIN users u ON u.user_id = a.record_id
        WHERE a.table_name = 'users' AND a.record_id = ? AND a.action IN ('PASSWORD_RESET_LINK','PASSWORD_RESET_REJECTED','PASSWORD_CHANGED')
        AND u.account_status = 'ACTIVE' ORDER BY a.audit_id DESC LIMIT 1", [$id])->fetch();
    return $latest && $latest['action'] === 'PASSWORD_RESET_LINK' && (int) $latest['fresh'] === 1
        && hash_equals($latest['description'], hash('sha256', $token));
}

function reset_password(): void
{
    $id = (int) input('id', $_GET);
    $token = input('token', $_GET);
    limit_password_attempts('reset', 15);
    transaction(function () use ($id, $token): void {
        query('SELECT user_id FROM users WHERE user_id = ? FOR UPDATE', [$id])->fetch();
        if (!reset_link_valid($id, $token)) {
            throw new FormError('This reset link is no longer valid. Ask for a new one.');
        }
        $hash = account_password_hash(password_input('password'), password_input('confirm_password'));
        // The new auth_version signs the account out everywhere else.
        query('UPDATE users SET password_hash = ?, auth_version = auth_version + 1 WHERE user_id = ?', [$hash, $id]);
        audit(null, 'users', $id, 'PASSWORD_CHANGED', 'Password changed with a reset link.');
    });
    reset_session('Your password was changed. Sign in with the new password.');
    redirect('login');
}

function change_password(array $user): void
{
    $id = (int) $user['user_id'];
    limit_password_attempts('change|' . $id, 8);
    transaction(function () use ($id): void {
        $current = query('SELECT password_hash FROM users WHERE user_id = ? FOR UPDATE', [$id])->fetchColumn();
        if (!password_verify(password_input('current_password'), $current)) {
            throw new FormError('Your current password is incorrect.');
        }
        $hash = account_password_hash(password_input('password'), password_input('confirm_password'));
        if (password_verify(password_input('password'), $current)) {
            throw new FormError('Choose a password that is different from the current one.');
        }
        query('UPDATE users SET password_hash = ?, auth_version = auth_version + 1 WHERE user_id = ?', [$hash, $id]);
        audit($id, 'users', $id, 'PASSWORD_CHANGED', 'Password changed in My profile.');
    });
    // Keep this session. Every other session of the account is signed out.
    session_regenerate_id(true);
    $_SESSION['auth']['version'] = (int) query('SELECT auth_version FROM users WHERE user_id = ?', [$id])->fetchColumn();
    set_flash('Your password was changed.');
    redirect('profile');
}
