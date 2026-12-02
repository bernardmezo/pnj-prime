import { describe, expect, it } from 'vitest';
import { shippingError } from '../lib/shippingError';

describe('checkout shipping errors', () => {
    it('shows Laravel validation errors instead of the generic live-rate message', () => {
        expect(shippingError({ message: 'Validation failed.', errors: { weight: ['Berat tidak valid.'] } })).toBe('Berat tidak valid.');
    });

    it('preserves provider errors and has a fallback', () => {
        expect(shippingError({ error: 'Provider unavailable.' })).toBe('Provider unavailable.');
        expect(shippingError({})).toBe('Tarif live tidak tersedia.');
    });
});
