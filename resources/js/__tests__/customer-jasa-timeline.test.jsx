import React from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it, vi } from 'vitest';
import Show from '../Pages/Customer/Pengajuan/Show';

vi.mock('@inertiajs/react', () => ({ Head: () => null, Link: ({ children }) => <span>{children}</span>, router: {} }));
vi.mock('../Layouts/PublicLayout', () => ({ default: ({ children }) => <main>{children}</main> }));
globalThis.route = () => '/test';

const renderJasa = (status, autoStart) => renderToStaticMarkup(<Show auth={{}} item={{ id: 1, code: 'J-1', type: 'jasa', layanan: 'Pengujian', status, jasa: { auto_start: autoStart, files: [], revision_left: 0 } }} />);

describe('timeline customer jasa', () => {
    it.each(['Lunas', 'Dikerjakan', 'Hasil Diunggah', 'Selesai'])('tidak menampilkan tahap manual yang dilewati pada jasa otomatis (%s)', (status) => {
        const html = renderJasa(status, true);
        expect(html).not.toContain('Penyiapan pesanan jasa');
        expect(html).not.toContain('Jadwal pengerjaan</p>');
        expect(html).toContain('Sedang dikerjakan');
        expect(html).toContain('Hasil diunggah');
    });

    it('menampilkan pesan lunas khusus jasa otomatis', () => {
        const html = renderJasa('Lunas', true);
        expect(html).toContain('Pembayaran telah diterima. Pesanan jasa akan segera diproses.');
        expect(html).not.toContain('Menunggu pemilik produk menyiapkan pesanan.');
    });

    it('mempertahankan tahapan manual untuk jasa lama', () => {
        const html = renderJasa('Dikerjakan', false);
        expect(html).toContain('Penyiapan pesanan jasa');
        expect(html).toContain('Jadwal pengerjaan');
    });
});
