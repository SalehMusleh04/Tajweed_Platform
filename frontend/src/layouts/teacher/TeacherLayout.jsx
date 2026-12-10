import { useEffect } from 'react'
import { Link, useOutletContext } from 'react-router-dom'

import AdminLayout from '../admin/AdminLayout'
import { teacherNavigation } from './teacherNavigation'

const navigation = { basePath: '/teacher', navigationGroups: teacherNavigation }

export default function TeacherLayout() {
    const { teacher } = useOutletContext()

    useEffect(() => {
        const previousTitle = document.title
        document.title = 'تجويد | لوحة المعلّم'
        return () => { document.title = previousTitle }
    }, [])

    return <AdminLayout
        sidebarProps={{ ...navigation, title: 'لوحة المعلّم' }}
        headerProps={{
            ...navigation,
            account: teacher,
            dashboardTitle: 'لوحة المعلّم',
            accountTitle: 'حساب المعلّم',
            roleTitle: 'معلّم',
            showSearch: false,
            profilePath: '/teacher/profile',
        }}
    />
}

export function TeacherPagePlaceholder({ path, title }) {
    return <section className="rounded-card border border-line bg-surface p-6">
        <h1 className="text-2xl font-extrabold text-forest">{title}</h1>
        <p className="mt-2 text-muted">هذه الصفحة قيد التطوير.</p>
        {path === 'profile' && <Link to="/account" className="mt-4 inline-block font-bold text-forest underline">
            متابعة طلب اعتماد المعلّم
        </Link>}
    </section>
}
