<?php
// Equipment details for one unit: shown in the catalogue dialog and on the equipment reference page.
// Expects $row (from equipment.php), $unit, $staff and $slot.
$details = [
    'Category' => e($unit['category']),
    'Asset tag' => '<span class="ref">' . e($unit['asset_tag']) . '</span>',
    'Laboratory' => e($unit['lab_name']),
];
if (($unit['manufacturer'] ?? '') !== '') $details['Manufacturer'] = e($unit['manufacturer']);
$details += [
    'Description' => e($unit['specifications']),
    'Owner' => e($unit['owner']),
    'Equipment status' => badge($unit['service_status']),
];
if ($staff) $details['Approval'] = badge($unit['approval_status']);
$details[$slot ? 'Available for your dates' : 'Available now'] = $unit['available'] ? 'Yes' : 'No';
if ($unit['qr_reference']) $details['Equipment reference'] = '<span class="ref">' . e($unit['qr_reference']) . '</span>';
?>
<div class="row g-4">
    <div class="col-sm-5"><?php borrowing_photo($row['photo'], $unit['model_name'], false, 'border rounded') ?></div>
    <div class="col-sm-7">
        <div class="mb-2"><?= $row['badge'] ?></div>
        <h3 class="h4 fw-semibold mb-0"><?= e($unit['model_name']) ?></h3>
        <?php if ($row['reason'] !== ''): ?><p class="small mt-2 <?= $row['state'] === 'unavailable' ? 'text-danger' : 'text-body-secondary' ?>"><?= e($row['reason']) ?></p><?php endif ?>
        <div class="mt-3"><?php module1_details($details) ?></div>
        <?php if ($row['photo']['credit'] !== ''): ?><p class="small text-body-secondary mt-3"><?= e($row['photo']['credit']) ?></p><?php endif ?>
    </div>
</div>
