import React from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it, vi } from 'vitest';
import Show from '../Pages/Customer/Pengajuan/Show';
import Monitoring from '../Pages/Rtpu/StatusLayanan';

vi.mock('@inertiajs/react', () => ({ Head: () => null, Link: ({ children }) => <span>{children}</span>, router: {} }));
vi.mock('../Layouts/PublicLayout', () => ({ default: ({ children }) => <main>{children}</main> }));
vi.mock('../Layouts/DashboardLayout', () => ({ default: ({ children }) => <main>{children}</main> }));
vi.mock('../Components/ui', () => ({ ConfirmModal: () => null, Card: ({ children }) => <div>{children}</div>, EmptyState: () => null, FadeIn: ({ children }) => <>{children}</>, PageHeader: () => null, StatusBadge: () => null }));
globalThis.route = () => '/test';

describe('waktu kejadian WIB', () => {
    it('menampilkan waktu pengajuan header sebagai WIB, bukan tanggal UTC', () => {
        const html = renderToStaticMarkup(<Show auth={{}} item={{ id: 1, code: 'P-1', type: 'ruangan', layanan: 'Aula', status: 'Lunas', date: '2030-01-01', created_at: '2030-01-01T20:30:00Z', rental_start: '2030-01-07T09:00' }} />);
        expect(html).toContain('Diajukan 2030-01-02 03:30 WIB');
        expect(html).toContain('2030-01-07 09:00');
    });
    it.each(['direktur', 'rtpu'])('monitoring %s mengubah timestamp riwayat ke WIB', (role) => {
        const html = renderToStaticMarkup(<Monitoring auth={{ user: { role } }} daftar={[{ id: 1, code: 'P-1', type: 'produk', status: 'Diajukan', history: [{ status: 'Diajukan', at: '2030-01-01 20:30' }] }]} />);
        expect(html).toContain('2030-01-02 03:30 WIB');
    });
});
