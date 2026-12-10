import { useRef, useState } from 'react'
import { LoaderCircle } from 'lucide-react'

import AuthInput from './AuthInput'
import PasswordInput from './PasswordInput'
import FormFeedback from '../../../shared/components/FormFeedback'
import { readFormValues } from '../../../shared/utils/formValues'

const genders = [
    { value: 'male', label: 'ذكر' },
    { value: 'female', label: 'أنثى' },
]

const roles = [
    { value: 'student', label: 'طالب' },
    { value: 'teacher', label: 'معلّم' },
    { value: 'parent', label: 'ولي أمر' },
]

const guardianMessage = 'لازم يسجّل ولي أمر.'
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
function needsGuardian(birthday) {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(birthday)) return false

    const [year, month, day] = birthday.split('-').map(Number)
    const today = new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Amman' }).format(new Date())
    const monthEnd = new Date(Date.UTC(year + 11, month, 0)).getUTCDate()
    const eleventhBirthday = [year + 11, String(month).padStart(2, '0'),
        String(Math.min(day, monthEnd)).padStart(2, '0')].join('-')

    return birthday <= today && eleventhBirthday > today
}

export default function RegistrationForm({ save, onSuccess, initialRole, child = false }) {
    const submitting = useRef(false)
    const [busy, setBusy] = useState(false)
    const [errors, setErrors] = useState({})
    const [error, setError] = useState('')
    const [guardianRequired, setGuardianRequired] = useState(false)

    async function submit(event) {
        event.preventDefault()
        if (submitting.current) return

        const form = event.currentTarget
        const data = readFormValues(form)
        const needsParent = !child && data.role === 'student' && needsGuardian(data.date_of_birth)
        setGuardianRequired(needsParent)
        if (needsParent) {
            setError('')
            form.elements.date_of_birth.focus()
            return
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
            if (status === 422 && fields?.guardian_required && !child) {
                setGuardianRequired(true)
                return
            }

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
            error: errors[name]?.[0],
            onChange: () => clearFieldError(name),
        }
    }

    return (
        <form onSubmit={submit} noValidate className="grid gap-2">
            {!child && <AuthInput {...field('role')} label="نوع الحساب" options={roles} defaultValue={initialRole}
                onChange={(event) => {
                    clearFieldError('role')
                    setGuardianRequired(event.target.value === 'student'
                        && needsGuardian(event.target.form.elements.date_of_birth.value))
                }} />}
            <div className="grid items-start gap-x-4 gap-y-2 sm:grid-cols-2">
                <AuthInput {...field('first_name')} label="الاسم الأول" autoComplete="given-name" maxLength={100} />
                <AuthInput {...field('last_name')} label="اسم العائلة" autoComplete="family-name" maxLength={100} />
                <AuthInput {...field('date_of_birth')} type="date" label="تاريخ الميلاد" autoComplete="bday"
                    error={guardianRequired ? guardianMessage : errors.date_of_birth?.[0]}
                    onInput={() => {
                        clearFieldError('date_of_birth')
                        setGuardianRequired(false)
                    }}
                    onBlur={(event) => {
                        if (!child && event.target.form.elements.role?.value === 'student') {
                            setGuardianRequired(needsGuardian(event.target.value))
                        }
                    }} />
                <AuthInput {...field('gender')} label="الجنس" options={genders} defaultValue="" />
            </div>
            <AuthInput {...field('email')} label={child ? 'البريد الإلكتروني لدخول الطفل' : 'البريد الإلكتروني'}
                type="email" dir="ltr" autoComplete="email" maxLength={255} />
            <PasswordInput {...field('password')} label="كلمة المرور" autoComplete="new-password"
                placeholder="8 أحرف على الأقل" maxLength={72} />
            <PasswordInput {...field('password_confirmation')} label="تأكيد كلمة المرور"
                autoComplete="new-password" maxLength={72} />
            <FormFeedback message={error} details={[
                ...(guardianRequired ? [guardianMessage] : []),
                ...Object.entries(errors).map(([name, messages]) =>
                    messages?.[0] === 'هذا الحقل مطلوب.' ? requiredFields[name] : messages?.[0]),
            ]} />
            <button type="submit" disabled={busy}
                className="flex min-h-13 items-center justify-center gap-2 rounded-control bg-forest px-4 py-3 font-bold text-white hover:bg-sidebar-active disabled:opacity-70">
                {busy && <LoaderCircle size={18} className="motion-safe:animate-spin" aria-hidden="true" />}
                {busy ? 'جارٍ إنشاء الحساب…' : child ? 'إنشاء حساب الطفل' : 'إنشاء حساب'}
            </button>
        </form>
    )
}
