import qrcode from './vendor/qrcode.mjs';

// Draw each QR code for the absolute address of its protected page.
document.querySelectorAll('canvas[data-qr]').forEach((canvas) => {
    if (canvas.dataset.drawn) return;
    const code = qrcode(0, 'M');
    const destination = new URL(canvas.dataset.qr, window.location.href);
    code.addData(destination.href);
    code.make();
    const modules = code.getModuleCount();
    const cell = 5;
    const margin = 4 * cell;
    canvas.width = canvas.height = modules * cell + 2 * margin;
    const context = canvas.getContext('2d');
    context.fillStyle = '#fff';
    context.fillRect(0, 0, canvas.width, canvas.height);
    context.fillStyle = '#000';
    for (let row = 0; row < modules; row++) {
        for (let column = 0; column < modules; column++) {
            if (code.isDark(row, column)) context.fillRect(margin + column * cell, margin + row * cell, cell, cell);
        }
    }
    canvas.dataset.drawn = '1';
    canvas.hidden = false;

    // Save the drawn code as a PNG named after its reference, for printing or sharing.
    const download = canvas.closest('.qr-card')?.querySelector('[data-qr-download]');
    if (download && typeof canvas.toBlob === 'function') {
        download.hidden = false;
        download.addEventListener('click', () => canvas.toBlob((blob) => {
            if (!blob) return;
            const link = document.createElement('a');
            link.href = URL.createObjectURL(blob);
            link.download = `${download.dataset.qrDownload.replace(/[^A-Z0-9-]/gi, '')}.png`;
            document.body.append(link);
            link.click();
            link.remove();
            setTimeout(() => URL.revokeObjectURL(link.href), 1000);
        }, 'image/png'));
    }
});
