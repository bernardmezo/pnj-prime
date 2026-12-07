import { describe, expect, it } from 'vitest';
import { render, screen } from '@testing-library/react';
import SwooshLine from '@/Components/SwooshLine';

vi.mock('@inertiajs/react', () => {
    const React = require('react');
    const strip = ({ method, as, data, preserveScroll, preserveState, replace, only, except, ...rest }) => rest;
    return {
        Head: ({ children }) => React.createElement(React.Fragment, null, children),
        Link: (props) => React.createElement('a', { ...strip(props), href: props.href }),
        router: { visit: vi.fn(), get: vi.fn(), post: vi.fn() },
        usePage: () => ({ props: {} }),
        useForm: () => ({ data: {}, setData: vi.fn(), errors: {}, processing: false }),
    };
});

describe('SwooshLine', () => {
    it('renders default size="md" with valid numeric width/height (no NaN)', () => {
        render(<SwooshLine />);
        // Query SVG from the page document (jsdom)
        const svg = document.querySelector('svg');
        expect(svg).not.toBeNull();
        const width = svg.getAttribute('width');
        const height = svg.getAttribute('height');
        expect(width).not.toBeNaN();
        expect(height).not.toBeNaN();
        expect(width).toBe('400');
        expect(height).toBe('140');
    });

    it('renders size="xl" with valid numeric width/height (no NaN)', () => {
        render(<SwooshLine size="xl" />);
        const svg = document.querySelector('svg');
        expect(svg).not.toBeNull();
        const width = svg.getAttribute('width');
        const height = svg.getAttribute('height');
        expect(width).not.toBeNaN();
        expect(height).not.toBeNaN();
        expect(width).toBe('880');
        expect(height).toBe('308');
    });

    it('falls back to md width/height when size is unknown', () => {
        render(<SwooshLine size="xxl" />);
        const svg = document.querySelector('svg');
        expect(svg).not.toBeNull();
        const width = svg.getAttribute('width');
        const height = svg.getAttribute('height');
        expect(width).not.toBeNaN();
        expect(height).not.toBeNaN();
        expect(width).toBe('400');
        expect(height).toBe('140');
    });

    it('uses default size (omitted prop) and renders valid SVG', () => {
        render(<SwooshLine />);
        const svg = document.querySelector('svg');
        expect(svg).not.toBeNull();
        expect(svg.getAttribute('width')).toBe('400');
        expect(svg.getAttribute('height')).toBe('140');
    });
});
