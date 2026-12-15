import { useRef, useState } from 'react'
import axiosClient from '../../shared/api/axiosClient'
import FormFeedback from '../../shared/components/FormFeedback'
import ModalDialog from '../../shared/components/ModalDialog'
import styles from '../../shared/styles/AdminDirectory.module.css'
import { readFormValues } from '../../shared/utils/formValues'
import { sessionOptions } from './progressApi'

export default function SafetySupport() {
    const [open, setOpen] = useState(false)
    const [busy, setBusy] = useState(false)
    const [error, setError] = useState('')
    const [reference, setReference] = useState(null)
    const sending = useRef(false)

    async function submit(event) {
        event.preventDefault()
        if (sending.current) return
        const fields = readFormValues(event.currentTarget)
        if (!fields.description) return setError('اكتب ما حدث.')
        sending.current = true
        setBusy(true)
        setError('')
        try {
            const { data } = await axiosClient.post('/api/account/safety-reports', fields, sessionOptions)
            setReference(data.data.reference)
        } catch (failure) {
            setError(failure.response?.status === 429 ? 'جرّب إرسال البلاغ بعد قليل.' : 'تعذّر إرسال البلاغ.')
        } finally {
            sending.current = false
            setBusy(false)
        }
    }

    return <section>
        <button className={styles.secondary} onClick={() => setOpen(true)}>المساعدة والدعم</button>
        {open && <ModalDialog title="المساعدة والدعم" busy={busy} onClose={() => { setOpen(false); setError(''); setReference(null) }}>
            <p className="text-sm">يمكنك الإبلاغ مباشرة لفريق الدعم. تراجع المنصة البلاغات خارج خدمات الطوارئ. إذا كنت في خطر الآن، اطلب المساعدة فورًا من شخص بالغ تثق به أو من خدمات الطوارئ المحلية.</p>
            {reference ? <p role="status">تم تسجيل بلاغك. الرقم المرجعي {reference}.</p> : <form className="grid gap-3" onSubmit={submit}>
                <label className="grid gap-1">نوع البلاغ
                    <select className={styles.reason} name="category" required defaultValue="">
                        <option value="" disabled>اختر نوع البلاغ</option>
                        <option value="conduct">تصرف غير مناسب</option>
                        <option value="lesson">مشكلة في درس</option>
                        <option value="safety">مشكلة تتعلق بالسلامة</option>
                    </select>
                </label>
                <label className="grid gap-1">ماذا حدث؟
                    <textarea className={styles.reason} name="description" rows={4} maxLength={4000} required />
                </label>
                <button className={styles.primary} disabled={busy}>إرسال البلاغ</button>
                <FormFeedback message={error} />
            </form>}
        </ModalDialog>}
    </section>
}
