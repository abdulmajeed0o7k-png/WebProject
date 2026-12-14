<?php
// Equipment QR destination (FR106). Any signed-in role can look up an approved unit by its reference.
$reference = strtoupper(input('reference', $_GET));
$unit = null;
if ($reference !== '') {
    $unit = unit_record('qr_reference', $reference);
    if (!$unit || $unit['approval_status'] !== 'APPROVED') {
        throw new HttpError('No approved equipment unit matches this reference.', 404);
    }
}
page_heading('Equipment details', 'Scan an equipment QR tag or type its reference to see the unit, its location and whether it is available now.');
?>
<form method="get" action="index.php" class="panel filters compact-filter">
    <input type="hidden" name="page" value="asset">
    <div><label for="reference">Equipment reference</label>
        <input id="reference" name="reference" value="<?= e($reference) ?>" placeholder="e.g. EQ-DEMO-501" maxlength="64" required></div>
    <button type="submit" class="button">Find unit</button>
    <button type="button" class="button button-secondary" data-scan>Scan with camera</button>
    <p class="scan-status" role="status"></p>
    <video class="scan-video" hidden muted playsinline></video>
</form>
<script defer src="assets/scan.js"></script>
<?php if ($unit): ?>
    <?php $available = unit_available_now($unit); ?>
    <div class="detail-grid">
        <section class="panel panel-padding">
            <div class="panel-heading"><span class="tile-icon tile-blue"><?= icon('box', 22) ?></span>
                <div><h2><?= e($unit['model_name']) ?></h2><p><?= e($unit['category']) ?> · <?= e($unit['asset_tag']) ?></p></div></div>
            <dl class="record-meta">
                <div><dt>Specifications</dt><dd><?= e($unit['specifications']) ?></dd></div>
                <div><dt>Manufacturer</dt><dd><?= e($unit['manufacturer'] ?: '—') ?></dd></div>
                <div><dt>Owner</dt><dd><?= e($unit['owner']) ?></dd></div>
                <div><dt>Location</dt><dd><?= e($unit['lab_name']) ?><small> · <?= e($unit['location']) ?></small></dd></div>
                <div><dt>Service condition</dt><dd><?= badge($unit['service_status']) ?></dd></div>
                <div><dt>Approval</dt><dd><?= badge($unit['approval_status']) ?></dd></div>
                <div><dt>Current availability</dt><dd><?= badge($available ? 'AVAILABLE' : 'UNAVAILABLE', $available ? 'Available now' : 'Not available now') ?></dd></div>
            </dl>
            <?php if ($user['role'] === 'TECHNICAL_STAFF'): ?>
                <a class="button button-secondary" href="<?= e(page_url('inventory', ['unit' => $unit['equipment_id']])) ?>">Open inventory record</a>
            <?php elseif ($user['role'] === 'STUDENT' && $available): ?>
                <a class="button" href="<?= e(page_url('equipment', ['q' => $unit['asset_tag']])) ?>">Borrow this equipment</a>
            <?php endif ?>
        </section>
        <section class="panel panel-padding">
            <?php qr_code(page_url('asset', ['reference' => $unit['qr_reference']]), $unit['qr_reference'], 'Equipment QR tag'); ?>
        </section>
    </div>
<?php endif ?>
