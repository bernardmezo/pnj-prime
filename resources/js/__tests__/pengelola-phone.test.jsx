import React, { useState } from 'react';
import { afterEach, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import Page from '../Pages/Customer/PengelolaApplication/Index';

const mocks = vi.hoisted(() => ({ post: vi.fn() }));
vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    useForm: (initial) => {
        const [data, update] = useState(initial);
        return { data, setData: (key, value) => update((prev) => ({ ...prev, [key]: value })), post: mocks.post, processing: false, errors: {}, clearErrors: vi.fn() };
    },
}));
vi.mock('../Layouts/PublicLayout', () => ({ default: ({ children }) => <main>{children}</main> }));
vi.mock('@/Components/ui', () => ({
    Card: ({ children }) => <div>{children}</div>, EmptyState: () => null, FadeIn: ({ children }) => <>{children}</>, PageHeader: () => null,
    StatusBadge: () => null, PrimaryButton: ({ children, ...props }) => <button {...props}>{children}</button>,
}));
afterEach(() => { cleanup(); vi.clearAllMocks(); });

it('shows and clears PIC phone errors immediately and blocks invalid submission', () => {
    globalThis.route = () => '/test';
    render(<Page auth={{ user: { name: 'User' } }} />);
    const input = screen.getByLabelText('Nomor Telepon / WhatsApp');
    fireEvent.change(input, { target: { value: '123' } });
    expect(screen.getByText(/13 sampai 15 digit/)).toBeInTheDocument();
    fireEvent.submit(input.closest('form'));
    expect(mocks.post).not.toHaveBeenCalled();
    fireEvent.change(input, { target: { value: '0123456789012' } });
    expect(screen.queryByText(/harus terdiri dari 13 sampai 15 digit/)).not.toBeInTheDocument();
    fireEvent.submit(input.closest('form'));
    expect(mocks.post).toHaveBeenCalledOnce();
});
