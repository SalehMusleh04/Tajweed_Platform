import { useLocale } from '../../../shared/i18n/locale'
import { useRef, useState } from 'react'
import { Check } from 'lucide-react'

import useRequest from '../../../shared/api/useRequest'
import { teacherReviewChannel } from '../../../shared/api/teacherReviewUpdates'
import downloadTeacherDocument from '../../../shared/api/downloadTeacherDocument'
import ModalDialog from '../../../shared/components/ModalDialog'
import FormFeedback from '../../../shared/components/FormFeedback'
import { readFormValues } from '../../../shared/utils/formValues'
import { getTeacher, reviewTeacher } from '../api/teachersApi'
import { approvalLabels } from '../teacherLabels'
import { accountLabels, formatDirectoryDate, personName } from '../../../shared/utils/directoryLabels'
import styles from '../../../shared/styles/AdminDirectory.module.css'

export default function TeacherDetails({ id, onClose, onReviewed, onChanged }) {
    const { t, locale } = useLocale()
    const saving = useRef(false)
    const detail = useRequest(getTeacher, id, { refreshInterval: 5000, channel: teacherReviewChannel })
    const [decision, setDecision] = useState('')
    const [busy, setBusy] = useState(false)
    const [error, setError] = useState('')
    const teacher = detail.data

    async function submit(event) {
        event.preventDefault()
        if (saving.current || !decision) return
        const { reason } = readFormValues(event.currentTarget)
        if (decision === 'reject' && !reason) {
            setError('اكتب سبب الرفض.')
            return
        }

        saving.current = true
        setBusy(true)
        setError('')
        try {
            await reviewTeacher(id, decision, reason)
            onReviewed(decision)
        } catch (requestError) {
            if (requestError.response?.status === 409) {
                setDecision('')
                setError('سبق البت في هذا الطلب. تم تحديث الحالة.')
                detail.refetch()
                onChanged()
            } else {
                setError('تعذّر حفظ القرار. حاول مرة أخرى.')
            }
        } finally {
            saving.current = false
            setBusy(false)
        }
    }

    return (
        <ModalDialog title={teacher ? personName(teacher.user, 'معلّم') : 'ملف المعلّم'}
            subtitle={teacher?.user?.email} closeLabel="إغلاق ملف المعلّم" busy={busy} onClose={onClose}>

            {detail.loading && <p role="status" className="py-6 text-muted">{t('جارٍ تحميل ملف المعلّم…')}</p>}
            {detail.error && <p role="alert" className="py-6 text-danger">
                تعذّر تحميل الملف. <button type="button" className="font-bold animated-underline" onClick={detail.refetch}>{t('إعادة المحاولة')}</button>
            </p>}
            {teacher && (
                <div className="grid gap-5">
                    <dl className={styles.detailsGrid}>
                        <div><dt>{t('حالة الاعتماد')}</dt><dd><span className={styles.badge} data-status={teacher.approval_status}>
                            {t(approvalLabels[teacher.approval_status] ?? 'غير متاحة')}</span></dd></div>
                        <div><dt>{t('حالة الحساب')}</dt><dd>{t(accountLabels[teacher.user?.status] ?? 'غير متاحة')}</dd></div>
                        <div><dt>{t('سنوات الخبرة')}</dt><dd>{teacher.experience_years ?? '—'}</dd></div>
                        <div><dt>{t('درس تجريبي')}</dt><dd>{t(teacher.offers_free_trial ? 'متاح' : 'غير متاح')}</dd></div>
                        <div><dt>{t('تاريخ إنشاء الملف')}</dt><dd>{formatDirectoryDate(teacher.created_at, locale)}</dd></div>
                        <div><dt>{t('تاريخ الاعتماد')}</dt><dd>{formatDirectoryDate(teacher.approved_at, locale)}</dd></div>
                    </dl>
                    <section className={styles.detailsText}>
                        <h3>{t('المؤهلات')}</h3>
                        <p dir="auto">{teacher.qualifications || 'المؤهلات غير مدخلة.'}</p>
                    </section>
                    {teacher.bio && <section className={styles.detailsText}><h3>{t('نبذة')}</h3><p dir="auto">{teacher.bio}</p></section>}
                        {teacher.documents?.length > 0 && <section className={styles.detailsText}>
                            <h3>{t('مستندات الاعتماد')}</h3>
                            <ul className="grid gap-2">
                                {teacher.documents.map((file) => <li key={`${file.kind}:${file.index}`}>
                                    <button type="button" className={styles.rowAction} onClick={async () => {
                                        setError('')
                                        try {
                                            await downloadTeacherDocument(`/api/admin/teachers/${id}/documents`, file)
                                        } catch {
                                            setError('تعذّر تنزيل المستند.')
                                        }
                                    }}>
                                        تنزيل {{ identity: 'وثيقة الهوية', qualifications: 'مستند المؤهلات', certificates: 'الشهادة' }[file.kind]}
                                        {file.kind !== 'identity' ? ` ${file.index + 1}` : ''}
                                    </button>
                                </li>)}
                            </ul>
                        </section>}
                    {teacher.rejection_reason && <section className={styles.detailsText}><h3>{t('سبب الرفض')}</h3>
                        <p dir="auto">{teacher.rejection_reason}</p>
                    </section>}

                    {teacher.approval_status === 'pending' && (
                        <section className="grid gap-3 border-t border-line pt-4" aria-label="مراجعة الطلب">
                            {!decision && <div className="flex flex-wrap gap-2">
                                <button type="button" className={styles.primary} onClick={() => setDecision('approve')}>
                                    <Check size={17} aria-hidden="true" /> اعتماد المعلّم
                                </button>
                                <button type="button" className={styles.secondary} onClick={() => setDecision('reject')}>{t('رفض الطلب')}</button>
                            </div>}
                            {decision && <form onSubmit={submit} className="grid gap-3">
                                {decision === 'reject' ? <label className="grid gap-2 text-sm font-bold">
                                    سبب الرفض
                                    <textarea name="reason" rows={3} maxLength={1000} required disabled={busy}
                                        className={styles.reason} />
                                </label> : <p className="text-sm">{t('اعتماد هذا الطلب يحدّث حالة المعلّم إلى «معتمد».')}</p>}
                                <div className="flex flex-wrap gap-2">
                                    <button type="submit" className={decision === 'reject' ? styles.danger : styles.primary} disabled={busy}>
                                        {busy ? 'جارٍ حفظ القرار…' : decision === 'reject' ? 'تأكيد الرفض' : 'تأكيد الاعتماد'}
                                    </button>
                                    <button type="button" className={styles.secondary} disabled={busy} onClick={() => {
                                        setDecision('')
                                        setError('')
                                    }}>{t('إلغاء')}</button>
                                </div>
                            </form>}
                        </section>
                    )}
                </div>
            )}
            <FormFeedback message={error} />
        </ModalDialog>
    )
}
