<?php
// Module 3 desk reports: custody counts (COUNT/SUM), requests by status (single table: borrowings)
// and the most borrowed equipment models (borrowing_items joined with equipment and models).
$desk = query("SELECT
    COUNT(CASE WHEN pickup_at IS NOT NULL AND return_condition IS NULL THEN 1 END) AS on_loan,
    COUNT(CASE WHEN pickup_at IS NOT NULL AND return_condition IS NULL AND expected_return_at < NOW() THEN 1 END) AS overdue,
    COALESCE(SUM(CASE WHEN returned_at IS NOT NULL THEN TIMESTAMPDIFF(SECOND, pickup_at, returned_at) END), 0) / 3600 AS hours
    FROM borrowing_items")->fetch();
$requestStatus = query('SELECT status, COUNT(*) AS total FROM borrowings GROUP BY status ORDER BY total DESC, status')
    ->fetchAll(PDO::FETCH_KEY_PAIR);
$topModels = query('SELECT m.model_name, COUNT(*) AS items FROM borrowing_items i
    JOIN equipment e USING (equipment_id) JOIN equipment_models m USING (model_id)
    GROUP BY m.model_id, m.model_name ORDER BY items DESC, m.model_name LIMIT 6')->fetchAll(PDO::FETCH_KEY_PAIR);
// Overdue items across all students (borrowing items joined with requests, students and units), longest first.
$deskOverdue = query("SELECT b.qr_reference, u.full_name, u.university_id, e.asset_tag, m.model_name, i.expected_return_at,
    TIMESTAMPDIFF(MINUTE, i.expected_return_at, NOW()) AS minutes_overdue
    FROM borrowing_items i JOIN borrowings b USING (borrowing_id) JOIN users u ON u.user_id = b.student_id
    JOIN equipment e USING (equipment_id) JOIN equipment_models m USING (model_id)
    WHERE b.status = 'ACTIVE' AND i.pickup_at IS NOT NULL AND i.return_condition IS NULL AND i.expected_return_at < NOW()
    ORDER BY minutes_overdue DESC LIMIT 10")->fetchAll();
?>
<section class="section-block" id="borrowing" aria-labelledby="borrowing-reports-heading">
    <div class="section-header"><div><span class="module-label">Module 3</span><h2 id="borrowing-reports-heading">Borrowing reports</h2>
        <p>Equipment in custody, borrowing requests by status and the most requested equipment models.</p></div><a class="text-link" href="<?= e(page_url('loans')) ?>">Open borrowing desk</a></div>
    <div class="stat-grid">
        <?php stat_card('Items on loan', (int) $desk['on_loan'], 'Collected and not yet returned', 'box', 'blue'); ?>
        <?php stat_card('Overdue items', (int) $desk['overdue'], 'On loan past the expected return', 'alert', 'gold'); ?>
        <?php stat_card('Borrowing hours', number_format((float) $desk['hours'], 2), 'Total time of returned items', 'clock', 'teal'); ?>
    </div>
    <div class="report-grid">
        <?php report_chart('Borrowing requests by status', 'Each request is counted once (borrowings table).', array_combine(array_map('label', array_keys($requestStatus)), $requestStatus), 'Requests', 'No borrowing requests are recorded.', null, 'bar'); ?>
        <?php report_chart('Most borrowed equipment models', 'Borrowed items per model (borrowing items joined with equipment and models).', $topModels, 'Items', 'No equipment has been borrowed yet.', null, 'bar'); ?>
    </div>
    <div class="card mt-3">
        <div class="card-header d-flex justify-content-between align-items-center gap-2"><h3 class="h6 mb-0">Overdue items to follow up</h3>
            <a class="text-link small" href="<?= e(page_url('loans', ['status' => 'OVERDUE'])) ?>">All overdue records</a></div>
        <?php if (!$deskOverdue): ?>
            <?php empty_state('No borrowed item is past its deadline.'); ?>
        <?php else: ?>
            <div class="table-wrap"><table class="table table-hover align-middle">
                <caption class="visually-hidden">Overdue borrowed items, longest overdue first</caption>
                <thead><tr><th scope="col">Unit</th><th scope="col">Student</th><th scope="col">Due</th><th scope="col">Overdue by</th></tr></thead>
                <tbody><?php foreach ($deskOverdue as $item): ?>
                    <tr><td><strong><?= e($item['model_name']) ?></strong><small><a class="text-link ref" href="<?= e(page_url('loans', ['reference' => $item['qr_reference']])) ?>"><?= e($item['qr_reference']) ?></a></small></td>
                        <td><?= e($item['full_name']) ?><small><?= e($item['university_id']) ?></small></td>
                        <td><?= e(date_label($item['expected_return_at'])) ?><small class="ref"><?= e($item['asset_tag']) ?></small></td>
                        <td><?= badge('OVERDUE', minutes_label((int) $item['minutes_overdue'])) ?></td></tr>
                <?php endforeach ?></tbody>
            </table></div>
        <?php endif ?>
    </div>
</section>
