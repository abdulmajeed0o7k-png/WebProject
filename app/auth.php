<?php
declare(strict_types=1);

const ROLES = [
    'STUDENT' => 'Student',
    'FACULTY_STAFF' => 'Faculty Staff',
    'TECHNICAL_STAFF' => 'Lab Technical Staff',
    'LAB_ADMIN' => 'Lab Administrator',
    'SYSTEM_ADMIN' => 'System Administrator',
];

const BOOKERS = ['STUDENT', 'FACULTY_STAFF'];
const PENALTY_STAFF = ['TECHNICAL_STAFF', 'SYSTEM_ADMIN'];

function start_portal_session(): void
{
    session_name('MYFKLAB');
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    $cookiePath = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/') . '/';
    session_set_cookie_params([
        'path' => $cookiePath,
        'httponly' => true,
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'samesite' => 'Lax',
    ]);
    session_start();
}

function signed_in_user(): ?array
{
    $auth = $_SESSION['auth'] ?? null;
    if (!$auth) {
        return null;
    }
    $now = time();
    if ($now - $auth['seen'] >= 1800 || $now - $auth['issued'] >= 28800) {
        reset_session('Your session expired. Please sign in again.');
        return null;
    }
    $user = query('SELECT user_id, university_id, full_name, email, role, phone, programme,
        emergency_contact, auth_version FROM users
        WHERE user_id = ? AND account_status = ? AND approved_at IS NOT NULL', [$auth['id'], 'ACTIVE'])->fetch();

    if (!$user || (int) $user['auth_version'] !== $auth['version']) {
        reset_session('Your account access changed. Please sign in again.');
        return null;
    }
    $_SESSION['auth']['seen'] = $now;
    return $user;
}

function reset_session(string $notice): void
{
    $_SESSION = [];
    session_regenerate_id(true);
    set_flash($notice);
}

function require_role(array $user, array $allowed): void
{
    if (!in_array($user['role'], $allowed, true)) {
        throw new HttpError('Your account does not have access to this page.', 403);
    }
}

function login(): void
{
    $identifier = input('identifier');
    $password = password_input('password');
    if ($identifier === '' || strlen($identifier) > 100 || !mb_check_encoding($identifier, 'UTF-8')
        || $password === '' || strlen($password) > 72 || str_contains($password, "\0")) {
        throw new FormError('Enter a valid university ID or email and your password.');
    }

    $bucket = intdiv(time(), 600);
    $source = $_SERVER['REMOTE_ADDR'] ?? 'local';
    $ip = hash('sha256', $source);
    $identity = hash('sha256', $source . '|' . mb_strtolower($identifier));
    $throttled = transaction(function () use ($bucket, $ip, $identity): bool {
        query('INSERT INTO login_throttles (subject_hash, time_bucket) VALUES (?, ?), (?, ?)
            ON DUPLICATE KEY UPDATE attempts = LEAST(attempts + 1, 65535)', [$ip, $bucket, $identity, $bucket]);
        $counts = query('SELECT subject_hash, attempts FROM login_throttles WHERE time_bucket = ?
            AND subject_hash IN (?, ?)', [$bucket, $ip, $identity])->fetchAll(PDO::FETCH_KEY_PAIR);
        return $counts[$ip] > 45 || $counts[$identity] > 8;
    });
    if (random_int(1, 64) === 1) {
        query('DELETE FROM login_throttles WHERE time_bucket < ?', [$bucket - 1]);
    }
    if ($throttled) {
        http_response_code(429);
        header('Retry-After: ' . (600 - (time() % 600)));
        throw new FormError('Too many sign-in attempts. Try again in a few minutes.');
    }

    $sql = str_contains($identifier, '@')
        ? 'SELECT user_id, password_hash, account_status, approved_at, auth_version FROM users WHERE email = ?'
        : 'SELECT user_id, password_hash, account_status, approved_at, auth_version FROM users WHERE university_id = ?';
    $candidate = query($sql, [$identifier])->fetch();
    $dummyHash = '$2y$10$OZYZB0wWk9rR3P9EcQgaGuE0cRWMJOf5ggnbR2ew.i1cCDtxtykvm';
    if (!password_verify($password, $candidate['password_hash'] ?? $dummyHash) || !$candidate) {
        throw new FormError('The university ID, email or password is incorrect.');
    }
    if ($candidate['account_status'] !== 'ACTIVE' || $candidate['approved_at'] === null) {
        $message = match ($candidate['account_status']) {
            'PENDING' => 'Your registration is awaiting System Administrator approval.',
            'REJECTED' => 'Your registration was rejected. Contact the System Administrator for help.',
            default => 'Your account is inactive. Contact the System Administrator for help.',
        };
        throw new FormError($message);
    }

    $id = (int) $candidate['user_id'];
    if (password_needs_rehash($candidate['password_hash'], PASSWORD_DEFAULT)) {
        query('UPDATE users SET password_hash = ? WHERE user_id = ? AND password_hash = ?',
            [password_hash($password, PASSWORD_DEFAULT), $id, $candidate['password_hash']]);
    }
    query('DELETE FROM login_throttles WHERE subject_hash = ? AND time_bucket = ?', [$identity, $bucket]);
    $destination = $_SESSION['qr_destination'] ?? null;
    $_SESSION = [];
    session_regenerate_id(true);
    $_SESSION['auth'] = ['id' => $id, 'version' => (int) $candidate['auth_version'], 'seen' => time(), 'issued' => time()];
    if ($destination) {
        $params = ['reference' => $destination['reference']];
        if ($destination['page'] === 'penalty-pdf' && isset($destination['download'])) {
            $params['download'] = '1';
        }
        redirect($destination['page'], $params);
    }
    redirect('dashboard');
}

function logout(): never
{
    $_SESSION = [];
    $cookie = session_get_cookie_params();
    unset($cookie['lifetime']);
    setcookie(session_name(), '', ['expires' => time() - 3600] + $cookie);
    session_destroy();
    redirect('login', ['signed_out' => 1]);
}
