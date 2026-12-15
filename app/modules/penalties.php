<?php
declare(strict_types=1);

function penalty_rows(array $user, string $reference = ''): array
{
    $filters = [];
    $params = [];
    if ($user['role'] === 'STUDENT') {
        $filters[] = "v.user_id = ? AND p.status <> 'VOID'";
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

// Module 4 administration (FR401-FR406). Penalty staff can record a manual
// laboratory-policy incident; equipment damage, loss and late returns arrive
// automatically from Module 3 as OPEN violations.
function manage_penalties(array $staff): void
{
    require_role($staff, PENALTY_STAFF);
    $action = choice('action', ['create_incident', 'issue_penalty', 'record_payment', 'dismiss_incident', 'void_penalty', 'delete_incident']);
    $message = transaction(function () use ($staff, $action): string {
        locked_user($staff);
        return match ($action) {
            'create_incident' => create_policy_incident($staff),
            'issue_penalty' => issue_penalty($staff),
            'record_payment' => record_penalty_payment($staff),
            'dismiss_incident' => dismiss_incident($staff),
            'delete_incident' => delete_incident($staff),
            default => void_penalty($staff),
        };
    });
    set_flash($message);
    redirect('penalties');
}

function create_policy_incident(array $staff): string
{
    $studentId = (int) input('user_id');
    $student = query("SELECT user_id, full_name FROM users WHERE user_id = ? AND role = 'STUDENT' AND account_status = 'ACTIVE' FOR UPDATE",
        [$studentId])->fetch();
    if (!$student) {
        throw new FormError('Select an active student for the incident.');
    }
    $occurredInput = input('occurred_at');
    $occurred = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $occurredInput);
    if (!$occurred || $occurred->format('Y-m-d\TH:i') !== $occurredInput || $occurred > new DateTimeImmutable()) {
        throw new FormError('Enter an incident time that is not in the future.');
    }
    $description = field('description', 'Incident description', 2000);
    query("INSERT INTO violations (user_id, violation_type, occurred_at, description, source_reference)
        VALUES (?, 'POLICY_BREACH', ?, ?, ?)", [$studentId, $occurred->format('Y-m-d H:i:s'), $description, resource_reference('IN')]);
    $id = (int) db()->lastInsertId();
    audit((int) $staff['user_id'], 'violations', $id, 'CREATE_INCIDENT', 'Recorded a laboratory policy-breach incident for ' . $student['full_name'] . '.');
    return 'Policy-breach incident recorded for review.';
}

function penalty_points(string $type): int
{
    return match ($type) {
        'LATE_RETURN' => 10,
        'POLICY_BREACH' => 15,
        'DAMAGE_LOSS' => 20,
        default => throw new FormError('This violation type cannot receive a penalty.'),
    };
}

function issue_penalty(array $staff): string
{
    $violationId = (int) input('id');
    $violation = query('SELECT v.*, u.full_name FROM violations v JOIN users u ON u.user_id = v.user_id
        WHERE v.violation_id = ? FOR UPDATE', [$violationId])->fetch();
    if (!$violation || $violation['status'] !== 'OPEN') {
        throw new FormError('Only an open incident can receive a penalty.');
    }
    $fine = input('fine_amount');
    if (!preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D', $fine) || (float) $fine < 0) {
        throw new FormError('Enter a valid non-negative fine amount with up to two decimal places.');
    }
    $due = input('due_date');
    $dueDate = DateTimeImmutable::createFromFormat('!Y-m-d', $due);
    if (!$dueDate || $dueDate->format('Y-m-d') !== $due || $due < date('Y-m-d')) {
        throw new FormError('The payment due date must be today or later.');
    }
    $points = penalty_points($violation['violation_type']);
    query('INSERT INTO penalties (violation_id, issued_by, fine_amount, demerit_points, due_date, qr_reference)
        VALUES (?,?,?,?,?,?)', [$violationId, $staff['user_id'], $fine, $points, $due, resource_reference('PN')]);
    $penaltyId = (int) db()->lastInsertId();
    query("UPDATE violations SET status = 'PENALIZED' WHERE violation_id = ?", [$violationId]);
    sync_demerit_restriction((int) $violation['user_id']);
    audit((int) $staff['user_id'], 'penalties', $penaltyId, 'ISSUE_PENALTY',
        'Issued ' . money($fine) . " penalty with $points demerit points for " . $violation['full_name'] . '.');
    return 'Penalty issued with ' . $points . ' demerit points and a QR receipt.';
}

function record_penalty_payment(array $staff): string
{
    $penaltyId = (int) input('id');
    $penalty = query("SELECT * FROM penalties WHERE penalty_id = ? FOR UPDATE", [$penaltyId])->fetch();
    if (!$penalty || $penalty['status'] !== 'ISSUED') {
        throw new FormError('Only an unpaid issued penalty can receive a payment record.');
    }
    $receipt = strtoupper(field('payment_receipt', 'Payment receipt reference', 100));
    try {
        query("UPDATE penalties SET status = 'PAID', payment_receipt = ?, paid_amount = fine_amount, paid_at = NOW()
            WHERE penalty_id = ? AND status = 'ISSUED'", [$receipt, $penaltyId]);
    } catch (PDOException $error) {
        if (is_duplicate($error)) {
            throw new FormError('That payment receipt reference is already recorded.');
        }
        throw $error;
    }
    audit((int) $staff['user_id'], 'penalties', $penaltyId, 'RECORD_PAYMENT',
        'Recorded verified full payment receipt ' . $receipt . '.');
    return 'Verified full payment recorded. Demerit points are unchanged.';
}

function dismiss_incident(array $staff): string
{
    $violationId = (int) input('id');
    $reason = field('reason', 'Dismissal reason', 1000);
    $violation = query('SELECT * FROM violations WHERE violation_id = ? FOR UPDATE', [$violationId])->fetch();
    if (!$violation || $violation['status'] !== 'OPEN') {
        throw new FormError('Only an unissued open incident can be dismissed.');
    }
    query("UPDATE violations SET status = 'DISMISSED' WHERE violation_id = ?", [$violationId]);
    audit((int) $staff['user_id'], 'violations', $violationId, 'DISMISS_INCIDENT', $reason);
    return 'Incident dismissed. Its historical record is retained.';
}

function incident_can_be_deleted(array $incident): bool
{
    return $incident['status'] === 'OPEN' && $incident['penalty_id'] === null
        && $incident['violation_type'] === 'POLICY_BREACH' && $incident['borrowing_item_id'] === null;
}

function delete_incident(array $staff): string
{
    require_role($staff, PENALTY_STAFF);
    $violationId = filter_var(input('id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($violationId === false) {
        throw new FormError('Select a valid incident to delete.');
    }

    $violation = query('SELECT v.status, v.violation_type, v.borrowing_item_id, v.user_id, p.penalty_id
        FROM violations v LEFT JOIN penalties p ON p.violation_id = v.violation_id
        WHERE v.violation_id = ? FOR UPDATE', [$violationId])->fetch();
    if (!$violation || !incident_can_be_deleted($violation)) {
        throw new FormError('Only a manually recorded open incident without an associated penalty can be deleted.');
    }

    query('DELETE FROM violations WHERE violation_id = ?', [$violationId]);
    audit((int) $staff['user_id'], 'violations', $violationId, 'DELETE_INCIDENT',
        sprintf('Deleted open %s incident for account %d.', $violation['violation_type'], $violation['user_id']));
    return 'Incident deleted.';
}

function void_penalty(array $staff): string
{
    $penaltyId = (int) input('id');
    $reason = field('void_reason', 'Void reason', 1000);
    $penalty = query('SELECT p.*, v.user_id FROM penalties p JOIN violations v USING (violation_id)
        WHERE p.penalty_id = ? FOR UPDATE', [$penaltyId])->fetch();
    if (!$penalty || !in_array($penalty['status'], ['ISSUED', 'PAID'], true)) {
        throw new FormError('Only an issued or paid penalty can be voided.');
    }
    query("UPDATE penalties SET status = 'VOID', void_reason = ?, voided_at = NOW() WHERE penalty_id = ?", [$reason, $penaltyId]);
    query("UPDATE violations SET status = 'OPEN' WHERE violation_id = ?", [$penalty['violation_id']]);
    sync_demerit_restriction((int) $penalty['user_id']);
    audit((int) $staff['user_id'], 'penalties', $penaltyId, 'VOID_PENALTY', $reason);
    return 'Penalty voided and the affected restriction recalculated.';
}

// The proposal defines the thresholds. One semester is represented as six
// calendar months because no institution-specific semester calendar is stored.
// Generated restrictions have an identifiable reason, so this function never
// changes a future manual restriction.
function sync_demerit_restriction(int $studentId): void
{
    $points = (int) query("SELECT COALESCE(SUM(p.demerit_points), 0) FROM penalties p
        JOIN violations v USING (violation_id) WHERE v.user_id = ? AND p.status <> 'VOID'", [$studentId])->fetchColumn();
    $rule = match (true) {
        $points === 0 => null,
        $points < 20 => ['WARNING', null, 'Warning: monitor laboratory conduct.'],
        $points < 50 => ['BORROWING', date('Y-m-d', strtotime('+6 months')), 'Hardware borrowing revoked for one semester.'],
        $points < 80 => ['BORROWING_AND_BOOKING', date('Y-m-d', strtotime('+12 months')), 'Hardware borrowing and room booking revoked for two semesters.'],
        $points === 80 => ['FACULTY_REVIEW', null, 'Subject to faculty confirmation.'],
        default => ['ALL_LAB', null, 'All laboratory equipment and facility privileges revoked for the remaining study duration.'],
    };
    $active = query("SELECT * FROM restrictions WHERE user_id = ? AND status = 'ACTIVE'
        AND reason LIKE 'Demerit point total:%' FOR UPDATE", [$studentId])->fetchAll();
    $reason = $rule ? 'Demerit point total: ' . $points . '. ' . $rule[2] : '';
    foreach ($active as $restriction) {
        if ($rule && $restriction['restriction_type'] === $rule[0]
            && $restriction['end_date'] === $rule[1] && $restriction['reason'] === $reason) {
            return;
        }
        query("UPDATE restrictions SET status = 'LIFTED' WHERE restriction_id = ?", [$restriction['restriction_id']]);
    }
    if ($rule) {
        query('INSERT INTO restrictions (user_id, restriction_type, start_date, end_date, reason) VALUES (?,?,?,?,?)',
            [$studentId, $rule[0], date('Y-m-d'), $rule[1], $reason]);
    }
}
