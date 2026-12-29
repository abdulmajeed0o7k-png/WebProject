<?php
// Module 1 on the overview: one single-table count and three joined counts (FR107). Technical Staff also see clearance.
$serviceCounts = array_fill_keys(['SERVICEABLE', 'MAINTENANCE', 'MISSING', 'ARCHIVED'], 0);
foreach (query('SELECT service_status, COUNT(*) AS units FROM equipment GROUP BY service_status')->fetchAll() as $row) {
    $serviceCounts[$row['service_status']] = (int) $row['units'];
}
$serviceRows = array_combine(array_map('label', array_keys($serviceCounts)), $serviceCounts);
$clearanceStaff = $role === 'TECHNICAL_STAFF';
$programmeRows = !$clearanceStaff ? [] : query("SELECT COALESCE(NULLIF(u.programme, ''), 'Programme not recorded') AS programme, COUNT(*) AS students
    FROM borrowing_clearances c JOIN users u ON u.user_id = c.student_id
    WHERE c.status = 'APPROVED' AND u.role = 'STUDENT' AND u.account_status = 'ACTIVE'
    AND c.clearance_id = (SELECT MAX(latest.clearance_id) FROM borrowing_clearances latest WHERE latest.student_id = c.student_id)
    GROUP BY programme ORDER BY students DESC, programme")->fetchAll(PDO::FETCH_KEY_PAIR);
$labRows = query("SELECT l.lab_name, COUNT(*) AS units FROM equipment e JOIN labs l ON l.lab_id = e.lab_id
    WHERE e.service_status <> 'ARCHIVED' GROUP BY l.lab_id, l.lab_name ORDER BY units DESC, l.lab_name")->fetchAll(PDO::FETCH_KEY_PAIR);
$categoryRows = query("SELECT m.category, COUNT(*) AS units FROM equipment e JOIN equipment_models m ON m.model_id = e.model_id
    WHERE e.service_status <> 'ARCHIVED' GROUP BY m.category ORDER BY units DESC, m.category")->fetchAll(PDO::FETCH_KEY_PAIR);
?>
<section class="section-block" id="equipment" aria-labelledby="equipment-heading">
    <div class="section-header"><div><span class="module-label">Module 1</span><h2 id="equipment-heading"><?= $clearanceStaff ? 'Equipment and clearance reports' : 'Equipment reports' ?></h2>
        <p>Physical units by service condition, laboratory and category<?= $clearanceStaff ? ', and students whose latest clearance is approved, by programme' : '' ?>.</p></div>
        <a class="text-link" href="<?= e(page_url('inventory')) ?>">Open equipment inventory</a></div>
    <div class="row row-cols-1 row-cols-lg-2 g-3" data-fit-labels>
        <div class="col d-grid"><?php report_chart('Units by service condition', 'Each physical unit is counted once (equipment table).', $serviceRows, 'Units', 'No equipment units are registered.', null, 'bar'); ?></div>
        <?php if ($clearanceStaff): ?><div class="col d-grid"><?php report_chart('Approved borrowers by programme', 'Latest clearance approved and account active (clearances joined with users).', $programmeRows, 'Students', 'No students currently hold approved borrowing clearance.', null, 'bar'); ?></div><?php endif ?>
        <div class="col d-grid"><?php report_chart('Equipment units by laboratory', 'Units by home laboratory, without archived units (equipment joined with labs).', $labRows, 'Units', 'No current equipment units are registered.', null, 'bar'); ?></div>
        <div class="<?= $clearanceStaff ? 'col' : 'col-lg-12' ?> d-grid"><?php report_chart('Equipment units by category', 'Units by model category, without archived units (equipment joined with equipment models).', $categoryRows, 'Units', 'No current equipment units are registered.', null, 'bar'); ?></div>
    </div>
</section>
