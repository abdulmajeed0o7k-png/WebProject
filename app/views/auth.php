<?php $registering = $page === 'register'; ?>
<div class="auth-shell">
    <section class="auth-image" aria-label="Campus illustration">
        <div class="auth-image-top"><span class="image-tag"><?= icon('pin', 16) ?> Pekan, Pahang</span></div>
        <div class="auth-image-copy">
            <h2>Your campus labs,<br>in one place.</h2>
            <p>Reserve lab spaces, borrow equipment, and keep track of your laboratory activity.</p>
        </div>
    </section>
    <section class="auth-card" aria-labelledby="auth-heading">
        <div class="auth-card-inner">
            <img class="auth-logo" src="assets/brand/umpsa-logo.png" width="365" height="273"
                alt="Universiti Malaysia Pahang Al-Sultan Abdullah (UMPSA)">
            <h1 id="auth-heading"><?= $registering ? 'Create your account' : 'Sign in to MyFKLab' ?></h1>
            <p class="auth-subtitle"><?= $registering
                ? 'Student accounts require approval before you can sign in.'
                : 'Use your university ID or registered email to access the Faculty of Computing lab portal.' ?></p>
            <?php if (!$registering && input('signed_out', $_GET) === '1' && $message === '') $message = 'You have been signed out.'; ?>
            <?php require __DIR__ . '/notice.php' ?>
            <form action="<?= e(page_url($page)) ?>" method="post" class="stack-form">
                <?php csrf_field() ?>
                <?php if ($registering): ?>
                    <label for="university_id">University ID</label>
                    <input id="university_id" name="university_id" autocomplete="username" placeholder="e.g. CB24001"
                        value="<?= e(input('university_id')) ?>" maxlength="20" required>
                    <label for="full_name">Full name</label>
                    <input id="full_name" name="full_name" autocomplete="name" value="<?= e(input('full_name')) ?>" maxlength="100" required>
                    <label for="email">University email</label>
                    <input type="email" id="email" name="email" autocomplete="email" value="<?= e(input('email')) ?>" maxlength="100" required>
                    <?php password_field('password', 'Password', 'new-password', 'At least 8 characters') ?>
                    <?php password_field('confirm_password', 'Confirm password', 'new-password') ?>
                <?php else: ?>
                    <label for="identifier">University ID or email</label>
                    <input id="identifier" name="identifier" autocomplete="username" placeholder="e.g. CB24001"
                        value="<?= e(input('identifier')) ?>" maxlength="100" required>
                    <?php password_field('password', 'Password', 'current-password', 'Enter your password') ?>
                <?php endif ?>
                <button type="submit" class="button auth-submit"><?= $registering ? 'Submit registration' : 'Sign in' ?></button>
            </form>
            <p class="auth-switch">
                <?= $registering ? 'Already have an account?' : 'New to MyFKLab?' ?>
                <a href="<?= e(page_url($registering ? 'login' : 'register')) ?>"><?= $registering ? 'Sign in' : 'Create a student account' ?></a>
            </p>
        </div>
    </section>
</div>
