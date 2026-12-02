import React, { useState } from 'react';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import Create from '../Pages/Customer/Pengajuan/Create';

vi.mock('@inertiajs/react', () => ({
    Head: () => null, Link: ({ children }) => <span>{children}</span>,
    router: { post: vi.fn(), visit: vi.fn() }, usePage: () => ({ props: { errors: {} } }),
    useForm: (initial) => {
        const [data, update] = useState(initial);
        return { data, setData: (key, value) => update((prev) => typeof key === 'function' ? key(prev) : { ...prev, [key]: value }), errors: {}, setError: vi.fn(), clearErrors: vi.fn(), processing: false, reset: vi.fn() };
    },
}));
vi.mock('../Layouts/PublicLayout', () => ({ default: ({ children }) => <main>{children}</main> }));
vi.mock('../lib/useOpsiQuote', () => ({ useOpsiQuote: () => ({ quote: null }) }));
vi.mock('../lib/usePengajuanDraft', () => ({ usePengajuanDraft: () => ({ restoreDraft: () => null, clearDraft: vi.fn() }) }));

beforeEach(() => { globalThis.route = (name) => `/test/${name}`; });
afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

it('shows an actionable destination error when the API fails', async () => {
    vi.stubGlobal('fetch', vi.fn(async () => ({ ok: false, json: async () => ({ success: false, error: 'Daftar tujuan pengiriman tidak tersedia. Coba lagi atau hubungi pengelola.' }) })));
    render(<Create auth={{}} selected={{ product_id: 1, tipe: 'produk', name: 'Produk' }} />);
    fireEvent.click(screen.getByText('Pilih metode...'));
    fireEvent.click(screen.getByText('Diantar via ekspedisi'));
    expect(await screen.findByText('Daftar tujuan pengiriman tidak tersedia. Coba lagi atau hubungi pengelola.')).toBeTruthy();
});

it('renders only provider destinations with their unchanged IDs', async () => {
    vi.stubGlobal('fetch', vi.fn(async () => ({ ok: true, json: async () => ({ success: true, cities: [{ city_id: '12345', city_name: 'Contoh', type: '' }] }) })));
    render(<Create auth={{}} selected={{ product_id: 1, tipe: 'produk', name: 'Produk' }} />);
    fireEvent.click(screen.getByText('Pilih metode...'));
    fireEvent.click(screen.getByText('Diantar via ekspedisi'));
    const option = await screen.findByRole('option', { name: 'Contoh' });
    expect(option.value).toBe('12345');
});

it('shows an actionable error on network failure', async () => {
    vi.stubGlobal('fetch', vi.fn().mockRejectedValue(new TypeError('network failure')));
    render(<Create auth={{}} selected={{ product_id: 1, tipe: 'produk', name: 'Produk' }} />);
    fireEvent.click(screen.getByText('Pilih metode...'));
    fireEvent.click(screen.getByText('Diantar via ekspedisi'));
    expect(await screen.findByText('Daftar tujuan pengiriman tidak tersedia. Coba muat ulang halaman atau hubungi pengelola.')).toBeTruthy();
});
