import { lazy, Suspense } from 'react'

import { Routes, Route, Navigate, useSearchParams } from 'react-router-dom'

import AdminSession from '../../features/auth/components/AdminSession'

import { resourcePages } from '../../features/admin-resources/resourcePages'
import TeacherSession from '../../features/teacher/components/TeacherSession'
import { aiAssistantEnabled, roleFeatureUnavailable } from '../../config/features'
import FeatureUnavailable from '../../shared/components/FeatureUnavailable'

const AdminProgressPage = lazy(() => import('../../features/progress/AdminProgressPage'))
const LoginPage = lazy(() => import('../../features/auth/pages/LoginPage'))
const RegisterPage = lazy(() => import('../../features/auth/pages/RegisterPage'))
const PasswordRecoveryPage = lazy(() => import('../../features/auth/pages/AccountRecoveryPage').then(module => ({ default: module.PasswordRecoveryPage })))
const VerifyEmailPage = lazy(() => import('../../features/auth/pages/AccountRecoveryPage').then(module => ({ default: module.VerifyEmailPage })))
const AdminLayout = lazy(() => import('../../layouts/admin/AdminLayout'))
const TeacherReviewPage = lazy(() => import('../../features/teachers/pages/TeacherReviewPage'))
const StudentDirectoryPage = lazy(() => import('../../features/students/pages/StudentDirectoryPage'))
const DashboardPage = lazy(() => import('../../features/dashboard/pages/DashboardPage'))
const AdminResourcePage = lazy(() => import('../../features/admin-resources/AdminResourcePage'))
const TeacherOverviewPage = lazy(() => import('../../features/teacher/pages/TeacherOverviewPage'))
const TeacherLessonsPage = lazy(() => import('../../features/teacher/pages/TeacherLessonsPage'))
const TeacherAvailabilityPage = lazy(() => import('../../features/teacher/pages/TeacherAvailabilityPage'))
const TeacherBookingsPage = lazy(() => import('../../features/teacher/pages/TeacherBookingsPage'))
const TeacherStudentsPage = lazy(() => import('../../features/teacher/pages/TeacherStudentsPage'))
const TeacherReviewsPage = lazy(() => import('../../features/teacher/pages/TeacherReviewsPage'))
const TeacherEarningsPage = lazy(() => import('../../features/teacher/pages/TeacherEarningsPage'))
const TeacherProfilePage = lazy(() => import('../../features/teacher/pages/TeacherProfilePage'))
const TeacherLayout = lazy(() => import('../../layouts/teacher/TeacherLayout'))
const AccountDashboard = lazy(() => import('../../features/account-dashboard/AccountDashboard'))
const StudentAccountPage = lazy(() => import('../../features/account-dashboard/StudentAccountPage'))
const MyLearningPage = lazy(() => import('../../features/my-learning/MyLearningPage'))
const StudentNotifications = lazy(() => import('../../features/account-dashboard/StudentNotifications.jsx'))
const StudentReviews = lazy(() => import('../../features/account-dashboard/StudentReviews.jsx'))
const MyBookingsPage = lazy(() => import('../../features/booking/MyBookingsPage'))
const MyProgressPage = lazy(() => import('../../features/progress/MyProgressPage'))
const AssistantPage = lazy(() => import('../../features/ai-assistant/AssistantPage'))

const PublicWebsite = lazy(() => import('../../layouts/website/WebsiteLayout').then((module) => ({ default: module.PublicWebsite })))
const SupportingPages = lazy(() => import('../../features/supporting-pages/SupportingPages'))
const FindTeachersPage = lazy(() => import('../../features/teacher-discovery/FindTeachersPage'))
const CurriculumPage = lazy(() => import('../../features/curriculum/CurriculumPage'))
const TeacherProfileEntry = lazy(() => import('../../features/teacher-discovery/TeacherProfileEntry'))
const BookingReviewPage = lazy(() => import('../../features/booking/BookingPages').then(module => ({ default: module.BookingReviewPage })))
const BookingSuccessPage = lazy(() => import('../../features/booking/BookingPages').then(module => ({ default: module.BookingSuccessPage })))
const PricingPage = lazy(() => import('../../features/subscriptions/SubscriptionPages').then(module => ({ default: module.PricingPage })))
const CheckoutPage = lazy(() => import('../../features/subscriptions/SubscriptionPages').then(module => ({ default: module.CheckoutPage })))
const PaymentResultPage = lazy(() => import('../../features/subscriptions/SubscriptionPages').then(module => ({ default: module.PaymentResultPage })))
const StudentFinancePage = lazy(() => import('../../features/subscriptions/StudentFinancePage'))
const MessagesPage = lazy(() => import('../../features/messaging/MessagesPage'))

function UnavailableWebsite() {
    return <PublicWebsite><main><FeatureUnavailable /></main></PublicWebsite>
}

function PublicRegistration() {
    const [params] = useSearchParams()
    const role = params.get('role')?.toLowerCase()
    if (roleFeatureUnavailable(role)) return <UnavailableWebsite />
    return <PublicWebsite minimal><RegisterPage /></PublicWebsite>
}

function AppRoutes() {
    return (
        <Suspense fallback={<div className="mx-auto mt-5 h-12 max-w-lg rounded-control bg-soft-surface" role="status" aria-label="جارٍ التحميل" />}><Routes>

            <Route path="/" element={<PublicWebsite />} />
            {['/how-it-works', '/about', '/contact', '/help-center', '/faq', '/terms', '/privacy'].map(path =>
                <Route key={path} path={path} element={<SupportingPages />} />)}
            {['/student/profile', '/student/settings'].map(path => <Route key={path} path={path}
                element={<PublicWebsite>{(account, session) =>
                    <StudentAccountPage account={account} session={session} settings={path.endsWith('settings')} />}</PublicWebsite>} />)}
            {['/student/my-subscription', '/student/subscriptions', '/student/payment-history', '/student/payments', '/student/payment-history/:paymentId'].map(path =>
                <Route key={path} path={path} element={<PublicWebsite>{(account, session) => <StudentFinancePage
                    key={account?.id ?? 'session'} account={account} session={session} subscription={path.endsWith('subscription') || path.endsWith('subscriptions')} />}</PublicWebsite>} />)}
            {['/student/my-progress', '/student/progress'].map(path => <Route key={path} path={path}
                element={<PublicWebsite>{(account, session) =>
                    <MyProgressPage key={account?.id ?? 'session'} account={account} session={session} />}</PublicWebsite>} />)}
            <Route path="/student/my-learning" element={<PublicWebsite>{(account, session) =>
                <MyLearningPage key={account?.id ?? 'session'} account={account} session={session} />}</PublicWebsite>} />
            {['/student/bookings', '/student/bookings/:bookingId', '/student/bookings/:bookingId/reschedule'].map(path =>
                <Route key={path} path={path} element={<PublicWebsite>{(account, session) =>
                    <MyBookingsPage key={account?.id ?? 'session'} account={account} session={session} />}</PublicWebsite>} />)}
            <Route path="/student/notifications" element={<PublicWebsite>{(account, session) =>
                <StudentNotifications key={account?.id ?? 'session'} account={account} session={session} />}</PublicWebsite>} />
            <Route path="/student/messages" element={<PublicWebsite><MessagesPage /></PublicWebsite>} />
            {['/student/reviews', '/student/bookings/:bookingId/review'].map(path => <Route key={path} path={path}
                element={<PublicWebsite>{(account, session) =>
                    <StudentReviews key={account?.id ?? 'session'} account={account} session={session} />}</PublicWebsite>} />)}
            <Route path="/pricing" element={<PublicWebsite>{account => <PricingPage account={account} />}</PublicWebsite>} />
            <Route path="/assistant" element={aiAssistantEnabled
                ? <PublicWebsite>{account => <AssistantPage account={account} />}</PublicWebsite>
                : <Navigate to="/" replace />} />
            <Route path="/checkout/subscription/:planId" element={<PublicWebsite><CheckoutPage /></PublicWebsite>} />
            <Route path="/payment/success" element={<PublicWebsite>{account => <PaymentResultPage account={account} />}</PublicWebsite>} />
            <Route path="/payment/cancelled" element={<PublicWebsite>{account => <PaymentResultPage account={account} cancelled />}</PublicWebsite>} />
            {['/curriculum', '/curriculum/:level', '/curriculum/:level/topics/:topicId'].map(path =>
                <Route key={path} path={path} element={<PublicWebsite>{account => <CurriculumPage account={account} />}</PublicWebsite>} />)}
            {['/find-teachers', '/student/discover'].map(path =>
                <Route key={path} path={path} element={<PublicWebsite key="teacher-discovery"><FindTeachersPage /></PublicWebsite>} />)}
            <Route path="/teachers/:teacherId" element={<PublicWebsite><TeacherProfileEntry /></PublicWebsite>} />
            <Route path="/booking/review" element={<PublicWebsite key="booking-review">{account => <BookingReviewPage account={account} />}</PublicWebsite>} />
            <Route path="/booking/trial/review" element={<PublicWebsite key="trial-review">{account => <BookingReviewPage account={account} trial />}</PublicWebsite>} />
            <Route path="/booking/success/:bookingId" element={<PublicWebsite><BookingSuccessPage /></PublicWebsite>} />

            <Route path="/admin/login" element={<LoginPage />} />
            <Route path="/login" element={<PublicWebsite minimal><LoginPage /></PublicWebsite>} />
            <Route path="/forgot-password" element={<PublicWebsite minimal><PasswordRecoveryPage key="forgot" /></PublicWebsite>} />
            <Route path="/reset-password" element={<PublicWebsite minimal><PasswordRecoveryPage key="reset" reset /></PublicWebsite>} />
            <Route path="/verify-email" element={<PublicWebsite minimal key="verify-email">{(account, session) => <VerifyEmailPage account={account} loading={session.loading} />}</PublicWebsite>} />
            {['account', 'student'].map((mode) =>
                <Route key={mode} path={'/' + mode + '/*'} element={<AccountDashboard />} />)}
            <Route path="/register" element={<PublicRegistration />} />
            <Route path="/feature-unavailable" element={<UnavailableWebsite />} />

            <Route element={<TeacherSession />}>
                <Route path="/teacher" element={<TeacherLayout />}>
                    <Route index element={<TeacherOverviewPage />} />
                    <Route path="lessons" element={<TeacherLessonsPage />} />
                    <Route path="availability" element={<TeacherAvailabilityPage />} />
                    <Route path="bookings" element={<TeacherBookingsPage />} />
                    <Route path="students" element={<TeacherStudentsPage />} />
                    <Route path="messages" element={<MessagesPage teacher />} />
                    <Route path="reviews" element={<TeacherReviewsPage />} />
                    <Route path="earnings" element={<TeacherEarningsPage />} />
                    <Route path="profile" element={<TeacherProfilePage />} />
                    <Route path="*" element={<Navigate to="/teacher" replace />} />
                </Route>
            </Route>

            <Route element={<AdminSession />}>
                <Route path="/admin" element={<AdminLayout />}>

                    <Route index element={<DashboardPage />} />
                    <Route path="teachers" element={<TeacherReviewPage />} />
                    <Route path="students" element={<StudentDirectoryPage />} />

                    <Route path="progress-reports" element={<AdminProgressPage key="progress" />} />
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

        </Routes></Suspense>
    )
}

export default AppRoutes
