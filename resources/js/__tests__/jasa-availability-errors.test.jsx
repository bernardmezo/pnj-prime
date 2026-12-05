import React, { useState } from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import Create from '../Pages/Customer/Pengajuan/Create';
import Edit from '../Pages/Customer/Pengajuan/Edit';

const mocks = vi.hoisted(() => ({ post: vi.fn(), patch: vi.fn() }));
vi.mock('@inertiajs/react', () => ({
    Head: () => null, Link: ({ children }) => <span>{children}</span>,
    router: { post: mocks.post, visit: vi.fn() }, usePage: () => ({ props: { errors: {} } }),
    useForm: (initial) => {
        const [data, update] = useState(initial);
        const [errors, setErrors] = useState({});
        return {
            data, errors, processing: false,
            setData: (key, value) => update((prev) => typeof key === 'function' ? key(prev) : { ...prev, [key]: value }),
            setError: setErrors, clearErrors: () => setErrors({}), reset: vi.fn(),
            patch: (...args) => { mocks.patch(...args); setErrors({ jadwal: 'Tanggal di luar hari operasional.' }); },
        };
    },
}));
vi.mock('../Layouts/PublicLayout', () => ({ default: ({ children }) => <main>{children}</main> }));
vi.mock('../Components/CustomerTabs', () => ({ default: () => null }));
vi.mock('../lib/useOpsiQuote', () => ({ useOpsiQuote: () => ({ quote: null }) }));
vi.mock('../lib/usePengajuanDraft', () => ({ usePengajuanDraft: () => ({ restoreDraft: () => null, clearDraft: vi.fn() }) }));

globalThis.route = (name) => `/test/${name}`;
beforeEach(() => {
    vi.clearAllMocks();
    vi.stubGlobal('fetch', vi.fn(async () => ({ ok: true, json: async () => ({ success: false }) })));
});
afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

describe('kesalahan ketersediaan jasa', () => {
    it('Create menampilkan kesalahan jadwal di field tanggal dan ringkasan setelah penolakan server', () => {
        mocks.post.mockImplementation((_url, _data, options) => options.onError({ jadwal: 'Tanggal di luar hari operasional.' }));
        render(<Create auth={{}} selected={{ product_id: 1, tipe: 'jasa', name: 'Layanan' }} />);
        fireEvent.submit(screen.getByLabelText('Tanggal Mulai').closest('form'));
        expect(mocks.post).toHaveBeenCalled();
        expect(screen.getAllByText('Tanggal di luar hari operasional.')).toHaveLength(2);
        expect(screen.getByRole('alert').textContent).toContain('Tanggal di luar hari operasional.');
    });

    it('Edit menampilkan kesalahan jadwal setelah penyimpanan ditolak', () => {
        render(<Edit auth={{}} item={{ id: 1, code: 'A', layanan: 'Layanan', type: 'jasa', tanggal: '2030-01-07' }} />);
        fireEvent.submit(screen.getByLabelText('Tanggal diharapkan').closest('form'));
        expect(mocks.patch).toHaveBeenCalled();
        expect(screen.getByText('Tanggal di luar hari operasional.')).toBeTruthy();
    });
});
