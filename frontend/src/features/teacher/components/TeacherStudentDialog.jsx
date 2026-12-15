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
import { getTeacherStudentHistory, saveTeacherFeedback } from '../api/teacherStudentsApi'

const time = new Intl.DateTimeFormat('en-GB', { timeZone: reportingTimezone, hour: '2-digit', minute: '2-digit' })

export function FormatStudentBookingDate({ value }) {
    const { locale } = useLocale()
    return value ? <><span>{formatDirectoryDate(value, locale)}</span> <bdi>{time.format(new Date(value))}</bdi></> : '—'
}

export default function TeacherStudentDialog({ student, onClose }) {
    const { t } = useLocale()
    const [page, setPage] = useState(1)
    const [progress, setProgress] = useState(null)
    const [selected, setSelected] = useState(null)
    const [notice, setNotice] = useState('')
    const [error, setError] = useState('')
    const [busy, setBusy] = useState(false)
    const saving = useRef(false)
    const history = useRequest(getTeacherStudentHistory, `${student.id}:${page}`)
    const meta = history.data?.meta

    async function submit(event) {
        event.preventDefault()
        if (saving.current) return
        const fields = readFormValues(event.currentTarget)
        if (!fields.teacher_feedback) {
            setError('اكتب ملاحظة تعليمية.')
            return
        }
        saving.current = true
        setBusy(true)
        setError('')
        try {
            await saveTeacherFeedback(selected.id, fields)
            setSelected(null)
            setNotice('حُفظت الملاحظة.')
            history.refetch()
        } catch (failure) {
            const status = failure.response?.status
            setError(status === 409 ? 'الملاحظات للحجوزات المكتملة فقط.'
                : status === 422 ? 'تحقّق من طول الملاحظة.' : 'تعذّر حفظ الملاحظة.')
        } finally {
            saving.current = false
            setBusy(false)
        }
    }

    if (progress) return <ModalDialog title={personName(student, 'الطالب')} onClose={onClose}>
        <TeacherProgressForm booking={progress} onBack={() => setProgress(null)} />
    </ModalDialog>

    return <ModalDialog title={personName(student, 'الطالب')} subtitle={t('سجل الدروس بتوقيت عمّان')} busy={busy} onClose={onClose}>
        <FormFeedback message={error} />
        {notice && <p role="status" className={styles.notice}>{notice}</p>}
        {selected ? <form onSubmit={submit} className="grid gap-3">
            <label className="grid gap-2 text-sm font-bold">
                الملاحظة التعليمية
                <textarea name="teacher_feedback" className={styles.reason} rows={4} required disabled={busy}
                    aria-invalid={error ? true : undefined} onChange={() => setError('')}
                    defaultValue={selected.teacher_feedback ?? ''} />
            </label>
            <p className="text-sm text-muted">{t('يمكن للطالب وولي أمره المرتبط قراءة هذه الملاحظة.')}</p>
            <div className="flex flex-wrap gap-2">
                <button className={styles.primary} type="submit" disabled={busy}>{busy ? 'جارٍ الحفظ…' : 'حفظ الملاحظة'}</button>
                <button className={styles.secondary} type="button" disabled={busy} onClick={() => {
                    setSelected(null)
                    setError('')
                }}>{t('رجوع للسجل')}</button>
            </div>
        </form> : <>
            <dl className={styles.detailsGrid}>
                <div><dt>{t('الدروس المكتملة')}</dt><dd>{student.completed_count}</dd></div>
                <div><dt>{t('آخر درس مكتمل')}</dt><dd><FormatStudentBookingDate value={student.last_lesson_at} /></dd></div>
                <div><dt>{t('الحجز القادم')}</dt><dd><FormatStudentBookingDate value={student.upcoming_booking_at} /></dd></div>
            </dl>
            <SectionStatus request={history} loadingText="جارٍ تحميل السجل…" errorText="تعذّر تحميل السجل." />
            {history.data?.data.length === 0 && <p className="text-sm text-muted">{t('لا توجد حجوزات في هذه الصفحة.')}</p>}
            {history.data?.data.map((booking) => <article key={booking.id} className="grid gap-2 rounded-control border border-line p-4">
                <div className="flex flex-wrap items-start justify-between gap-2">
                    <h3 className="wrap-anywhere font-bold text-forest">{booking.lesson}</h3>
                    <span className={styles.badge} data-status={booking.status}>
                        {t(bookingStatuses.find(({ key }) => booking.status === key)?.label)}
                    </span>
                </div>
                <p className="text-sm text-muted"><FormatStudentBookingDate value={booking.starts_at} /></p>
                {['awaiting_approval', 'completed', 'disputed'].includes(booking.status) &&
                    <button type="button" className={styles.secondary + ' justify-self-start'}
                        onClick={() => setProgress(booking.id)}>{t('تقرير التعلّم')}</button>}
                {booking.teacher_feedback && <p className="whitespace-pre-wrap wrap-anywhere text-sm">{booking.teacher_feedback}</p>}
                {booking.status === 'completed' && <button type="button" className={`${styles.secondary} justify-self-start`}
                    onClick={() => {
                        setNotice('')
                        setSelected(booking)
                    }}>
                    {t(booking.teacher_feedback ? 'تعديل الملاحظة' : 'إضافة ملاحظة')}
                </button>}
            </article>)}
            {meta?.last_page > 1 && <nav className={styles.pagination} aria-label="صفحات سجل الحجوزات">
                <span className="text-sm text-muted">{page} / {meta.last_page}</span>
                <div className="flex gap-2">
                    <button className={styles.secondary} type="button" disabled={page === 1} onClick={() => setPage(page - 1)}>{t('السابق')}</button>
                    <button className={styles.secondary} type="button" disabled={page >= meta.last_page} onClick={() => setPage(page + 1)}>{t('التالي')}</button>
                </div>
            </nav>}
        </>}
    </ModalDialog>
}
