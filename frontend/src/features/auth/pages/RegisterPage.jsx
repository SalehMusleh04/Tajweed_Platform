import { useState } from 'react'
import { Link, useLocation, useNavigate, useSearchParams } from 'react-router-dom'
import { GraduationCap, UserRound, UsersRound } from 'lucide-react'
import { announceAccountSessionChange, login, register } from '../api/authApi'
import { accountDestination, authReturnState } from '../api/authNavigation'
import { useLocale } from '../../../shared/i18n/locale'
import styles from '../components/AuthLayout.module.css'
import AuthLayout from '../components/AuthLayout'
import RegistrationForm from '../components/RegistrationForm'
import { roleFeatureUnavailable } from '../../../config/features'

const roles = [
    ['student', 'طالب', 'تعلّم التجويد وتابع تقدّمك.', GraduationCap],
    ['teacher', 'معلّم', 'قدّم دروس التجويد وأدر مواعيدك.', UserRound],
    ['parent', 'ولي أمر', 'أنشئ حسابات لأطفالك وتابع تعلّمهم.', UsersRound],
].filter(([id]) => !roleFeatureUnavailable(id))
const draftFields = ['first_name', 'last_name', 'date_of_birth', 'gender', 'email']

export default function RegisterPage() {
    const [params] = useSearchParams()
    const { state } = useLocation()
    const navigate = useNavigate()
    const [draft, setDraft] = useState({})
    const { t, locale } = useLocale()
    const role = roles.find(([id]) => id === params.get('role'))
    const parent = role?.[0] === 'parent'

    async function registerAndSignIn(data) {
        await register({ ...data, locale })
        try {
            const account = await login({ email: data.email, password: data.password })
            announceAccountSessionChange()
            return account
        } catch {
            return null
        }
    }

    function complete(account) {
        if (!account) {
            navigate('/login', { replace: true, state: { ...state, accountCreated: true } })
        } else if (account.role === 'parent') {
            navigate('/account', { replace: true, state: { accountCreated: true } })
        } else {
            const destination = accountDestination(account, state)
            navigate('/verify-email', { replace: true, state: {
                accountCreated: true, destination, destinationState: authReturnState(destination, state),
            } })
        }
    }

    return <AuthLayout publicPage={!parent} wide title={role?.[0] === 'student' ? 'إنشاء حساب طالب'
        : role?.[0] === 'teacher' ? 'إنشاء حساب معلّم' : 'إنشاء حساب'} description={role ? role[2] : 'اختر نوع الحساب المناسب لك.'}>
        {role ? <>
            {!parent && <Link className="mb-4 inline-flex min-h-11 items-center gap-2 rounded-control border border-forest bg-soft-surface px-3 text-sm font-bold text-forest hover:text-forest-hover" to="/register" state={state}><strong>{t(role[1])}</strong> · {t('تغيير نوع الحساب')}</Link>}
            <div onChange={event => {
                const { name, value } = event.target
                if (!parent && draftFields.includes(name)) setDraft(previous => ({ ...previous, [name]: value }))
            }}>
                <RegistrationForm key={role[0]} initialRole={role[0]} fixedRole={!parent} localized={!parent}
                    initialValues={parent ? undefined : draft} save={registerAndSignIn} onSuccess={complete} />
            </div>
        </> : <div className="grid auto-rows-fr gap-3 min-[480px]:grid-cols-2">
            {roles.map(([id, label, description, Icon]) => <Link key={id} to={'/register?role=' + id} state={state}
                className={styles.role}>
                <Icon size={46} className="shrink-0 rounded-control bg-soft-surface p-2.5 text-forest" aria-hidden="true" />
                <span><strong className="mb-1 block text-lg text-forest">{t(label)}</strong><span className="text-sm text-muted">{t(description)}</span></span>
            </Link>)}
        </div>}
        <p className="mt-5 border-t border-line pt-5 text-center text-sm text-muted">
            {parent ? 'لديك حساب؟' : t('لديك حساب؟')}{' '}
            <Link className="font-bold text-forest underline underline-offset-4" to="/login" state={state}>{parent ? 'سجّل الدخول' : t('سجّل الدخول')}</Link>
        </p>
    </AuthLayout>
}
