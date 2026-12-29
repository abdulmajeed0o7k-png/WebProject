<?php
require_once __DIR__ . '/module1_ui.php';
module1_heading('My profile', 'View your university account and keep your contact details up to date.');
module1_alerts($error, $message);
?>
<div class="row g-3 align-items-start">
    <section class="col-lg-5 col-xl-4"><div class="card"><div class="card-body p-md-4">
        <span class="avatar avatar-large mb-3"><?= e(initials($user['full_name'])) ?></span>
        <h2 class="card-title text-break"><?= e($user['full_name']) ?></h2>
        <p class="card-text mb-3"><?= e(ROLES[$user['role']]) ?></p>
        <?php module1_details(['University ID' => e($user['university_id']), 'Email' => e($user['email']), 'Account status' => badge('ACTIVE')]) ?>
    </div></div></section>
    <section class="col-lg-7 col-xl-6"><div class="card"><div class="card-body p-md-4">
        <h2 class="card-title mb-3">Contact and academic details</h2>
        <form method="post" action="<?= e(page_url('profile')) ?>" class="d-grid gap-3">
            <?php csrf_field() ?>
            <div><label class="form-label" for="phone">Phone number</label>
                <input class="form-control" type="tel" id="phone" name="phone" autocomplete="tel" maxlength="20" value="<?= e($_POST['phone'] ?? $user['phone']) ?>"></div>
            <div><label class="form-label" for="programme">Academic programme</label>
                <input class="form-control" id="programme" name="programme" maxlength="100" value="<?= e($_POST['programme'] ?? $user['programme']) ?>"></div>
            <div><label class="form-label" for="emergency_contact">Emergency contact name and number</label>
                <input class="form-control" id="emergency_contact" name="emergency_contact" maxlength="150" value="<?= e($_POST['emergency_contact'] ?? $user['emergency_contact']) ?>"></div>
            <div><button type="submit" class="btn btn-primary">Save profile</button></div>
        </form>
    </div></div>
    <div class="card mt-3"><div class="card-body p-md-4">
        <h2 class="card-title mb-1">Change password</h2>
        <p class="card-text mb-3">Changing it signs you out on your other devices.</p>
        <form method="post" action="<?= e(page_url('profile')) ?>" class="d-grid gap-3">
            <?php csrf_field() ?><input type="hidden" name="action" value="change_password">
            <div><?php password_field('current_password', 'Current password', 'current-password') ?></div>
            <div><?php password_field('password', 'New password', 'new-password', 'At least 8 characters') ?></div>
            <div><?php password_field('confirm_password', 'Confirm new password', 'new-password') ?></div>
            <div><button type="submit" class="btn btn-primary">Change password</button></div>
        </form>
    </div></div></section>
</div>
