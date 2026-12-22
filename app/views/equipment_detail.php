<?php
// Equipment details for one unit: shown in the catalogue dialog and on the equipment reference page.
// Expects $row (from equipment.php), $unit, $staff and $slot.
?>
<div class="equipment-detail">
    <?php equipment_picture($row['photo'], $unit['model_name'], false) ?>
    <div class="equipment-detail-body">
        <div class="equipment-status"><?= $row['badge'] ?></div>
        <h3 class="equipment-detail-name"><?= e($unit['model_name']) ?></h3>
        <?php if ($row['reason'] !== ''): ?><p class="equipment-reason"><?= e($row['reason']) ?></p><?php endif ?>
        <dl class="record-meta">
            <div><dt>Category</dt><dd><?= e($unit['category']) ?></dd></div>
            <div><dt>Asset tag</dt><dd><span class="ref"><?= e($unit['asset_tag']) ?></span></dd></div>
            <div><dt>Laboratory</dt><dd><?= e($unit['lab_name']) ?></dd></div>
            <?php if (($unit['manufacturer'] ?? '') !== ''): ?><div><dt>Manufacturer</dt><dd><?= e($unit['manufacturer']) ?></dd></div><?php endif ?>
            <div><dt>Description</dt><dd><?= e($unit['specifications']) ?></dd></div>
            <div><dt>Owner</dt><dd><?= e($unit['owner']) ?></dd></div>
            <div><dt>Equipment status</dt><dd><?= badge($unit['service_status']) ?></dd></div>
            <?php if ($staff): ?><div><dt>Approval</dt><dd><?= badge($unit['approval_status']) ?></dd></div><?php endif ?>
            <div><dt><?= $slot ? 'Available for your dates' : 'Available now' ?></dt><dd><?= $unit['available'] ? 'Yes' : 'No' ?></dd></div>
            <?php if ($unit['qr_reference']): ?><div><dt>Equipment reference</dt><dd><span class="ref"><?= e($unit['qr_reference']) ?></span></dd></div><?php endif ?>
        </dl>
        <?php if ($row['photo']['credit'] !== ''): ?><p class="photo-credit"><?= e($row['photo']['credit']) ?></p><?php endif ?>
    </div>
</div>
