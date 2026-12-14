import React from 'react';
import { afterEach, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import Browse from '../Pages/Catalog/Browse';

const mocks = vi.hoisted(() => ({ get: vi.fn() }));
vi.mock('@inertiajs/react', () => ({ Head: () => null, router: { get: mocks.get } }));
vi.mock('../Layouts/PublicLayout', () => ({ default: ({ children }) => <main>{children}</main> }));
vi.mock('../Components/Public/CatalogCard', () => ({ default: () => null, formatRp: () => '', typeFromCategory: () => '' }));
vi.mock('../Components/ui', () => ({ EmptyState: () => null, Pagination: () => null, inputClass: '', inputStyleProps: () => ({}) }));
globalThis.route = (name) => name;
afterEach(() => { cleanup(); vi.clearAllMocks(); });

it('menampilkan filter induk dan mengirim slug induk sewa', () => {
    const categories = [
        { id: 3, name: 'Sewa Fasilitas', slug: 'sewa-fasilitas', parent_id: null },
        { id: 14, name: 'Ruangan', slug: 'ruangan', parent_id: 3 },
        { id: 15, name: 'Peralatan', slug: 'peralatan', parent_id: 3 },
    ];
    render(<Browse categories={categories} products={{ data: [], total: 0 }} />);
    expect(screen.queryByRole('button', { name: 'Ruangan' })).toBeNull();
    expect(screen.queryByRole('button', { name: 'Peralatan' })).toBeNull();
    fireEvent.click(screen.getByRole('button', { name: 'Sewa Fasilitas' }));
    expect(mocks.get).toHaveBeenCalledWith('catalog.index', { category: 'sewa-fasilitas' }, expect.any(Object));
});
