import React, { useState } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import VerifikasiLayanan from '../Pages/Rtpu/Verifikasi/Layanan';

const mocks = vi.hoisted(() => ({ post: vi.fn(), patch: vi.fn() }));
vi.mock('@inertiajs/react', () => ({
    Head: () => null, Link: ({ children }) => <span>{children}</span>,
    router: { patch: mocks.patch, visit: vi.fn() },
    useForm: (initial) => {
        const [data, update] = useState(initial);
        return {
            data, errors: {}, processing: false,
            setData: (key, value) => update((prev) => typeof key === 'function' ? key(prev) : { ...prev, [key]: value }),
            setError: vi.fn(), post: (url) => mocks.post(url, data),
        };
    },
}));
vi.mock('../Layouts/DashboardLayout', () => ({ default: ({ children }) => <main>{children}</main> }));
globalThis.route = (name, id) => `/test/${name}/${id ?? ''}`;
afterEach(() => { cleanup(); vi.clearAllMocks(); });

const selected = { id: 1, code: 'A', type: 'produk', layanan: 'Produk', is_preorder: true, qty: 1, product_detail: { base_price: 1000 } };
const banks = [{ id: 1, nama: 'Bank', rekening: '123', holder: 'PNJ' }];

describe('jatuh tempo invoice RTPU', () => {
    it('menerima tanggal dan waktu WIB dan mengirim nilai yang dipilih untuk pre-order', () => {
        render(<VerifikasiLayanan selected={selected} bluBanks={banks} />);
        const due = screen.getByLabelText('Jatuh tempo (WIB)');
        expect(due).toHaveAttribute('type', 'datetime-local');
        expect(due).toBeRequired();
        fireEvent.change(due, { target: { value: '2030-01-02T15:45' } });
        fireEvent.submit(due.closest('form'));
        expect(mocks.post).toHaveBeenCalledWith('/test/rtpu.invoice.store/1', expect.objectContaining({ due_date: '2030-01-02T15:45' }));
    });

    it('mengirim tanggal dan waktu yang dipilih saat verifikasi jasa', () => {
        render(<VerifikasiLayanan selected={{ ...selected, is_preorder: false, type: 'jasa' }} bluBanks={banks} />);
        fireEvent.change(screen.getByLabelText('Jatuh tempo (WIB)'), { target: { value: '2030-01-02T15:45' } });
        fireEvent.change(screen.getByLabelText('Rekening resmi BLU'), { target: { value: '1' } });
        fireEvent.click(screen.getByRole('button', { name: 'Verifikasi' }));
        expect(mocks.patch).toHaveBeenCalledWith('/test/rtpu.verify.layanan.approve/1', expect.objectContaining({ due_date: '2030-01-02T15:45' }), expect.any(Object));
    });
});