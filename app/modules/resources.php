<?php
declare(strict_types=1);

function resource_interval(array $source, bool $optional = false): ?array
{
    $values = [input('start', $source), input('end', $source)];
    if ($optional && $values === ['', '']) {
        return null;
    }
    $dates = [];
    foreach ($values as $value) {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value);
        if (!$date || $date->format('Y-m-d\TH:i') !== $value) {
            throw new FormError('Enter both a valid start and end date and time.');
        }
        $dates[] = $date->format('Y-m-d H:i:s');
    }
    if ($dates[0] >= $dates[1] || $dates[0] < date('Y-m-d H:i:s')) {
        throw new FormError('Choose a future start time and an end time after it.');
    }
    return $dates;
}

function active_labs(): array
{
    return query("SELECT lab_id, lab_name FROM labs WHERE status = 'ACTIVE' ORDER BY lab_name")->fetchAll();
}

// Laboratories that can be used now. A laboratory set to Inactive has an inactive room.
function open_lab_count(): int
{
    return (int) query("SELECT COUNT(*) FROM labs l WHERE l.status = 'ACTIVE' AND NOT EXISTS (SELECT 1 FROM lab_spaces s
        WHERE s.lab_id = l.lab_id AND s.space_type = 'ROOM' AND s.status = 'ACTIVE' AND " . SPACE_INACTIVE . ')')->fetchColumn();
}

function locked_user(array $user): void
{
    $row = query('SELECT role, account_status, auth_version FROM users WHERE user_id = ? FOR UPDATE', [$user['user_id']])->fetch();
    if (!$row || $row['role'] !== $user['role'] || $row['account_status'] !== 'ACTIVE'
        || (int) $row['auth_version'] !== (int) $user['auth_version']) {
        throw new HttpError('Your account access changed. Sign in again to continue.', 403);
    }
}

function has_restriction(int $userId, string $action, array $interval): bool
{
    $types = $action === 'booking' ? ['ALL_LAB', 'BORROWING_AND_BOOKING'] : ['ALL_LAB', 'BORROWING_AND_BOOKING', 'BORROWING'];
    $values = implode(', ', array_fill(0, count($types), '?'));
    return (bool) query("SELECT 1 FROM restrictions WHERE user_id = ? AND status = 'ACTIVE'
        AND restriction_type IN ($values) AND start_date < ?
        AND (end_date IS NULL OR end_date >= ?) LIMIT 1",
        [$userId, ...$types, $interval[1], substr($interval[0], 0, 10)])->fetchColumn();
}

function resource_reference(string $prefix): string
{
    return $prefix . '-' . strtoupper(bin2hex(random_bytes(8)));
}
