<?php
// Module 1 on the student overview: the account and the borrowing clearance (FR103, FR104).
$latestClearance = latest_clearance((int) $user['user_id']);
$submissions = (int) query('SELECT COUNT(*) FROM borrowing_clearances WHERE student_id = ?', [$user['user_id']])->fetchColumn();
$approvedOn = query('SELECT approved_at FROM users WHERE user_id = ?', [$user['user_id']])->fetchColumn();
$clearanceNote = match ($latestClearance['status'] ?? '') {
    'APPROVED' => 'Since ' . date_label($latestClearance['reviewed_at'], 'd M Y') . '. You can borrow equipment.',
    'PENDING' => 'Sent ' . date_label($latestClearance['submitted_at'], 'd M Y') . '. Staff are checking it.',
    'REJECTED', 'REVOKED' => 'Read the staff note and submit your documents again.',
    default => 'Submit your documents to borrow equipment.',
};
?>
<section class="section-block" id="account" aria-labelledby="account-heading">
    <div class="section-header"><div><span class="module-label">Module 1</span><h2 id="account-heading">Account and clearance</h2>
        <p>Your account and your permission to borrow equipment.</p></div><a class="text-link" href="<?= e(page_url('clearance')) ?>">Open borrowing clearance</a></div>
    <div class="stat-grid">
        <?php stat_card('Borrowing clearance', $latestClearance ? label($latestClearance['status']) : 'Not submitted', $clearanceNote, 'shield', 'teal'); ?>
        <?php stat_card('Clearance submissions', $submissions, 'Times you sent your documents', 'list', 'blue'); ?>
        <?php stat_card('Account', 'Active', 'Approved on ' . date_label($approvedOn ?: null, 'd M Y'), 'user', 'gold'); ?>
    </div>
</section>
