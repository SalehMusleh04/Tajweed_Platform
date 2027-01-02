import { useState } from 'react'
import { useLocale } from '../../shared/i18n/locale'
import useRequest from '../../shared/api/useRequest'
import ModalDialog from '../../shared/components/ModalDialog'
import styles from '../../shared/styles/AdminDirectory.module.css'
import { readFormValues } from '../../shared/utils/formValues'
import SectionStatus from '../dashboard/components/SectionStatus'
import ReportDetails from './ReportDetails'
import { loadProgress, mastery, understanding } from './progressApi'

export default function AdminProgressPage() {
    const { t, locale } = useLocale()
    const tr = (ar, en) => locale === 'en' ? en : ar
    const resource = '/api/admin/progress-reports'
    const [page, setPage] = useState(1)
    const [filters, setFilters] = useState('')
    const [id, setId] = useState(null)
    const request = useRequest(loadProgress, resource + '?page=' + page + filters)
    const details = useRequest(loadProgress, id ? resource + '/' + id : null)
    const record = details.data?.data

    function filter(event) {
        event.preventDefault()
        const fields = Object.entries(readFormValues(event.currentTarget)).filter(([, value]) => value)
        setFilters(fields.length ? '&' + new URLSearchParams(fields) : '')
        setPage(1)
    }

    return <section className="grid gap-4">
        <h1 className="text-3xl font-extrabold text-forest">{t('تقارير التعلّم')}</h1>
        <form onSubmit={filter} className="flex flex-wrap items-end gap-2">
            {[['student_id', 'رقم الطالب'], ['teacher_id', 'رقم المعلّم'], ['topic_id', 'رقم الموضوع']].map(([name, label]) =>
                <label className="grid gap-1" key={name}>{t(label)}<input className={styles.reason} name={name} type="number" min={1} /></label>)}
            <label className="grid gap-1">{t('المستوى')}
                <select className={styles.reason} name="level"><option value="">{t('الكل')}</option>
                    {['تأسيسي', 'تكميلي', 'متقدم'].map((level) => <option key={level} value={level}>{t(level)}</option>)}
                </select>
            </label>
            <label className="grid gap-1">{t('التقييم')}
                <select className={styles.reason} name="mastery_status"><option value="">{t('الكل')}</option>
                    {Object.entries(mastery).map(([key, label]) => <option key={key} value={key}>{t(label)}</option>)}
                </select>
            </label>
            <button className={styles.primary}>{t('تطبيق الفلاتر')}</button>
        </form>
        <SectionStatus request={request} loadingText={tr('جارٍ تحميل السجل…', 'Loading records…')} errorText={tr('تعذّر تحميل السجل.', 'Could not load records.')} />
        {request.data?.data.length === 0 && <p className="text-muted">{tr('لا توجد سجلات.', 'No records.')}</p>}
        {!!request.data?.data.length && <div className="overflow-x-auto">
            <table className="w-full text-start text-sm">
                <thead><tr className="border-b border-line">
                    {['الدرس', 'الطالب', 'المعلّم', 'التقييم', 'التفاصيل'].map((label) =>
                        <th className="p-2 text-start" key={label}>{t(label)}</th>)}
                </tr></thead>
                <tbody>{request.data.data.map((row) => <tr className="border-b border-line" key={row.id}>
                    <td className="p-2">{row.title}</td><td className="p-2">{row.student_id}</td><td className="p-2">{row.teacher_id}</td>
                    <td className="p-2">{t(understanding[row.understanding_level])} · {t(mastery[row.mastery_status])}</td>
                    <td className="p-2"><button className={styles.secondary} onClick={() => setId(row.id)}>{tr('عرض', 'View')}</button></td>
                </tr>)}</tbody>
            </table>
        </div>}
        {request.data?.last_page > 1 && <div className="flex gap-2">
            <button className={styles.secondary} disabled={page <= 1} onClick={() => setPage(page - 1)}>{t('السابق')}</button>
            <button className={styles.secondary} disabled={page >= request.data.last_page} onClick={() => setPage(page + 1)}>{t('التالي')}</button>
        </div>}
        {id && <ModalDialog title={t('تفاصيل التقرير')} onClose={() => setId(null)}>
            <SectionStatus request={details} loadingText={t('جارٍ التحميل…')} errorText={t('تعذّر تحميل التفاصيل.')} />
            {record && <><p>{t('الطالب')} {record.student_id}{record.booking_id ? tr(' · الحجز ', ' · Booking ') + record.booking_id : ''}</p>
                <strong>{record.title}</strong><ReportDetails report={record} /></>}
        </ModalDialog>}
    </section>
}
