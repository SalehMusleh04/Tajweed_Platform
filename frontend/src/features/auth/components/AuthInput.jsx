import { useId } from 'react'
import styles from './AuthLayout.module.css'

export default function AuthInput({
    label, icon: Icon, error, disabled, trailing, options, id, type = 'text', ...inputProps
}) {
    const generatedId = useId()
    const inputId = id ?? generatedId
    const errorId = `${inputId}-error`

    const controlProps = {
        ...inputProps,
        id: inputId,
        disabled,
        'aria-invalid': error ? true : undefined,
        'aria-describedby': error ? errorId : undefined,
    }

    return (
        <div className={styles.field}>
            <label htmlFor={inputId} className="text-sm font-bold">{label}</label>
            <div className={styles.control} data-invalid={Boolean(error)}>
                {Icon && <Icon size={19} aria-hidden="true" />}
                {options ? (
                    <select {...controlProps}>
                        <option value="" disabled>اختر</option>
                        {options.map(({ value, label }) => <option key={value} value={value}>{label}</option>)}
                    </select>
                ) : <input {...controlProps} type={type} />}
                {trailing}
            </div>
            {error && (
                <p id={errorId} className={styles.fieldError} aria-live={inputProps.name === 'date_of_birth' ? 'polite' : undefined}>
                    {error}
                </p>
            )}
        </div>
    )
}
