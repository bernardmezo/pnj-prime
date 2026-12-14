import React from 'react';
import { fireEvent, render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { expect, it, vi } from 'vitest';
import CatalogShow from '../Pages/Catalog/Show';

vi.mock('@inertiajs/react', () => ({ Head: () => null, Link: ({ children }) => <span>{children}</span> }));
vi.mock('@/Layouts/PublicLayout', () => ({ default: ({ children }) => <main>{children}</main> }));
vi.mock('@/api/quote', () => ({ calculateQuote: () => Promise.resolve({}) }));
vi.mock('@/lib/usePengajuanDraft', () => ({ usePengajuanDraft: () => ({ saveDraft: vi.fn() }) }));
globalThis.route = () => '/test';

it('opens the selected image in a lightbox and closes it', () => {
    render(<CatalogShow auth={{}} product={{ id: 1, name: 'Produk Uji', thumbnail: '/assets/product.jpg', images: ['/assets/logo.PNG'], category: { slug: 'produk' }, final_price: 100 }} />);
    fireEvent.click(screen.getByRole('button', { name: 'Perbesar foto Produk Uji' }));
    expect(screen.getByRole('dialog', { name: 'Foto Produk Uji' })).toBeInTheDocument();
    expect(within(screen.getByRole('dialog')).getByRole('img', { name: 'Produk Uji foto 1' })).toHaveAttribute('src', '/assets/product.jpg');
    fireEvent.click(screen.getByRole('button', { name: 'Tutup Lightbox' }));
});

it.each(['{Enter}', ' '])('opens the selected photo using keyboard %s', async (key) => {
    const user = userEvent.setup();
    render(<CatalogShow auth={{}} product={{ id: 1, name: 'Produk Uji', thumbnail: '/assets/product.jpg', images: ['/assets/logo.PNG'], category: { slug: 'produk' }, final_price: 100 }} />);
    await user.click(screen.getByRole('button', { name: 'Thumbnail 2' }));
    const trigger = screen.getByRole('button', { name: 'Perbesar foto Produk Uji' });
    trigger.focus();
    await user.keyboard(key);
    const dialog = screen.getByRole('dialog', { name: 'Foto Produk Uji' });
    expect(within(dialog).getByRole('img', { name: 'Produk Uji foto 2' })).toHaveAttribute('src', '/assets/logo.PNG');
    expect(screen.getByRole('button', { name: 'Tutup Lightbox' })).toHaveFocus();
    await user.keyboard('{Escape}');
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
});
