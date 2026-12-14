import { describe, expect, it } from 'vitest';
import { phoneError, nikNpwpError } from '@/lib/contactValidation';

describe('contact validation', () => {
    it('matches optional and required Indonesian phone rules', () => {
        expect(phoneError('')).toBe('');
        expect(phoneError('', true)).toBe('Nomor telepon wajib diisi.');
        expect(phoneError('0812345678901')).toBe('');
        expect(phoneError('+62 812-3456-7890')).toBeTruthy();
        expect(phoneError('123')).toBeTruthy();
        expect(phoneError('0812345678901234')).toBeTruthy();
    });
    it('allows optional numeric NIK/NPWP of 15 or 16 digits', () => {
        expect(nikNpwpError('')).toBe('');
        expect(nikNpwpError('1234567890123456')).toBe('');
        expect(nikNpwpError('12.34')).toBeTruthy();
        expect(nikNpwpError('1'.repeat(33))).toBeTruthy();
    });
});
