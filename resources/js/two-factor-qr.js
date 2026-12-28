// Two-factor sign-in set-up (OPS-11): draw the otpauth:// QR code in the page
// with the bundled qrcode package, so the secret never goes to a QR service.
import QRCode from 'qrcode';

export async function renderQrCodes(root = document) {
    const boxes = root.querySelectorAll('[data-qr]');
    for (const box of boxes) {
        const value = box.getAttribute('data-qr');
        if (!value) continue;
        box.innerHTML = await QRCode.toString(value, { type: 'svg', margin: 1, errorCorrectionLevel: 'M' });
        const svg = box.querySelector('svg');
        if (svg) {
            svg.setAttribute('role', 'img');
            svg.setAttribute('aria-label', 'QR code for your authenticator app');
            svg.style.width = '100%';
            svg.style.height = '100%';
        }
    }
}
