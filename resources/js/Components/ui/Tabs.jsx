import clsx from 'clsx';
import { useId, useState } from 'react';

/**
 * Tabs — pill tabs dengan tab aktif yang menggunakan skew tipis pada wadah,
 * sedangkan teks di dalamnya diberi skew kebalikan agar tetap tegak dan terbaca.
 *
 * Props:
 *   tabs         Array of { label, content } atau array label sederhana.
 *   defaultIndex Indeks tab awal.
 *   onChange     Callback saat tab berubah (index).
 *   children     Opsional. Bisa array node per tab atau function(index) => node.
 */
export default function Tabs({ tabs = [], defaultIndex = 0, onChange, children }) {
    const [active, setActive] = useState(defaultIndex);
    const id = useId();

    const handle = (i, focus = false) => {
        setActive(i);
        if (onChange) onChange(i);
        if (focus) document.getElementById(`${id}-tab-${i}`)?.focus();
    };

    const handleKeyDown = (event, i) => {
        if (!['ArrowRight', 'ArrowLeft', 'Home', 'End'].includes(event.key)) return;
        event.preventDefault();
        const next = event.key === 'Home' ? 0 : event.key === 'End' ? tabs.length - 1 : (i + (event.key === 'ArrowRight' ? 1 : -1) + tabs.length) % tabs.length;
        handle(next, true);
    };

    const renderPanel = () => {
        if (typeof children === 'function') return children(active);
        if (Array.isArray(children)) return children[active] ?? null;
        return children ?? tabs[active]?.content ?? null;
    };

    return (
        <div className="w-full">
            <div
                role="tablist"
                className="flex gap-1 rounded-full border p-1"
                style={{ borderColor: 'var(--color-border)', background: 'var(--color-surface)' }}
            >
                {tabs.map((t, i) => {
                    const isActive = i === active;
                    const label = typeof t === 'string' ? t : t.label;
                    return (
                        <button
                            key={i}
                            type="button"
                            role="tab"
                            id={`${id}-tab-${i}`}
                            aria-selected={isActive}
                            aria-controls={`${id}-panel`}
                            tabIndex={isActive ? 0 : -1}
                            onKeyDown={(event) => handleKeyDown(event, i)}
                            onClick={() => handle(i)}
                            className={clsx(
                                'relative flex-1 px-4 py-2 text-sm font-medium transition duration-150 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--color-accent)] focus-visible:ring-offset-2',
                                isActive
                                    ? 'skew-x-[-6deg] rounded-xl text-white'
                                    : 'rounded-full text-[var(--color-muted)] hover:text-[var(--color-ink)] hover:bg-[var(--color-surface-muted)]',
                            )}
                            style={isActive ? { background: 'var(--color-accent)' } : undefined}
                        >
                            <span className={clsx('block', isActive && 'skew-x-[6deg]')}>
                                {label}
                            </span>
                        </button>
                    );
                })}
            </div>
            <div role="tabpanel" id={`${id}-panel`} aria-labelledby={`${id}-tab-${active}`} tabIndex={0} className="mt-4">{renderPanel()}</div>
        </div>
    );
}
