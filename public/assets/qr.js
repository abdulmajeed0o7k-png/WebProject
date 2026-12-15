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
});
