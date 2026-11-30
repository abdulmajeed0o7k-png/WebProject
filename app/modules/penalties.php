<?php
declare(strict_types=1);

function penalty_rows(array $user): array
{
    $where = $user['role'] === 'STUDENT' ? "WHERE v.user_id = ? AND p.status <> 'VOID'" : '';
    return query("SELECT p.*, v.violation_type, v.description, v.occurred_at, u.full_name
        FROM penalties p JOIN violations v USING (violation_id) JOIN users u USING (user_id)
        $where ORDER BY p.issued_at DESC, p.penalty_id DESC", $where ? [$user['user_id']] : [])->fetchAll();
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
