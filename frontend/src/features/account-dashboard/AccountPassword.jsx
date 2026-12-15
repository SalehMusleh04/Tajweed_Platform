import { useState } from 'react'
import axiosClient from '../../shared/api/axiosClient'
import FormFeedback from '../../shared/components/FormFeedback'
import styles from '../../shared/styles/AdminDirectory.module.css'
import PasswordInput from '../auth/components/PasswordInput'

export default function AccountPassword({ tr, visibility = false, onSaved }) {
    const [busy, setBusy] = useState(false)
    const [error, setError] = useState('')
    const [saved, setSaved] = useState(false)

    async function submit(event) {
        event.preventDefault()
        if (busy) return
        const form = event.currentTarget
        const fields = Object.fromEntries(new FormData(form))
        setError('')
        setSaved(false)
        if (fields.password !== fields.password_confirmation) {
            setError(tr('تأكيد كلمة المرور غير مطابق.', 'The passwords do not match.'))
            return
        }
        setBusy(true)
        try {
            await axiosClient.patch('/api/account/password', fields, { skipSessionCheck: true })
            form.reset()
            setSaved(true)
            onSaved?.()
        } catch (error) {
            const status = error.response?.status
            const errors = error.response?.data?.errors
            setError(errors?.current_password
                ? tr('تحقّق من كلمة المرور الحالية.', 'Check your current password.')
                : status === 429 ? tr('حاول لاحقًا.', 'Try again later.')
                    : tr('تعذّر تغيير كلمة المرور.', 'Password could not be changed.'))
        } finally {
            setBusy(false)
        }
    }

    return <form className="grid max-w-md gap-2 border-t border-line pt-3" onSubmit={submit}>
        <h2 className="font-bold">{tr('تغيير كلمة المرور', 'Change password')}</h2>
        {[
            ['current_password', tr('كلمة المرور الحالية', 'Current password'), 'current-password'],
            ['password', tr('كلمة المرور الجديدة', 'New password'), 'new-password'],
            ['password_confirmation', tr('تأكيد كلمة المرور', 'Confirm password'), 'new-password'],
        ].map(([name, label, autocomplete]) => visibility
            ? <PasswordInput key={name} name={name} label={label} autoComplete={autocomplete}
                minLength={name === 'current_password' ? undefined : 8} maxLength={72} required disabled={busy} />
            :
            <label key={name} className="grid gap-1">{label}
                <input className={styles.select} type="password" name={name} autoComplete={autocomplete}
                    minLength={name === 'current_password' ? undefined : 8} maxLength={72} required disabled={busy} />
            </label>)}
        <button className={styles.primary} disabled={busy}>{tr('حفظ كلمة المرور', 'Save password')}</button>
        <FormFeedback message={error} />
        {saved && <p role="status">{tr('تغيّرت كلمة المرور وأُغلقت الجلسات الأخرى.', 'Password changed and other sessions signed out.')}</p>}
    </form>
}
