<?php
$recording = $action === 'record';
$formParams = ['action' => $action];
if (!$recording) {
    $violationId = requested_incident_id();
    $incident = query('SELECT v.violation_type, v.description, v.occurred_at, v.status, u.full_name, u.university_id, p.penalty_id
        FROM violations v JOIN users u USING (user_id) LEFT JOIN penalties p USING (violation_id)
        WHERE v.violation_id = ?', [$violationId])->fetch();
    if (!$incident) {
        throw new HttpError('This incident could not be found.', 404);
    }
    $formParams['violation_id'] = $violationId;
}
page_heading($recording ? 'Record incident' : 'Issue penalty',
    $recording ? 'Add a student violation to the Incident register.'
        : $incident['full_name'] . ' (' . $incident['university_id'] . ')',
    page_url('penalties'), 'Back to penalties');
?>
<?php require __DIR__ . '/notice.php' ?>
<section class="panel panel-padding form-panel" aria-label="<?= $recording ? 'Incident details' : 'Penalty details' ?>">
    <?php if (!$recording): ?>
        <p><strong><?= e(label($incident['violation_type'])) ?></strong> · <?= e(date_label($incident['occurred_at'])) ?></p>
        <p><?= e($incident['description']) ?></p>
        <?php if ($incident['status'] !== 'OPEN' || $incident['penalty_id'] !== null): ?>
            <?php if ($error === ''): ?><p>This incident is no longer open for penalty issuance.</p><?php endif ?>
        <?php endif ?>
    <?php endif ?>
    <?php if ($recording || ($incident['status'] === 'OPEN' && $incident['penalty_id'] === null)): ?>
        <form action="<?= e(page_url('penalties', $formParams)) ?>" method="post" class="stack-form">
            <?php csrf_field() ?>
            <?php if ($recording): ?>
                <label for="university_id">Student university ID</label>
                <input id="university_id" name="university_id" value="<?= e(input('university_id')) ?>" maxlength="20" required>
                <label for="violation_type">Violation type</label>
                <select id="violation_type" name="violation_type" required>
                    <?php $selectedType = input('violation_type') ?: 'POLICY_BREACH'; ?>
                    <?php foreach (array_keys(VIOLATION_DEMERIT_POINTS) as $type): ?>
                        <option value="<?= e($type) ?>" <?= $selectedType === $type ? 'selected' : '' ?>><?= e(label($type)) ?></option>
                    <?php endforeach ?>
                </select>
                <label for="description">Description</label>
                <textarea id="description" name="description" rows="4" maxlength="4000" required><?= e(input('description')) ?></textarea>
            <?php else: ?>
                <label for="fine_amount">Fine amount (RM)</label>
                <input id="fine_amount" name="fine_amount" inputmode="decimal" pattern="[0-9]{1,8}(\.[0-9]{1,2})?"
                    value="<?= e(input('fine_amount')) ?>" maxlength="11" required>
                <label for="demerit_points">Demerit points</label>
                <input id="demerit_points" value="<?= e(VIOLATION_DEMERIT_POINTS[$incident['violation_type']]) ?>" readonly>
                <label for="due_date">Due date</label>
                <input type="date" id="due_date" name="due_date" min="<?= e(date('Y-m-d')) ?>" max="9999-12-31"
                    value="<?= e(input('due_date')) ?>" required>
            <?php endif ?>
            <div><button type="submit" class="button"><?= $recording ? 'Record incident' : 'Issue penalty' ?></button></div>
        </form>
    <?php endif ?>
</section>
