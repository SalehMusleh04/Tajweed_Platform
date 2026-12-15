import NotificationBell from '../../../layouts/admin/components/Header/NotificationBell'
import LearningOverview from '../../progress/LearningOverview'
import SafetySupport from '../../progress/SafetySupport'
import { useRef, useState } from 'react'
import { Link, Navigate, useLocation } from 'react-router-dom'

import useRequest from '../../../shared/api/useRequest'
import { announceTeacherReviewChange } from '../../../shared/api/teacherReviewUpdates'
import FormFeedback from '../../../shared/components/FormFeedback'
import { readFormValues } from '../../../shared/utils/formValues'
import { getFamilyContext, getPublicAccount, logoutPublic, submitQualifications } from '../api/authApi'
import AuthLayout from '../components/AuthLayout'
import ParentVerification from '../components/ParentVerification'
import { ChildMode, ParentChildren } from '../components/FamilyAccount'

const primary = 'min-h-12 rounded-control bg-forest px-4 py-3 font-bold text-white hover:bg-sidebar-active disabled:opacity-70'
const action = 'text-sm font-bold text-forest underline underline-offset-4'

async function loadAccount(signal) {
    const context = await getFamilyContext(signal)
    return { context, user: context.mode === 'child' ? null : await getPublicAccount(signal) }
}
function TeacherQualifications({ info, refresh }) {
    const [busy, setBusy] = useState(false)
    const [error, setError] = useState('')
    const submitting = useRef(false)

    async function submit(event) {
        event.preventDefault()
        if (submitting.current) return
        const { qualifications } = readFormValues(event.currentTarget)
        if (!qualifications) {
            setError('أدخل مؤهلاتك قبل إرسال الطلب.')
            return
        }

        submitting.current = true
        setBusy(true)
        setError('')
        try {
            await submitQualifications(qualifications)
            announceTeacherReviewChange()
            refresh()
        } catch (requestError) {
            setError(requestError.response?.status === 409
                ? 'لا يمكن تعديل طلب قيد المراجعة أو معتمد. حدّث الصفحة لرؤية حالته.'
                : requestError.response?.data?.errors?.qualifications?.[0] ?? 'تعذّر إرسال الطلب. حاول مرة أخرى.')
        } finally {
            submitting.current = false
            setBusy(false)
        }
    }

    if (info.qualification_status === 'pending') return <p role="status">وصلت مؤهلاتك وهي بانتظار مراجعة الإدارة.</p>
    if (info.qualification_status === 'approved') return <p role="status">اعتمدت الإدارة طلبك.</p>
    if (info.qualification_status === 'rejected') return <div className="grid gap-3">
        <p role="status">سبب الرفض: {info.rejection_reason}</p>
        <Link className={action} to="/teacher/profile#verification">رفع مستندات للمراجعة</Link>
    </div>

    return (
        <form onSubmit={submit} className="grid gap-4">
            <label className="grid gap-2 font-bold">
                المؤهلات والخبرة في تعليم التجويد
                <textarea name="qualifications" required maxLength={5000} rows={5} disabled={busy}
                    defaultValue={info.qualifications ?? ''}
                    aria-invalid={error ? true : undefined} onChange={() => setError('')}
                    className="rounded-control border border-line bg-surface p-3 font-normal" />
            </label>
            <FormFeedback message={error} />
            <button type="submit" disabled={busy} className={primary}>
                {busy ? 'جارٍ الإرسال…' : 'إرسال المؤهلات للمراجعة'}
            </button>
        </form>
    )
}

export default function AccountPage() {
    const location = useLocation()
    const session = useRequest(loadAccount)
    const [signedOut, setSignedOut] = useState(false)
    const [loggingOut, setLoggingOut] = useState(false)
    const [logoutError, setLogoutError] = useState(false)
    const user = session.data?.user
    const context = session.data?.context
    const status = session.error?.response?.status

    if (signedOut || [401, 403, 419].includes(status)) {
        return <Navigate to="/login" replace state={signedOut ? undefined : location.state} />
    }
    if (user?.role === 'admin') return <Navigate to="/admin" replace />
    if (context?.mode === 'child') return <AuthLayout title={context.child ? `أهلًا، ${context.child.first_name}` : 'وضع الطفل'}
        description="وضع الطفل"><ChildMode child={context.child} refresh={session.refetch} /></AuthLayout>

    async function signOut() {
        if (loggingOut) return
        setLoggingOut(true)
        setLogoutError(false)
        try {
            await logoutPublic()
            setSignedOut(true)
        } catch (error) {
            if (error.response?.status === 401) setSignedOut(true)
            else setLogoutError(true)
        } finally {
            setLoggingOut(false)
        }
    }

    return (
        <AuthLayout title={user ? `أهلًا، ${user.first_name}` : 'حسابك في تجويد'}
            description={user?.role === 'parent' ? 'تابع حالة اعتماد حساب ولي الأمر.'
                : user?.role === 'teacher' ? 'أرسل مؤهلاتك وتابع حالة طلبك.'
                    : 'تابع حالة حسابك في المنصة.'}>
            {session.loading && <p role="status">جارٍ تحميل الحساب…</p>}
            {session.error && <p role="alert">
                تعذّر تحميل الحساب. <button type="button" className={action} onClick={session.refetch}>إعادة المحاولة</button>
            </p>}
            {['parent', 'student'].includes(user?.role) && <NotificationBell basePath="/account" />}
            {user?.role === 'parent' && <ParentVerification />}
            {user?.role === 'parent' && context?.eligible && <ParentChildren context={context} refresh={session.refetch} />}
            {user?.role === 'teacher' && <TeacherQualifications info={user} refresh={session.refetch} />}
            {user?.role === 'teacher' && location.state?.returnToTeacherLessons && (
                <Link to="/teacher/lessons" className={`${action} mt-6 block`}>العودة إلى دروسي</Link>
            )}
            {user?.role === 'student' && (
                <p role="status" className="rounded-control border border-line bg-surface p-4">
                    {user.parent_id ? 'حسابك مرتبط بولي أمرك، وهو المسؤول عن الحجوزات والدفع.' : 'تم تفعيل حساب الطالب.'}
                </p>
            )}
            {user?.role === 'student' && <><LearningOverview /><SafetySupport /></>}
            {user && <button type="button" disabled={loggingOut} onClick={signOut} className={`${action} mt-6`}>
                {loggingOut ? 'جارٍ تسجيل الخروج…' : 'تسجيل الخروج'}
            </button>}
            {logoutError && <p role="alert" className="mt-2 text-danger">تعذّر تسجيل الخروج. حاول مرة أخرى.</p>}
        </AuthLayout>
    )
}
