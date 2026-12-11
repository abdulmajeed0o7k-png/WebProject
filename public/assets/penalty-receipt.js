import qrcode from './vendor/qrcode.mjs';

const canvas = document.querySelector('#receipt-qr');
const link = document.querySelector('#receipt-link');
const code = qrcode(0, 'M');
code.addData(link.href);
code.make();

const modules = code.getModuleCount();
const cell = 6;
const margin = 4 * cell;
canvas.width = canvas.height = modules * cell + 2 * margin;
const context = canvas.getContext('2d');
context.fillStyle = '#fff';
context.fillRect(0, 0, canvas.width, canvas.height);
context.fillStyle = '#000';
for (let row = 0; row < modules; row++) {
    for (let column = 0; column < modules; column++) {
        if (code.isDark(row, column)) {
            context.fillRect(margin + column * cell, margin + row * cell, cell, cell);
        }
    }
}
canvas.hidden = false;
