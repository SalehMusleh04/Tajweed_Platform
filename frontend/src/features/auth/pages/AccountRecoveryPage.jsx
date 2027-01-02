import { useRef, useState } from 'react'
import { LoaderCircle, Mail } from 'lucide-react'
import { Link, useLocation, useNavigate, useSearchParams } from 'react-router-dom'
import { announceAccountSessionChange, logoutPublic, requestPasswordReset, resendVerification, resetPassword } from '../api/authApi'
import { accountDestination } from '../api/authNavigation'
import { useLocale } from '../../../shared/i18n/locale'
import { readFormValues } from '../../../shared/utils/formValues'
import FormFeedback from '../../../shared/components/FormFeedback'
import AuthInput from '../components/AuthInput'
import AuthLayout from '../components/AuthLayout'
import PasswordInput from '../components/PasswordInput'
import { bookingReview, readBookingVerification } from '../../booking/bookingDraft'

const button = 'primary-action'
const link = 'inline-flex min-h-11 items-center font-bold animated-underline '
const requestError = error => ({
    401: 'انتهت الجلسة. سجّل الدخول من جديد.',
    419: 'انتهت صلاحية الطلب. حاول مرة أخرى.',
    429: 'محاولات كثيرة. حاول مجددًا بعد دقيقة.',
    503: 'تعذّر إرسال رسالة التحقق. إعدادات البريد غير مكتملة على الخادم.',
}[error.response?.status] ?? 'تعذّر إكمال الطلب. حاول مرة أخرى.')

function Submit({ busy, children }) {
    return <button className={button} type="submit" disabled={busy}>
        {busy && <LoaderCircle size={18} className="motion-safe:animate-spin" aria-hidden="true" />}{children}
    </button>
}

export function PasswordRecoveryPage({ reset = false }) {
    const { t, locale } = useLocale()
    const { state } = useLocation()
    const [params] = useSearchParams()
    const navigate = useNavigate()
    const busyRef = useRef(false)
    const [busy, setBusy] = useState(false)
    const [sent, setSent] = useState(false)
    const [errors, setErrors] = useState({})
    const [error, setError] = useState('')
    const token = params.get('token')
    const email = params.get('email') ?? ''
    const invalid = reset && (!token || token.length > 255 || !email || email.length > 255)

    async function submit(event) {
        event.preventDefault()
        if (busyRef.current) return
        const form = event.currentTarget
        const values = readFormValues(form)
        const next = {}
        if (!values.email || !form.elements.email.validity.valid) next.email = 'أدخل بريدًا إلكترونيًا صحيحًا.'
        if (reset && (values.password.length < 8 || new TextEncoder().encode(values.password).length > 72 || !values.password.trim())) {
            next.password = 'اختر كلمة مرور من 8 أحرف على الأقل.'
        } else if (reset && values.password !== values.password_confirmation) {
            next.password_confirmation = 'كلمة المرور وتأكيدها غير متطابقين.'
        }
        setErrors(next)
        setError('')
        if (Object.keys(next).length) {
            form.elements[Object.keys(next)[0]].focus()
            return
        }
        busyRef.current = true
        setBusy(true)
        try {
            if (reset) {
                await resetPassword({ ...values, token })
                announceAccountSessionChange()
                navigate('/login', { replace: true, state: { ...state, passwordReset: true } })
            } else {
                await requestPasswordReset({ ...values, locale })
                setSent(true)
            }
        } catch (failure) {
            const fields = failure.response?.data?.errors
            if (fields?.token) setError('رابط إعادة التعيين غير صالح أو انتهت صلاحيته.')
            else if (fields?.email) setErrors({ email: 'أدخل بريدًا إلكترونيًا صحيحًا.' })
            else if (fields?.password) setErrors({ password: 'تحقّق من كلمة المرور المدخلة.' })
            else setError(requestError(failure))
        } finally {
            busyRef.current = false
            setBusy(false)
        }
    }

    const field = name => ({ name, disabled: busy, required: true, error: t(errors[name]),
        onChange: () => { setErrors(previous => ({ ...previous, [name]: undefined })); setError('') } })
    return <AuthLayout publicPage title={reset ? 'إعادة تعيين كلمة المرور' : 'استعادة كلمة المرور'}
        description={reset ? 'اختر كلمة مرور جديدة لحسابك.' : 'أدخل بريد حساب الطالب أو المعلّم لاستلام رابط الاستعادة.'}>
        {invalid || sent ? <div role={invalid ? 'alert' : 'status'} className="rounded-control bg-soft-surface p-3">
            {t(invalid ? 'رابط إعادة التعيين غير صالح أو انتهت صلاحيته.' : 'إذا كان الحساب مؤهلًا للاستعادة، سيصلك رابط على بريدك.')}
        </div> : <form onSubmit={submit} noValidate className="grid gap-4">
            <AuthInput {...field('email')} label={t('البريد الإلكتروني')} icon={Mail} type="email" dir="ltr"
                autoComplete="email" maxLength={255} defaultValue={email} readOnly={reset} />
            {reset && <>
                <PasswordInput {...field('password')} label={t('كلمة المرور الجديدة')} autoComplete="new-password" maxLength={72} />
                <PasswordInput {...field('password_confirmation')} label={t('تأكيد كلمة المرور')} autoComplete="new-password" maxLength={72} />
            </>}
            <FormFeedback message={t(error)} details={Object.values(errors).map(t)} />
            <Submit busy={busy}>{t(reset ? 'احفظ كلمة المرور' : 'أرسل رابط الاستعادة')}</Submit>
        </form>}
        <div className="mt-3 flex flex-wrap gap-x-4">
            <Link to="/login" state={state} className={link}>{t('العودة إلى تسجيل الدخول')}</Link>
            {reset && <Link to="/forgot-password" state={state} className={link}>{t('اطلب رابطًا جديدًا')}</Link>}
        </div>
    </AuthLayout>
}

export function VerifyEmailPage({ account, loading }) {
    const { t, locale } = useLocale()
    const { state } = useLocation()
    const [params] = useSearchParams()
    const [feedback, setFeedback] = useState(null)
    const pending = feedback?.pending === true
    const supported = ['student', 'teacher'].includes(account?.role)
    const invalid = params.get('result') === 'invalid'
    const draft = account?.role === 'student' ? state?.destinationState ?? readBookingVerification(account.id) : null
    const booking = bookingReview(draft)
    const next = accountDestination(account ?? { role: 'student' }, { from: booking?.path ?? state?.destination })

    async function run(action, success) {
        if (pending) return
        setFeedback({ pending: true })
        try {
            await action()
            setFeedback({ message: success })
        } catch (error) {
            setFeedback({ error: requestError(error) })
        }
    }

    return <AuthLayout publicPage title="تحقّق من بريدك الإلكتروني" description="افتح رابط التحقق المرسل إلى بريد حسابك.">
        {invalid && <p role="alert" className="rounded-control bg-soft-surface p-3">{t('رابط التحقق غير صالح أو انتهت صلاحيته.')}</p>}
        {state?.verificationSent === false && <p role="alert" className="rounded-control border border-danger/30 bg-danger/5 p-3 text-danger">
            {t('تعذّر إرسال رسالة التحقق. إعدادات البريد غير مكتملة على الخادم.')}
        </p>}
        {account?.email_verified && supported && <p role="status" className="rounded-control bg-soft-surface p-3">{t('بريدك الإلكتروني مؤكّد.')}</p>}
        {supported && !account.email_verified && <div className="grid gap-3">
            <p className="text-sm text-muted"><bdi>{account.email}</bdi></p>
            <button type="button" className={button} disabled={pending}
                onClick={() => run(() => resendVerification(locale), 'تم إرسال رابط تحقق جديد.')}>{t('أعد إرسال رابط التحقق')}</button>
            {feedback?.message && <p role="status">{t(feedback.message)}</p>}
            <FormFeedback message={t(feedback?.error)} />
        </div>}
        {loading && <div className="h-11 animate-pulse rounded-control bg-soft-surface motion-reduce:animate-none" role="status" aria-label={t('جارٍ التحميل')} />}
        {!loading && <div className="mt-3 flex flex-wrap gap-x-4 gap-y-2">
            {account
                ? booking && !account.email_verified
                    ? <Link className={link} to="/student/my-learning">{t('رحلتي التعليمية')}</Link>
                    : <Link className={link} to={next} state={booking ? draft : state?.destinationState}>
                        {t(booking ? 'العودة إلى مراجعة الحجز' : 'المتابعة إلى الحساب')}</Link>
                : <Link className={link} to="/login" state={{ from: '/verify-email' }}>{t('سجّل الدخول')}</Link>}
            {supported && <button type="button" className={link} disabled={pending}
                onClick={() => run(async () => { await logoutPublic(); announceAccountSessionChange(); window.location.assign('/login') })}>
                {t('تسجيل الخروج')}
            </button>}
        </div>}
    </AuthLayout>
}
