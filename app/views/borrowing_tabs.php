<?php
declare(strict_types=1);
require_once __DIR__ . '/module1_ui.php';

// Bootstrap building blocks shared by the Module 3 pages.

// The three student sections, in the order a student uses them. They sit at the top of every student borrowing page.
function borrowing_tabs(string $page): void
{
    $tabs = [
        'equipment' => ['box', 'Borrow equipment'],
        'loans' => ['list', 'My requests'],
        'borrowing-dashboard' => ['chart', 'Borrowing dashboard'],
    ];
    ?>
    <nav class="nav nav-tabs flex-nowrap mb-4 d-print-none borrowing-tabs" aria-label="Equipment borrowing sections">
        <?php foreach ($tabs as $tabPage => [$symbol, $name]): $current = $page === $tabPage; ?>
            <a class="nav-link flex-fill flex-sm-grow-0 flex-column flex-sm-row justify-content-center gap-1 gap-sm-2 px-2 px-sm-3 text-center<?= $current ? ' active' : '' ?>"
                href="<?= e(page_url($tabPage)) ?>"<?= $current ? ' aria-current="page"' : '' ?>><?= icon($symbol, 18) ?><span><?= e($name) ?></span></a>
        <?php endforeach ?>
    </nav>
    <?php
}

function borrowing_empty(string $message): void
{
    ?>
    <p class="d-flex justify-content-center align-items-center gap-2 px-3 py-4 text-body-secondary"><?= icon('list', 20) ?><span><?= e($message) ?></span></p>
    <?php
}

// The photo of a unit. portal.js looks for "equipment-photo" and shows the symbol when a photo cannot load.
function borrowing_photo(array $photo, string $modelName, bool $eager, string $class): void
{
    ?>
    <figure class="ratio ratio-4x3 bg-body-tertiary overflow-hidden mb-0 <?= e($class) ?> equipment-photo<?= $photo['src'] === '' ? ' is-fallback' : '' ?>">
        <?php if ($photo['src'] !== ''): ?>
            <img class="object-fit-cover" src="<?= e($photo['src']) ?>" alt="<?= e($photo['alt']) ?>" width="800" height="600"
                loading="<?= $eager ? 'eager' : 'lazy' ?>" decoding="async">
        <?php endif ?>
        <span class="photo-fallback small text-body-secondary" role="img" aria-label="<?= e('No photograph available for ' . $modelName) ?>"><?= icon($photo['symbol'], 40) ?><span>Photo unavailable</span></span>
    </figure>
    <?php
}
