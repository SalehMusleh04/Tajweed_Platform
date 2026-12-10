import { useEffect, useRef, useState } from 'react'
import { Check, X } from 'lucide-react'

import useRequest from '../../../shared/api/useRequest'
import { getTeacher, reviewTeacher } from '../api/teachersApi'
import { approvalLabels } from '../teacherLabels'
import { accountLabels, formatDirectoryDate, personName } from '../../../shared/utils/directoryLabels'
import styles from '../../../shared/styles/AdminDirectory.module.css'

export default function TeacherDetails({ id, onClose, onReviewed, onChanged }) {
    const dialog = useRef(null)
    const saving = useRef(false)
    const detail = useRequest(getTeacher, id)
    const [decision, setDecision] = useState('')
    const [busy, setBusy] = useState(false)
    const [error, setError] = useState('')
    const teacher = detail.data

    useEffect(() => {
        const element = dialog.current
        element.showModal()
        return () => element.close()
    }, [])

    async function submit(event) {
        event.preventDefault()
        if (saving.current || !decision) return
        const reason = new FormData(event.currentTarget).get('reason')?.trim()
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
        <dialog ref={dialog} dir="rtl" aria-labelledby="teacher-detail-title" className={styles.dialog}
            onCancel={(event) => {
                event.preventDefault()
                if (!saving.current) onClose()
            }}
            onClick={(event) => {
                if (event.target === event.currentTarget && !saving.current) onClose()
            }}>
            <section className={styles.dialogContent}>
                <header className="flex items-start justify-between gap-4 border-b border-line pb-4">
                    <div className="min-w-0">
                        <h2 id="teacher-detail-title" className="wrap-anywhere text-2xl font-extrabold text-forest">
                            {teacher ? personName(teacher.user, 'معلّم') : 'ملف المعلّم'}
                        </h2>
                        {teacher?.user?.email && <bdi className="wrap-anywhere text-sm text-muted">{teacher.user.email}</bdi>}
                    </div>
                    <button type="button" onClick={onClose} disabled={busy} className={styles.iconButton}
                        aria-label="إغلاق ملف المعلّم"><X size={20} aria-hidden="true" /></button>
                </header>

                {detail.loading && <p role="status" className="py-6 text-muted">جارٍ تحميل ملف المعلّم…</p>}
                {detail.error && <p role="alert" className="py-6 text-danger">
                    تعذّر تحميل الملف. <button type="button" className="font-bold underline" onClick={detail.refetch}>إعادة المحاولة</button>
                </p>}
                {teacher && (
                    <div className="grid gap-5">
                        <dl className={styles.detailsGrid}>
                            <div><dt>حالة الاعتماد</dt><dd><span className={styles.badge} data-status={teacher.approval_status}>
                                {approvalLabels[teacher.approval_status] ?? 'غير متاحة'}</span></dd></div>
                            <div><dt>حالة الحساب</dt><dd>{accountLabels[teacher.user?.status] ?? 'غير متاحة'}</dd></div>
                            <div><dt>سنوات الخبرة</dt><dd>{teacher.experience_years ?? '—'}</dd></div>
                            <div><dt>درس تجريبي</dt><dd>{teacher.offers_free_trial ? 'متاح' : 'غير متاح'}</dd></div>
                            <div><dt>تاريخ إنشاء الملف</dt><dd>{formatDirectoryDate(teacher.created_at)}</dd></div>
                            <div><dt>تاريخ الاعتماد</dt><dd>{formatDirectoryDate(teacher.approved_at)}</dd></div>
                        </dl>
                        <section className={styles.detailsText}>
                            <h3>المؤهلات</h3>
                            <p dir="auto">{teacher.qualifications || 'المؤهلات غير مدخلة.'}</p>
                        </section>
                        {teacher.bio && <section className={styles.detailsText}><h3>نبذة</h3><p dir="auto">{teacher.bio}</p></section>}
                        {teacher.rejection_reason && <section className={styles.detailsText}><h3>سبب الرفض</h3>
                            <p dir="auto">{teacher.rejection_reason}</p>
                        </section>}

                        {teacher.approval_status === 'pending' && (
                            <section className="grid gap-3 border-t border-line pt-4" aria-label="مراجعة الطلب">
                                {!decision && <div className="flex flex-wrap gap-2">
                                    <button type="button" className={styles.primary} onClick={() => setDecision('approve')}>
                                        <Check size={17} aria-hidden="true" /> اعتماد المعلّم
                                    </button>
                                    <button type="button" className={styles.secondary} onClick={() => setDecision('reject')}>رفض الطلب</button>
                                </div>}
                                {decision && <form onSubmit={submit} className="grid gap-3">
                                    {decision === 'reject' ? <label className="grid gap-2 text-sm font-bold">
                                        سبب الرفض
                                        <textarea name="reason" rows={3} maxLength={1000} required disabled={busy}
                                            className={styles.reason} />
                                    </label> : <p className="text-sm">اعتماد هذا الطلب يحدّث حالة المعلّم إلى «معتمد».</p>}
                                    <div className="flex flex-wrap gap-2">
                                        <button type="submit" className={decision === 'reject' ? styles.danger : styles.primary} disabled={busy}>
                                            {busy ? 'جارٍ حفظ القرار…' : decision === 'reject' ? 'تأكيد الرفض' : 'تأكيد الاعتماد'}
                                        </button>
                                        <button type="button" className={styles.secondary} disabled={busy} onClick={() => {
                                            setDecision('')
                                            setError('')
                                        }}>إلغاء</button>
                                    </div>
                                </form>}
                            </section>
                        )}
                    </div>
                )}
                {error && <p role="alert" className="text-sm font-bold text-danger">{error}</p>}
            </section>
        </dialog>
    )
}
