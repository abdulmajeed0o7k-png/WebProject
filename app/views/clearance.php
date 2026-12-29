<?php
require_once __DIR__ . '/module1_ui.php';
$recordId = (int) input('id', $_GET);
if ($recordId && ($document = input('document', $_GET)) !== '') {
    send_clearance_document($user, $recordId, $document);
}
$documentLinks = function (array $record): void { ?>
    <ul class="list-unstyled d-grid gap-2 mb-0">
        <?php foreach (CLEARANCE_DOCUMENTS as $kind => [, $documentLabel]): ?>
            <li class="d-flex align-items-center gap-2"><?= icon('list', 16) ?> <a class="text-link fw-semibold" target="_blank" rel="noopener"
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
    module1_heading('Borrowing clearance', 'Submit your student ID card and course enrolment verification so Lab Technical Staff can clear you to borrow equipment.');
    module1_alerts($error, $message);
    ?>
    <div class="row g-3 align-items-start">
        <section class="col-lg-6"><div class="card"><div class="card-body p-md-4">
            <div class="d-flex align-items-center gap-3 mb-3"><span class="tile-icon tile-teal"><?= icon('shield', 23) ?></span>
                <h2 class="card-title">Current clearance</h2><?php if ($clearance): ?><?= badge($clearance['status']) ?><?php endif ?></div>
            <?php if ($clearance): ?>
                <?php module1_details([
                    'Submitted' => e(date_label($clearance['submitted_at'])),
                    'Reviewed' => e(date_label($clearance['reviewed_at'])),
                    'Staff review note' => e($clearance['review_note'] ?: '—'),
                ]) ?>
                <div class="mt-3"><?php $documentLinks($clearance) ?></div>
                <?php if ($clearance['status'] === 'APPROVED'): ?><a class="btn btn-primary mt-3" href="<?= e(page_url('equipment')) ?>">Browse equipment</a><?php endif ?>
                <?php if ($clearance['status'] === 'PENDING'): ?><p class="form-text mb-0">Your documents are waiting for review. You can resubmit only if they are rejected or a clearance is revoked.</p><?php endif ?>
            <?php else: ?>
                <p class="card-text">You have not submitted clearance documents yet. Account approval lets you sign in; borrowing clearance is a separate check that lets you request equipment.</p>
            <?php endif ?>
        </div></div></section>
        <?php if ($canSubmit): ?>
            <section class="col-lg-6"><div class="card"><div class="card-body p-md-4">
                <h2 class="card-title mb-2"><?= $clearance ? 'Resubmit documents' : 'Submit documents' ?></h2>
                <p class="card-text mb-3">Upload a PDF, JPG or PNG file of up to 5 MB for each document. Files are stored privately and only Lab Technical Staff can open them.</p>
                <form method="post" action="<?= e(page_url('clearance')) ?>" enctype="multipart/form-data" class="stack-form mt-0 gap-3">
                    <?php csrf_field() ?>
                    <div><label class="form-label" for="student_id_document">Student ID card</label>
                        <input class="form-control" type="file" id="student_id_document" name="student_id_document" required accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png"></div>
                    <div><label class="form-label" for="enrolment_document">Course enrolment verification</label>
                        <input class="form-control" type="file" id="enrolment_document" name="enrolment_document" required accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png"></div>
                    <div><button type="submit" class="btn btn-primary">Submit for review</button></div>
                </form>
            </div></div></section>
        <?php endif ?>
    </div>
    <?php if (count($submissions) > 1): ?>
        <section class="mt-4 pt-2"><h2 class="mb-3">Submission history</h2>
            <div class="card table-responsive table-wrap"><table class="table table-hover">
                <thead><tr><th scope="col">Submitted</th><th scope="col">Status</th><th scope="col">Reviewed</th><th scope="col">Note</th></tr></thead>
                <tbody><?php foreach ($submissions as $row): ?><tr>
                    <td><?= e(date_label($row['submitted_at'])) ?></td><td><?= badge($row['status']) ?></td>
                    <td><?= e(date_label($row['reviewed_at'])) ?></td><td class="text-break"><?= e($row['review_note'] ?: '—') ?></td>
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
    module1_heading('Review clearance', $record['full_name'] . ' · ' . $record['university_id'], page_url('clearance'), 'All submissions');
    module1_alerts($error, $message);
    ?>
    <div class="row g-3">
        <section class="col-lg-6"><div class="card h-100"><div class="card-body p-md-4">
            <h2 class="card-title mb-2">Student</h2>
            <?php module1_details([
                'Name' => e($record['full_name']),
                'University ID' => e($record['university_id']),
                'Email' => e($record['email']),
                'Programme' => e($record['programme'] ?: 'Not recorded'),
                'Account' => badge($record['account_status']),
            ]) ?>
        </div></div></section>
        <section class="col-lg-6"><div class="card h-100"><div class="card-body p-md-4">
            <h2 class="card-title mb-2">Submission <?= badge($record['status']) ?></h2>
            <?php module1_details([
                'Submitted' => e(date_label($record['submitted_at'])),
                'Reviewed by' => e($record['reviewer'] ?? '—'),
                'Reviewed at' => e(date_label($record['reviewed_at'])),
                'Review note' => e($record['review_note'] ?: '—'),
            ]) ?>
            <h3 class="mt-3 mb-2">Documents</h3>
            <?php $documentLinks($record) ?>
        </div></div></section>
    </div>
    <?php if ($record['status'] === 'PENDING' || ($record['status'] === 'APPROVED' && (int) $record['clearance_id'] === $latestId)): ?>
        <section class="card mt-3"><div class="card-body p-md-4">
            <h2 class="card-title mb-2"><?= $record['status'] === 'PENDING' ? 'Decision' : 'Revoke clearance' ?></h2>
            <p class="card-text mb-3"><?= $record['status'] === 'PENDING' ? 'Open both documents before deciding. A reason is required to reject.'
                : 'Revoking stops new borrowing requests and pickups until the student is cleared again.' ?></p>
            <form method="post" action="<?= e(page_url('clearance', ['id' => $recordId])) ?>" class="stack-form mt-0 gap-3">
                <?php csrf_field() ?>
                <div><label class="form-label" for="review_note"><?= $record['status'] === 'PENDING' ? 'Review note (required to reject)' : 'Reason for revoking' ?></label>
                    <textarea class="form-control" id="review_note" name="review_note" rows="3" maxlength="500" <?= $record['status'] === 'APPROVED' ? 'required' : '' ?>><?= e(input('review_note')) ?></textarea></div>
                <div class="d-flex flex-wrap gap-2">
                    <?php if ($record['status'] === 'PENDING'): ?>
                        <button type="submit" name="decision" value="approve" class="btn btn-primary">Approve clearance</button>
                        <button type="submit" name="decision" value="reject" class="btn btn-outline-primary">Reject</button>
                    <?php else: ?>
                        <button type="submit" name="decision" value="revoke" class="btn btn-outline-danger">Revoke clearance</button>
                    <?php endif ?>
                </div>
            </form>
        </div></section>
    <?php endif ?>
    <?php module1_history('Decision history', clearance_history($recordId), 'No decisions have been recorded in the portal for this submission.') ?>
<?php else: ?>
    <?php
    $statuses = ['PENDING' => 'Pending', 'APPROVED' => 'Approved', 'REJECTED' => 'Rejected', 'REVOKED' => 'Revoked'];
    $status = isset($statuses[input('status', $_GET)]) ? input('status', $_GET) : '';
    $search = trim(mb_substr(input('q', $_GET), 0, 100));
    $where = [];
    $params = [];
    if ($status !== '') {
        $where[] = 'c.status = ?';
        $params[] = $status;
    }
    if ($search !== '') {
        $where[] = '(u.full_name LIKE ? OR u.university_id LIKE ? OR u.programme LIKE ?)';
        array_push($params, ...array_fill(0, 3, like_pattern($search)));
    }
    $records = query('SELECT c.*, u.full_name, u.university_id, u.programme, r.full_name AS reviewer FROM borrowing_clearances c
        JOIN users u ON u.user_id = c.student_id LEFT JOIN users r ON r.user_id = c.reviewed_by '
        . ($where ? 'WHERE ' . implode(' AND ', $where) : '') . "
        ORDER BY c.status = 'PENDING' DESC, c.submitted_at DESC", $params)->fetchAll();
    module1_heading('Borrowing clearance', 'Review student ID and enrolment documents, and approve, reject or revoke borrowing clearance.');
    module1_alerts($error, $message);
    // Each tab keeps the current search.
    $tabLink = fn (string $item): string => page_url('clearance', array_filter(['status' => $item, 'q' => $search], 'strlen'));
    $tabs = [];
    foreach (['' => 'All submissions'] + $statuses as $item => $name) {
        $tabs[$tabLink($item)] = $name;
    }
    module1_tabs($tabs, $tabLink($status), 'Filter submissions');
    ?>
    <form method="get" action="index.php" class="card card-body flex-grow-0 mb-3 d-print-none" role="search" aria-label="Search submissions">
        <input type="hidden" name="page" value="clearance">
        <?php if ($status !== ''): ?><input type="hidden" name="status" value="<?= e($status) ?>"><?php endif ?>
        <div class="row g-3 align-items-end">
            <div class="col-md-8 col-lg-6"><label class="form-label" for="q">Student name, university ID or programme</label>
                <input class="form-control" type="search" id="q" name="q" maxlength="100" value="<?= e($search) ?>"></div>
            <div class="col-md-4 col-lg-2"><button type="submit" class="btn btn-outline-primary w-100">Search</button></div>
        </div>
    </form>
    <?php module1_results(count($records), 'submission', $search !== '', page_url('clearance', $status !== '' ? ['status' => $status] : [])) ?>
    <div class="card table-responsive table-wrap">
        <?php if (!$records) empty_state($search !== '' ? 'No submissions match this search' . ($status !== '' ? ' in the ' . strtolower($statuses[$status]) . ' tab' : '') . '. Try another keyword.'
            : 'There are no clearance submissions with this status.'); ?>
        <?php if ($records): ?><table class="table table-hover align-middle">
            <thead><tr><th scope="col">Student</th><th scope="col">Programme</th><th scope="col">Submitted</th><th scope="col">Status</th><th scope="col">Reviewed by</th><th scope="col">Record</th></tr></thead>
            <tbody><?php foreach ($records as $row): ?><tr>
                <td><strong><?= e($row['full_name']) ?></strong><small><?= e($row['university_id']) ?></small></td>
                <td><?= e($row['programme'] ?: '—') ?></td><td><?= e(date_label($row['submitted_at'])) ?></td>
                <td><?= badge($row['status']) ?></td>
                <td><?= e($row['reviewer'] ?? '—') ?><?php if ($row['reviewed_at']): ?><small><?= e(date_label($row['reviewed_at'])) ?></small><?php endif ?></td>
                <td><a class="text-link fw-semibold" href="<?= e(page_url('clearance', ['id' => $row['clearance_id']])) ?>"><?= $row['status'] === 'PENDING' ? 'Review' : 'View' ?></a></td>
            </tr><?php endforeach ?></tbody>
        </table><?php endif ?>
    </div>
<?php endif ?>
