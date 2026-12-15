import { useLocale } from '../../../shared/i18n/locale'
import {
    CalendarDays,
    ChevronLeft,
    ChevronRight,
} from 'lucide-react'

import { dateKey } from '../utils/dashboardHelpers'
import DailySchedule from './DailySchedule'
import SectionStatus from './SectionStatus'

function BookingCalendar({ selectedDate, setSelectedDate, calendar, schedule, scheduleContent }) {
    const { t, locale } = useLocale()
    const month = new Date(`${selectedDate}T12:00:00`)

    const year = month.getFullYear()
    const monthIndex = month.getMonth()

    const firstDay = new Date(year, monthIndex, 1).getDay()

    const totalDays = new Date(
        year,
        monthIndex + 1,
        0
    ).getDate()

    const days = [
        ...Array(firstDay).fill(null),
        ...Array.from({ length: totalDays }, (_, index) => index + 1),
    ]

    const changeMonth = (amount) => {
        const next = new Date(year, monthIndex + amount, 1)
        setSelectedDate(dateKey(next.getFullYear(), next.getMonth(), 1))
    }

    const monthTitle = month.toLocaleDateString(locale === 'en' ? 'en-GB' : 'ar-JO', {
        month: 'long',
        year: 'numeric',
        calendar: 'gregory',
        numberingSystem: 'latn',
    })

    return (
        <aside className="rounded-card bg-forest p-5 text-white">

            <div className="flex items-center justify-between">

                <h2 className="text-xl font-bold">
                    {t('تقويم الحجوزات')}
                </h2>

                <CalendarDays size={22} className="text-sand" />

            </div>

            <div className="my-6 flex items-center justify-between">

                <span className="text-sm font-bold text-sand">
                    {monthTitle}
                </span>

                <div className="flex gap-2">

                    <button
                        type="button"
                        onClick={() => changeMonth(-1)}
                        aria-label={t('الشهر السابق')}
                        className="rounded-lg p-3 hover:bg-sidebar-active focus-visible:outline-sand"
                    >
                        <ChevronRight size={18} className="ltr:rotate-180" />
                    </button>

                    <button
                        type="button"
                        onClick={() => changeMonth(1)}
                        aria-label={t('الشهر التالي')}
                        className="rounded-lg p-3 hover:bg-sidebar-active focus-visible:outline-sand"
                    >
                        <ChevronLeft size={18} className="ltr:rotate-180" />
                    </button>

                </div>

            </div>

            <SectionStatus request={calendar} loadingText={t('جارٍ تحميل التقويم…')} errorText={t('تعذّر تحميل مؤشرات التقويم.')} />

            <div className="grid grid-cols-7 gap-1 text-center">

                {(locale === 'en' ? ['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'] : ['ح', 'ن', 'ث', 'ر', 'خ', 'ج', 'س']).map((day) => (
                    <span
                        key={day}
                        className="py-2 text-xs text-sidebar-text"
                    >
                        {day}
                    </span>
                ))}

                {days.map((day, index) => {
                    if (day === null) {
                        return <span key={`empty-${index}`} />
                    }

                    const date = dateKey(year, monthIndex, day)

                    const isSelected = date === selectedDate

                    const count = calendar.data?.[date] ?? 0

                    return (
                        <button
                            key={date}
                            type="button"
                            onClick={() => setSelectedDate(date)}
                            aria-label={calendar.data ? `${date} · ${count} ${t('حجوزات')}` : date}
                            aria-pressed={isSelected}
                            className={`relative flex h-10 focus-visible:outline-sand items-center justify-center rounded-lg text-sm font-bold transition-colors ${
                                isSelected
                                    ? 'bg-sand text-forest'
                                    : 'hover:bg-sidebar-active'
                            }`}
                        >
                            {day}

                            {count > 0 && (
                                <span className="absolute bottom-1 size-1 rounded-full bg-soft-green" />
                            )}

                        </button>
                    )
                })}

            </div>

            {scheduleContent ?? <DailySchedule
                schedule={schedule}
                selectedDate={selectedDate}
            />}

        </aside>
    )
}

export default BookingCalendar
