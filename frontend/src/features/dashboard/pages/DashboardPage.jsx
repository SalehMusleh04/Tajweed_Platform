import { useState } from 'react'

import WelcomeSection from '../components/WelcomeSection'
import StatsCards from '../components/StatsCards'
import FinancialChart from '../components/FinancialChart'
import BookingStatusChart from '../components/BookingStatusChart'
import BookingCalendar from '../components/BookingCalendar'
import EarningsDistribution from '../components/EarningsDistribution'
import QuickActions from '../components/QuickActions'
import SectionStatus from '../components/SectionStatus'
import { getCalendar, getDailyBookings, getFinancialPeriod } from '../api/dashboardApi'
import useDashboard, { useRequest } from '../hooks/useDashboard'
import { todayInAmman } from '../utils/dashboardHelpers'
import styles from './DashboardPage.module.css'

function DashboardPage() {
    const [today] = useState(todayInAmman)
    const [selectedDate, setSelectedDate] = useState(today)
    const [period, setPeriod] = useState(12)
    const overview = useDashboard()
    const reporting = useRequest(getFinancialPeriod, period)
    const calendar = useRequest(getCalendar, selectedDate.slice(0, 7))
    const schedule = useRequest(getDailyBookings, selectedDate)
    const data = overview.data

    return (
        <div className={styles.dashboard}>
            <WelcomeSection date={new Date(`${today}T12:00:00`)} />

            <div className={styles.overviewGrid}>
                <div className={styles.analytics}>
                    <SectionStatus request={overview} loadingText="جارٍ تحميل الإحصاءات…" errorText="تعذّر تحميل إحصاءات لوحة الإدارة." />
                    {data && <StatsCards data={data} />}

                    <div className={styles.chartsGrid}>
                        <FinancialChart financial={data?.financial} reporting={reporting}
                            overview={overview} period={period} setPeriod={setPeriod} />
                        {data?.bookingStatusComplete && <BookingStatusChart bookings={data.bookings} />}
                        {data && !data.bookingStatusComplete && (
                            <SectionStatus request={{ ...overview, error: true }} errorText="تعذّر عرض حالات الحجوزات." />
                        )}
                    </div>

                    {data?.financial && <EarningsDistribution financial={data.financial} />}
                </div>

                <BookingCalendar selectedDate={selectedDate} setSelectedDate={setSelectedDate}
                    calendar={calendar} schedule={schedule} />
            </div>

            <QuickActions />

            <footer className="flex flex-wrap justify-between gap-3 px-1 text-xs text-muted">
                <span>تجويد — نرتقي بتلاوة القرآن الكريم</span>
            </footer>
        </div>
    )
}

export default DashboardPage
