<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title><?= e($documentTitle) ?> | MyFKLab</title>
    <?php /* An 80 mm till receipt. app/modules/penalty_pdf.php sets the paper width and trims the height to the content. */ ?>
    <style>
        @page { margin: 5mm 4mm; }
        body { margin: 0; background: #fff; color: #14262d; font: 7.5pt/1.4 'DejaVu Sans', sans-serif; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        td { padding: 0; vertical-align: top; overflow-wrap: break-word; word-wrap: break-word; }
        p { margin: 0; overflow-wrap: break-word; word-wrap: break-word; }
        .mono { font-family: 'DejaVu Sans Mono', monospace; }

        .head { text-align: center; }
        .head img { width: 15pt; height: 21.3pt; }
        .brand { margin-top: 1pt; font-size: 12pt; line-height: 1.2; font-weight: bold; color: #0a4a47; }
        .brand span { color: #0a6b67; }
        .institution { margin-top: 2pt; font-size: 6pt; line-height: 1.35; color: #3e5660; }

        .rule { margin: 5pt 0; border-top: 0.6pt dashed #8a9ea4; height: 0; }
        .rule-solid { margin: 5pt 0; border-top: 0.8pt solid #14262d; height: 0; }

        .title { text-align: center; font-size: 8.5pt; font-weight: bold; letter-spacing: 0.6pt; }
        .status { margin-top: 3pt; text-align: center; }
        .status span { border: 0.8pt solid #14262d; padding: 1pt 6pt; font-size: 7pt; font-weight: bold; letter-spacing: 0.8pt; }

        .caption { margin-bottom: 2pt; font-size: 6pt; font-weight: bold; letter-spacing: 0.6pt; color: #3e5660; }
        .rows td { padding: 1pt 0; }
        .rows .label { width: 42%; color: #3e5660; }
        .rows .value { text-align: right; }
        .stacked { margin-bottom: 2pt; }
        .stacked .label { color: #3e5660; }
        .narrative { margin-top: 2pt; white-space: pre-wrap; }

        .amounts td { padding: 1.5pt 0; }
        .amounts .value { width: 58%; text-align: right; font-family: 'DejaVu Sans Mono', monospace; }
        .total td { padding: 3pt 0 2pt; font-weight: bold; vertical-align: middle; }
        .total .label { font-size: 8pt; letter-spacing: 0.2pt; }
        .total .value { font-size: 11.5pt; }
        .note { margin-top: 3pt; font-size: 6.5pt; color: #3e5660; }

        .qr { margin: 2pt 0 5pt; text-align: center; }
        .qr img { width: 24mm; height: 24mm; }
        .qr p { margin-top: 1pt; font-size: 6pt; color: #3e5660; }

        .foot { text-align: center; font-size: 6pt; line-height: 1.45; color: #3e5660; }
        .foot strong { color: #14262d; }
        .end { margin-top: 4pt; text-align: center; font-size: 6pt; letter-spacing: 1pt; color: #3e5660; }
    </style>
</head>
<body>
    <div class="head">
        <img src="<?= e($logo) ?>" alt="Universiti Malaysia Pahang Al-Sultan Abdullah logo">
        <p class="brand">MyFK<span>Lab</span></p>
        <p class="institution">UNIVERSITI MALAYSIA PAHANG AL-SULTAN ABDULLAH<br>Faculty of Computing</p>
    </div>

    <div class="rule"></div>
    <p class="title"><?= e(strtoupper($documentTitle)) ?></p>
    <p class="status"><span><?= e($penalty['status']) ?></span></p>
    <div class="rule"></div>

    <div class="stacked">
        <p class="label">Penalty reference</p>
        <p class="mono"><strong><?= e($penalty['qr_reference']) ?></strong></p>
    </div>
    <table class="rows">
        <tr><td class="label">Issue date</td><td class="value"><?= e(date_label($penalty['issued_at'], 'd M Y')) ?></td></tr>
        <tr><td class="label">Payment due date</td><td class="value"><?= e(date_label($penalty['due_date'], 'd M Y')) ?></td></tr>
        <?php if ($hasPayment): ?>
            <tr><td class="label">Payment date</td><td class="value"><?= e(date_label($penalty['paid_at'], 'd M Y · g:i A')) ?></td></tr>
        <?php endif ?>
    </table>
    <?php if ($hasPayment): ?>
        <div class="stacked">
            <p class="label">Payment receipt reference</p>
            <p class="mono"><?= e($penalty['payment_receipt']) ?></p>
        </div>
    <?php endif ?>

    <div class="rule"></div>
    <p class="caption">STUDENT</p>
    <table class="rows">
        <tr><td class="label">Student name</td><td class="value"><?= e($penalty['full_name']) ?></td></tr>
        <tr><td class="label">University ID</td><td class="value mono"><?= e($penalty['university_id']) ?></td></tr>
    </table>

    <div class="rule"></div>
    <p class="caption">VIOLATION</p>
    <table class="rows">
        <tr><td class="label">Type</td><td class="value"><?= e(label($penalty['violation_type'])) ?></td></tr>
        <tr><td class="label">Demerit points</td><td class="value"><?= e($penalty['demerit_points']) ?><?= $voided ? ' (originally assessed)' : '' ?></td></tr>
    </table>
    <p class="narrative"><?= e($penalty['description']) ?></p>

    <div class="rule-solid"></div>
    <table class="amounts">
        <tr><td><?= $voided ? 'Original fine amount' : 'Fine amount' ?></td><td class="value"><?= e(money($penalty['fine_amount'])) ?></td></tr>
        <tr><td>Outstanding balance</td><td class="value"><?= e(money($balance)) ?></td></tr>
    </table>
    <div class="rule-solid"></div>
    <table class="amounts total">
        <tr><td class="label"><?= $voided ? 'PAID ON RECORD' : 'TOTAL PAID' ?></td><td class="value"><?= e(money($penalty['paid_amount'])) ?></td></tr>
    </table>
    <div class="rule-solid"></div>

    <?php if ($voided): ?>
        <p class="caption">VOID REASON</p>
        <p class="narrative"><?= e($penalty['void_reason']) ?></p>
        <p class="note">This penalty has been voided. It carries no outstanding balance or active demerit points.</p>
        <div class="rule"></div>
    <?php endif ?>

    <div class="qr">
        <img src="<?= e($qrImage) ?>" alt="QR code for penalty <?= e($penalty['qr_reference']) ?>">
        <p>Scan to open this receipt in MyFKLab (sign-in required)</p>
    </div>

    <div class="foot">
        <p><strong>MyFKLab · Faculty of Computing · UMPSA</strong></p>
        <p>System-generated record</p>
        <p>Verify current status in the MyFKLab portal</p>
    </div>
    <p class="end">* * * END * * *</p>
</body>
</html>
