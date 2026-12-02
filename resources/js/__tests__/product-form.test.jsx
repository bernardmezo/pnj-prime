// @vitest-environment jsdom
import React from 'react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';

const state = vi.hoisted(() => ({ post: vi.fn(), errors: {} }));
vi.mock('@inertiajs/react', async () => {
    const React = await import('react');
    return {
        Head: () => null,
        Link: ({ children, ...props }) => React.createElement('a', props, children),
        router: { post: state.post },
        usePage: () => ({ props: { errors: state.errors } }),
        useForm: (initial) => {
            const [data, set] = React.useState(initial);
            return { data, setData: (key, value) => set((old) => ({ ...old, [key]: value })), errors: {}, processing: false };
        },
    };
});
vi.mock('@/Layouts/DashboardLayout', () => ({ default: ({ children }) => <div>{children}</div> }));
vi.mock('@/Components/OpsiEditor', () => ({ default: () => null }));
vi.mock('@/Components/ui', () => ({ Card: ({children}) => <div>{children}</div>, FadeIn: ({children}) => <div>{children}</div>, PageHeader: () => null, PrimaryButton: ({children, ...props}) => <button {...props}>{children}</button> }));
import ProductForm from '@/Pages/Pengelola/Produk/Form';

const categories = [{ id: 1, name: 'Produk', parent_slug: 'produk' }];
beforeEach(() => { cleanup(); state.post.mockReset(); state.errors = {}; globalThis.route = (name, id) => `${name}/${id ?? ''}`; });
describe('product draft form', () => {
    it('submits creation and surfaces nested server validation errors near the button', () => {
        state.errors = { 'opsi.0.harga': 'Harga add-on minimal Rp 1.000.' };
        render(<ProductForm categories={categories} />);
        fireEvent.click(screen.getByRole('button', { name: /simpan sebagai draft/i }));
        expect(state.post).toHaveBeenCalledOnce();
        expect(state.post.mock.calls[0][0]).toBe('pengelola.produk.store/');
        expect(screen.getByText('Harga add-on minimal Rp 1.000.')).toBeTruthy();
    });
    it('submits edits with multipart method spoofing and preserves existing gallery', () => {
        render(<ProductForm categories={categories} item={{ id: 42, name: 'Produk uji', category_id: 1, base_price: 5000, images: ['products/a.jpg'], curation_status: 'draft' }} />);
        fireEvent.click(screen.getByRole('button', { name: /simpan perubahan/i }));
        expect(state.post).toHaveBeenCalledOnce();
        const [url, payload] = state.post.mock.calls[0];
        expect(url).toBe('pengelola.produk.update/42');
        expect(payload.get('_method')).toBe('PATCH');
        expect(payload.get('name')).toBe('Produk uji');
        expect(payload.getAll('existing_images[]')).toEqual(['products/a.jpg']);
    });
});
