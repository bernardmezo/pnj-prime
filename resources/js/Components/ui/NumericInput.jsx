import { forwardRef } from 'react';

const NumericInput = forwardRef(function NumericInput(
    { value = '', onChange, maxLength, ...props },
    ref,
) {
    const handleChange = (event) => {
        const digits = event.target.value.replace(/\D/g, '');
        onChange(maxLength == null ? digits : digits.slice(0, maxLength));
    };

    return (
        <input
            {...props}
            ref={ref}
            type="text"
            inputMode="numeric"
            maxLength={maxLength}
            value={value ?? ''}
            onChange={handleChange}
        />
    );
});

export default NumericInput;
