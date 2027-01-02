import { useLocale } from '../../../shared/i18n/locale'
import TeacherProgressForm from '../../progress/TeacherProgressForm'
import { useRef, useState } from 'react'

import useRequest from '../../../shared/api/useRequest'
import FormFeedback from '../../../shared/components/FormFeedback'
import ModalDialog from '../../../shared/components/ModalDialog'
import styles from '../../../shared/styles/AdminDirectory.module.css'
import { formatDirectoryDate, personName } from '../../../shared/utils/directoryLabels'
import { readFormValues } from '../../../shared/utils/formValues'
import SectionStatus from '../../dashboard/components/SectionStatus'
import { bookingStatuses, reportingTimezone } from '../../dashboard/utils/dashboardHelpers'
import { getTeacherBooking, updateTeacherBooking } from '../api/teacherBookingsApi'

const options = [
    { key: 'confirm', label: 'تأكيد الحجز', success: 'تم تأكيد الحجز.', prompt: 'تأكيد هذا الحجز؟' },
    { key: 'meeting', label: 'تعديل رابط الاجتماع', success: 'حُفظ رابط الاجتماع.' },
    { key: 'cancel', label: 'إلغاء الحجز', success: 'أُلغي الحجز.', destructive: true },
    { key: 'finish', label: 'إنهاء الجلسة', success: 'أُرسلت الجلسة لتأكيد الإتمام.', prompt: 'إرسال الجلسة لتأكيد الإتمام؟' },
    { key: 'no_show', action: 'no-show', label: 'تسجيل عدم حضور الطالب', success: 'سُجّل عدم حضور الطالب.', prompt: 'تأكيد عدم حضور الطالب؟', destructive: true },
]

const time = new Intl.DateTimeFormat('en-GB', { timeZone: reportingTimezone, hour: '2-digit', minute: '2-digit' })

function meetingHref(value) {
    if (!value) return null
    try {
        const url = new URL(value)
        return ['http:', 'https:'].includes(url.protocol) ? url.href : null
    } catch {
        return null
    }
}

export default function TeacherBookingDialog({ id, onClose, onChanged }) {
    const { t, locale } = useLocale()
    const request = useRequest(getTeacherBooking, id)
    const booking = request.data
    const [progress, setProgress] = useState(false)
    const [operation, setOperation] = useState(null)
    const [busy, setBusy] = useState(false)
    const [error, setError] = useState('')
    const saving = useRef(false)
    const meeting = meetingHref(booking?.meeting_url)

    function choose(value) {
        setOperation(value)
        setError('')
    }

    async function submit(event) {
        event.preventDefault()
        if (saving.current || !operation) return
        const payload = readFormValues(event.currentTarget)
        if (operation.key === 'cancel' && !payload.reason) {
            setError('أدخل سبب الإلغاء.')
            return
        }

        saving.current = true
        setBusy(true)
        setError('')
        try {
            await updateTeacherBooking(id, operation.action ?? operation.key, payload)
            onChanged(operation.success)
        } catch (failure) {
            const status = failure.response?.status
            setError(status === 409 ? 'الإجراء غير متاح في حالة الحجز الحالية.'
                : status === 422 && operation.key === 'meeting' ? 'أدخل رابط اجتماع صالحًا.'
                    : status === 422 && operation.key === 'cancel' ? 'تحقّق من سبب الإلغاء.'
                        : 'تعذّر حفظ الإجراء.')
            if (status === 409) {
                setOperation(null)
                request.refetch()
            }
        } finally {
            saving.current = false
            setBusy(false)
        }
    }

    if (progress) return <ModalDialog title={booking?.lesson ?? 'تفاصيل الحجز'} onClose={onClose}>
        <TeacherProgressForm booking={id} onBack={() => setProgress(false)} />
    </ModalDialog>

    return <ModalDialog title={booking?.lesson ?? 'تفاصيل الحجز'} busy={busy} onClose={onClose}>
        <SectionStatus request={request} loadingText="جارٍ تحميل الحجز…" errorText="تعذّر تحميل الحجز." />
        <FormFeedback message={error} />
        {booking && <>
            <dl className={styles.detailsGrid}>
                <div><dt>{t('الطالب')}</dt><dd>{personName(booking.student, 'غير متاح')}</dd></div>
                <div><dt>{t('الحالة')}</dt><dd>{t(bookingStatuses.find(({ key }) => key === booking.status)?.label)}</dd></div>
                <div><dt>{t('التاريخ')}</dt><dd>{formatDirectoryDate(booking.starts_at, locale)}</dd></div>
                <div><dt>{t('الوقت بتوقيت عمّان')}</dt><dd><bdi dir="ltr">
                    {time.format(new Date(booking.starts_at))} – {time.format(new Date(booking.ends_at))}
                </bdi></dd></div>
                {booking.no_show_party && <div><dt>{t('الطرف الغائب')}</dt><dd>{booking.no_show_party === 'student' ? 'الطالب' : 'المعلّم'}</dd></div>}
                {meeting && <div><dt>{t('الاجتماع')}</dt><dd>
                    <a className="font-bold text-forest animated-underline" href={meeting} target="_blank" rel="noopener noreferrer">{t('فتح رابط الاجتماع')}</a>
                </dd></div>}
            </dl>
            {booking.cancellation_reason && <section className={styles.detailsText}>
                <h3>{t('سبب الإلغاء')}</h3><p>{booking.cancellation_reason}</p>
            </section>}

            {!operation && <div className="flex flex-wrap gap-2">
                {['awaiting_approval', 'completed', 'disputed'].includes(booking.status) &&
                    <button type="button" className={styles.secondary} onClick={() => setProgress(true)}>{t('تقرير التعلّم')}</button>}
                {options.filter(({ key }) => booking.actions[key]).map((option) => (
                    <button key={option.key} type="button" onClick={() => choose(option)}
                        className={option.destructive ? styles.secondary : styles.primary}>
                        {t(option.key === 'meeting' && !meeting ? 'إضافة رابط الاجتماع' : option.label)}
                    </button>
                ))}
            </div>}
            {operation && <form onSubmit={submit} className="grid gap-3">
                {operation.key === 'meeting' && <label className="grid gap-1 text-sm font-bold">
                    {t('رابط الاجتماع')}
                    <input className={styles.select} name="meeting_url" type="url" dir="ltr" maxLength={500}
                        required disabled={busy} aria-invalid={error ? true : undefined} defaultValue={meeting ?? ''} />
                </label>}
                {operation.key === 'cancel' && <label className="grid gap-1 text-sm font-bold">
                    {t('سبب الإلغاء')}
                    <textarea className={styles.reason} name="reason" required maxLength={1000} rows={3}
                        disabled={busy} aria-invalid={error ? true : undefined} />
                </label>}
                {operation.prompt && <p className="text-sm">{operation.prompt}</p>}
                <div className="flex flex-wrap gap-2">
                    <button type="submit" className={operation.destructive ? styles.danger : styles.primary} disabled={busy}>
                        {t(busy ? 'جارٍ الحفظ…' : operation.key === 'meeting' ? 'حفظ الرابط' : 'تأكيد الإجراء')}
                    </button>
                    <button className={styles.secondary} type="button" disabled={busy} onClick={() => choose(null)}>{t('رجوع')}</button>
                </div>
            </form>}
        </>}
    </ModalDialog>
}
