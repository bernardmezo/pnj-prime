import { useState } from 'react';
import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import NumericInput from '@/Components/ui/NumericInput';

describe('NumericInput', () => {
    it('filters non-digits and limits pasted input before notifying the caller', () => {
        const onChange = vi.fn();
        render(<NumericInput aria-label="NIK" value="" onChange={onChange} maxLength={16} />);
        fireEvent.change(screen.getByLabelText('NIK'), { target: { value: '12a34-567890123456789' } });
        expect(onChange).toHaveBeenCalledWith('1234567890123456');
    });

    it('updates a controlled field and preserves native attributes', () => {
        function Example() {
            const [value, setValue] = useState('');
            return <NumericInput aria-label="Telepon" value={value} onChange={setValue} maxLength={5} required placeholder="Nomor" />;
        }
        render(<Example />);
        const input = screen.getByLabelText('Telepon');
        fireEvent.change(input, { target: { value: '1-2a34567' } });
        expect(input).toHaveValue('12345');
        expect(input).toHaveAttribute('inputmode', 'numeric');
        expect(input).toBeRequired();
        expect(input).toHaveAttribute('placeholder', 'Nomor');
    });
});
