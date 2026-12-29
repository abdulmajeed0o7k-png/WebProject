<?php
// Module 1 on the System Administrator overview: accounts and registrations (FR101, FR103).
$roleRows = [];
foreach (query('SELECT role, COUNT(*) AS accounts FROM users GROUP BY role ORDER BY accounts DESC')->fetchAll() as $row) {
    $roleRows[ROLES[$row['role']]] = (int) $row['accounts'];
}
$accountStatus = array_fill_keys(['ACTIVE', 'PENDING', 'REJECTED', 'DEACTIVATED'], 0);
foreach (query('SELECT account_status, COUNT(*) AS accounts FROM users GROUP BY account_status')->fetchAll() as $row) {
    $accountStatus[$row['account_status']] = (int) $row['accounts'];
}
$registrations = [];
for ($i = 5; $i >= 0; $i--) {
    $registrations[date('Y-m', strtotime("first day of -$i month"))] = 0;
}
foreach (query("SELECT DATE_FORMAT(created_at, '%Y-%m') AS month, COUNT(*) AS accounts FROM users
    WHERE role = 'STUDENT' AND created_at >= ? GROUP BY month", [array_key_first($registrations) . '-01'])->fetchAll() as $row) {
    if (isset($registrations[$row['month']])) {
        $registrations[$row['month']] = (int) $row['accounts'];
    }
}
$registrations = array_combine(array_map(fn (string $month): string => date_label($month . '-01', 'M Y'), array_keys($registrations)), $registrations);
$studentProgrammes = query("SELECT COALESCE(NULLIF(TRIM(programme), ''), 'Programme not recorded') AS programme_name, COUNT(*) AS students FROM users
    WHERE role = 'STUDENT' AND account_status = 'ACTIVE' GROUP BY programme_name ORDER BY students DESC, programme_name")->fetchAll(PDO::FETCH_KEY_PAIR);
?>
<section class="section-block" id="accounts" aria-labelledby="accounts-heading">
    <div class="section-header"><div><span class="module-label">Module 1</span><h2 id="accounts-heading">Accounts and registrations</h2>
        <p>Who uses the portal, and the registrations that need a decision.</p></div><a class="text-link" href="<?= e(page_url('accounts')) ?>">Open user accounts</a></div>
    <div class="stat-grid mb-3">
        <?php stat_card('All accounts', array_sum($roleRows), 'In every role and status', 'users', 'teal'); ?>
        <?php stat_card('Password reset requests', count(password_requests()), 'Waiting for your approval', 'lock', 'gold'); ?>
        <?php stat_card('Deactivated accounts', $accountStatus['DEACTIVATED'], 'Cannot sign in', 'user', 'blue'); ?>
    </div>
    <div class="row row-cols-1 row-cols-lg-2 g-3" data-fit-labels>
        <div class="col d-grid"><?php report_chart('Student registrations by month', 'By the date the account was created (users table, COUNT).', $registrations, 'Students', 'No students registered in the last six months.', null, 'line'); ?></div>
        <div class="col d-grid"><?php report_chart('Accounts by status', 'Every account is counted once (users table, COUNT).', array_combine(array_map('label', array_keys($accountStatus)), $accountStatus), 'Accounts', 'No accounts are recorded.', null, 'bar'); ?></div>
        <div class="col d-grid"><?php report_chart('Accounts by role', 'Every account is counted once (users table, COUNT).', $roleRows, 'Accounts', 'No accounts are recorded.', null, 'bar'); ?></div>
        <div class="col d-grid"><?php report_chart('Active students by programme', 'Active student accounts (users table, COUNT).', $studentProgrammes, 'Students', 'No students are active.', null, 'bar'); ?></div>
    </div>
</section>
