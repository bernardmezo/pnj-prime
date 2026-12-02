// @vitest-environment jsdom
import React from 'react';
import { render, screen } from '@testing-library/react';
import { expect, it, vi } from 'vitest';
import Layanan from '../Pages/Rtpu/Verifikasi/Layanan';

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ href, children, ...props }) => <a href={href} {...props}>{children}</a>,
    router: {},
    useForm: (data) => ({ data, setData: vi.fn() }),
}));
vi.mock('../Layouts/DashboardLayout', () => ({ default: ({ children }) => <main>{children}</main> }));
vi.mock('../Components/ReviewPanel', () => ({ default: () => null }));
globalThis.route = (name, id) => `${name}/${id}`;

it('renders submitted catalog items alongside customer requests with review links', () => {
    render(<Layanan antrean={[
        { id: 'prod-12', is_product: true, code: 'PROD-12', layanan: 'Katalog uji', customer: 'Pengelola', type: 'produk', status: 'Diajukan' },
        { id: 8, code: 'REQ-8', layanan: 'Pesanan uji', customer: 'Customer', type: 'jasa', status: 'Diajukan' },
    ]} />);
    expect(screen.getByRole('heading', { name: /Antrean Kurasi Katalog/ })).toBeTruthy();
    expect(screen.getByRole('heading', { name: /Antrean Pesanan Customer/ })).toBeTruthy();
    expect(screen.getByText('Katalog uji').closest('a').getAttribute('href')).toBe('rtpu.verify.layanan.show/prod-12');
    expect(screen.getByText('Pesanan uji').closest('a').getAttribute('href')).toBe('rtpu.verify.layanan.show/8');
});
