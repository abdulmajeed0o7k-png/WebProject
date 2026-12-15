function scannedReference(value, page, prefix) {
    let reference = value.trim();
    if (/^https?:\/\//i.test(reference)) {
        const url = new URL(reference);
        if (url.searchParams.get('page') !== page) return '';
        reference = url.searchParams.get('reference') ?? '';
    }

    reference = reference.toUpperCase();
    return reference.length <= 64 && reference.startsWith(`${prefix}-`) && /^[A-Z0-9]+(?:-[A-Z0-9]+)+$/.test(reference)
        ? reference : '';
}

async function nativeQrDetector() {
    try {
        const formats = await window.BarcodeDetector?.getSupportedFormats();
        if (formats?.includes('qr_code')) return new window.BarcodeDetector({ formats: ['qr_code'] });
    } catch {
        // Some browsers expose BarcodeDetector without a usable QR backend.
    }
    return null;
}

function cameraError(error) {
    switch (error.name) {
        case 'NotAllowedError':
        case 'SecurityError': return 'Camera permission was denied. Allow access for this site or enter the reference.';
        case 'NotFoundError': return 'No camera was found. Enter the reference instead.';
        case 'NotReadableError':
        case 'AbortError': return 'The camera could not be started. Check whether it is in use or enter the reference.';
        default: return 'The camera preview is unavailable. Enter the reference instead.';
    }
}

document.querySelectorAll('[data-scan]').forEach((startButton) => {
    const form = startButton.closest('form');
    const field = form.elements.reference;
    const stopButton = form.querySelector('[data-stop-scan]');
    const video = form.querySelector('video');
    const status = form.querySelector('.scan-status');
    const canvas = document.createElement('canvas');
    const context = canvas.getContext('2d', { willReadFrequently: true });
    let capture = null;

    const say = (message) => { status.textContent = message; };
    const stopTracks = (stream) => stream?.getTracks().forEach((track) => track.stop());
    function stop() {
        const session = capture;
        capture = null;
        if (!session) return;
        clearTimeout(session.timer);
        stopTracks(session.stream);
        video.srcObject = null;
        video.hidden = true;
        stopButton.hidden = true;
        startButton.hidden = false;
    }

    async function readCodes(session) {
        if (session.detector) {
            try {
                const codes = await session.detector.detect(video);
                return codes.map((code) => code.rawValue);
            } catch {
                session.detector = null;
                if (capture !== session) return [];
            }
        }
        if (!context || typeof window.jsQR !== 'function') throw new Error('QR decoder unavailable');

        const scale = Math.min(1, 720 / Math.max(video.videoWidth, video.videoHeight));
        canvas.width = Math.max(1, Math.round(video.videoWidth * scale));
        canvas.height = Math.max(1, Math.round(video.videoHeight * scale));
        context.drawImage(video, 0, 0, canvas.width, canvas.height);
        const frame = context.getImageData(0, 0, canvas.width, canvas.height);
        const code = window.jsQR(frame.data, frame.width, frame.height);
        return code ? [code.data] : [];
    }

    async function look(session) {
        if (capture !== session) return;
        try {
            if (video.readyState >= 2 && video.videoWidth && video.videoHeight) {
                const codes = await readCodes(session);
                if (capture !== session) return;
                const reference = codes.map((code) => {
                    try {
                        return scannedReference(code, form.elements.page.value, startButton.dataset.scan);
                    } catch {
                        return '';
                    }
                }).find(Boolean);
                if (reference) {
                    field.value = reference;
                    stop();
                    form.submit();
                    return;
                }
                if (codes.length) say('This QR code does not match this lookup. Scan the correct code or enter the reference.');
            }
        } catch {
            stop();
            say('QR decoding is unavailable. Enter the reference instead.');
            return;
        }
        session.timer = setTimeout(() => look(session), 150);
    }

    startButton.addEventListener('click', async () => {
        if (capture) return;
        if (!window.isSecureContext) {
            say('The browser camera requires HTTPS or localhost on this device. Enter the reference or use your phone’s Camera app.');
            return;
        }
        if (typeof navigator.mediaDevices?.getUserMedia !== 'function') {
            say('Camera access is not supported in this browser. Enter the reference instead.');
            return;
        }

        const session = { stream: null, detector: null, timer: null };
        capture = session;
        startButton.hidden = true;
        stopButton.hidden = false;
        say('Waiting for camera permission…');
        try {
            const stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } }, audio: false });
            if (capture !== session) {
                stopTracks(stream);
                return;
            }
            session.stream = stream;
            stream.getVideoTracks().forEach((track) => track.addEventListener('ended', () => {
                if (capture !== session) return;
                stop();
                say('The camera stopped. Start it again or enter the reference.');
            }));
            video.srcObject = stream;
            video.hidden = false;
            await video.play();
            session.detector = await nativeQrDetector();
            if (capture !== session) return;
            say('Point the camera at the QR code.');
            look(session);
        } catch (error) {
            if (capture !== session) return;
            stop();
            say(cameraError(error));
        }
    });

    stopButton.addEventListener('click', () => {
        stop();
        say('Camera stopped. You can enter the reference instead.');
        startButton.focus();
    });
    window.addEventListener('pagehide', stop);
});
