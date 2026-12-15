import { useLocale } from '../../../shared/i18n/locale'
import { useRef, useState } from 'react'

import ModalDialog from '../../../shared/components/ModalDialog'
import FormFeedback from '../../../shared/components/FormFeedback'
import styles from '../../../shared/styles/AdminDirectory.module.css'
import { readFormValues } from '../../../shared/utils/formValues'
import { removeTeacherAvailability, saveTeacherAvailability } from '../api/teacherAvailabilityApi'

const messages = {
    day_of_week: 'اختر اليوم.',
    start_time: 'أدخل وقت البداية.',
    end_time: 'النهاية يجب أن تكون بعد البداية.',
}

export default function TeacherAvailabilityDialog({ period, selectedDay, days, onClose, onChanged }) {
    const { t } = useLocale()
    const saving = useRef(false)
    const [busy, setBusy] = useState(false)
    const [errors, setErrors] = useState({})
    const [error, setError] = useState('')
    const [confirmDelete, setConfirmDelete] = useState(false)

    async function change(operation, success) {
        if (saving.current) return
        saving.current = true
        setBusy(true)
        setErrors({})
        setError('')
        try {
            await operation()
            onChanged(success)
        } catch (failure) {
            const response = failure.response
            setErrors(response?.data?.errors ?? {})
            setError(response?.status === 409 ? 'الفترة تتداخل مع فترة مفعّلة.'
                : response?.status === 422 ? 'تحقّق من وقت التوفر.'
                    : 'تعذّر حفظ الفترة.')
        } finally {
            saving.current = false
            setBusy(false)
        }
    }

    function submit(event) {
        event.preventDefault()
        const fields = readFormValues(event.currentTarget)
        if (period) {
            for (const time of ['start_time', 'end_time']) {
                if (fields[time] === period[time].slice(0, 5)) delete fields[time]
            }
        }
        void change(() => saveTeacherAvailability(period?.id, fields),
            period ? 'حُفظ تعديل فترة التوفر.' : 'أُضيفت فترة التوفر.')
    }

    function fieldProps(name) {
        return {
            name,
            required: true,
            'aria-invalid': errors[name] ? true : undefined,
            'aria-describedby': errors[name] ? `availability-${name}-error` : undefined,
        }
    }

    function fieldError(name) {
        return errors[name] && <span id={`availability-${name}-error`} className="sr-only">{messages[name]}</span>
    }

    return <ModalDialog compact title={t(period ? 'تعديل فترة التوفر' : 'إضافة فترة توفر')} busy={busy} onClose={onClose}>
        <FormFeedback message={error} details={Object.keys(errors).map((field) => messages[field])} />
        <form hidden={confirmDelete} onSubmit={submit} className={confirmDelete ? '' : 'grid gap-4'}>
            <fieldset disabled={busy} className="grid min-w-0 gap-4">
                <label className="grid gap-1.5 text-sm font-bold">
                    {t('اليوم')}
                    <select {...fieldProps('day_of_week')} className={styles.select}
                        defaultValue={period?.day_of_week ?? selectedDay ?? ''}>
                        <option value="" disabled>{t('اختر يومًا')}</option>
                        {days.map(([value, label]) => <option key={value} value={value}>{t(label)}</option>)}
                    </select>
                    {fieldError('day_of_week')}
                </label>
                <div className="grid gap-3 sm:grid-cols-2">
                    <label className="grid gap-1.5 text-sm font-bold">
                        {t('من الساعة')}
                        <input {...fieldProps('start_time')} type="time" step={60} dir="ltr" className={styles.select}
                            defaultValue={period?.start_time.slice(0, 5)} />
                        {fieldError('start_time')}
                    </label>
                    <label className="grid gap-1.5 text-sm font-bold">
                        {t('إلى الساعة')}
                        <input {...fieldProps('end_time')} type="time" step={60} dir="ltr" className={styles.select}
                            defaultValue={period?.end_time.slice(0, 5)} />
                        {fieldError('end_time')}
                    </label>
                </div>
            </fieldset>
            <div className="flex flex-wrap gap-2">
                <button type="submit" className={styles.primary} disabled={busy}>{t(busy ? 'جارٍ الحفظ…' : 'حفظ الفترة')}</button>
                <button type="button" className={styles.secondary} disabled={busy} onClick={onClose}>{t('إلغاء')}</button>
            </div>
        </form>
        {period && (confirmDelete ? <section aria-label="تأكيد حذف الفترة" className="grid gap-3">
            <p className="text-sm">{t('هل تريد حذف هذه الفترة من جدول التوفر الأسبوعي؟ تبقى الحجوزات القائمة في مواعيدها.')}</p>
            <div className="flex flex-wrap gap-2">
                <button type="button" className={styles.danger} disabled={busy}
                    onClick={() => change(() => removeTeacherAvailability(period.id), 'حُذفت فترة التوفر.')}>
                    {t(busy ? 'جارٍ الحذف…' : 'تأكيد الحذف')}
                </button>
                <button type="button" className={styles.secondary} disabled={busy} onClick={() => {
                    setError('')
                    setConfirmDelete(false)
                }}>{t('العودة للتعديل')}</button>
            </div>
        </section> : <div className="flex flex-wrap gap-2 border-t border-line pt-4">
            <button type="button" className={styles.secondary} disabled={busy}
                onClick={() => change(() => saveTeacherAvailability(period.id, { is_available: !period.is_available }),
                    period.is_available ? 'عُطّلت فترة التوفر.' : 'فُعّلت فترة التوفر.')}>
                {period.is_available ? 'تعطيل الفترة' : 'تفعيل الفترة'}
            </button>
            <button type="button" className={`${styles.secondary} text-danger`} disabled={busy} onClick={() => {
                setError('')
                setConfirmDelete(true)
            }}>{t('حذف الفترة')}</button>
        </div>)}
    </ModalDialog>
}
