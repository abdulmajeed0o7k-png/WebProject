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
    // The official UMPSA emblem, as a JPEG on white because this PHP build has no GD for transparent PNGs.
    $logo = 'data:image/jpeg;base64,' . base64_encode((string) file_get_contents(dirname(__DIR__, 2) . '/public/assets/brand/umpsa-emblem-print.jpg'));
    // The same address as the web receipt's QR code: this PDF, opened after signing in (FR402, NFR08).
    require_once __DIR__ . '/qr_matrix.php';
    $qrImage = 'data:image/svg+xml;base64,' . base64_encode(qr_svg(absolute_url(page_url('penalty-pdf', ['reference' => $penalty['qr_reference']]))));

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
    // An 80 mm till-roll receipt. The first pass lays it out on the tallest page a PDF allows and measures the content;
    // the second pass trims the page to that height. Content that still does not fit continues on numbered pages.
    $width = 80 / 25.4 * 72;
    $tallest = 14400.0;
    $bottom = 0.0;
    $render = function (float $height) use ($html, $options, $width, &$bottom): Dompdf {
        $pdf = new Dompdf($options);
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->setPaper([0, 0, $width, $height]);
        $pdf->setCallbacks([['event' => 'end_frame', 'f' => function ($frame) use (&$bottom): void {
            if ($frame->get_node()->nodeName === 'body') {
                $bottom = max($bottom, (float) $frame->get_position('y') + $frame->get_margin_height());
            }
        }]]);
        $pdf->render();
        return $pdf;
    };
    $pdf = $render($tallest);
    // If the measurement is unavailable, use an A4-length roll rather than the tallest page.
    $height = $bottom > 0 ? ceil($bottom + 5 / 25.4 * 72) : 842.0;
    if ($height < $tallest) {
        $pdf = $render($height);
    }
    $pdf->addInfo('Title', $documentTitle . ' - MyFKLab');
    $canvas = $pdf->getCanvas();
    if ($canvas->get_page_count() > 1) {
        $canvas->page_text($canvas->get_width() - 34, $canvas->get_height() - 12, '{PAGE_NUM} / {PAGE_COUNT}',
            $pdf->getFontMetrics()->getFont('DejaVu Sans', 'normal'), 6, [0.24, 0.34, 0.38]);
    }
    return $pdf->output();
}

// The site address as the browser used it, so a scanned code opens the same server.
function absolute_url(string $relative): string
{
    $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
    if (!preg_match('/^[A-Za-z0-9.-]+(:\d{1,5})?$/', $host)) {
        $host = 'localhost';
    }
    $scheme = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http';
    $directory = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php'))), '/');
    return $scheme . '://' . $host . $directory . '/' . $relative;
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
