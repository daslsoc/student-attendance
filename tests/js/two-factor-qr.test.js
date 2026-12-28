import { describe, it, expect } from 'vitest';
import { renderQrCodes } from '../../resources/js/two-factor-qr';

describe('renderQrCodes', () => {
    it('draws an SVG QR code into each [data-qr] box', async () => {
        document.body.innerHTML = '<div data-qr="otpauth://totp/School:a%40b.test?secret=JBSWY3DPEHPK3PXP"></div><div data-qr=""></div>';

        await renderQrCodes();

        const [filled, empty] = document.querySelectorAll('[data-qr]');
        expect(filled.querySelector('svg')).not.toBeNull();
        expect(filled.querySelector('svg').getAttribute('aria-label')).toMatch(/authenticator/);
        expect(empty.innerHTML).toBe('');
    });
});
