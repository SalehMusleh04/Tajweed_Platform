import { useRef, useState } from 'react'
import { LoaderCircle, Mail } from 'lucide-react'
import { Link, Navigate, useLocation, useNavigate } from 'react-router-dom'

import useRequest from '../../../shared/api/useRequest'
import { announceAccountSessionChange, getAdmin, getWebsiteAccount, login, loginAdmin } from '../api/authApi'
import { accountDestination, authReturnState } from '../api/authNavigation'
import { useLocale } from '../../../shared/i18n/locale'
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
    const adminLogin = location.pathname === '/admin/login'
    const session = useRequest(adminLogin ? getAdmin : getWebsiteAccount)
    const submitting = useRef(false)
    const [busy, setBusy] = useState(false)
    const [error, setError] = useState('')
    const [fieldErrors, setFieldErrors] = useState({})
    const [showRedirectMessage, setShowRedirectMessage] = useState(true)
    const { t } = useLocale()

    if (session.data?.id && !adminLogin) {
        const destination = session.data.role === 'admin' ? '/' : accountDestination(session.data, location.state)
        return <Navigate to={destination} state={authReturnState(destination, location.state)} replace />
    }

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
            const account = adminLogin ? await loginAdmin(credentials) : await login(credentials)
            announceAccountSessionChange()
            const destination = adminLogin ? '/admin' : accountDestination(account, location.state)
            navigate(destination, { state: authReturnState(destination, location.state), replace: true })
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
            publicPage
            title="أهلًا بعودتك"
            description="سجّل الدخول إلى حسابك في منصة تجويد."
        >
            <form onSubmit={submit} noValidate className="grid gap-4">
                <AuthInput label={t('البريد الإلكتروني')} name="email" type="email" dir="ltr"
                    autoComplete="username" placeholder="name@example.com" required icon={Mail}
                    disabled={busy} error={t(fieldErrors.email)} onChange={clearFieldError} />
                <PasswordInput label={t('كلمة المرور')} name='password'
                    placeholder={t('أدخل كلمة المرور.')} required disabled={busy}
                    error={t(fieldErrors.password)} onChange={clearFieldError} />
                <Link className="-my-2 inline-flex min-h-11 w-fit justify-self-end items-center text-sm font-bold text-forest"
                    to="/forgot-password" state={location.state}>{t('نسيت كلمة المرور؟')}</Link>

                <FormFeedback message={t(error || redirectMessage)} details={Object.values(fieldErrors).map(t)} />
                <button type="submit" disabled={pending}
                    className="primary-action"
                >
                    {pending && <LoaderCircle size={18} className="motion-safe:animate-spin" aria-hidden="true" />}
                    <span aria-live="polite">
                        {t(busy ? 'جارٍ تسجيل الدخول…' : session.loading ? 'جارٍ التحقق من الجلسة…' : 'تسجيل الدخول')}
                    </span>
                </button>
            </form>
            {location.state?.passwordReset && <p role="status" className="mt-3 text-sm text-success">{t('تم تحديث كلمة المرور. سجّل الدخول.')}</p>}
            <p className="mt-5 border-t border-line pt-5 text-center text-sm text-muted">
                {t('جديد في تجويد؟')}{' '}
                <Link className="font-bold text-forest animated-underline" to="/register" state={location.state}>{t('أنشئ حسابًا')}</Link>
            </p>
        </AuthLayout>
    )
}
