<?php
declare(strict_types=1);

require_once __DIR__ . '/penalty-restrictions.php';

const PENALTY_REPORT_ROLES = ['LAB_ADMIN', 'TECHNICAL_STAFF'];
const VIOLATION_DEMERIT_POINTS = [
    'LATE_RETURN' => 10,
    'POLICY_BREACH' => 15,
    'DAMAGE_LOSS' => 20,
];

function requested_incident_id(): int
{
    $id = filter_var(input('violation_id', $_GET), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($id === false) {
        throw new HttpError('This incident could not be found.', 404);
    }
    return $id;
}

function requested_penalty_id(): int
{
    $id = filter_var(input('penalty_id', $_GET), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($id === false) {
        throw new HttpError('This penalty could not be found.', 404);
    }
    return $id;
}

function record_violation(array $actor): void
{
    $universityId = strtoupper(field('university_id', 'University ID', 20));
    $type = choice('violation_type', array_keys(VIOLATION_DEMERIT_POINTS));
    $description = field('description', 'Description', 4000);

    transaction(function () use ($actor, $universityId, $type, $description): void {
        locked_user($actor);
        $studentId = query("SELECT user_id FROM users WHERE university_id = ? AND role = 'STUDENT' FOR UPDATE",
            [$universityId])->fetchColumn();
        if ($studentId === false) {
            throw new FormError('No student account was found for that university ID.');
        }

        query("INSERT INTO violations (user_id, violation_type, occurred_at, description, status)
            VALUES (?, ?, NOW(), ?, 'OPEN')", [$studentId, $type, $description]);
        audit((int) $actor['user_id'], 'violations', (int) db()->lastInsertId(), 'RECORD_INCIDENT',
            'Recorded a manual incident for ' . $universityId . '.');
    });

    set_flash('Incident recorded. It is now open in the Incident register.');
    redirect('penalties');
}

function issue_penalty(array $actor, int $violationId): void
{
    $fine = input('fine_amount');
    if (!preg_match('/\A[0-9]{1,8}(?:\.[0-9]{1,2})?\z/', $fine)) {
        throw new FormError('Enter a fine from RM 0 to RM 99,999,999.99 with up to two decimal places.');
    }
    $dueDate = input('due_date');
    if (!valid_penalty_date($dueDate)) {
        throw new FormError('Enter a valid due date.');
    }

    transaction(function () use ($actor, $violationId, $fine, $dueDate): void {
        locked_user($actor);
        $incident = query('SELECT user_id, status, violation_type FROM violations WHERE violation_id = ? FOR UPDATE', [$violationId])->fetch();
        if (!$incident) {
            throw new HttpError('This incident could not be found.', 404);
        }
        if ($incident['status'] !== 'OPEN' || query('SELECT 1 FROM penalties WHERE violation_id = ?', [$violationId])->fetchColumn()) {
            throw new FormError('This incident is no longer open for penalty issuance.');
        }

        $issuedAt = new DateTimeImmutable();
        if ($dueDate < $issuedAt->format('Y-m-d')) {
            throw new FormError('The due date must be today or later.');
        }
        $points = VIOLATION_DEMERIT_POINTS[$incident['violation_type']];
        $studentId = (int) $incident['user_id'];
        $universityId = lock_penalty_student($studentId);
        query('INSERT INTO penalties (violation_id, issued_by, issued_at, fine_amount, demerit_points, due_date, qr_reference)
            VALUES (?, ?, ?, ?, ?, ?, ?)', [$violationId, $actor['user_id'], $issuedAt->format('Y-m-d H:i:s'),
            $fine, $points, $dueDate, resource_reference('PEN')]);
        $penaltyId = (int) db()->lastInsertId();
        query("UPDATE violations SET status = 'PENALIZED' WHERE violation_id = ?", [$violationId]);
        audit((int) $actor['user_id'], 'penalties', $penaltyId, 'ISSUE_PENALTY', 'Issued for incident #' . $violationId . '.');
        recalculate_penalty_restriction($studentId, $universityId, (int) $actor['user_id'], true);
    });

    set_flash('Penalty issued. The student can now see the fine and demerit points.');
    redirect('penalties');
}

function record_payment(array $actor, int $penaltyId): void
{
    $receipt = field('payment_receipt', 'Receipt reference', 100);

    $reference = transaction(function () use ($actor, $penaltyId, $receipt): string {
        locked_user($actor);
        $penalty = query('SELECT status, qr_reference FROM penalties WHERE penalty_id = ? FOR UPDATE', [$penaltyId])->fetch();
        if (!$penalty) {
            throw new HttpError('This penalty could not be found.', 404);
        }
        if ($penalty['status'] !== 'ISSUED') {
            throw new FormError('Only an unpaid, issued penalty can receive a payment.');
        }

        try {
            query("UPDATE penalties SET payment_receipt = ?, paid_amount = fine_amount, paid_at = NOW(), status = 'PAID'
                WHERE penalty_id = ?", [$receipt, $penaltyId]);
        } catch (PDOException $error) {
            if (is_duplicate($error)) {
                throw new FormError('That receipt reference is already in use.', 0, $error);
            }
            throw $error;
        }

        audit((int) $actor['user_id'], 'penalties', $penaltyId, 'RECORD_PAYMENT', 'Recorded full payment.');
        return $penalty['qr_reference'];
    });

    set_flash('Payment recorded. The penalty is now paid.');
    redirect('penalties', ['reference' => $reference]);
}

function dismiss_incident(array $actor, int $violationId): void
{
    $reason = field('reason', 'Dismissal reason', 4000);

    transaction(function () use ($actor, $violationId, $reason): void {
        locked_user($actor);
        $status = query('SELECT status FROM violations WHERE violation_id = ? FOR UPDATE', [$violationId])->fetchColumn();
        if ($status === false) {
            throw new HttpError('This incident could not be found.', 404);
        }
        if ($status !== 'OPEN' || query('SELECT 1 FROM penalties WHERE violation_id = ?', [$violationId])->fetchColumn()) {
            throw new FormError('Only an open incident without a penalty can be dismissed.');
        }

        query("UPDATE violations SET status = 'DISMISSED' WHERE violation_id = ?", [$violationId]);
        audit((int) $actor['user_id'], 'violations', $violationId, 'DISMISS_INCIDENT', $reason);
    });

    set_flash('Incident dismissed. The record and reason remain in the Incident register.');
    redirect('penalties');
}

function void_penalty(array $actor, int $penaltyId): void
{
    $reason = field('reason', 'Void reason', 4000);

    $reference = transaction(function () use ($actor, $penaltyId, $reason): string {
        locked_user($actor);
        $penalty = query('SELECT p.status, p.qr_reference, v.user_id FROM penalties p JOIN violations v USING (violation_id)
            WHERE p.penalty_id = ? FOR UPDATE', [$penaltyId])->fetch();
        if (!$penalty) {
            throw new HttpError('This penalty could not be found.', 404);
        }
        if ($penalty['status'] === 'VOID') {
            throw new FormError('This penalty is already void.');
        }

        $studentId = (int) $penalty['user_id'];
        $universityId = lock_penalty_student($studentId);
        query("UPDATE penalties SET status = 'VOID', void_reason = ?, voided_at = NOW() WHERE penalty_id = ?", [$reason, $penaltyId]);
        audit((int) $actor['user_id'], 'penalties', $penaltyId, 'VOID_PENALTY', $reason);
        recalculate_penalty_restriction($studentId, $universityId, (int) $actor['user_id'], false);
        return $penalty['qr_reference'];
    });

    set_flash('Penalty voided. The student’s balance, points and restrictions have been updated.');
    redirect('penalties', ['reference' => $reference]);
}

function penalty_rows(array $user, string $reference = ''): array
{
    $filters = [];
    $params = [];
    if ($user['role'] === 'STUDENT') {
        $filters[] = 'v.user_id = ?';
        $params[] = $user['user_id'];
    }
    if ($reference !== '') {
        $filters[] = 'p.qr_reference = ?';
        $params[] = $reference;
    }
    $where = $filters ? 'WHERE ' . implode(' AND ', $filters) : '';
    return query("SELECT p.*, v.violation_type, v.description, v.occurred_at, u.full_name, u.university_id
        FROM penalties p JOIN violations v USING (violation_id) JOIN users u USING (user_id)
        $where ORDER BY p.issued_at DESC, p.penalty_id DESC", $params)->fetchAll();
}

function penalty_report_data(): array
{
    $currentMonth = new DateTimeImmutable('first day of this month');
    $firstMonth = $currentMonth->modify('-5 months');
    $nextMonth = $currentMonth->modify('+1 month');
    $monthRange = [$firstMonth->format('Y-m-d'), $nextMonth->format('Y-m-d')];
    $monthlyCounts = query("SELECT DATE_FORMAT(occurred_at, '%Y-%m') AS month_key, COUNT(*) FROM violations
        WHERE occurred_at >= ? AND occurred_at < ? GROUP BY month_key", $monthRange)->fetchAll(PDO::FETCH_KEY_PAIR);
    $monthlyFineTotals = query("SELECT DATE_FORMAT(issued_at, '%Y-%m') AS month_key, SUM(fine_amount) FROM penalties
        WHERE issued_at >= ? AND issued_at < ? AND status IN ('ISSUED', 'PAID')
        GROUP BY month_key", $monthRange)->fetchAll(PDO::FETCH_KEY_PAIR);
    $trend = [];
    $monthlyFines = [];
    for ($month = $firstMonth; $month < $nextMonth; $month = $month->modify('+1 month')) {
        $key = $month->format('Y-m');
        $label = $month->format('M Y');
        $trend[$label] = (int) ($monthlyCounts[$key] ?? 0);
        $monthlyFines[$label] = $monthlyFineTotals[$key] ?? 0;
    }

    $counts = query('SELECT violation_type, COUNT(*) FROM violations GROUP BY violation_type')->fetchAll(PDO::FETCH_KEY_PAIR);
    $money = query("SELECT v.violation_type, COALESCE(SUM(p.fine_amount), 0) AS fines,
        COALESCE(SUM(p.paid_amount), 0) AS collections, COALESCE(SUM(p.fine_amount - p.paid_amount), 0) AS balance
        FROM violations v LEFT JOIN penalties p ON p.violation_id = v.violation_id AND p.status IN ('ISSUED', 'PAID')
        GROUP BY v.violation_type")->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
    $byType = [];
    foreach (array_keys(VIOLATION_DEMERIT_POINTS) as $type) {
        $byType[$type] = ['count' => $counts[$type] ?? 0] + ($money[$type] ?? ['fines' => 0, 'collections' => 0, 'balance' => 0]);
    }
    return [$trend, $byType, $monthlyFines];
}

function personal_restrictions(int $id): array
{
    return query("SELECT * FROM restrictions WHERE user_id = ? AND status = 'ACTIVE'
        AND start_date <= CURDATE() AND (end_date IS NULL OR end_date >= CURDATE())
        ORDER BY start_date DESC", [$id])->fetchAll();
}

function penalty_totals(array $penalties): array
{
    $totals = ['fines' => 0, 'paid' => 0, 'balance' => 0, 'points' => 0];
    foreach ($penalties as $penalty) {
        if ($penalty['status'] !== 'VOID') {
            $totals['fines'] += $penalty['fine_amount'];
            $totals['paid'] += $penalty['paid_amount'];
            $totals['points'] += $penalty['demerit_points'];
        }
    }
    $totals['balance'] = $totals['fines'] - $totals['paid'];
    return $totals;
}
