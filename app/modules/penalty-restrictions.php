<?php
declare(strict_types=1);

function valid_penalty_date(string $value): bool
{
    $date = preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/', $value)
        ? DateTimeImmutable::createFromFormat('!Y-m-d', $value) : false;
    return $date && $date->format('Y-m-d') === $value;
}

function penalty_calendar(): array
{
    $config = require dirname(__DIR__) . '/config.php';
    return $config['penalties'] ?? [];
}

function penalty_semester_end(string $today, int $count, array $calendar): array
{
    $semesters = $calendar['semester_dates'] ?? [];
    if (!$semesters) {
        $date = new DateTimeImmutable($today);
        $firstMonth = (int) $date->format('n') <= 6 ? 1 : 7;
        $start = $date->setDate((int) $date->format('Y'), $firstMonth, 1);
        return [$start->modify('+' . ($count * 6) . ' months')->modify('-1 day')->format('Y-m-d'), true];
    }

    $ends = [];
    foreach ($semesters as [$start, $end]) {
        if (!valid_penalty_date($start) || !valid_penalty_date($end) || $end < $start || isset($ends[$start])) {
            throw new FormError('The penalty calendar has an invalid semester date range.');
        }
        $ends[$start] = $end;
    }
    ksort($ends);
    $previousEnd = '';
    $eligibleEnds = [];
    foreach ($ends as $start => $end) {
        if ($start <= $previousEnd) {
            throw new FormError('The penalty calendar has overlapping semesters.');
        }
        $previousEnd = $end;
        if ($end >= $today) {
            $eligibleEnds[] = $end;
        }
    }
    if (count($eligibleEnds) < $count) {
        throw new FormError('Add more approved semester dates to the penalty calendar before continuing.');
    }
    return [$eligibleEnds[$count - 1], false];
}

function lock_penalty_student(int $userId): string
{
    return query('SELECT university_id FROM users WHERE user_id = ? FOR UPDATE', [$userId])->fetchColumn();
}

function recalculate_penalty_restriction(int $userId, string $universityId, int $actorId, bool $issuing): void
{
    $points = (int) query("SELECT COALESCE(SUM(p.demerit_points), 0) FROM penalties p JOIN violations v USING (violation_id)
        WHERE v.user_id = ? AND p.status IN ('ISSUED', 'PAID')", [$userId])->fetchColumn();
    $type = match (true) {
        $points === 0 => null,
        $points < 20 => 'WARNING',
        $points < 50 => 'BORROWING',
        $points < 80 => 'BORROWING_AND_BOOKING',
        $points === 80 => 'FACULTY_REVIEW',
        default => 'ALL_LAB',
    };
    $today = date('Y-m-d');
    $calendar = penalty_calendar();
    $end = $type === 'ALL_LAB' ? ($calendar['study_end_dates'][$universityId] ?? null) : null;
    if ($end !== null && !valid_penalty_date($end)) {
        throw new FormError('The configured study end date for this student is invalid.');
    }
    if ($end !== null && $end < $today) {
        $type = null;
    }

    // Audit entries identify Module 4 restrictions. The exact legacy demo warning also predates that audit entry.
    $last = query("SELECT r.* FROM restrictions r WHERE r.user_id = ? AND (EXISTS (
        SELECT 1 FROM audit_logs a WHERE a.table_name = 'restrictions' AND a.record_id = r.restriction_id
        AND a.action = 'APPLY_DEMERIT_RESTRICTION') OR (
        r.restriction_type = 'WARNING' AND r.reason = '15 recorded demerit points. Booking and borrowing remain available.'
        AND EXISTS (SELECT 1 FROM penalties p JOIN violations v USING (violation_id)
            WHERE p.qr_reference = 'PEN-DEMO-1401' AND v.user_id = r.user_id)))
        ORDER BY r.restriction_id DESC LIMIT 1", [$userId])->fetch();
    $expired = $last && $last['end_date'] !== null && $last['end_date'] < $today;
    $active = $last && $last['status'] === 'ACTIVE' && !$expired;
    if ($active && $last['restriction_type'] === $type && ($type !== 'ALL_LAB' || $last['end_date'] === $end)) {
        return;
    }
    if ($last && $last['status'] === 'ACTIVE') {
        query('UPDATE restrictions SET status = ? WHERE restriction_id = ?',
            [$expired ? 'EXPIRED' : 'LIFTED', $last['restriction_id']]);
    }
    if ($type === null || (!$issuing && $expired && $last['status'] !== 'LIFTED')) {
        return;
    }

    $reason = match ($type) {
        'WARNING' => 'Demerit warning. Booking and borrowing remain available.',
        'BORROWING' => 'Equipment borrowing is blocked for one semester.',
        'BORROWING_AND_BOOKING' => 'Equipment borrowing and room booking are blocked for two semesters.',
        'FACULTY_REVIEW' => 'Pending faculty confirmation at 80 demerit points.',
        'ALL_LAB' => 'All lab privileges are restricted for the rest of the study period.',
    };
    if (in_array($type, ['BORROWING', 'BORROWING_AND_BOOKING'], true)) {
        [$end, $demo] = penalty_semester_end($today, $type === 'BORROWING' ? 1 : 2, $calendar);
        if ($demo) {
            $reason .= ' Demo semester dates.';
        }
    }
    query('INSERT INTO restrictions (user_id, restriction_type, start_date, end_date, reason) VALUES (?, ?, ?, ?, ?)',
        [$userId, $type, $today, $end, $reason]);
    audit($actorId, 'restrictions', (int) db()->lastInsertId(), 'APPLY_DEMERIT_RESTRICTION', $reason);
}
