<?php
declare(strict_types=1);

const VIOLATION_TYPES = ['LATE_RETURN', 'POLICY_BREACH', 'DAMAGE_LOSS'];
const PENALTY_FILTERS = ['ISSUED', 'OVERDUE', 'PAID', 'VOID'];
const INCIDENT_FILTERS = ['OPEN', 'PENALIZED', 'DISMISSED'];
// One semester is three months, as in the proposal's example (28 Nov to 28 Feb).
const SEMESTER_MONTHS = 3;
// Highest fine in RM, to catch typing mistakes.
const MAX_FINE = 50000;
const MIN_DESCRIPTION = 10;

function penalty_rows(array $user, string $reference = '', array $search = []): array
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
    if (($search['q'] ?? '') !== '') {
        $filters[] = '(p.qr_reference LIKE ? OR p.payment_receipt LIKE ? OR u.full_name LIKE ? OR u.university_id LIKE ? OR v.description LIKE ?)';
        array_push($params, ...array_fill(0, 5, like_pattern($search['q'])));
    }
    $status = $search['status'] ?? '';
    if ($status === 'OVERDUE') {
        $filters[] = "p.status = 'ISSUED' AND p.fine_amount > 0 AND p.due_date < CURDATE()";
    } elseif ($status !== '') {
        $filters[] = 'p.status = ?';
        $params[] = $status;
    }
    if (($search['type'] ?? '') !== '') {
        $filters[] = 'v.violation_type = ?';
        $params[] = $search['type'];
    }
    $where = $filters ? 'WHERE ' . implode(' AND ', $filters) : '';
    return query("SELECT p.*, v.violation_type, v.description, v.occurred_at, u.full_name, u.university_id
        FROM penalties p JOIN violations v USING (violation_id) JOIN users u USING (user_id)
        $where ORDER BY p.issued_at DESC, p.penalty_id DESC", $params)->fetchAll();
}

function penalty_filters(array $source, array $statuses): array
{
    $filters = ['q' => trim(mb_substr(input('q', $source), 0, 100)), 'status' => input('status', $source),
        'type' => input('type', $source), 'error' => ''];
    if ($filters['status'] !== '' && !in_array($filters['status'], $statuses, true)) {
        $filters['status'] = '';
        $filters['error'] = 'Choose a status from the list.';
    }
    if ($filters['type'] !== '' && !in_array($filters['type'], VIOLATION_TYPES, true)) {
        $filters['type'] = '';
        $filters['error'] = 'Choose a violation type from the list.';
    }
    return $filters;
}

function incident_rows(array $search): array
{
    $filters = [];
    $params = [];
    if ($search['q'] !== '') {
        $filters[] = '(u.full_name LIKE ? OR u.university_id LIKE ? OR v.description LIKE ? OR v.source_reference LIKE ?)';
        array_push($params, ...array_fill(0, 4, like_pattern($search['q'])));
    }
    if ($search['status'] !== '') {
        $filters[] = 'v.status = ?';
        $params[] = $search['status'];
    }
    if ($search['type'] !== '') {
        $filters[] = 'v.violation_type = ?';
        $params[] = $search['type'];
    }
    $where = $filters ? 'WHERE ' . implode(' AND ', $filters) : '';
    return query("SELECT v.*, u.full_name, u.university_id,
        (SELECT a.description FROM audit_logs a WHERE a.table_name = 'violations' AND a.record_id = v.violation_id
            AND a.action = 'DISMISS_INCIDENT' ORDER BY a.audit_id DESC LIMIT 1) AS dismiss_reason
        FROM violations v JOIN users u USING (user_id)
        $where ORDER BY v.occurred_at DESC, v.violation_id DESC", $params)->fetchAll();
}

// One incident for its summary page, with the borrowed unit when a return inspection created it.
function incident_record(int $violationId): array|false
{
    return query('SELECT v.*, u.full_name, u.university_id, u.programme, i.return_condition, i.inspection_note, i.expected_return_at,
        i.returned_at, e.asset_tag, m.model_name, b.qr_reference AS borrowing_reference
        FROM violations v JOIN users u USING (user_id)
        LEFT JOIN borrowing_items i ON i.borrowing_item_id = v.borrowing_item_id
        LEFT JOIN borrowings b ON b.borrowing_id = i.borrowing_id
        LEFT JOIN equipment e ON e.equipment_id = i.equipment_id
        LEFT JOIN equipment_models m ON m.model_id = e.model_id
        WHERE v.violation_id = ?', [$violationId])->fetch();
}

// Every penalty issued for one incident, newest first. An incident has more than one when a penalty was voided and replaced.
function incident_penalties(int $violationId): array
{
    return query('SELECT p.*, u.full_name AS issued_by_name FROM penalties p LEFT JOIN users u ON u.user_id = p.issued_by
        WHERE p.violation_id = ? ORDER BY p.penalty_id DESC', [$violationId])->fetchAll();
}

// The steps of one incident, oldest first, from the audit log. Older records without a log entry use the dates of the penalty.
function incident_history(array $incident, array $penalties): array
{
    $names = ['CREATE_INCIDENT' => 'INCIDENT_RECORDED', 'UPDATE_INCIDENT' => 'DETAILS_EDITED', 'DISMISS_INCIDENT' => 'INCIDENT_DISMISSED',
        'ISSUE_PENALTY' => 'PENALTY_ISSUED', 'RECORD_PAYMENT' => 'PAYMENT_RECORDED', 'VOID_PENALTY' => 'PENALTY_VOIDED'];
    $events = [];
    $add = function (string $action, string $when, ?string $by, string $description) use (&$events): void {
        $events[] = ['action' => $action, 'created_at' => $when, 'full_name' => $by, 'description' => $description];
    };
    if ($incident['borrowing_item_id'] !== null) {
        $add('INCIDENT_RECORDED', $incident['occurred_at'], null, 'Created automatically from the return inspection.');
    }
    $log = fn (string $table, int $id): array => query('SELECT a.action, a.description, a.created_at, u.full_name FROM audit_logs a
        LEFT JOIN users u ON u.user_id = a.user_id WHERE a.table_name = ? AND a.record_id = ? ORDER BY a.audit_id', [$table, $id])->fetchAll();
    foreach ($log('violations', (int) $incident['violation_id']) as $event) {
        $add($names[$event['action']] ?? $event['action'], $event['created_at'], $event['full_name'], $event['description']);
    }
    foreach (array_reverse($penalties) as $penalty) {
        $logged = $log('penalties', (int) $penalty['penalty_id']);
        $known = array_column($logged, 'action');
        foreach ($logged as $event) {
            $add($names[$event['action']] ?? $event['action'], $event['created_at'], $event['full_name'],
                $event['action'] === 'VOID_PENALTY' ? $penalty['qr_reference'] . ': ' . $event['description'] : $event['description']);
        }
        if (!in_array('ISSUE_PENALTY', $known, true)) {
            $add('PENALTY_ISSUED', $penalty['issued_at'], $penalty['issued_by_name'], 'Issued ' . money($penalty['fine_amount'])
                . ' penalty with ' . $penalty['demerit_points'] . ' demerit points.');
        }
        if ($penalty['paid_at'] && !in_array('RECORD_PAYMENT', $known, true)) {
            $add('PAYMENT_RECORDED', $penalty['paid_at'], null, 'Payment ' . $penalty['payment_receipt'] . '.');
        }
        if ($penalty['voided_at'] && !in_array('VOID_PENALTY', $known, true)) {
            $add('PENALTY_VOIDED', $penalty['voided_at'], null, $penalty['qr_reference'] . ': ' . $penalty['void_reason']);
        }
    }
    usort($events, fn (array $a, array $b): int => $a['created_at'] <=> $b['created_at']);
    return $events;
}

// Overdue: the fine is unpaid after its due date. A penalty of RM 0 is never overdue.
function penalty_overdue(array $penalty): bool
{
    return $penalty['status'] === 'ISSUED' && (float) $penalty['fine_amount'] > 0 && $penalty['due_date'] < date('Y-m-d');
}

// Total points of a student. Void penalties do not count.
function demerit_total(int $studentId): int
{
    return (int) query("SELECT COALESCE(SUM(p.demerit_points), 0) FROM penalties p
        JOIN violations v USING (violation_id) WHERE v.user_id = ? AND p.status <> 'VOID'", [$studentId])->fetchColumn();
}

function enforcement_label(int $points): string
{
    $rules = demerit_rules($points);
    return $rules ? label($rules[0][0]) : 'No restriction';
}

function personal_restrictions(int $id): array
{
    return query("SELECT * FROM restrictions WHERE user_id = ? AND status = 'ACTIVE'
        AND start_date <= CURDATE() AND (end_date IS NULL OR end_date >= CURDATE())
        ORDER BY start_date DESC", [$id])->fetchAll();
}

function penalty_totals(array $penalties): array
{
    // A payment stays counted after a void; 'void_paid' shows that part separately.
    $totals = ['fines' => 0, 'paid' => 0, 'balance' => 0, 'points' => 0, 'void_paid' => 0];
    foreach ($penalties as $penalty) {
        $totals['paid'] += $penalty['paid_amount'];
        if ($penalty['status'] === 'VOID') {
            $totals['void_paid'] += $penalty['paid_amount'];
        } else {
            $totals['fines'] += $penalty['fine_amount'];
            $totals['balance'] += $penalty['fine_amount'] - $penalty['paid_amount'];
            $totals['points'] += $penalty['demerit_points'];
        }
    }
    return $totals;
}

function manage_penalties(array $staff): void
{
    require_role($staff, PENALTY_STAFF);
    $action = choice('action', ['create_incident', 'update_incident', 'issue_penalty', 'record_payment', 'dismiss_incident', 'void_penalty', 'delete_incident']);
    $message = transaction(function () use ($staff, $action): string {
        locked_user($staff);
        return match ($action) {
            'create_incident' => create_policy_incident($staff),
            'update_incident' => update_incident($staff),
            'issue_penalty' => issue_penalty($staff),
            'record_payment' => record_penalty_payment($staff),
            'dismiss_incident' => dismiss_incident($staff),
            'delete_incident' => delete_incident($staff),
            default => void_penalty($staff),
        };
    });
    set_flash($message);
    $reference = input('reference', $_GET);
    if ($action === 'issue_penalty') {
        redirect('penalties', ['reference' => (string) query("SELECT qr_reference FROM penalties WHERE violation_id = ? AND status <> 'VOID'",
            [(int) input('id')])->fetchColumn()]);
    }
    redirect('penalties', match (true) {
        !in_array($action, ['record_payment', 'void_penalty'], true) => [],
        $reference !== '' => ['reference' => $reference],
        default => ['view' => 'history'],
    });
}

function incident_description(): string
{
    $description = field('description', 'Incident description', 2000);
    if (mb_strlen($description) < MIN_DESCRIPTION || !preg_match('/\p{L}\S*\s+\S/u', $description)) {
        throw new FormError('Describe what happened in a short sentence, for example "Ate food at workstation 12".');
    }
    return $description;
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
    $description = incident_description();
    query("INSERT INTO violations (user_id, violation_type, occurred_at, description, source_reference)
        VALUES (?, 'POLICY_BREACH', ?, ?, ?)", [$studentId, $occurred->format('Y-m-d H:i:s'), $description, resource_reference('IN')]);
    $id = (int) db()->lastInsertId();
    audit((int) $staff['user_id'], 'violations', $id, 'CREATE_INCIDENT', 'Recorded a laboratory policy-breach incident for ' . $student['full_name'] . '.');
    return 'Policy-breach incident recorded for review.';
}

function update_incident(array $staff): string
{
    $violationId = (int) input('id');
    $violation = query('SELECT * FROM violations WHERE violation_id = ? FOR UPDATE', [$violationId])->fetch();
    if (!$violation || $violation['status'] !== 'OPEN') {
        throw new FormError('Only an open incident that has not been penalised can be edited.');
    }
    $description = incident_description();
    $occurred = $violation['occurred_at'];
    if ($violation['borrowing_item_id'] === null) {
        $occurredInput = input('occurred_at');
        $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $occurredInput);
        if (!$date || $date->format('Y-m-d\TH:i') !== $occurredInput || $date > new DateTimeImmutable()) {
            throw new FormError('Enter an incident time that is not in the future.');
        }
        $occurred = $date->format('Y-m-d H:i:s');
    }
    if ($description === $violation['description'] && $occurred === $violation['occurred_at']) {
        return 'No incident details changed.';
    }
    query('UPDATE violations SET description = ?, occurred_at = ? WHERE violation_id = ? AND status = \'OPEN\'',
        [$description, $occurred, $violationId]);
    audit((int) $staff['user_id'], 'violations', $violationId, 'UPDATE_INCIDENT',
        'Corrected incident details. Previous time ' . $violation['occurred_at'] . '; previous description: ' . $violation['description']);
    return 'Incident details updated. The previous details are kept in the audit log.';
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
    if ((float) $fine > MAX_FINE) {
        throw new FormError('The fine cannot be more than ' . money(MAX_FINE) . '. Check the amount for extra digits.');
    }
    $due = input('due_date');
    $dueDate = DateTimeImmutable::createFromFormat('!Y-m-d', $due);
    if (!$dueDate || $dueDate->format('Y-m-d') !== $due || $due < date('Y-m-d')) {
        throw new FormError('The payment due date must be today or later.');
    }
    $points = penalty_points($violation['violation_type']);
    // A void penalty can be replaced, but an incident has only one active penalty.
    if (query("SELECT 1 FROM penalties WHERE violation_id = ? AND status <> 'VOID' LIMIT 1", [$violationId])->fetchColumn()) {
        throw new FormError('This incident already has an active penalty.');
    }
    $replaces = query("SELECT qr_reference FROM penalties WHERE violation_id = ? AND status = 'VOID' ORDER BY penalty_id DESC LIMIT 1",
        [$violationId])->fetchColumn();
    try {
        query('INSERT INTO penalties (violation_id, issued_by, fine_amount, demerit_points, due_date, qr_reference)
            VALUES (?,?,?,?,?,?)', [$violationId, $staff['user_id'], $fine, $points, $due, resource_reference('PN')]);
    } catch (PDOException $error) {
        if (is_duplicate($error)) {
            throw new FormError($replaces
                ? 'A replacement penalty needs database migration 002_allow_penalty_reissue.sql. Ask the administrator to run it.'
                : 'This incident already has a penalty.');
        }
        throw $error;
    }
    $penaltyId = (int) db()->lastInsertId();
    query("UPDATE violations SET status = 'PENALIZED' WHERE violation_id = ?", [$violationId]);
    sync_demerit_restriction((int) $violation['user_id'], $replaces ? 'REPLACEMENT' : 'NEW');
    audit((int) $staff['user_id'], 'penalties', $penaltyId, 'ISSUE_PENALTY',
        'Issued ' . money($fine) . " penalty with $points demerit points for " . $violation['full_name'] . '.'
        . ($replaces ? ' Replaces voided penalty ' . $replaces . '.' : ''));
    return ($replaces ? 'Replacement penalty' : 'Penalty') . ' issued with ' . $points . ' demerit points and a QR receipt.';
}

function record_penalty_payment(array $staff): string
{
    $penaltyId = (int) input('id');
    $penalty = query("SELECT * FROM penalties WHERE penalty_id = ? FOR UPDATE", [$penaltyId])->fetch();
    if (!$penalty || $penalty['status'] !== 'ISSUED') {
        throw new FormError('Only an unpaid issued penalty can receive a payment record.');
    }
    if ((float) $penalty['fine_amount'] <= 0) {
        throw new FormError('This penalty has no fine, so there is no payment to record.');
    }
    $receipt = strtoupper(field('payment_receipt', 'Payment receipt reference', 100));
    if ($receipt === strtoupper($penalty['qr_reference'])) {
        throw new FormError('Enter the verified payment transaction reference, not the penalty reference.');
    }
    if (query('SELECT 1 FROM penalties WHERE qr_reference = ?', [$receipt])->fetch()) {
        throw new FormError('That is a penalty reference. Enter the verified payment transaction reference.');
    }
    // Full payment only: the amount must equal the fine, compared in sen.
    $amount = input('paid_amount');
    if (!preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D', $amount)) {
        throw new FormError('Enter the amount received, with up to two decimal places.');
    }
    $difference = (int) round((float) $amount * 100) - (int) round((float) $penalty['fine_amount'] * 100);
    if ($difference !== 0) {
        throw new FormError(($difference < 0 ? 'Partial payments are not accepted.' : 'The amount is more than the fine.')
            . ' The full payment for this penalty is ' . money($penalty['fine_amount']) . '.');
    }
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

    $violation = query('SELECT v.status, v.violation_type, v.borrowing_item_id, v.user_id, v.occurred_at, v.description, p.penalty_id
        FROM violations v LEFT JOIN penalties p ON p.violation_id = v.violation_id
        WHERE v.violation_id = ? FOR UPDATE', [$violationId])->fetch();
    if (!$violation || !incident_can_be_deleted($violation)) {
        throw new FormError('Only a manually recorded open incident without an associated penalty can be deleted.');
    }

    query('DELETE FROM violations WHERE violation_id = ?', [$violationId]);
    audit((int) $staff['user_id'], 'violations', $violationId, 'DELETE_INCIDENT',
        sprintf('Deleted open %s incident for account %d. Occurred %s; description: %s',
            $violation['violation_type'], $violation['user_id'], $violation['occurred_at'], $violation['description']));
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
    sync_demerit_restriction((int) $penalty['user_id'], 'VOID');
    audit((int) $staff['user_id'], 'penalties', $penaltyId, 'VOID_PENALTY', $reason);
    return 'Penalty voided and the affected restriction recalculated.';
}

// Demerit levels: 1-19 warning; 20-49 no borrowing for one semester; 50-79 no borrowing or booking for two semesters;
// exactly 80 also needs a faculty review; above 80 no lab access, with no end date.
function demerit_rules(int $points): array
{
    $twoSemesters = ['BORROWING_AND_BOOKING', '+' . (2 * SEMESTER_MONTHS) . ' months', 'Hardware borrowing and room booking revoked for two semesters.'];
    return match (true) {
        $points <= 0 => [],
        $points < 20 => [['WARNING', null, 'Warning: monitor laboratory conduct.']],
        $points < 50 => [['BORROWING', '+' . SEMESTER_MONTHS . ' months', 'Hardware borrowing revoked for one semester.']],
        $points < 80 => [$twoSemesters],
        $points === 80 => [$twoSemesters, ['FACULTY_REVIEW', null,
            'Faculty confirmation required before any further restriction. The two-semester suspension remains in force meanwhile.']],
        default => [['ALL_LAB', null, 'All laboratory equipment and facility privileges revoked for the remaining study duration.']],
    };
}

// Updates the restriction after a NEW penalty, a VOID, or a REPLACEMENT for a void penalty.
// The same level keeps its dates. Restrictions added by hand are never changed.
function sync_demerit_restriction(int $studentId, string $cause): void
{
    // Lock the student, so two staff cannot create the same restriction.
    query('SELECT user_id FROM users WHERE user_id = ? FOR UPDATE', [$studentId]);
    $served = query("UPDATE restrictions SET status = 'EXPIRED' WHERE user_id = ? AND status = 'ACTIVE'
        AND reason LIKE 'Demerit point total:%' AND end_date < CURDATE()", [$studentId])->rowCount() > 0
        || (bool) query("SELECT 1 FROM restrictions WHERE user_id = ? AND status = 'EXPIRED'
            AND reason LIKE 'Demerit point total:%' LIMIT 1", [$studentId])->fetchColumn();
    $points = demerit_total($studentId);
    $rules = [];
    foreach (demerit_rules($points) as [$type, $length, $text]) {
        $rules[$type] = [$length, 'Demerit point total: ' . $points . '. ' . $text];
    }
    $active = query("SELECT * FROM restrictions WHERE user_id = ? AND status = 'ACTIVE'
        AND reason LIKE 'Demerit point total:%' FOR UPDATE", [$studentId])->fetchAll();
    if ($cause === 'VOID' && $served && !$active) {
        return;
    }
    foreach ($active as $restriction) {
        $type = $restriction['restriction_type'];
        if ($cause === 'VOID' && $restriction['end_date'] !== null && !penalty_issued_since($studentId, $restriction['start_date'])) {
            // The void penalty started this suspension, so it ends now.
            unset($rules[$type]);
        }
        if (isset($rules[$type])) {
            if ($restriction['reason'] !== $rules[$type][1]) {
                query('UPDATE restrictions SET reason = ? WHERE restriction_id = ?', [$rules[$type][1], $restriction['restriction_id']]);
            }
            unset($rules[$type]);
            continue;
        }
        query("UPDATE restrictions SET status = 'LIFTED' WHERE restriction_id = ?", [$restriction['restriction_id']]);
    }
    foreach ($rules as $type => [$length, $reason]) {
        if ($cause !== 'NEW' && restore_restriction($studentId, $type, $reason, $cause)) {
            continue;
        }
        query('INSERT INTO restrictions (user_id, restriction_type, start_date, end_date, reason) VALUES (?,?,?,?,?)',
            [$studentId, $type, date('Y-m-d'), $length ? date('Y-m-d', strtotime($length)) : null, $reason]);
    }
}

function penalty_issued_since(int $studentId, string $date): bool
{
    return (bool) query("SELECT 1 FROM penalties p JOIN violations v USING (violation_id)
        WHERE v.user_id = ? AND p.status <> 'VOID' AND p.issued_at >= ? LIMIT 1", [$studentId, $date])->fetchColumn();
}

// After a void or replacement, bring back the earlier restriction with its original dates.
function restore_restriction(int $studentId, string $type, string $reason, string $cause): bool
{
    $earlier = query("SELECT restriction_id, end_date, status FROM restrictions WHERE user_id = ? AND restriction_type = ?
        AND reason LIKE 'Demerit point total:%' ORDER BY restriction_id DESC LIMIT 1", [$studentId, $type])->fetch();
    if (!$earlier) {
        return false;
    }
    if ($earlier['end_date'] === null || $earlier['end_date'] >= date('Y-m-d')) {
        query("UPDATE restrictions SET status = 'ACTIVE', reason = ? WHERE restriction_id = ?", [$reason, $earlier['restriction_id']]);
        return true;
    }
    // It has ended: a void adds nothing, and a served suspension is not repeated.
    return $cause === 'VOID' || $earlier['status'] === 'EXPIRED';
}
