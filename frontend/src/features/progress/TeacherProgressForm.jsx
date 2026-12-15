import { useLocale } from '../../shared/i18n/locale'
import { useRef, useState } from 'react'
import axiosClient from '../../shared/api/axiosClient'
import useRequest from '../../shared/api/useRequest'
import FormFeedback from '../../shared/components/FormFeedback'
import styles from '../../shared/styles/AdminDirectory.module.css'
import { readFormValues } from '../../shared/utils/formValues'
import SectionStatus from '../dashboard/components/SectionStatus'
import ReportDetails from './ReportDetails'
import { loadProgress, understanding, mastery } from './progressApi'

export default function TeacherProgressForm({ booking, onBack }) {
    const { t } = useLocale()
    const url = '/api/teacher/bookings/' + booking + '/progress'
    const request = useRequest(loadProgress, url)
    const data = request.data?.data
    const [busy, setBusy] = useState(false)
    const [editing, setEditing] = useState(false)
    const [error, setError] = useState('')
    const [notice, setNotice] = useState('')
    const saving = useRef(false)

    async function submit(event) {
        event.preventDefault()
        if (saving.current) return
        const fields = readFormValues(event.currentTarget)
        saving.current = true
        setBusy(true)
        setError('')
        try {
            await axiosClient.put(url, fields)
            setNotice('حُفظ تقرير التعلّم.')
            setEditing(false)
            request.refetch()
        } catch (failure) {
            setError(failure.response?.status === 409 ? 'التقرير غير متاح لحالة الحجز الحالية.' : 'تعذّر حفظ التقرير.')
        } finally {
            saving.current = false
            setBusy(false)
        }
    }

    const report = data?.report
    return <section className="grid gap-3">
        <h3 className="font-bold text-forest">{t('تقرير التعلّم')}</h3>
        <SectionStatus request={request} loadingText="جارٍ تحميل التقرير…" errorText="تعذّر تحميل التقرير." />
        {notice && <p role="status">{notice}</p>}
        {data && (editing && data.editable ? <form className="grid gap-3" onSubmit={submit}>
            <label className="grid gap-1">{t('مستوى الفهم')}
                <select className={styles.reason} name="understanding_level" required defaultValue={report?.understanding_level ?? ''}>
                    <option value="" disabled>{t('اختر المستوى')}</option>
                    {Object.entries(understanding).map(([value, label]) => <option key={value} value={value}>{t(label)}</option>)}
                </select>
            </label>
            <label className="grid gap-1">{t('حالة الإتقان')}
                <select className={styles.reason} name="mastery_status" required defaultValue={report?.mastery_status ?? ''}>
                    <option value="" disabled>{t('اختر الحالة')}</option>
                    {Object.entries(mastery).map(([value, label]) => <option key={value} value={value}>{t(label)}</option>)}
                </select>
            </label>
            <label className="grid gap-1">{t('ملاحظات المعلّم')}
                <textarea className={styles.reason} rows={3} name="teacher_notes" maxLength={2000} defaultValue={report?.teacher_notes ?? ''} />
            </label>
            <label className="grid gap-1">{t('التوصيات')}
                <textarea className={styles.reason} rows={3} name="recommendations" maxLength={2000} defaultValue={report?.recommendations ?? ''} />
            </label>
            <button className={styles.primary} disabled={busy}>{t('حفظ التقرير')}</button>
        </form> : <>
            {report ? <ReportDetails report={report} /> : <p className="text-muted">{t('لا يوجد تقرير لهذا الحجز.')}</p>}
            {data.editable && <button type="button" className={styles.primary} onClick={() => setEditing(true)}>
                {t(report ? 'تعديل التقرير' : 'إنشاء تقرير')}
            </button>}
        </>)}
        <button type="button" className={styles.secondary} disabled={busy} onClick={onBack}>{t('رجوع')}</button>
        <FormFeedback message={error} />
    </section>
}
