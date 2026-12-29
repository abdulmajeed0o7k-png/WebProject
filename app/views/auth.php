<?php
require_once __DIR__ . '/module1_ui.php';
$registering = $page === 'register';
$forgot = $page === 'forgot-password';
$resetting = $page === 'reset-password';
$linkWorks = $resetting && reset_link_valid((int) input('id', $_GET), input('token', $_GET));
$formTarget = $resetting ? page_url($page, ['id' => (int) input('id', $_GET), 'token' => input('token', $_GET)]) : page_url($page);
[$heading, $intro, $button] = match ($page) {
    'register' => ['Create your account', 'Student accounts require approval before you can sign in.', 'Submit registration'],
    'forgot-password' => ['Forgot your password?', 'Enter your university ID or email. The System Administrator will see your request and give you a reset link after confirming who you are.', 'Send request'],
    'reset-password' => ['Choose a new password', $linkWorks ? 'You will use it the next time you sign in.' : '', 'Save new password'],
    default => ['Sign in to MyFKLab', 'Use your university ID or registered email to access the Faculty of Computing lab portal.', 'Sign in'],
};
if ($resetting && !$linkWorks) {
    $error = 'This reset link has expired or was already used.';
}
if ($page === 'login' && input('signed_out', $_GET) === '1' && $message === '') {
    $message = 'You have been signed out.';
}
?>
<div class="row g-0 align-content-start align-content-md-stretch">
    <section class="auth-image col-md-6 col-lg-7 d-flex flex-column justify-content-between text-white" aria-label="Campus illustration">
        <div><span class="image-tag d-inline-flex align-items-center rounded-pill text-white"><?= icon('pin', 16) ?> Pekan, Pahang</span></div>
        <div class="auth-image-copy">
            <h2 class="fw-semibold">Your campus labs,<br>in one place.</h2>
            <p class="mb-0">Reserve lab spaces, borrow equipment, and keep track of your laboratory activity.</p>
        </div>
    </section>
    <section class="auth-card col-md-6 col-lg-5" aria-labelledby="auth-heading">
        <div class="auth-card-inner mx-auto w-100">
            <img class="auth-logo d-block" src="assets/brand/umpsa-logo.png" width="365" height="273"
                alt="Universiti Malaysia Pahang Al-Sultan Abdullah (UMPSA)">
            <h1 class="fw-semibold" id="auth-heading"><?= e($heading) ?></h1>
            <p class="text-body-secondary mt-2 mb-4"><?= e($intro !== '' ? $intro : 'Reset links work once, for one hour.') ?></p>
            <?php module1_alerts($error, $message) ?>
            <?php if ($resetting && !$linkWorks): ?>
                <a class="btn btn-primary w-100" href="<?= e(page_url('forgot-password')) ?>">Ask for a new link</a>
            <?php else: ?>
            <form action="<?= e($formTarget) ?>" method="post" class="d-grid gap-3">
                <?php csrf_field() ?>
                <?php if ($registering): ?>
                    <div><label class="form-label" for="university_id">University ID</label>
                        <input class="form-control" id="university_id" name="university_id" autocomplete="username" placeholder="e.g. CB24001"
                            value="<?= e(input('university_id')) ?>" maxlength="20" required></div>
                    <div><label class="form-label" for="full_name">Full name</label>
                        <input class="form-control" id="full_name" name="full_name" autocomplete="name" value="<?= e(input('full_name')) ?>" maxlength="100" required></div>
                    <div><label class="form-label" for="email">University email</label>
                        <input class="form-control" type="email" id="email" name="email" autocomplete="email" value="<?= e(input('email')) ?>" maxlength="100" required></div>
                    <div><?php password_field('password', 'Password', 'new-password', 'At least 8 characters') ?></div>
                    <div><?php password_field('confirm_password', 'Confirm password', 'new-password') ?></div>
                <?php elseif ($resetting): ?>
                    <div><?php password_field('password', 'New password', 'new-password', 'At least 8 characters') ?></div>
                    <div><?php password_field('confirm_password', 'Confirm new password', 'new-password') ?></div>
                <?php else: ?>
                    <div><label class="form-label" for="identifier">University ID or email</label>
                        <input class="form-control" id="identifier" name="identifier" autocomplete="username" placeholder="e.g. CB24001"
                            value="<?= e(input('identifier')) ?>" maxlength="100" required></div>
                    <?php if (!$forgot): ?>
                        <div><?php password_field('password', 'Password', 'current-password', 'Enter your password') ?>
                            <p class="text-end mt-2 mb-0"><a class="small fw-semibold" href="<?= e(page_url('forgot-password')) ?>">Forgot password?</a></p></div>
                    <?php endif ?>
                <?php endif ?>
                <button type="submit" class="btn btn-primary auth-submit"><?= e($button) ?></button>
            </form>
            <?php endif ?>
            <p class="border-top text-body-secondary mt-4 mb-0 pt-3">
                <?= $page === 'login' ? 'New to MyFKLab?' : ($registering ? 'Already have an account?' : 'Remember your password?') ?>
                <a class="fw-semibold text-nowrap" href="<?= e(page_url($page === 'login' ? 'register' : 'login')) ?>"><?= $page === 'login' ? 'Create a student account' : 'Sign in' ?></a>
            </p>
        </div>
    </section>
</div>
