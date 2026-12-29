<?php
declare(strict_types=1);

function account_fields(?array $source = null): array
{
    $universityId = strtoupper(field('university_id', 'University ID', 20, true, $source));
    if (!preg_match('/^[A-Z0-9][A-Z0-9-]{2,19}$/D', $universityId)) {
        throw new FormError('Enter a university ID of 3 to 20 letters, numbers or hyphens.');
    }
    $email = strtolower(field('email', 'Email', 100, true, $source));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new FormError('Enter a valid email address.');
    }
    return [$universityId, field('full_name', 'Full name', 100, true, $source), $email];
}

function account_password_hash(string $password, string $confirmation): string
{
    if (strlen($password) < 8 || strlen($password) > 72 || str_contains($password, "\0")) {
        throw new FormError('Choose a password of at least 8 characters and at most 72 bytes.');
    }
    if (!hash_equals($password, $confirmation)) {
        throw new FormError('The two passwords must match.');
    }
    return password_hash($password, PASSWORD_DEFAULT);
}

// Checks the optional details used by My profile and User accounts.
function profile_fields(): array
{
    $phone = field('phone', 'Phone number', 20, false);
    if ($phone !== null && !preg_match('/^[+0-9().\s-]+$/D', $phone)) {
        throw new FormError('Enter a phone number using digits and valid phone punctuation.');
    }
    return [$phone, field('programme', 'Academic programme', 100, false),
        field('emergency_contact', 'Emergency contact', 150, false)];
}

function create_account(?array $actor): void
{
    $details = account_fields();
    $hash = account_password_hash(password_input('password'), password_input('confirm_password'));
    $role = $actor ? choice('role', array_keys(ROLES)) : 'STUDENT';
    $status = $actor ? 'ACTIVE' : 'PENDING';
    $profile = $actor ? profile_fields() : [null, null, null];
    try {
        transaction(function () use ($actor, $details, $hash, $role, $status, $profile): void {
            query('INSERT INTO users (university_id, full_name, email, password_hash, role, account_status, approved_at, phone, programme, emergency_contact)
                VALUES (?,?,?,?,?,?,?,?,?,?)', [...$details, $hash, $role, $status, $actor ? date('Y-m-d H:i:s') : null, ...$profile]);
            $id = (int) db()->lastInsertId();
            audit($actor ? (int) $actor['user_id'] : $id, 'users', $id, 'CREATE_ACCOUNT',
                $actor ? 'Administrator created an active account.' : 'Student submitted a registration.');
        });
    } catch (PDOException $error) {
        if (is_duplicate($error)) {
            throw new FormError('This university ID or email already has an account.');
        }
        throw $error;
    }
    set_flash($actor ? 'The new account is active.' : 'Registration submitted. You can sign in after a System Administrator approves it.');
    redirect($actor ? 'accounts' : 'login');
}

function update_profile(array $user): void
{
    query('UPDATE users SET phone = ?, programme = ?, emergency_contact = ? WHERE user_id = ?',
        [...profile_fields(), $user['user_id']]);
    set_flash('Your profile has been updated.');
    redirect('profile');
}

function update_account(array $actor, int $id): void
{
    if ($id === (int) $actor['user_id']) {
        throw new FormError('Another System Administrator must change your account access.');
    }
    $details = account_fields();
    $role = choice('role', array_keys(ROLES));
    $status = choice('account_status', ['PENDING', 'ACTIVE', 'REJECTED', 'DEACTIVATED']);
    $profile = profile_fields();
    try {
        transaction(function () use ($actor, $id, $details, $role, $status, $profile): void {
            $admins = query("SELECT user_id FROM users WHERE role = 'SYSTEM_ADMIN' AND account_status = 'ACTIVE'
                ORDER BY user_id FOR UPDATE")->fetchAll(PDO::FETCH_COLUMN);
            if (!in_array((int) $actor['user_id'], array_map('intval', $admins), true)) {
                throw new HttpError('Your System Administrator access changed. Sign in again to continue.', 403);
            }
            $account = query('SELECT role, account_status, approved_at, phone, programme, emergency_contact
                FROM users WHERE user_id = ? FOR UPDATE', [$id])->fetch();
            if (!$account) {
                throw new HttpError('This account could not be found.', 404);
            }
            $accessChanged = $role !== $account['role'] || $status !== $account['account_status'];
            $approvedAt = $status === 'ACTIVE' && $account['account_status'] !== 'ACTIVE'
                ? date('Y-m-d H:i:s') : $account['approved_at'];
            query('UPDATE users SET university_id = ?, full_name = ?, email = ?, role = ?,
                account_status = ?, approved_at = ?, phone = ?, programme = ?, emergency_contact = ?,
                auth_version = auth_version + ? WHERE user_id = ?',
                [...$details, $role, $status, $approvedAt, ...$profile, (int) $accessChanged, $id]);
            // Note that profile details changed, but never log the personal values.
            $profileChanged = $profile !== [$account['phone'], $account['programme'], $account['emergency_contact']];
            audit((int) $actor['user_id'], 'users', $id, 'UPDATE_ACCOUNT',
                sprintf('Role %s to %s. Status %s to %s.', $account['role'], $role, $account['account_status'], $status)
                . ($profileChanged ? ' Profile details changed.' : ''));
        });
    } catch (PDOException $error) {
        if (is_duplicate($error)) {
            throw new FormError('This university ID or email belongs to another account.');
        }
        throw $error;
    }
    set_flash('Account changes saved.');
    redirect('accounts');
}

// Records that tie an account to laboratory history. Any of them means the account must be deactivated, not deleted.
// The account's own registration entry in the audit log is not history of its activity, so it does not count.
function account_dependencies(int $id): array
{
    $counts = query("SELECT
        (SELECT COUNT(*) FROM lab_bookings WHERE user_id = ?) AS bookings,
        (SELECT COUNT(*) FROM borrowings WHERE student_id = ?) AS borrowings,
        (SELECT COUNT(*) FROM borrowing_clearances WHERE student_id = ? OR reviewed_by = ?) AS clearances,
        (SELECT COUNT(*) FROM violations WHERE user_id = ?) AS incidents,
        (SELECT COUNT(*) FROM penalties WHERE issued_by = ?) AS penalties,
        (SELECT COUNT(*) FROM restrictions WHERE user_id = ?) AS restrictions,
        (SELECT COUNT(*) FROM audit_logs WHERE user_id = ?
            AND NOT (table_name = 'users' AND record_id = ? AND action = 'CREATE_ACCOUNT')) AS activity",
        array_fill(0, 9, $id))->fetch();
    $labels = ['bookings' => 'lab bookings', 'borrowings' => 'borrowing records', 'clearances' => 'clearance records',
        'incidents' => 'incident records', 'penalties' => 'issued penalties', 'restrictions' => 'restrictions',
        'activity' => 'audit log entries'];
    $found = [];
    foreach ($labels as $key => $name) {
        if ((int) $counts[$key] > 0) {
            $found[] = $name . ' (' . $counts[$key] . ')';
        }
    }
    return $found;
}

function delete_account(array $actor, int $id): void
{
    if ($id === (int) $actor['user_id']) {
        throw new FormError('You cannot delete your own account.');
    }
    try {
        transaction(function () use ($actor, $id): void {
            $admins = query("SELECT user_id FROM users WHERE role = 'SYSTEM_ADMIN' AND account_status = 'ACTIVE'
                ORDER BY user_id FOR UPDATE")->fetchAll(PDO::FETCH_COLUMN);
            if (!in_array((int) $actor['user_id'], array_map('intval', $admins), true)) {
                throw new HttpError('Your System Administrator access changed. Sign in again to continue.', 403);
            }
            $account = query('SELECT university_id, full_name, role, account_status FROM users WHERE user_id = ? FOR UPDATE', [$id])->fetch();
            if (!$account) {
                throw new HttpError('This account could not be found.', 404);
            }
            $dependencies = account_dependencies($id);
            if ($dependencies) {
                throw new FormError('This account has ' . implode(', ', $dependencies) . '. Deactivate it instead.');
            }
            audit((int) $actor['user_id'], 'users', $id, 'DELETE_ACCOUNT', sprintf('Deleted account %s (%s, %s, status %s). It had no related records.',
                $account['university_id'], $account['full_name'], ROLES[$account['role']], $account['account_status']));
            // A self-registration entry names the account as its actor; keep the entry and clear only that link.
            query("UPDATE audit_logs SET user_id = NULL WHERE user_id = ? AND table_name = 'users' AND record_id = ? AND action = 'CREATE_ACCOUNT'", [$id, $id]);
            query('DELETE FROM users WHERE user_id = ?', [$id]);
        });
    } catch (PDOException $error) {
        // A related record created at the same moment: the foreign keys refuse the deletion.
        if (($error->errorInfo[1] ?? null) === 1451) {
            throw new FormError('This account now has related records. Deactivate it instead.');
        }
        throw $error;
    }
    set_flash('The account was permanently deleted. The deletion is recorded in the audit log.');
    redirect('accounts');
}
