import React from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { expect, it, vi } from 'vitest';
import Show from '../Pages/Customer/Pengajuan/Show';

vi.mock('@inertiajs/react', () => ({ Head: () => null, Link: ({ children }) => <span>{children}</span>, router: {} }));
vi.mock('../Layouts/PublicLayout', () => ({ default: ({ children }) => <main>{children}</main> }));
globalThis.route = () => '/test';

it('menampilkan jadwal sewa saat ini dan tidak menyebut tanggal pengajuan sebagai tanggal diharapkan', () => {
    const html = renderToStaticMarkup(<Show auth={{}} item={{ id: 1, code: 'P-1', type: 'ruangan', status: 'Lunas', layanan: 'Aula', date: '2029-01-01', rental_start: '2030-01-07T09:00', rental_end: '2030-01-08T15:00' }} />);
    expect(html).toContain('Jadwal sewa saat ini');
    expect(html).toContain('2030-01-07 09:00');
    expect(html).toContain('2030-01-08 15:00');
    expect(html).not.toContain('Tanggal Diharapkan');
});
