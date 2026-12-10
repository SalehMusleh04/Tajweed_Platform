import { Link, useNavigate, useSearchParams } from 'react-router-dom'

import { login, register } from '../api/authApi'
import AuthLayout from '../components/AuthLayout'
import RegistrationForm from '../components/RegistrationForm'

async function registerAndSignIn(data) {
    await register(data)

    try {
        const account = await login({ email: data.email, password: data.password })
        return account.role === 'teacher' ? '/teacher' : '/account'
    } catch {
        return '/login'
    }
}

export default function RegisterPage() {
    const [params] = useSearchParams()
    const navigate = useNavigate()
    const parent = params.get('role') === 'parent'

    return (
        <AuthLayout title="إنشاء حساب" description="سجّل في تجويد بحساب طالب أو معلّم أو ولي أمر.">
            <RegistrationForm key={parent ? 'parent' : 'default'}
                initialRole={parent ? 'parent' : 'student'}
                save={registerAndSignIn}
                onSuccess={(destination) => navigate(destination, { replace: true, state: { accountCreated: true } })} />
            <p className="mt-5 text-sm text-muted">
                لديك حساب؟ <Link className="font-bold text-forest underline underline-offset-4" to="/login">سجّل الدخول</Link>
            </p>
        </AuthLayout>
    )
}
