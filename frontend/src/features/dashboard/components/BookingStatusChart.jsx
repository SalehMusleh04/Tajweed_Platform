import { useLocale } from '../../../shared/i18n/locale'
import {
    PieChart,
    Pie,
    Cell,
    Tooltip,
    ResponsiveContainer,
} from 'recharts'

import { bookingStatuses } from '../utils/dashboardHelpers'

function BookingStatusChart({ bookings }) {
    const { t } = useLocale()
    const data = bookingStatuses.map((status) => ({
        name: t(status.label),
        value: bookings[`${status.key}_bookings`],
        color: status.color,
    }))

    const total = bookings.total_bookings

    return (
        <section className="min-w-0 rounded-card border border-line bg-surface p-5">

            <h2 className="text-xl font-bold">
                {t('حالات الحجوزات')}
            </h2>

            <p className="mt-1 text-xs text-muted">
                {t('متابعة رحلة التعلم')}
            </p>

            <div className="relative mt-4 h-[190px]">

                {total > 0 && (
                    <ResponsiveContainer width="100%" height="100%">

                        <PieChart>

                            <Pie
                                data={data.filter((item) => item.value > 0)}
                                dataKey="value"
                                nameKey="name"
                                innerRadius="65%"
                                outerRadius="88%"
                                paddingAngle={2}
                                isAnimationActive={false}
                            >
                                {data
                                    .filter((item) => item.value > 0)
                                    .map((item) => (
                                        <Cell
                                            key={item.name}
                                            fill={item.color}
                                        />
                                    ))}
                            </Pie>

                            <Tooltip />

                        </PieChart>

                    </ResponsiveContainer>
                )}

                <div className="pointer-events-none absolute inset-0 flex flex-col items-center justify-center">

                    <span className="text-3xl font-extrabold text-forest">
                        {total}
                    </span>

                    <span className="text-xs text-muted">
                        {t('إجمالي الحجوزات')}
                    </span>

                </div>

            </div>

            <div className="mt-4 flex flex-col gap-3">

                {data.map((item) => (
                    <div
                        key={item.name}
                        className="flex items-center justify-between gap-3 text-sm"
                    >

                        <div className="flex items-center gap-2">

                            <span
                                className="size-2 shrink-0 rounded-full"
                                style={{ backgroundColor: item.color }}
                            />

                            <span>{item.name}</span>

                        </div>

                        <span className="font-bold">
                            {item.value}
                        </span>

                    </div>
                ))}

            </div>

        </section>
    )
}

export default BookingStatusChart