import React from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { expect, it, vi } from 'vitest';
import Show from '../Pages/Customer/Pengajuan/Show';

vi.mock('@inertiajs/react', () => ({ Head: () => null, Link: ({ children }) => <span>{children}</span>, router: {} }));
vi.mock('../Layouts/PublicLayout', () => ({ default: ({ children }) => <main>{children}</main> }));
vi.mock('../Components/ui', () => ({ ConfirmModal: () => null }));
globalThis.route = () => '/test';

it('menampilkan waktu riwayat UTC sebagai WIB tanpa menggeser jadwal sewa', () => {
    const html = renderToStaticMarkup(<Show auth={{}} item={{ id: 1, code: 'P-1', type: 'ruangan', status: 'Lunas', layanan: 'Aula', date: '2030-01-01', rental_start: '2030-01-07T09:00', rental_end: '2030-01-08T15:00', history: [{ status: 'Diajukan', at: '2030-01-01 20:30', by: 'Customer' }] }} />);
    expect(html).toContain('2030-01-02 03:30 WIB');
    expect(html).toContain('2030-01-07 09:00');
});

it('menampilkan pembayaran dan pengiriman sebagai waktu WIB', () => {
    const html = renderToStaticMarkup(<Show auth={{}} item={{ id: 1, code: 'P-2', type: 'produk', status: 'Dikirim', layanan: 'Produk', date: '2030-01-01', paid_at: '2030-01-01 20:30', shipment: { shipped_at: '2030-01-02 01:00', courier_name: 'Kurir', tracking_number: '123' } }} />);
    expect(html).toContain('2030-01-02 03:30 WIB');
    expect(html).toContain('2030-01-02 08:00 WIB');
});
