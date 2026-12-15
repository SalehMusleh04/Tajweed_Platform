import { useRef, useState } from 'react'
import axiosClient from '../../../shared/api/axiosClient'
import useRequest from '../../../shared/api/useRequest'
import FormFeedback from '../../../shared/components/FormFeedback'
import styles from '../../../shared/styles/AdminDirectory.module.css'

const endpoint = '/api/account/parent-verification'
const config = { skipSessionCheck: true }
const labels = { not_submitted: 'لم يُرسل الطلب', pending: 'قيد المراجعة', approved: 'معتمد', rejected: 'مرفوض' }

async function verification(signal) {
    const { data } = await axiosClient.get(endpoint, { ...config, signal })
    return data.data
}

export default function ParentVerification() {
    const request = useRequest(verification)
    const record = request.data
    const lock = useRef(false)
    const [busy, setBusy] = useState(false)
    const [error, setError] = useState('')
    const [notice, setNotice] = useState('')

    async function submit(event) {
        event.preventDefault()
        if (lock.current) return
        const payload = record.email_verified ? new FormData(event.currentTarget) : {}
        lock.current = true
        setBusy(true)
        setError('')
        setNotice('')
        try {
            await axiosClient.post(endpoint + (record.email_verified ? '' : '/email'), payload, config)
            setNotice(record.email_verified ? 'أُرسل طلب الاعتماد.' : 'أُرسل رابط التحقق. افتحه بعد تسجيل الدخول.')
            request.refetch()
        } catch (failure) {
            const response = failure.response
            setError(response?.status === 409 ? 'حالة الطلب تغيّرت.'
                : response?.status === 429 ? 'حاول مرة أخرى بعد دقيقة.'
                    : Object.values(response?.data?.errors ?? {})[0]?.[0] ?? 'تعذّر إرسال الطلب.')
            if (response?.status === 409) request.refetch()
        } finally {
            lock.current = false
            setBusy(false)
        }
    }

    return <section className="grid gap-3" aria-label="اعتماد ولي الأمر">
        {request.loading && <p role="status">جارٍ تحميل حالة الاعتماد…</p>}
        {request.error && <button className={styles.secondary} type="button" onClick={request.refetch}>إعادة تحميل حالة الاعتماد</button>}
        {notice && <p role="status">{notice}</p>}
        {record && <>
            <p className="font-bold">الاعتماد · {labels[record.verification_status]}</p>
            {record.rejection_reason && <p className="wrap-anywhere text-danger">{record.rejection_reason}</p>}
            {!record.email_verified ? <form onSubmit={submit} className="grid gap-3">
                <p>تحقّق من بريدك أولًا. افتح الرابط وأنت مسجّل الدخول.</p>
                <button className={styles.primary} disabled={busy}>إرسال رابط التحقق</button>
                <button type="button" className={styles.secondary} onClick={request.refetch}>تحديث الحالة</button>
            </form> : ['not_submitted', 'rejected'].includes(record.verification_status) && <form onSubmit={submit} className="grid gap-3">
                <label className="grid gap-1 text-sm font-bold">
                    مستند الهوية (PDF أو JPEG أو PNG، حتى 5 ميغابايت)
                    <input name="document" type="file" accept=".pdf,.jpg,.jpeg,.png" required disabled={busy} />
                </label>
                <label className="flex items-start gap-2 text-sm">
                    <input name="guardian_declaration" value="1" type="checkbox" required disabled={busy} />
                    أقرّ بأنني ولي أمر مخوّل وأتحمّل مسؤولية إدارة حساب الطفل.
                </label>
                <button className={styles.primary} disabled={busy}>
                    {busy ? 'جارٍ الإرسال…' : record.verification_status === 'rejected' ? 'إعادة الإرسال' : 'إرسال للمراجعة'}
                </button>
            </form>}
        </>}
        <FormFeedback message={error} />
    </section>
}
