<?php
$recordId = (int) input('id', $_GET);
if ($recordId && ($document = input('document', $_GET)) !== '') {
    send_clearance_document($user, $recordId, $document);
}
$documentLinks = function (array $record): void { ?>
    <ul class="document-links">
        <?php foreach (CLEARANCE_DOCUMENTS as $kind => [, $documentLabel]): ?>
            <li><?= icon('list', 16) ?> <a class="text-link" target="_blank" rel="noopener"
                href="<?= e(page_url('clearance', ['id' => $record['clearance_id'], 'document' => $kind])) ?>"><?= e($documentLabel) ?></a></li>
        <?php endforeach ?>
    </ul>
<?php };
?>
<?php if ($user['role'] === 'STUDENT'): ?>
    <?php
    $submissions = query('SELECT c.*, r.full_name AS reviewer FROM borrowing_clearances c
        LEFT JOIN users r ON r.user_id = c.reviewed_by WHERE c.student_id = ? ORDER BY c.clearance_id DESC', [$user['user_id']])->fetchAll();
    $clearance = $submissions[0] ?? null;
    $canSubmit = !$clearance || in_array($clearance['status'], ['REJECTED', 'REVOKED'], true);
    page_heading('Borrowing clearance', 'Submit your student ID card and course enrolment verification so Lab Technical Staff can clear you to borrow equipment.');
    ?>
    <?php require __DIR__ . '/notice.php' ?>
    <div class="detail-grid">
        <section class="panel panel-padding">
            <span class="tile-icon tile-teal"><?= icon('shield', 23) ?></span>
            <h2>Current clearance</h2>
            <?php if ($clearance): ?>
                <p><?= badge($clearance['status']) ?></p>
                <dl class="record-meta">
                    <div><dt>Submitted</dt><dd><?= e(date_label($clearance['submitted_at'])) ?></dd></div>
                    <div><dt>Reviewed</dt><dd><?= e(date_label($clearance['reviewed_at'])) ?></dd></div>
                    <div><dt>Staff review note</dt><dd><?= e($clearance['review_note'] ?: '—') ?></dd></div>
                </dl>
                <?php $documentLinks($clearance) ?>
                <?php if ($clearance['status'] === 'APPROVED'): ?><a class="button" href="<?= e(page_url('equipment')) ?>">Browse equipment</a><?php endif ?>
                <?php if ($clearance['status'] === 'PENDING'): ?><p class="form-hint">Your documents are waiting for review. You can resubmit only if they are rejected or a clearance is revoked.</p><?php endif ?>
            <?php else: ?>
                <p>You have not submitted clearance documents yet. Account approval lets you sign in; borrowing clearance is a separate check that lets you request equipment.</p>
            <?php endif ?>
        </section>
        <?php if ($canSubmit): ?>
            <section class="panel panel-padding">
                <h2><?= $clearance ? 'Resubmit documents' : 'Submit documents' ?></h2>
                <p>Upload a PDF, JPG or PNG file of up to 5 MB for each document. Files are stored privately and only Lab Technical Staff can open them.</p>
                <form method="post" action="<?= e(page_url('clearance')) ?>" enctype="multipart/form-data" class="stack-form">
                    <?php csrf_field() ?>
                    <label for="student_id_document">Student ID card</label>
                    <input type="file" id="student_id_document" name="student_id_document" required accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png">
                    <label for="enrolment_document">Course enrolment verification</label>
                    <input type="file" id="enrolment_document" name="enrolment_document" required accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png">
                    <div><button type="submit" class="button">Submit for review</button></div>
                </form>
            </section>
        <?php endif ?>
    </div>
    <?php if (count($submissions) > 1): ?>
        <section class="section-block"><div class="section-header"><h2>Submission history</h2></div>
            <div class="panel table-wrap"><table>
                <thead><tr><th scope="col">Submitted</th><th scope="col">Status</th><th scope="col">Reviewed</th><th scope="col">Note</th></tr></thead>
                <tbody><?php foreach ($submissions as $row): ?><tr>
                    <td><?= e(date_label($row['submitted_at'])) ?></td><td><?= badge($row['status']) ?></td>
                    <td><?= e(date_label($row['reviewed_at'])) ?></td><td><?= e($row['review_note'] ?: '—') ?></td>
                </tr><?php endforeach ?></tbody>
            </table></div>
        </section>
    <?php endif ?>
<?php elseif ($recordId): ?>
    <?php
    $record = query('SELECT c.*, u.full_name, u.university_id, u.email, u.programme, u.account_status, r.full_name AS reviewer
        FROM borrowing_clearances c JOIN users u ON u.user_id = c.student_id LEFT JOIN users r ON r.user_id = c.reviewed_by
        WHERE c.clearance_id = ?', [$recordId])->fetch();
    if (!$record) {
        throw new HttpError('This clearance submission could not be found.', 404);
    }
    $latestId = (int) latest_clearance((int) $record['student_id'])['clearance_id'];
    page_heading('Review clearance', $record['full_name'] . ' · ' . $record['university_id'], page_url('clearance'), 'All submissions');
    ?>
    <?php require __DIR__ . '/notice.php' ?>
    <div class="detail-grid">
        <section class="panel panel-padding">
            <h2>Student</h2>
            <dl class="record-meta">
                <div><dt>Name</dt><dd><?= e($record['full_name']) ?></dd></div>
                <div><dt>University ID</dt><dd><?= e($record['university_id']) ?></dd></div>
                <div><dt>Email</dt><dd><?= e($record['email']) ?></dd></div>
                <div><dt>Programme</dt><dd><?= e($record['programme'] ?: 'Not recorded') ?></dd></div>
                <div><dt>Account</dt><dd><?= badge($record['account_status']) ?></dd></div>
            </dl>
        </section>
        <section class="panel panel-padding">
            <h2>Submission <?= badge($record['status']) ?></h2>
            <dl class="record-meta">
                <div><dt>Submitted</dt><dd><?= e(date_label($record['submitted_at'])) ?></dd></div>
                <div><dt>Reviewed by</dt><dd><?= e($record['reviewer'] ?? '—') ?></dd></div>
                <div><dt>Reviewed at</dt><dd><?= e(date_label($record['reviewed_at'])) ?></dd></div>
                <div><dt>Review note</dt><dd><?= e($record['review_note'] ?: '—') ?></dd></div>
            </dl>
            <h3>Documents</h3>
            <?php $documentLinks($record) ?>
        </section>
    </div>
    <?php if ($record['status'] === 'PENDING' || ($record['status'] === 'APPROVED' && (int) $record['clearance_id'] === $latestId)): ?>
        <section class="section-block panel panel-padding form-panel">
            <h2><?= $record['status'] === 'PENDING' ? 'Decision' : 'Revoke clearance' ?></h2>
            <p><?= $record['status'] === 'PENDING' ? 'Open both documents before deciding. A reason is required to reject.'
                : 'Revoking stops new borrowing requests and pickups until the student is cleared again.' ?></p>
            <form method="post" action="<?= e(page_url('clearance', ['id' => $recordId])) ?>" class="stack-form">
                <?php csrf_field() ?>
                <label for="review_note"><?= $record['status'] === 'PENDING' ? 'Review note (required to reject)' : 'Reason for revoking' ?></label>
                <textarea id="review_note" name="review_note" rows="3" maxlength="500" <?= $record['status'] === 'APPROVED' ? 'required' : '' ?>><?= e(input('review_note')) ?></textarea>
                <div class="button-group">
                    <?php if ($record['status'] === 'PENDING'): ?>
                        <button type="submit" name="decision" value="approve" class="button">Approve clearance</button>
                        <button type="submit" name="decision" value="reject" class="button button-secondary">Reject</button>
                    <?php else: ?>
                        <button type="submit" name="decision" value="revoke" class="button button-secondary">Revoke clearance</button>
                    <?php endif ?>
                </div>
            </form>
        </section>
    <?php endif ?>
    <?php $history = clearance_history($recordId); ?>
    <section class="section-block"><div class="section-header"><h2>Decision history</h2></div>
        <div class="panel table-wrap">
            <?php if (!$history) empty_state('No decisions have been recorded in the portal for this submission.'); ?>
            <?php if ($history): ?><table>
                <thead><tr><th scope="col">When</th><th scope="col">By</th><th scope="col">Action</th><th scope="col">Details</th></tr></thead>
                <tbody><?php foreach ($history as $event): ?><tr>
                    <td><?= e(date_label($event['created_at'])) ?></td><td><?= e($event['full_name'] ?? 'System') ?></td>
                    <td><?= e(label($event['action'])) ?></td><td><?= e($event['description']) ?></td>
                </tr><?php endforeach ?></tbody>
            </table><?php endif ?>
        </div>
    </section>
<?php else: ?>
    <?php
    $statuses = ['PENDING' => 'Pending', 'APPROVED' => 'Approved', 'REJECTED' => 'Rejected', 'REVOKED' => 'Revoked'];
    $status = input('status', $_GET);
    $where = isset($statuses[$status]) ? 'WHERE c.status = ?' : '';
    $records = query("SELECT c.*, u.full_name, u.university_id, u.programme, r.full_name AS reviewer FROM borrowing_clearances c
        JOIN users u ON u.user_id = c.student_id LEFT JOIN users r ON r.user_id = c.reviewed_by
        $where ORDER BY c.status = 'PENDING' DESC, c.submitted_at DESC", $where ? [$status] : [])->fetchAll();
    page_heading('Borrowing clearance', 'Review student ID and enrolment documents, and approve, reject or revoke borrowing clearance.');
    ?>
    <?php require __DIR__ . '/notice.php' ?>
    <div class="tabs" aria-label="Filter submissions">
        <?php foreach (['' => 'All submissions'] + $statuses as $item => $name): ?>
            <a class="<?= $status === $item ? 'tab-selected' : '' ?>" href="<?= e(page_url('clearance', $item ? ['status' => $item] : [])) ?>"><?= e($name) ?></a>
        <?php endforeach ?>
    </div>
    <div class="panel table-wrap">
        <?php if (!$records) empty_state('There are no clearance submissions with this status.'); ?>
        <?php if ($records): ?><table>
            <thead><tr><th scope="col">Student</th><th scope="col">Programme</th><th scope="col">Submitted</th><th scope="col">Status</th><th scope="col">Reviewed by</th><th scope="col">Record</th></tr></thead>
            <tbody><?php foreach ($records as $row): ?><tr>
                <td><strong><?= e($row['full_name']) ?></strong><small><?= e($row['university_id']) ?></small></td>
                <td><?= e($row['programme'] ?: '—') ?></td><td><?= e(date_label($row['submitted_at'])) ?></td>
                <td><?= badge($row['status']) ?></td>
                <td><?= e($row['reviewer'] ?? '—') ?><?php if ($row['reviewed_at']): ?><small><?= e(date_label($row['reviewed_at'])) ?></small><?php endif ?></td>
                <td><a class="text-link" href="<?= e(page_url('clearance', ['id' => $row['clearance_id']])) ?>"><?= $row['status'] === 'PENDING' ? 'Review' : 'View' ?></a></td>
            </tr><?php endforeach ?></tbody>
        </table><?php endif ?>
    </div>
<?php endif ?>
