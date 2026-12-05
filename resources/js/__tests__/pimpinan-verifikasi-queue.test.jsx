// @vitest-environment jsdom
import React from 'react';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, expect, it, vi } from 'vitest';
import Verifikasi from '../Pages/Pimpinan/Verifikasi';
import Produk from '../Pages/Pimpinan/Verifikasi/Produk';

vi.mock('@inertiajs/react', () => ({ Head: () => null, router: { patch: vi.fn() } }));
vi.mock('../Layouts/DashboardLayout', () => ({ default: ({ children }) => <main>{children}</main> }));
vi.mock('../Components/ReviewPanel', () => ({ default: ({ approveLabel }) => <button>{approveLabel}</button> }));
globalThis.route = (name, id) => `${name}/${id}`;
afterEach(cleanup);

it('opens an unggulan queue item and returns to the queue without navigation', () => {
    render(<Verifikasi antrean={[{ id: 1, code: 'P-1', name: 'Produk Satu', researcher: 'Peneliti', category: 'Riset', date: 'Hari ini', status: 'Diajukan', desc: 'Deskripsi produk', team: 'Tim A', documents: [{ name: 'Proposal', url: '/proposal' }] }]} />);
    expect(screen.queryByText('Deskripsi produk')).toBeNull();
    const item = screen.getByRole('button', { name: /Produk Satu/ });
    expect(item.getAttribute('aria-haspopup')).toBeNull();
    fireEvent.click(item);
    expect(screen.getByText('Deskripsi produk')).toBeTruthy();
    expect(screen.getByRole('link', { name: 'Proposal' }).getAttribute('href')).toBe('/proposal');
    expect(screen.getByRole('button', { name: 'Setujui' })).toBeTruthy();
    fireEvent.click(screen.getByRole('button', { name: /Kembali ke antrean/ }));
    expect(screen.getByRole('button', { name: /Produk Satu/ })).toBeTruthy();
    expect(screen.queryByText('Deskripsi produk')).toBeNull();
});

it('opens a catalog product without announcing a dialog and returns to the queue', () => {
    render(<Produk products={[{ id: 2, name: 'Produk Dua', curation_status: 'pending', product_detail: { description: 'Detail katalog' } }]} />);
    const item = screen.getByRole('button', { name: /Produk Dua/ });
    expect(item.getAttribute('aria-haspopup')).toBeNull();
    fireEvent.click(item);
    expect(screen.getByText('Detail katalog')).toBeTruthy();
    expect(screen.getByRole('button', { name: /Setujui & Publikasikan/ })).toBeTruthy();
    fireEvent.click(screen.getByRole('button', { name: /Kembali ke antrean/ }));
    expect(screen.getByRole('button', { name: /Produk Dua/ })).toBeTruthy();
});
