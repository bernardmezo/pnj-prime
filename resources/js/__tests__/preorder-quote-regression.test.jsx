import React, { useState } from 'react';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import Create from '../Pages/Customer/Pengajuan/Create';

vi.mock('@inertiajs/react', () => ({
    Head: () => null, Link: ({ children }) => <span>{children}</span>,
    router: { post: vi.fn(), visit: vi.fn() }, usePage: () => ({ props: { errors: {} } }),
    useForm: (initial) => {
        const [data, update] = useState(initial);
        return { data, setData: (key, value) => update((prev) => typeof key === 'function' ? key(prev) : { ...prev, [key]: value }), errors: {}, setError: vi.fn(), clearErrors: vi.fn(), reset: vi.fn() };
    },
}));
vi.mock('../Layouts/PublicLayout', () => ({ default: ({ children }) => <main>{children}</main> }));
vi.mock('../lib/usePengajuanDraft', () => ({ usePengajuanDraft: () => ({ restoreDraft: () => null, clearDraft: vi.fn() }) }));

beforeEach(() => { globalThis.route = (name) => `/test/${name}`; });
afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

it('does not show a fabricated total when a selected preorder addon quote fails', async () => {
    vi.stubGlobal('fetch', vi.fn(async (url, options) => {
        if (url === '/api/shipping/cities') return { ok: true, json: async () => ({ success: true, cities: [{ city_id: '1', city_name: 'Test' }] }) };
        const payload = JSON.parse(options.body);
        if (payload.opsi.length) return { ok: false, status: 422, json: async () => ({ message: 'Opsi tidak dapat dihitung.' }) };
        return { ok: true, json: async () => ({ lines: [{ kind: 'base', subtotal: 100000 }], subtotal: 100000, ppn: 0, total: 100000 }) };
    }));
    render(<Create auth={{}} selected={{ product_id: 1, tipe: 'produk', name: 'Preorder', price: 100000, opsi: [{ id: 2, jenis: 'addon', nama: 'Kemasan', harga: 25000 }] }} />);
    await waitFor(() => expect(within(screen.getByLabelText('Ringkasan pesanan')).getAllByText('Rp 100.000', { selector: 'span' }).length).toBe(2));
    fireEvent.click(screen.getByRole('checkbox', { name: /Kemasan/ }));
    expect(await screen.findByText('Opsi tidak dapat dihitung.')).toBeTruthy();
    expect(within(screen.getByLabelText('Ringkasan pesanan')).queryByText('Rp 112.000')).toBeNull();
});
