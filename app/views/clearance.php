<?php if ($user['role'] === 'STUDENT'): ?>
    <?php $clearance = latest_clearance((int) $user['user_id']); ?>
    <?php page_heading('Borrowing clearance', 'Check whether your student account is cleared to request laboratory equipment.'); ?>
    <section class="panel panel-padding form-panel">
        <span class="tile-icon tile-teal"><?= icon('shield', 23) ?></span>
        <h2>Current clearance</h2>
        <?php if ($clearance): ?>
            <?= badge($clearance['status']) ?>
            <dl class="record-meta">
                <div><dt>Submitted</dt><dd><?= e(date_label($clearance['submitted_at'])) ?></dd></div>
                <div><dt>Last reviewed</dt><dd><?= e(date_label($clearance['reviewed_at'])) ?></dd></div>
                <div><dt>Review note</dt><dd><?= e($clearance['review_note'] ?: '—') ?></dd></div>
            </dl>
            <?php if ($clearance['status'] === 'APPROVED'): ?><a class="button" href="<?= e(page_url('equipment')) ?>">Browse equipment</a><?php endif ?>
        <?php else: ?>
            <p>There is no borrowing clearance on file. Contact Lab Technical Staff with your student ID card and course enrolment verification.</p>
        <?php endif ?>
    </section>
<?php else: ?>
    <?php
    $records = query('SELECT c.*, u.full_name, u.university_id, u.programme FROM borrowing_clearances c
        JOIN users u ON u.user_id = c.student_id ORDER BY c.submitted_at DESC')->fetchAll();
    page_heading('Borrowing clearance', 'View student verification records, approval decisions and programme information.');
    ?>
    <div class="panel table-wrap">
        <?php if (!$records) empty_state('There are no clearance submissions.'); ?>
        <?php if ($records): ?><table>
            <thead><tr><th scope="col">Student</th><th scope="col">Programme</th><th scope="col">Submitted</th><th scope="col">Status</th><th scope="col">Review note</th></tr></thead>
            <tbody><?php foreach ($records as $row): ?><tr>
                <td><strong><?= e($row['full_name']) ?></strong><small><?= e($row['university_id']) ?></small></td>
                <td><?= e($row['programme'] ?: '—') ?></td><td><?= e(date_label($row['submitted_at'])) ?></td>
                <td><?= badge($row['status']) ?></td><td><?= e($row['review_note'] ?: '—') ?></td>
            </tr><?php endforeach ?></tbody>
        </table><?php endif ?>
    </div>
<?php endif ?>
