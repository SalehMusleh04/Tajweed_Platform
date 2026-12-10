import { Routes, Route, Navigate } from 'react-router-dom'

import AdminSession from '../../features/auth/components/AdminSession'
import LoginPage from '../../features/auth/pages/LoginPage'
import AccountPage from '../../features/auth/pages/AccountPage'
import RegisterPage from '../../features/auth/pages/RegisterPage'

import AdminLayout from '../../layouts/admin/AdminLayout'
import TeacherReviewPage from '../../features/teachers/pages/TeacherReviewPage'
import StudentDirectoryPage from '../../features/students/pages/StudentDirectoryPage'
import DashboardPage from '../../features/dashboard/pages/DashboardPage'
import AdminResourcePage from '../../features/admin-resources/AdminResourcePage'
import { resourcePages } from '../../features/admin-resources/resourcePages'

function AppRoutes() {
    return (
        <Routes>

            <Route
                path="/"
                element={<Navigate to="/admin" replace />}
            />

            <Route path="/admin/login" element={<LoginPage />} />
            <Route path="/login" element={<LoginPage />} />
            <Route path="/account" element={<AccountPage />} />
            <Route path="/register" element={<RegisterPage />} />

            <Route element={<AdminSession />}>
                <Route path="/admin" element={<AdminLayout />}>

                    <Route index element={<DashboardPage />} />
                    <Route path="teachers" element={<TeacherReviewPage />} />
                    <Route path="students" element={<StudentDirectoryPage />} />

                    {Object.keys(resourcePages).map((resource) => (
                        <Route
                            key={resource}
                            path={resource}
                            element={<AdminResourcePage key={resource} resource={resource} />}
                        />
                    ))}

                </Route>
            </Route>

            <Route
                path="*"
                element={<Navigate to="/admin" replace />}
            />

        </Routes>
    )
}

export default AppRoutes
