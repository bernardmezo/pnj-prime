// @vitest-environment jsdom
import React from 'react';
import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, expect, it, vi } from 'vitest';
import Layanan from '../Pages/Rtpu/Verifikasi/Layanan';

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ href, children, ...props }) => <a href={href} {...props}>{children}</a>,
    router: {},
    useForm: (data) => ({ data, setData: vi.fn() }),
}));
vi.mock('../Layouts/DashboardLayout', () => ({ default: ({ children }) => <main>{children}</main> }));
vi.mock('../Components/ReviewPanel', () => ({ default: ({ approveLabel }) => <button>{approveLabel}</button> }));
globalThis.route = (name, id) => `${name}/${id}`;
afterEach(cleanup);

it('shows customer requests without the catalog curation section', () => {
    render(<Layanan antrean={[
        { id: 'prod-12', is_product: true, code: 'PROD-12', layanan: 'Katalog uji', customer: 'Pengelola', type: 'produk', status: 'Diajukan' },
        { id: 8, code: 'REQ-8', layanan: 'Pesanan uji', customer: 'Customer', type: 'jasa', status: 'Diajukan' },
    ]} />);
    expect(screen.queryByRole('region', { name: 'Antrean Kurasi Katalog' })).toBeNull();
    expect(screen.getByRole('heading', { name: /Antrean Pesanan Customer/ })).toBeTruthy();
    expect(screen.queryByText('Katalog uji')).toBeNull();
    expect(screen.getByText('Pesanan uji').closest('a').getAttribute('href')).toBe('rtpu.verify.layanan.show/8');
});

it('does not show catalog curation when there are no customer requests', () => {
    render(<Layanan antrean={[{ id: 'prod-12', is_product: true }]} />);
    expect(screen.queryByRole('region', { name: 'Antrean Kurasi Katalog' })).toBeNull();
    expect(screen.getByText('Tidak ada pesanan Customer yang menunggu verifikasi.')).toBeTruthy();
});

it('retains the selected customer request review panel', () => {
    render(<Layanan selected={{ id: 8, code: 'REQ-8', layanan: 'Pesanan uji', type: 'produk', status: 'Diajukan' }} />);
    expect(screen.getByText('Pesanan uji')).toBeTruthy();
    expect(screen.getByRole('button', { name: 'Verifikasi' })).toBeTruthy();
});
