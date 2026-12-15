<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title><?= e($documentTitle) ?> | MyFKLab</title>
    <style>
        @page { margin: 13mm 13mm 18mm; }
        body { margin: 0; background: #fff; font: 9pt/1.35 'DejaVu Sans', sans-serif; color: #172e37; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        td { vertical-align: top; overflow-wrap: break-word; }
        p { margin: 0; }
        .masthead { border-top: 2px solid #c8a858; border-bottom: 1px solid #dce6e7; padding: 8pt 0 9pt; }
        .masthead table, .document-heading { table-layout: auto; }
        .mark { width: 36pt; }
        .mark img { width: 29pt; height: 29pt; background: #114641; border-radius: 5pt; }
        .institution { color: #315c5e; font-size: 7pt; font-weight: bold; line-height: 1.3; }
        .faculty { font-size: 8pt; color: #435c63; }
        .brand { text-align: right; width: 80pt; font-size: 15pt; font-weight: bold; color: #114641; }
        h1 { margin: 11pt 0 3pt; font-size: 19pt; line-height: 1.15; color: #103d3b; }
        h2 { margin: 0 0 4pt; color: #134e4a; font-size: 9pt; page-break-after: avoid; }
        .ref { font-weight: bold; }
        .subtitle { font-size: 8.5pt; color: #435c63; overflow-wrap: break-word; }
        .status { padding-top: 11pt; text-align: right; width: 68pt; }
        .badge { display: inline-block; padding: 4pt 9pt; border-radius: 4pt; font-size: 8pt; font-weight: bold; }
        .issued { color: #61450d; background: #f6edd1; }
        .paid { color: #07534d; background: #e6f3ed; }
        .void { color: #4b525a; background: #eaeef0; }
        .section { margin-top: 10pt; }
        .details { background: #f4f8f7; border: 1px solid #e1eae7; }
        .details td { padding: 4pt 8pt; }
        .field { display: block; font-size: 7pt; color: #435c63; }
        .value { display: block; font-size: 9pt; font-weight: bold; }
        .summary { page-break-inside: avoid; }
        .summary td { padding: 4pt 8pt; border-bottom: 1px solid #e1eae7; }
        .summary .amount { text-align: right; width: 38%; font-weight: bold; }
        .summary .total td { background: #e6f2ef; border-top: 1px solid #89b1aa; border-bottom: 0; color: #104943; font-weight: bold; }
        .narrative { margin-top: 3pt; white-space: pre-wrap; overflow-wrap: break-word; }
        .void-copy { margin-top: 6pt; font-size: 8pt; color: #435c63; }
        .footer { position: fixed; left: 0; right: 0; bottom: -9mm; border-top: 1px solid #dce6e7; padding-top: 5pt; font-size: 7pt; color: #435c63; }
        .footer-label { color: #114641; font-weight: bold; }
    </style>
</head>
<body>
    <footer class="footer"><span class="footer-label">MyFKLab · Faculty of Computing · UMPSA</span><br>System-generated record · Verify current status in the MyFKLab portal</footer>
    <header class="masthead">
        <table><tr>
            <td class="mark"><img src="<?= e($logo) ?>" alt="MyFKLab mark"></td>
            <td><div class="institution">UNIVERSITI MALAYSIA PAHANG AL-SULTAN ABDULLAH</div><div class="faculty">Faculty of Computing</div></td>
            <td class="brand">MyFKLab</td>
        </tr></table>
    </header>
    <table class="document-heading"><tr>
        <td><h1><?= e($documentTitle) ?></h1><p class="subtitle">Penalty reference <span class="ref"><?= e($penalty['qr_reference']) ?></span></p></td>
        <td class="status"><span class="badge <?= e(strtolower($penalty['status'])) ?>"><?= e($penalty['status']) ?></span></td>
    </tr></table>

    <section class="section">
        <h2>Student and penalty details</h2>
        <table class="details">
            <tr>
                <td><span class="field">Student name</span><span class="value"><?= e($penalty['full_name']) ?></span></td>
                <td><span class="field">University ID</span><span class="value"><?= e($penalty['university_id']) ?></span></td>
            </tr>
            <tr>
                <td><span class="field">Issue date</span><span class="value"><?= e(date_label($penalty['issued_at'], 'd M Y')) ?></span></td>
                <td><span class="field">Payment due date</span><span class="value"><?= e(date_label($penalty['due_date'], 'd M Y')) ?></span></td>
            </tr>
            <?php if ($hasPayment): ?>
                <tr>
                    <td><span class="field">Payment receipt reference</span><span class="value"><?= e($penalty['payment_receipt']) ?></span></td>
                    <td><span class="field">Payment date</span><span class="value"><?= e(date_label($penalty['paid_at'], 'd M Y · g:i A')) ?></span></td>
                </tr>
            <?php endif ?>
        </table>
    </section>

    <section class="section summary">
        <h2>Payment summary</h2>
        <table>
            <tr><td><?= $voided ? 'Original fine amount' : 'Fine amount' ?></td><td class="amount"><?= e(money($penalty['fine_amount'])) ?></td></tr>
            <tr><td><?= $voided ? 'Amount paid on record' : 'Amount paid' ?></td><td class="amount"><?= e(money($penalty['paid_amount'])) ?></td></tr>
            <tr class="total"><td>Outstanding balance</td><td class="amount"><?= e(money($balance)) ?></td></tr>
        </table>
    </section>

    <section class="section">
        <h2>Violation details</h2>
        <p><strong><?= e(label($penalty['violation_type'])) ?></strong> · <?= e($penalty['demerit_points']) ?> demerit points<?= $voided ? ' originally assessed' : '' ?></p>
        <p class="narrative"><?= e($penalty['description']) ?></p>
    </section>

    <?php if ($voided): ?>
        <section class="section">
            <h2>Void reason</h2>
            <p class="narrative"><?= e($penalty['void_reason']) ?></p>
            <p class="void-copy">This penalty has been voided. It carries no outstanding balance or active demerit points.</p>
        </section>
    <?php endif ?>
</body>
</html>
