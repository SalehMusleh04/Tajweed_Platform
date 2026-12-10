import { useRef, useState } from 'react'
import { LoaderCircle, Mail } from 'lucide-react'
import { Link, Navigate, useLocation, useNavigate } from 'react-router-dom'

import useRequest from '../../../shared/api/useRequest'
import { getPublicAccount, login } from '../api/authApi'
import AuthInput from '../components/AuthInput'
import AuthLayout from '../components/AuthLayout'
import PasswordInput from '../components/PasswordInput'
import FormFeedback from '../../../shared/components/FormFeedback'
import { readFormValues } from '../../../shared/utils/formValues'

const messages = {
    401: 'البريد الإلكتروني أو كلمة المرور غير صحيحة.',
    403: 'تعذّر الدخول بهذا الحساب. تحقّق من حالة الحساب.',
    419: 'انتهت صلاحية طلب الدخول. حاول مرة أخرى.',
    422: 'تحقّق من البيانات المدخلة.',
    429: 'محاولات كثيرة. حاول مجددًا بعد دقيقة.',
}

export default function LoginPage() {
    const location = useLocation()
    const navigate = useNavigate()
    const session = useRequest(getPublicAccount)
    const submitting = useRef(false)
    const [busy, setBusy] = useState(false)
    const [error, setError] = useState('')
    const [fieldErrors, setFieldErrors] = useState({})
    const [showRedirectMessage, setShowRedirectMessage] = useState(true)
    const from = location.state?.from
    const adminDestination = typeof from === 'string' && /^\/admin(?:\/|\?|$)/.test(from)
        && !/^\/admin\/login(?:\/|\?|$)/.test(from) ? from : '/admin'

    const teacherDestination = typeof from === 'string' && /^\/teacher(?:\/|\?|$)/.test(from)
        ? from : '/teacher'

    const destinationFor = (account) => {
        if (account.role === 'admin') return adminDestination
        if (account.role === 'teacher') return teacherDestination
        return '/account'
    }

    if (session.data?.id) return <Navigate to={destinationFor(session.data)} replace />

    function clearFieldError(event) {
        const name = event.target.name
        setFieldErrors((previous) => ({ ...previous, [name]: undefined }))
    }

    async function submit(event) {
        event.preventDefault()
        if (submitting.current || session.loading) return
        const form = event.currentTarget
        const credentials = readFormValues(form)
        const errors = {}
        if (!credentials.email) errors.email = 'أدخل البريد الإلكتروني.'
        else if (form.elements.email.validity.typeMismatch) errors.email = 'أدخل بريدًا إلكترونيًا صحيحًا.'
        if (!credentials.password.trim()) errors.password = 'أدخل كلمة المرور.'

        setError('')
        setFieldErrors(errors)
        setShowRedirectMessage(false)
        if (Object.keys(errors).length) {
            form.elements[Object.keys(errors)[0]].focus()
            return
        }

        submitting.current = true
        setBusy(true)
        try {
            const account = await login(credentials)
            navigate(destinationFor(account), { replace: true })
        } catch (requestError) {
            const status = requestError.response?.status
            const validation = requestError.response?.data?.errors
            if (status === 422 && validation) {
                setFieldErrors({
                    email: validation.email ? 'تحقّق من البريد الإلكتروني المدخل.' : undefined,
                    password: validation.password ? 'تحقّق من كلمة المرور المدخلة.' : undefined,
                })
            }
            setError(messages[status] ?? (requestError.response
                ? 'تعذّر تسجيل الدخول. حاول مرة أخرى.'
                : 'تعذّر الاتصال بالخادم. تحقّق من اتصالك وحاول مرة أخرى.'))
        } finally {
            submitting.current = false
            setBusy(false)
        }
    }

    const redirectMessage = showRedirectMessage ? location.state?.message : ''
    const pending = busy || session.loading

    return (
        <AuthLayout
            title="أهلًا بعودتك"
            description="سجّل الدخول إلى حسابك في منصة تجويد."
        >
            <form onSubmit={submit} noValidate className="grid gap-5">
                <AuthInput label="البريد الإلكتروني" name="email" type="email" dir="ltr"
                    autoComplete="username" placeholder="name@example.com" required icon={Mail}
                    disabled={busy} error={fieldErrors.email} onChange={clearFieldError} />
                <PasswordInput label="كلمة المرور" name="password" dir="rtl"
                    placeholder="أدخل كلمة المرور" required disabled={busy}
                    error={fieldErrors.password} onChange={clearFieldError} />

                <FormFeedback message={error || redirectMessage} details={Object.values(fieldErrors)} />
                <button type="submit" disabled={pending}
                    className="flex min-h-13 items-center justify-center gap-2 rounded-control bg-forest px-4 py-3 font-bold text-white hover:bg-sidebar-active disabled:opacity-70"
                >
                    {pending && <LoaderCircle size={18} className="motion-safe:animate-spin" aria-hidden="true" />}
                    <span aria-live="polite">
                        {busy ? 'جارٍ تسجيل الدخول…' : session.loading ? 'جارٍ التحقق من الجلسة…' : 'تسجيل الدخول'}
                    </span>
                </button>
            </form>
            <p className="mt-5 text-sm text-muted">
                جديد في تجويد؟
                <Link className="font-bold text-forest underline underline-offset-4" to="/register">أنشئ حسابًا</Link>
            </p>
        </AuthLayout>
    )
}
