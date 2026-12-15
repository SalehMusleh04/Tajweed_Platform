import { useEffect } from 'react'
import { useOutletContext } from 'react-router-dom'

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
