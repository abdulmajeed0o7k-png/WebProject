<?php
// Equipment QR destination (FR106). Any signed-in role can look up an approved unit by its reference.
require_once __DIR__ . '/module1_ui.php';
$reference = strtoupper(input('reference', $_GET));
$unit = null;
if ($reference !== '') {
    $unit = unit_record('qr_reference', $reference);
    if (!$unit || $unit['approval_status'] !== 'APPROVED') {
        throw new HttpError('No approved equipment unit matches this reference.', 404);
    }
}
module1_heading('Equipment details', 'Enter an equipment reference to see the unit, its location and whether it is available now.');
?>
<form method="get" action="index.php" class="card card-body flex-grow-0 mb-3 d-print-none">
    <input type="hidden" name="page" value="asset">
    <div class="row g-3 align-items-end">
        <div class="col-sm-8 col-lg-6"><label class="form-label" for="reference">Equipment reference</label>
            <input class="form-control" id="reference" name="reference" value="<?= e($reference) ?>" placeholder="e.g. EQ-DEMO-501" maxlength="64" required></div>
        <div class="col-sm-4 col-lg-auto"><button type="submit" class="btn btn-primary w-100">Find unit</button></div>
    </div>
</form>
<?php if ($unit): ?>
    <?php $available = unit_available_now($unit); ?>
    <div class="row g-3">
        <section class="col-lg-7"><div class="card h-100"><div class="card-body p-md-4">
            <div class="d-flex align-items-center gap-3 mb-3"><span class="tile-icon tile-blue"><?= icon('box', 22) ?></span>
                <div><h2 class="card-title"><?= e($unit['model_name']) ?></h2><p class="card-text mb-0"><?= e($unit['category']) ?> · <span class="ref font-monospace"><?= e($unit['asset_tag']) ?></span></p></div></div>
            <?php module1_details([
                'Specifications' => e($unit['specifications']),
                'Manufacturer' => e($unit['manufacturer'] ?: '—'),
                'Owner' => e($unit['owner']),
                'Location' => e($unit['lab_name']) . '<small class="d-block fw-normal text-body-secondary">' . e($unit['location']) . '</small>',
                'Service condition' => badge($unit['service_status']),
                'Approval' => badge($unit['approval_status']),
                'Current availability' => badge($available ? 'AVAILABLE' : 'UNAVAILABLE', $available ? 'Available now' : 'Not available now'),
            ]) ?>
            <?php if ($user['role'] === 'TECHNICAL_STAFF'): ?>
                <a class="btn btn-outline-primary mt-3 d-print-none" href="<?= e(page_url('inventory', ['unit' => $unit['equipment_id']])) ?>">Open inventory record</a>
            <?php elseif ($user['role'] === 'STUDENT' && $available): ?>
                <a class="btn btn-primary mt-3 d-print-none" href="<?= e(page_url('equipment', ['q' => $unit['asset_tag']])) ?>">Borrow this equipment</a>
            <?php endif ?>
        </div></div></section>
        <section class="col-lg-5"><div class="card h-100"><div class="card-body p-md-4 d-flex align-items-center justify-content-center">
            <?php qr_code(page_url('asset', ['reference' => $unit['qr_reference']]), $unit['qr_reference'], 'Equipment QR tag'); ?>
        </div></div></section>
    </div>
<?php endif ?>
