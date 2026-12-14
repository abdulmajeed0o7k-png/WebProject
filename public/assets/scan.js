// Optional camera scanning. The typed reference form always works when a camera or BarcodeDetector is unavailable.
const button = document.querySelector('[data-scan]');
if (button) {
    const form = button.closest('form');
    const field = form.querySelector('input[name="reference"]');
    const status = form.querySelector('.scan-status');
    const video = form.querySelector('video');
    const say = (text) => { status.textContent = text; };
    button.addEventListener('click', async () => {
        if (!('BarcodeDetector' in window) || !navigator.mediaDevices) {
            say('Camera scanning is not available in this browser. Type the reference instead.');
            return;
        }
        let stream;
        try {
            stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
        } catch (error) {
            say('Camera access was denied or is unavailable. Type the reference instead.');
            return;
        }
        const detector = new BarcodeDetector({ formats: ['qr_code'] });
        video.srcObject = stream;
        video.hidden = false;
        await video.play();
        say('Point the camera at the QR code.');
        const stop = () => { stream.getTracks().forEach((track) => track.stop()); video.hidden = true; };
        const look = async () => {
            const codes = await detector.detect(video).catch(() => []);
            if (!codes.length) { requestAnimationFrame(look); return; }
            stop();
            const value = codes[0].rawValue;
            try {
                const url = new URL(value);
                if (url.origin === window.location.origin) { window.location.assign(url.href); return; }
            } catch (error) { /* Not an address: treat it as a typed reference. */ }
            field.value = value;
            form.submit();
        };
        look();
    });
}
