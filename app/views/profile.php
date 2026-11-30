<?php page_heading('My profile', 'View your university account and keep your contact details up to date.'); ?>
<?php require __DIR__ . '/notice.php' ?>
<div class="profile-grid">
    <section class="panel profile-summary">
        <span class="avatar avatar-large"><?= e(initials($user['full_name'])) ?></span>
        <h2><?= e($user['full_name']) ?></h2>
        <p><?= e(ROLES[$user['role']]) ?></p>
        <dl class="record-meta">
            <div><dt>University ID</dt><dd><?= e($user['university_id']) ?></dd></div>
            <div><dt>Email</dt><dd><?= e($user['email']) ?></dd></div>
            <div><dt>Account status</dt><dd><?= badge('ACTIVE') ?></dd></div>
        </dl>
    </section>
    <section class="panel panel-padding">
        <h2>Contact and academic details</h2>
        <form method="post" action="<?= e(page_url('profile')) ?>" class="stack-form">
            <?php csrf_field() ?>
            <label for="phone">Phone number</label>
            <input type="tel" id="phone" name="phone" autocomplete="tel" maxlength="20" value="<?= e($_POST['phone'] ?? $user['phone']) ?>">
            <label for="programme">Academic programme</label>
            <input id="programme" name="programme" maxlength="100" value="<?= e($_POST['programme'] ?? $user['programme']) ?>">
            <label for="emergency_contact">Emergency contact name and number</label>
            <input id="emergency_contact" name="emergency_contact" maxlength="150" value="<?= e($_POST['emergency_contact'] ?? $user['emergency_contact']) ?>">
            <div><button type="submit" class="button">Save profile</button></div>
        </form>
    </section>
</div>
