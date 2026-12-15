import { useLocale } from '../../../shared/i18n/locale'
import SectionStatus from './SectionStatus'
import { Link } from 'react-router-dom'
import { Clock, ChevronLeft, CalendarX } from 'lucide-react'

import {
    bookingStatuses,
    formatDate,
} from '../utils/dashboardHelpers'

function DailySchedule({ schedule, selectedDate, bookingsPath = `/admin/bookings?date=${selectedDate}`, total = schedule.data?.length }) {
    const { t, locale } = useLocale()
    const bookings = schedule.data
    return (
        <section className="mt-6 border-t border-white/15 pt-5">

            <div className="flex items-center justify-between gap-2">

                <h3 className="font-bold">
                    {t('حجوزات اليوم المحدد')}
                </h3>

                {bookings && <span className="rounded-full bg-sidebar-active px-3 py-1 text-xs">
                    {total} {t('حجوزات')}
                </span>}

            </div>

            <p className="mt-2 text-xs text-sidebar-text">
                {formatDate(
                    new Date(`${selectedDate}T12:00:00`), locale
                )}
            </p>

            <div className="my-4 flex flex-col gap-3">

                <SectionStatus request={schedule} loadingText={t('جارٍ تحميل حجوزات اليوم…')} errorText={t('تعذّر تحميل حجوزات اليوم.')} />
                {bookings && (bookings.length === 0 ? (
                    <div className="flex flex-col items-center gap-3 py-8">

                        <CalendarX size={28} className="text-sand" />

                        <p className="text-sm text-sidebar-text">
                            {t('لا توجد حجوزات في هذا اليوم')}
                        </p>

                    </div>
                ) : (
                    bookings.map((booking) => (
                        <article
                            key={booking.id}
                            className="rounded-control bg-white/5 p-3"
                        >

                            <div className="flex items-center justify-between gap-2 text-xs text-sand">

                                <div className="flex items-center gap-1">
                                    <Clock size={13} />
                                    <span dir="ltr">{booking.time}</span>
                                </div>

                                <span>
                                    {t(bookingStatuses.find(
                                        (status) =>
                                            status.key === booking.status
                                    )?.label ?? 'غير متاح')}
                                </span>

                            </div>

                            <h4 className="mt-3 text-sm font-bold">
                                {booking.lesson}
                            </h4>

                            {booking.teacher && <p className="mt-2 text-xs text-sidebar-text">
                                {t('المعلّم')} · {booking.teacher}
                            </p>}

                            <p className="mt-1 text-xs text-sidebar-text">
                                {t('الطالب')} · {booking.student}
                            </p>

                        </article>
                    ))
                ))}

            </div>

            {bookingsPath && <Link
                to={bookingsPath}
                className="flex items-center justify-between rounded-control border border-white/15 px-3 py-3 text-sm hover:bg-sidebar-active"
            >
                {t('عرض جميع الحجوزات')}
                <ChevronLeft size={17} />
            </Link>}

        </section>
    )
}

export default DailySchedule
