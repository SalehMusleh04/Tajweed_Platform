import { useRef, useState } from 'react'
import { LoaderCircle } from 'lucide-react'

import AuthInput from './AuthInput'
import PasswordInput from './PasswordInput'
import FormFeedback from '../../../shared/components/FormFeedback'
import { readFormValues } from '../../../shared/utils/formValues'
import { useLocale } from '../../../shared/i18n/locale'

const genders = [
    { value: 'male', label: 'ذكر' },
    { value: 'female', label: 'أنثى' },
]

const roles = [
    { value: 'student', label: 'طالب' },
    { value: 'teacher', label: 'معلّم' },
]

const ageMessage = 'الحد الأدنى للتسجيل 12 سنة.'
const requiredFields = {
    role: 'اختر نوع الحساب.',
    first_name: 'أدخل الاسم الأول.',
    last_name: 'أدخل اسم العائلة.',
    date_of_birth: 'أدخل تاريخ الميلاد.',
    gender: 'اختر الجنس.',
    email: 'أدخل البريد الإلكتروني.',
    password: 'أدخل كلمة المرور.',
    password_confirmation: 'أكّد كلمة المرور.',
}

// This is a UI shortcut. Laravel rechecks the age before creating any account.
function youngerThan(birthday, age) {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(birthday)) return false

    const [year, month, day] = birthday.split('-').map(Number)
    const today = new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Amman' }).format(new Date())
    const monthEnd = new Date(Date.UTC(year + age, month, 0)).getUTCDate()
    const minimumBirthday = [year + age, String(month).padStart(2, '0'),
        String(Math.min(day, monthEnd)).padStart(2, '0')].join('-')

    return birthday <= today && minimumBirthday > today
}

export default function RegistrationForm({ save, onSuccess, initialRole, initialValues, fixedRole = false, localized = false }) {
    const { t } = useLocale()
    const translate = localized ? t : value => value
    const submitting = useRef(false)
    const [busy, setBusy] = useState(false)
    const [errors, setErrors] = useState({})
    const [error, setError] = useState('')
    const [ageRequired, setAgeRequired] = useState(false)

    async function submit(event) {
        event.preventDefault()
        if (submitting.current) return

        const form = event.currentTarget
        const data = readFormValues(form)
        const tooYoung = youngerThan(data.date_of_birth, 12)
        setAgeRequired(tooYoung)
        if (tooYoung) {
            setError('')
            form.elements.date_of_birth.focus()
            return
        }
        if (localized) {
            const missing = Object.keys(requiredFields).find(name => !data[name]?.trim())
            if (missing) {
                setError('')
                setErrors({ [missing]: [requiredFields[missing]] })
                form.elements[missing].focus()
                return
            }
        }

        submitting.current = true
        setBusy(true)
        setError('')
        setErrors({})
        try {
            const account = await save(data)
            form.reset()
            onSuccess(account)
        } catch (requestError) {
            const status = requestError.response?.status
            const fields = requestError.response?.data?.errors

            if (status === 422 && fields) {
                setErrors(fields)
                setError('راجع الحقول المحددة وأعد المحاولة.')
            } else {
                setError({
                    419: 'انتهت صلاحية الطلب. حاول مرة أخرى.',
                    429: 'محاولات كثيرة. حاول مجددًا بعد دقيقة.',
                    401: 'انتهت الجلسة. سجّل الدخول من جديد.',
                    403: 'الحساب الحالي لا يملك صلاحية إنشاء هذا الحساب.',
                }[status] ?? 'تعذّر إنشاء الحساب. تحقّق من الاتصال وأعد المحاولة.')
            }
        } finally {
            submitting.current = false
            setBusy(false)
        }
    }

    function clearFieldError(name) {
        setErrors((previous) => ({ ...previous, [name]: undefined }))
    }

    function field(name) {
        return {
            name,
            required: true,
            disabled: busy,
            error: translate(errors[name]?.[0]),
            defaultValue: initialValues?.[name],
            onChange: () => clearFieldError(name),
        }
    }

    return (
        <form onSubmit={submit} noValidate className="grid gap-3">
            {fixedRole && <input type='hidden' name='role' value={initialRole} />}
            {!fixedRole && <AuthInput {...field('role')} label="نوع الحساب" options={roles} defaultValue={initialRole}
                onChange={(event) => {
                    clearFieldError('role')
                    setAgeRequired(event.target.value === 'student'
                        && youngerThan(event.target.form.elements.date_of_birth.value, 12))
                }} />}
            <div className="grid items-start gap-3 min-[480px]:grid-cols-2">
                <AuthInput {...field('first_name')} label={translate('الاسم الأول')} autoComplete="given-name" maxLength={100} />
                <AuthInput {...field('last_name')} label={translate('اسم العائلة')} autoComplete="family-name" maxLength={100} />
                <AuthInput {...field('date_of_birth')} type="date" label={translate('تاريخ الميلاد')} autoComplete="bday"
                    error={translate(ageRequired ? ageMessage : errors.date_of_birth?.[0])}
                    onInput={() => {
                        clearFieldError('date_of_birth')
                        setAgeRequired(false)
                    }}
                    onBlur={(event) => {
                        if (event.target.form.elements.role?.value === 'student') {
                            setAgeRequired(youngerThan(event.target.value, 12))
                        }
                    }} />
                <AuthInput {...field('gender')} label={translate('الجنس')} options={genders.map(gender => ({ ...gender, label: translate(gender.label) }))} defaultValue={initialValues?.gender ?? ''} />
            </div>
            <AuthInput {...field('email')} label={translate('البريد الإلكتروني')}
                type="email" dir="ltr" autoComplete="email" maxLength={255} />
            <PasswordInput {...field('password')} label={translate('كلمة المرور')} autoComplete="new-password"
                hint={localized ? translate('8 أحرف على الأقل') : undefined}
                placeholder={localized ? undefined : translate('8 أحرف على الأقل')} maxLength={72} />
            <PasswordInput {...field('password_confirmation')} label={translate('تأكيد كلمة المرور')}
                autoComplete="new-password" maxLength={72} />
            <FormFeedback message={translate(error)} details={[
                ...(ageRequired ? [ageMessage] : []),
                ...Object.entries(errors).map(([name, messages]) =>
                    messages?.[0] === 'هذا الحقل مطلوب.' ? requiredFields[name] : messages?.[0]),
            ].map(translate)} />
            <button type="submit" disabled={busy}
                className="primary-action">
                {busy && <LoaderCircle size={18} className="motion-safe:animate-spin" aria-hidden="true" />}
                {translate(busy ? 'جارٍ إنشاء الحساب…' : 'إنشاء حساب')}
            </button>
        </form>
    )
}
