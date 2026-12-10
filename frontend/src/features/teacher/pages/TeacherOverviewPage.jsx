import { useState } from 'react'
import { BookOpen, CalendarClock, CalendarDays, Plus, UsersRound, Wallet } from 'lucide-react'
import { Link, useLocation, useOutletContext } from 'react-router-dom'

import useRequest from '../../../shared/api/useRequest'
import BookingCalendar from '../../dashboard/components/BookingCalendar'
import BookingStatusChart from '../../dashboard/components/BookingStatusChart'
import DailySchedule from '../../dashboard/components/DailySchedule'
import SectionStatus from '../../dashboard/components/SectionStatus'
import StatCard from '../../dashboard/components/StatCard'
import styles from '../../dashboard/pages/DashboardPage.module.css'
import { formatCurrency, formatDate, reportingTimezone, todayInAmman } from '../../dashboard/utils/dashboardHelpers'
import { getTeacherCalendar, getTeacherDashboard, getTeacherFinancial, getTeacherSchedule } from '../api/teacherApi'
import TeacherEarningsChart from '../components/TeacherEarningsChart'

const approvalStatus = {
    draft: ['لم يُرسل الطلب', 'أرسل مؤهلاتك لبدء مراجعة طلب الاعتماد.'],
    pending: ['قيد المراجعة', 'وصل طلبك إلى الإدارة. يمكنك استخدام لوحة المعلّم أثناء المراجعة.'],
    approved: ['معتمد', 'اعتمدت الإدارة حسابك كمعلّم.'],
    rejected: ['مرفوض', 'راجع سبب الرفض وحدّث مؤهلاتك قبل إعادة إرسال الطلب.'],
}

const quickActions = [
    { title: 'إنشاء درس', to: 'lessons?action=create', icon: Plus },
    { title: 'ضبط أوقات التوفر', to: 'availability', icon: CalendarClock },
    { title: 'عرض الحجوزات', to: 'bookings', icon: CalendarDays },
]

const time = new Intl.DateTimeFormat('en-GB', {
    timeZone: reportingTimezone, hour: '2-digit', minute: '2-digit', hourCycle: 'h23',
})

function ApprovalStatus({ approval }) {
    const [label, instruction] = approvalStatus[approval.status] ?? ['غير متاح', 'تعذّر تحديد حالة طلب الاعتماد.']

    return <section className="rounded-card border border-line bg-surface p-5">
        <div className="flex flex-wrap items-center justify-between gap-3">
            <h2 className="text-xl font-bold">حالة اعتماد المعلّم</h2>
            <span className="rounded-full bg-soft-surface px-3 py-1 text-sm font-bold text-forest">{label}</span>
        </div>
        <p className="mt-3 text-sm text-muted">{instruction}</p>
        {approval.rejection_reason && <p className="mt-2 whitespace-pre-wrap text-sm text-danger">
            <strong>سبب الرفض</strong> {approval.rejection_reason}
        </p>}
        {['draft', 'rejected'].includes(approval.status) && (
            <Link to="/account" className="mt-3 inline-block text-sm font-bold text-forest underline">متابعة طلب الاعتماد</Link>
        )}
    </section>
}

function TeacherSchedule({ request, selectedDate, setPage }) {
    const schedule = {
        ...request,
        data: request.data?.data.map((booking) => ({
            id: booking.id,
            lesson: booking.lesson,
            student: booking.student ? `${booking.student.first_name} ${booking.student.last_name}` : 'غير متاح',
            time: `${time.format(new Date(booking.starts_at))} – ${time.format(new Date(booking.ends_at))}`,
            status: booking.status,
        })),
    }
    const meta = request.data?.meta

    return <>
        <DailySchedule schedule={schedule} selectedDate={selectedDate}
            bookingsPath={`/teacher/bookings?date=${selectedDate}`} total={meta?.total} />
        {meta?.last_page > 1 && <nav aria-label="صفحات حجوزات اليوم" className="flex flex-wrap items-center justify-between gap-2 text-sm">
            <button type="button" onClick={() => setPage(meta.current_page - 1)}
                disabled={meta.current_page <= 1} className="rounded-control border border-white/15 px-2 py-1 disabled:opacity-50">
                السابق
            </button>
            <span>{meta.current_page} / {meta.last_page}</span>
            <button type="button" onClick={() => setPage(meta.current_page + 1)}
                disabled={meta.current_page >= meta.last_page} className="rounded-control border border-white/15 px-2 py-1 disabled:opacity-50">
                التالي
            </button>
        </nav>}
    </>
}

export default function TeacherOverviewPage() {
    const { teacher } = useOutletContext()
    const location = useLocation()
    const [today] = useState(todayInAmman)
    const [selectedDate, setSelectedDate] = useState(today)
    const [page, setPage] = useState(1)
    const [period, setPeriod] = useState(12)
    const overview = useRequest(getTeacherDashboard)
    const reporting = useRequest(getTeacherFinancial, period)
    const calendar = useRequest(getTeacherCalendar, selectedDate.slice(0, 7))
    const schedule = useRequest(getTeacherSchedule, `${selectedDate}:${page}`)
    const data = overview.data
    const statistics = data?.statistics

    function selectDate(date) {
        setSelectedDate(date)
        setPage(1)
    }

    return <div className={styles.dashboard}>
        <section className="flex flex-wrap items-center justify-between gap-4">
            <h1 className="text-3xl font-extrabold text-forest">أهلًا بك، {teacher.first_name} {teacher.last_name}</h1>
            <div className="flex items-center gap-2 rounded-control border border-line bg-surface px-4 py-3 text-sm text-muted">
                <CalendarDays size={18} className="text-forest" aria-hidden="true" />
                <time dateTime={today}>{formatDate(new Date(`${today}T12:00:00`))}</time>
            </div>
        </section>
        {location.state?.accountCreated && <p role="status" className="rounded-control bg-soft-surface p-3 text-forest">تم إنشاء حسابك بنجاح.</p>}
        <SectionStatus request={overview} loadingText="جارٍ تحميل إحصاءاتك…" errorText="تعذّر تحميل إحصاءات لوحة المعلّم." />

        <div className={styles.overviewGrid}>
            <div className={styles.analytics}>
                {statistics && <>
                    <section className="grid gap-3 sm:grid-cols-2 2xl:grid-cols-4" aria-label="ملخص نشاط المعلّم">
                        <StatCard title="إجمالي دروسي" value={statistics.total_lessons} icon={BookOpen} variant="forest" />
                        <StatCard title="إجمالي طلابي" value={statistics.total_students} icon={UsersRound} variant="sand" />
                        <StatCard title="الحجوزات القادمة" value={statistics.upcoming_bookings} icon={CalendarDays} />
                        <StatCard title="إجمالي المستحقات" value={<><bdi>{formatCurrency(statistics.total_teacher_earnings)}</bdi> <small className="text-lg">د.أ</small></>}
                            icon={Wallet} description={statistics.earnings_is_complete ? undefined : 'إجمالي جزئي'} />
                    </section>
                    {statistics.earnings_is_complete === false && <p role="status" className="text-sm text-warning">
                        تعذّر تسعير بعض الحجوزات المؤهلة.
                    </p>}
                </>}
                <div className={styles.chartsGrid}>
                    <TeacherEarningsChart reporting={reporting} period={period} setPeriod={setPeriod} />
                    {data && <BookingStatusChart bookings={data.bookings} />}
                </div>
                {data && <ApprovalStatus approval={data.approval} />}
            </div>
            <BookingCalendar selectedDate={selectedDate} setSelectedDate={selectDate} calendar={calendar}
                scheduleContent={<TeacherSchedule request={schedule} selectedDate={selectedDate} setPage={setPage} />} />
        </div>

        <section className="rounded-card border border-line bg-surface p-5">
            <h2 className="text-xl font-bold">إجراءات سريعة</h2>
            <div className="mt-4 grid gap-3 sm:grid-cols-3">
                {quickActions.map(({ title, to, icon: Icon }) => (
                    <Link key={to} to={to} className="flex items-center gap-3 rounded-control border border-line p-3 text-forest hover:bg-soft-surface">
                        <Icon size={20} aria-hidden="true" />
                        <div>
                            <p className="font-bold">{title}</p>
                        </div>
                    </Link>
                ))}
            </div>
        </section>
    </div>
}
