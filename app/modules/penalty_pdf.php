<?php
declare(strict_types=1);

use Dompdf\Dompdf;
use Dompdf\Options;

function penalty_document_pdf(array $penalty): string
{
    $library = dirname(__DIR__) . '/vendor/dompdf';
    require_once $library . '/autoload.inc.php';

    $documentTitle = match ($penalty['status']) {
        'ISSUED' => 'Penalty Notice',
        'PAID' => 'Payment Receipt',
        'VOID' => 'Voided Penalty Notice',
    };
    $voided = $penalty['status'] === 'VOID';
    $hasPayment = $penalty['paid_at'] !== null;
    $balance = $voided ? 0.0 : max(0.0, round((float) $penalty['fine_amount'] - (float) $penalty['paid_amount'], 2));
    $logo = 'data:image/svg+xml;base64,' . base64_encode(str_replace('currentColor', '#f4e4b5', icon('logo', 32)));

    ob_start();
    try {
        require dirname(__DIR__) . '/views/penalty_pdf.php';
        $html = ob_get_contents();
    } finally {
        ob_end_clean();
    }

    $options = new Options([
        'chroot' => $library,
        'fontCache' => dirname(__DIR__, 2) . '/storage',
        'isRemoteEnabled' => false,
        'isPhpEnabled' => false,
        'isJavascriptEnabled' => false,
        'isFontSubsettingEnabled' => true,
    ]);
    $pdf = new Dompdf($options);
    $pdf->loadHtml($html, 'UTF-8');
    $pdf->setPaper('A5', 'portrait');
    $pdf->render();
    $pdf->addInfo('Title', $documentTitle . ' - MyFKLab');
    $canvas = $pdf->getCanvas();
    $canvas->page_text($canvas->get_width() - 62, $canvas->get_height() - 30, '{PAGE_NUM} / {PAGE_COUNT}',
        $pdf->getFontMetrics()->getFont('DejaVu Sans', 'normal'), 7, [0.26, 0.36, 0.39]);
    return $pdf->output();
}

function send_penalty_pdf(array $user, string $reference, bool $download, bool $headOnly): never
{
    require_role($user, ['STUDENT', ...PENALTY_STAFF]);
    $penalty = $reference === '' ? null : (penalty_rows($user, $reference)[0] ?? null);
    if (!$penalty) {
        throw new HttpError('This penalty receipt could not be found.', 404);
    }

    $filename = 'MyFKLab-' . preg_replace('/[^a-zA-Z0-9_-]/', '-', $penalty['qr_reference']) . '.pdf';
    $disposition = $download ? 'attachment' : 'inline';
    $pdf = $headOnly ? '' : penalty_document_pdf($penalty);

    header('Content-Type: application/pdf');
    header('Content-Disposition: ' . $disposition . '; filename="' . $filename . '"');
    if (!$headOnly) {
        header('Content-Length: ' . strlen($pdf));
        echo $pdf;
    }
    exit;
}
