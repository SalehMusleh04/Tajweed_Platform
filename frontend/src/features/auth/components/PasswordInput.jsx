import { useId, useState } from 'react'
import { Eye, EyeOff, LockKeyhole } from 'lucide-react'

import AuthInput from './AuthInput'
import { useLocale } from '../../../shared/i18n/locale'

export default function PasswordInput({ autoComplete = 'current-password', disabled, ...props }) {
    const id = useId()
    const [visible, setVisible] = useState(false)
    const { t } = useLocale()
    const VisibilityIcon = visible ? EyeOff : Eye

    return (
        <AuthInput
            {...props}
            id={id}
            type={visible ? 'text' : 'password'}
            autoComplete={autoComplete}
            disabled={disabled}
            icon={LockKeyhole}
            trailing={
                <button
                    type="button"
                    disabled={disabled}
                    aria-label={t(visible ? 'إخفاء كلمة المرور' : 'إظهار كلمة المرور')}
                    aria-controls={id}
                    onClick={() => setVisible((value) => !value)}
                >
                    <VisibilityIcon size={19} aria-hidden="true" />
                </button>
            }
        />
    )
}
