import { useId } from 'react'
import styles from './AuthLayout.module.css'
import { useLocale } from '../../../shared/i18n/locale'

export default function AuthInput({
    label, icon: Icon, hint, error, disabled, trailing, options, id, type = 'text', ...inputProps
}) {
    const generatedId = useId()
    const { t } = useLocale()
    const inputId = id ?? generatedId
    const errorId = `${inputId}-error`

    const hintId = `${inputId}-hint`
    const controlProps = {
        ...inputProps,
        id: inputId,
        disabled,
        'aria-invalid': error ? true : undefined,
        'aria-describedby': error ? errorId : hint ? hintId : undefined,
    }

    return (
        <div className={styles.field}>
            <label htmlFor={inputId} className="text-sm font-bold">
                {label}{inputProps.required && <span aria-hidden="true" className="ms-1 text-danger">*</span>}
            </label>
            <div className={styles.control} data-invalid={Boolean(error)}>
                {Icon && <Icon size={19} aria-hidden="true" />}
                {options ? (
                    <select {...controlProps}>
                        <option value="" disabled>{t('اختر')}</option>
                        {options.map(({ value, label }) => <option key={value} value={value}>{label}</option>)}
                    </select>
                ) : <input {...controlProps} type={type} />}
                {trailing}
            </div>
            {hint && <p id={hintId} className="text-sm text-muted">{hint}</p>}
            {error && (
                <p id={errorId} className="sr-only">
                    {error}
                </p>
            )}
        </div>
    )
}
