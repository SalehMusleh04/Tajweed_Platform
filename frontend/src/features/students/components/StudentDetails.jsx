import { useEffect, useRef, useState } from 'react'
import { X } from 'lucide-react'

import useRequest from '../../../shared/api/useRequest'
import { accountLabels, formatDirectoryDate, personName } from '../../../shared/utils/directoryLabels'
import styles from '../../../shared/styles/AdminDirectory.module.css'
import { getStudent, setStudentStatus } from '../api/studentsApi'

export default function StudentDetails({ id, onClose, onUpdated, onConflict }) {
    const dialog = useRef(null)
    const saving = useRef(false)
    const detail = useRequest(getStudent, id)
    const [confirming, setConfirming] = useState(false)
    const [busy, setBusy] = useState(false)
    const [error, setError] = useState('')
    const student = detail.data
    const suspending = student?.status === 'active'
    const canUpdate = Object.hasOwn(accountLabels, student?.status)

    useEffect(() => {
        const element = dialog.current
        element.showModal()
        return () => element.close()
    }, [])

    async function updateStatus() {
        if (saving.current || !canUpdate) return
        const action = suspending ? 'suspend' : 'activate'
        saving.current = true
        setBusy(true)
        setError('')
        try {
            await setStudentStatus(id, action)
            onUpdated(action)
        } catch (requestError) {
            if (requestError.response?.status === 409) {
                setError('تغيّرت حالة الحساب. تم تحديث الملف والقائمة.')
                setConfirming(false)
                detail.refetch()
                onConflict()
            } else {
                setError('تعذّر تحديث حالة الحساب. حاول مرة أخرى.')
            }
        } finally {
            saving.current = false
            setBusy(false)
        }
    }

    return (
        <dialog ref={dialog} dir="rtl" aria-labelledby="student-detail-title" className={styles.dialog}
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
                        <h2 id="student-detail-title" className="wrap-anywhere text-2xl font-extrabold text-forest">
                            {personName(student, 'ملف الطالب')}
                        </h2>
                        {student?.email && <bdi className="wrap-anywhere text-sm text-muted">{student.email}</bdi>}
                    </div>
                    <button type="button" onClick={onClose} disabled={busy} className={styles.iconButton}
                        aria-label="إغلاق ملف الطالب"><X size={20} aria-hidden="true" /></button>
                </header>

                {detail.loading && <p role="status" className="py-6 text-muted">جارٍ تحميل ملف الطالب…</p>}
                {detail.error && <p role="alert" className="py-6 text-danger">
                    تعذّر تحميل الملف. <button type="button" className="font-bold underline" onClick={detail.refetch}>إعادة المحاولة</button>
                </p>}
                {student && (
                    <div className="grid gap-5">
                        <dl className={styles.detailsGrid}>
                            <div><dt>حالة الحساب</dt><dd><span className={styles.accountStatus} data-status={student.status}>
                                {accountLabels[student.status] ?? 'غير متاحة'}</span></dd></div>
                            <div><dt>تاريخ التسجيل</dt><dd>{formatDirectoryDate(student.created_at)}</dd></div>
                            <div><dt>حجوزات الطالب</dt><dd>{student.student_bookings_count ?? '—'}</dd></div>
                            <div><dt>اشتراكات باسم الطالب</dt><dd>{student.subscriptions_count ?? '—'}</dd></div>
                        </dl>
                        <section className={styles.detailsText}>
                            <h3>ولي الأمر</h3>
                            {student.parent ? <>
                                <p>{personName(student.parent, 'ولي الأمر')}</p>
                                <bdi className="wrap-anywhere text-sm text-muted">{student.parent.email}</bdi>
                            </> : <p>{student.parent_id ? 'بيانات ولي الأمر غير متاحة.' : 'حساب مستقل'}</p>}
                        </section>

                        {canUpdate && (
                            <section className="grid gap-3 border-t border-line pt-4" aria-label="إدارة حساب الطالب">
                                {confirming && <p className="text-sm">
                                    {suspending ? 'إيقاف الحساب ينهي جلسات دخول الطالب ويمنعه من تسجيل الدخول.' : 'تفعيل الحساب يسمح للطالب بتسجيل الدخول وفق صلاحياته.'}
                                </p>}
                                <div className="flex flex-wrap gap-2">
                                    <button type="button" disabled={busy} className={suspending ? styles.danger : styles.primary}
                                        onClick={() => {
                                            if (confirming) void updateStatus()
                                            else {
                                                setError('')
                                                setConfirming(true)
                                            }
                                        }}>
                                        {busy ? 'جارٍ تحديث الحساب…' : `${confirming ? 'تأكيد ' : ''}${suspending ? 'إيقاف الحساب' : 'تفعيل الحساب'}`}
                                    </button>
                                    {confirming && <button type="button" disabled={busy} className={styles.secondary}
                                        onClick={() => setConfirming(false)}>إلغاء</button>}
                                </div>
                            </section>
                        )}
                    </div>
                )}
                {error && <p role="alert" className="text-sm font-bold text-danger">{error}</p>}
            </section>
        </dialog>
    )
}
