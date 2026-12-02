// @vitest-environment jsdom
import React from 'react';
import { beforeEach, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';

vi.mock('@inertiajs/react', async () => {
    const React = await import('react');
    return { Head: () => null, router: { visit: vi.fn(), post: vi.fn() }, usePage: () => ({ props: { errors: {} } }), useForm: (initial) => {
        const [data, set] = React.useState(initial);
        return { data, setData: (key, value) => set(old => typeof key === 'function' ? key(old) : { ...old, [key]: value }), errors: {}, setError: vi.fn(), clearErrors: vi.fn(), reset: vi.fn() };
    } };
});
vi.mock('@/Layouts/PublicLayout', () => ({ default: ({ children }) => <div>{children}</div> }));
vi.mock('@/lib/usePengajuanDraft', () => ({ usePengajuanDraft: () => ({ restoreDraft: () => null, clearDraft: () => {} }) }));
vi.mock('@/lib/useOpsiQuote', () => ({ useOpsiQuote: () => ({ quote: null, loading: false, error: null }) }));
import Create from '@/Pages/Customer/Pengajuan/Create';

beforeEach(() => { cleanup(); globalThis.route = () => '/test'; globalThis.fetch = vi.fn().mockResolvedValue({ ok: true, json: async () => ({ conflict: false }) }); });

it('lets a daily rental customer edit both reservation times', () => {
    render(<Create auth={{ user: { name: 'Test' } }} selected={{ product_id: 1, tipe: 'ruangan', name: 'Room', satuan: 'hari', operational_start: '08:00', operational_end: '16:00' }} />);
    fireEvent.change(screen.getByLabelText('Mulai Sewa'), { target: { value: '2030-01-07' } });
    fireEvent.change(screen.getByLabelText('Selesai Sewa'), { target: { value: '2030-01-08' } });
    const start = screen.getByLabelText('Jam mulai');
    const end = screen.getByLabelText('Jam selesai');
    expect(start.value).toBe('08:00');
    expect(end.value).toBe('16:00');
    fireEvent.change(start, { target: { value: '09:30' } });
    fireEvent.change(end, { target: { value: '15:30' } });
    expect(start.value).toBe('09:30');
    expect(end.value).toBe('15:30');
});
