import { useEffect, useState } from 'react'
import { Navigate, Outlet, useLocation } from 'react-router-dom'

import { getAdmin, logout } from '../api/authApi'
import useRequest from '../../../shared/api/useRequest'

export default function AdminSession() {
    const location = useLocation()
    const [invalid, setInvalid] = useState(null)
    const [logoutError, setLogoutError] = useState(false)
    const [loggingOut, setLoggingOut] = useState(false)
    const session = useRequest(getAdmin)

    useEffect(() => {
        const invalidate = (event) => setInvalid(event.detail)
        window.addEventListener('admin-session-invalid', invalidate)
        return () => window.removeEventListener('admin-session-invalid', invalidate)
    }, [])

    async function signOut() {
        if (loggingOut) return
        setLoggingOut(true)
        setLogoutError(false)
        try {
            await logout()
            setInvalid('logout')
        } catch (error) {
            if ([401, 403].includes(error.response?.status)) {
                setInvalid(error.response.status)
            } else {
                setLogoutError(true)
            }
        } finally {
            setLoggingOut(false)
        }
    }

    const status = invalid ?? session.error?.response?.status
    if (['logout', 401, 403, 419].includes(status)) {
        return <Navigate to="/admin/login" replace state={{
            from: status === 'logout' ? undefined : location.pathname + location.search,
            message: status === 403 ? 'هذا الحساب لا يملك صلاحية الإدارة.'
                : invalid && status !== 'logout' ? 'انتهت الجلسة. يرجى تسجيل الدخول مجددًا.' : '',
        }} />
    }

    if (session.loading) return <p role="status" className="p-6">جارٍ التحقق من الجلسة…</p>
    if (session.error || !session.data?.id) {
        return <div role="alert" className="p-6">
            تعذّر التحقق من الجلسة.
            <button type="button" onClick={session.refetch} className="ms-3 animated-underline">إعادة المحاولة</button>
        </div>
    }

    return <Outlet context={{ admin: session.data, signOut, logoutError, loggingOut }} />
}
