<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0c2e35">
    <title><?= e($title) ?> | MyFKLab</title>
    <link rel="stylesheet" href="assets/vendor/bootstrap/bootstrap.min.css">
    <link rel="stylesheet" href="assets/portal.css">
    <script defer src="assets/vendor/bootstrap/bootstrap.bundle.min.js"></script>
    <script defer src="assets/portal.js"></script>
</head>
<body class="<?= $user ? 'portal' : 'guest' ?>">
<a class="skip-link" href="#main">Skip to content</a>
<header class="topbar">
    <div class="topbar-inner">
        <div class="topbar-brand">
            <?php if ($user): ?>
                <button type="button" class="icon-button menu-toggle" aria-label="Toggle navigation" aria-expanded="false"
                    aria-controls="sidebar"><?= icon('menu', 23) ?></button>
            <?php endif ?>
            <a class="brand" href="<?= e(page_url($user ? 'dashboard' : 'login')) ?>" aria-label="MyFKLab home, Faculty of Computing, Universiti Malaysia Pahang Al-Sultan Abdullah">
                <span class="brand-mark"><img src="assets/brand/umpsa-emblem.png" alt="" width="130" height="188"></span>
                <span>MyFK<span class="brand-accent">Lab</span><small>Faculty of Computing</small></span>
            </a>
        </div>
        <?php if ($user): ?>
            <a class="top-profile" href="<?= e(page_url('profile')) ?>" aria-label="<?= e('My profile, ' . $user['full_name']) ?>">
                <span class="avatar"><?= e(initials($user['full_name'])) ?></span>
                <span class="top-profile-text"><?= e($user['full_name']) ?><small><?= e(ROLES[$user['role']]) ?></small></span>
            </a>
        <?php else: ?>
            <span class="campus-mark">UMPSA <span></span> Pekan campus</span>
        <?php endif ?>
    </div>
</header>
<?php if ($user): ?>
    <?php
    $navigation = [
        'dashboard' => ['dashboard', 'Overview', ['dashboard']],
        'spaces' => ['flask', 'Lab reservations', ['spaces', 'bookings']],
        'venues' => ['pin', 'Labs and spaces', ['venues']],
        'inventory' => ['box', 'Equipment inventory', ['inventory']],
        // Students browse the catalogue; technical staff work from the borrowing records (the desk).
        ...($user['role'] === 'TECHNICAL_STAFF'
            ? ['loans' => ['swap', 'Borrowing desk', ['loans', 'equipment']]]
            : ['equipment' => ['swap', 'Equipment borrowing', ['equipment', 'loans']]]),
        'borrowing-dashboard' => ['chart', 'Borrowing dashboard', ['borrowing-dashboard']],
        'clearance' => ['shield', 'Borrowing clearance', ['clearance']],
        'penalties' => ['list', $user['role'] === 'LAB_ADMIN' ? 'Penalty reports' : 'Penalties', ['penalties']],
        'accounts' => ['users', 'User accounts', ['accounts']],
        'profile' => ['user', 'My profile', ['profile']],
    ];
    ?>
    <div class="workspace">
        <aside class="sidebar" id="sidebar">
            <nav class="sidebar-nav" aria-label="Portal navigation">
                <p class="nav-caption">Workspace</p>
                <?php foreach ($navigation as $navPage => [$symbol, $navLabel, $related]): ?>
                    <?php if (!in_array($user['role'], $routes[$navPage][2], true)) continue; ?>
                    <?php if ($navPage === 'profile'): ?><p class="nav-caption nav-separator">Account</p><?php endif ?>
                    <a class="nav-link<?= in_array($page, $related, true) ? ' is-current' : '' ?>"
                        href="<?= e(page_url($navPage)) ?>" <?= $page === $navPage ? 'aria-current="page"' : '' ?>>
                        <?= icon($symbol, 19) ?> <span><?= e($navLabel) ?></span>
                    </a>
                <?php endforeach ?>
            </nav>
            <div class="sidebar-bottom">
                <form action="<?= e(page_url('logout')) ?>" method="post">
                    <?php csrf_field() ?>
                    <button type="submit" class="nav-link"><?= icon('logout', 19) ?> Sign out</button>
                </form>
                <p>UMPSA · Pekan campus</p>
            </div>
        </aside>
        <main class="portal-main" id="main">
            <?= $content ?>
            <footer class="portal-footer">MyFKLab <span>Faculty of Computing · UMPSA</span></footer>
        </main>
    </div>
<?php else: ?>
    <main class="guest-main" id="main"><?= $content ?></main>
    <footer class="guest-footer"><span>MyFKLab · Faculty of Computing, UMPSA</span><span>Laboratory resource portal</span></footer>
<?php endif ?>
</body>
</html>
