import React, { useState } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import VerifikasiLayanan from '../Pages/Rtpu/Verifikasi/Layanan';

const mocks = vi.hoisted(() => ({ post: vi.fn() }));
vi.mock('@inertiajs/react', () => ({
    Head: () => null, Link: ({ children }) => <span>{children}</span>,
    router: { patch: vi.fn(), visit: vi.fn() },
    useForm: (initial) => {
        const [data, update] = useState(initial);
        return { data, errors: {}, processing: false, setError: vi.fn(),
            setData: (key, value) => update((prev) => typeof key === 'function' ? key(prev) : { ...prev, [key]: value }),
            post: (url) => mocks.post(url, data) };
    },
}));
vi.mock('../Layouts/DashboardLayout', () => ({ default: ({ children }) => <main>{children}</main> }));
globalThis.route = (name, id) => `/test/${name}/${id ?? ''}`;
afterEach(() => { cleanup(); vi.clearAllMocks(); vi.unstubAllGlobals(); });

const selected = { id: 1, code: 'A', type: 'produk', layanan: 'Produk', is_preorder: true, fulfillment: 'kurir', qty: 1, product_detail: { base_price: 1000 } };
const banks = [{ id: 1, nama: 'Bank', rekening: '123', holder: 'PNJ' }];
const show = (overrides = {}) => render(<VerifikasiLayanan selected={{ ...selected, ...overrides }} bluBanks={banks} shippingCouriers={['jne']} />);

describe('pengiriman invoice preorder', () => {
    it('menampilkan pilihan customer dan mengirim layanan tersimpan tanpa memilih ulang', () => {
        const fetch = vi.fn(); vi.stubGlobal('fetch', fetch);
        show({ customer_shipping: { courier: 'jne', service: 'REG', address: 'Jalan Mawar', city_id: '123' } });
        expect(screen.getByText('Alamat: Jalan Mawar')).toBeInTheDocument();
        expect(screen.getByText('Kurir: JNE')).toBeInTheDocument();
        expect(screen.getByText('Layanan dipilih: REG')).toBeInTheDocument();
        expect(screen.queryByLabelText('Ekspedisi')).not.toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Simpan draf invoice' })).toBeEnabled();
        fireEvent.submit(screen.getByRole('button', { name: 'Simpan draf invoice' }).closest('form'));
        expect(mocks.post).toHaveBeenCalledWith('/test/rtpu.invoice.store/1', expect.objectContaining({ shipping_courier: 'jne', shipping_service: 'REG', shipping_amount: 0 }));
        expect(fetch).not.toHaveBeenCalled();
    });
    it('meminta pilihan live untuk data lama dan mengirim layanan yang dipilih', async () => {
        vi.stubGlobal('fetch', vi.fn().mockResolvedValue({ ok: true, json: async () => ({ rates: [{ service: 'YES', amount: 15000, etd: '1 hari' }] }) }));
        show({ customer_shipping: { courier: 'jne', city_id: '123' } });
        expect(screen.getByRole('button', { name: 'Simpan draf invoice' })).toBeDisabled();
        fireEvent.change(screen.getByLabelText('Ekspedisi'), { target: { value: 'jne' } });
        await screen.findByRole('option', { name: /YES/ });
        fireEvent.change(screen.getByLabelText('Layanan & ongkir'), { target: { value: 'YES' } });
        await waitFor(() => expect(screen.getByRole('button', { name: 'Simpan draf invoice' })).toBeEnabled());
        fireEvent.submit(screen.getByRole('button', { name: 'Simpan draf invoice' }).closest('form'));
        expect(mocks.post).toHaveBeenCalledWith('/test/rtpu.invoice.store/1', expect.objectContaining({ shipping_courier: 'jne', shipping_service: 'YES' }));
    });
    it('menyembunyikan pengiriman untuk pengambilan di PNJ', () => {
        show({ fulfillment: 'ambil' });
        expect(screen.getByText(/ambil di PNJ/)).toBeInTheDocument();
        expect(screen.queryByLabelText('Ekspedisi')).not.toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Simpan draf invoice' })).toBeEnabled();
    });
});
