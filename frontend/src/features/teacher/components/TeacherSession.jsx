import { useEffect, useState } from 'react'
import { Link, Navigate, Outlet, useLocation } from 'react-router-dom'

import { logoutPublic } from '../../auth/api/authApi'
import useRequest from '../../../shared/api/useRequest'
import { getTeacher } from '../api/teacherApi'

export default function TeacherSession() {
    const location = useLocation()
    const session = useRequest(getTeacher)
    const [invalid, setInvalid] = useState(null)
    const [loggingOut, setLoggingOut] = useState(false)
    const [logoutError, setLogoutError] = useState(false)
    const [teacherUpdates, setTeacherUpdates] = useState(null)

    useEffect(() => {
        const invalidate = (event) => setInvalid(event.detail)
        window.addEventListener('teacher-session-invalid', invalidate)
        return () => window.removeEventListener('teacher-session-invalid', invalidate)
    }, [])

    async function signOut() {
        if (loggingOut) return
        setLoggingOut(true)
        setLogoutError(false)
        try {
            await logoutPublic()
            setInvalid('logout')
        } catch (error) {
            const status = error.response?.status
            if ([401, 403, 419].includes(status)) setInvalid(status)
            else setLogoutError(true)
        } finally {
            setLoggingOut(false)
        }
    }

    const status = invalid ?? session.error?.response?.status
    if (status === 'logout') return <Navigate to="/login" replace />
    if ([401, 419].includes(status)) {
        return <Navigate to="/login" replace state={{
            from: location.pathname + location.search,
            message: 'يرجى تسجيل الدخول للوصول إلى لوحة المعلّم.',
        }} />
    }
    if (status === 403) {
        return <div role="alert" className="p-6">
            الوصول إلى لوحة المعلّم متاح لحساب معلّم نشط فقط.
            <Link to="/login" className="ms-3 font-bold animated-underline">العودة إلى الحساب</Link>
        </div>
    }
    if (session.loading) return <p role="status" className="p-6">جارٍ التحقق من الجلسة…</p>
    if (session.error || !session.data?.id) {
        return <div role="alert" className="p-6">
            تعذّر التحقق من الجلسة.
            <button type="button" onClick={session.refetch} className="ms-3 animated-underline">إعادة المحاولة</button>
        </div>
    }

    return <Outlet context={{ teacher: { ...session.data, ...teacherUpdates }, setTeacherUpdates, signOut, loggingOut, logoutError }} />
}
