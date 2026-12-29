<?php
// Module 3 student sections. The same three tabs sit at the top of every student borrowing page, in the order a
// student uses them, so the current place and the way to the other two are always visible.
$borrowingTabs = [
    'equipment' => ['box', 'Borrow equipment'],
    'loans' => ['list', 'My requests'],
    'borrowing-dashboard' => ['chart', 'Borrowing dashboard'],
];
?>
<nav class="borrowing-tabs" aria-label="Equipment borrowing sections">
    <ul class="nav nav-underline">
        <?php foreach ($borrowingTabs as $tabPage => [$tabIcon, $tabLabel]): $tabCurrent = $page === $tabPage; ?>
            <li class="nav-item">
                <a class="nav-link<?= $tabCurrent ? ' active' : '' ?>" href="<?= e(page_url($tabPage)) ?>"<?= $tabCurrent ? ' aria-current="page"' : '' ?>>
                    <?= icon($tabIcon, 18) ?><span><?= e($tabLabel) ?></span></a>
            </li>
        <?php endforeach ?>
    </ul>
</nav>
