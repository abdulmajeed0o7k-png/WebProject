<?php
declare(strict_types=1);

// Bootstrap building blocks shared by the Module 1 pages.
function module1_heading(string $title, string $subtitle, ?string $link = null, ?string $action = null, bool $primary = false): void
{
    ?>
    <header class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
        <div><h1 class="mb-1"><?= e($title) ?></h1><p class="text-body-secondary mb-0"><?= e($subtitle) ?></p></div>
        <?php if ($link !== null): ?><a class="btn <?= $primary ? 'btn-primary' : 'btn-outline-primary' ?> d-print-none" href="<?= e($link) ?>"><?= e($action) ?></a><?php endif ?>
    </header>
    <?php
}

function module1_alerts(string $error, string $message): void
{
    ?>
    <?php if ($error !== ''): ?><div class="alert alert-danger" role="alert"><?= icon('alert', 18) ?><span><?= e($error) ?></span></div><?php endif ?>
    <?php if ($message !== ''): ?><div class="alert alert-success" role="status"><?= icon('check', 18) ?><span><?= e($message) ?></span></div><?php endif ?>
    <?php
}

// $tabs maps each link to its name.
function module1_tabs(array $tabs, string $current, string $caption): void
{
    ?>
    <nav class="nav nav-tabs mb-3 d-print-none" aria-label="<?= e($caption) ?>">
        <?php foreach ($tabs as $link => $name): ?>
            <a class="nav-link<?= $link === $current ? ' active' : '' ?>" href="<?= e($link) ?>"<?= $link === $current ? ' aria-current="page"' : '' ?>><?= e($name) ?></a>
        <?php endforeach ?>
    </nav>
    <?php
}

// $rows maps each label to HTML that the caller has already escaped with e().
function module1_details(array $rows): void
{
    ?>
    <dl class="mb-0">
        <?php foreach ($rows as $name => $html): ?>
            <div class="row g-0 py-2 border-bottom"><dt class="col-5 col-sm-4 pe-2 text-body-secondary"><?= e($name) ?></dt>
                <dd class="col-7 col-sm-8 mb-0 fw-medium text-break"><?= $html ?></dd></div>
        <?php endforeach ?>
    </dl>
    <?php
}

function module1_history(string $title, array $events, string $empty): void
{
    ?>
    <section class="mt-4 pt-2"><h2 class="mb-3"><?= e($title) ?></h2>
        <div class="card table-responsive table-wrap">
            <?php if (!$events) empty_state($empty); ?>
            <?php if ($events): ?><table class="table table-hover">
                <thead><tr><th scope="col">When</th><th scope="col">By</th><th scope="col">Action</th><th scope="col">Details</th></tr></thead>
                <tbody><?php foreach ($events as $event): ?><tr>
                    <td><?= e(date_label($event['created_at'])) ?></td><td><?= e($event['full_name'] ?? 'System') ?></td>
                    <td><?= e(label($event['action'])) ?></td><td class="text-break"><?= e($event['description']) ?></td>
                </tr><?php endforeach ?></tbody>
            </table><?php endif ?>
        </div>
    </section>
    <?php
}

// The result count, with a link that clears the search but keeps the status tab.
function module1_results(int $count, string $noun, bool $searching, string $clearLink): void
{
    ?>
    <div class="d-flex flex-wrap align-items-center gap-3 mb-2">
        <p class="text-body-secondary mb-0" role="status"><?= e($count . ' ' . $noun . ($count === 1 ? '' : 's') . ($searching ? ' found' : '')) ?></p>
        <?php if ($searching): ?><a class="text-link d-print-none" href="<?= e($clearLink) ?>">Clear search</a><?php endif ?>
    </div>
    <?php
}
