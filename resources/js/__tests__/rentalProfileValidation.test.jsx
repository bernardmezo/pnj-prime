import { describe, expect, it } from 'vitest';
import { phoneError, nikError, npwpError } from '@/lib/rentalProfileValidation';

describe('profile and rental validation', () => {
    it('validates required and optional Indonesian phone numbers', () => {
        expect(phoneError('', true)).toBeTruthy();
        expect(phoneError('')).toBe('');
        expect(phoneError('0812345678901')).toBe('');
        expect(phoneError('+62 812-3456-7890')).toBeTruthy();
        expect(phoneError('123')).toBeTruthy();
    });
    it('validates optional numeric identification numbers', () => {
        expect(nikError('')).toBe('');
        expect(nikError('1234567890123456')).toBe('');
        expect(nikError('123')).toBeTruthy();
        expect(npwpError('1234567890123456')).toBe('');
        expect(npwpError('12.34')).toBeTruthy();
    });
});
