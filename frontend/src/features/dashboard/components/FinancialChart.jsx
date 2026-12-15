import { useLocale } from '../../../shared/i18n/locale'
import SectionStatus from './SectionStatus'

import {
    BarChart,
    Bar,
    XAxis,
    YAxis,
    CartesianGrid,
    Tooltip,
    Legend,
    ResponsiveContainer,
} from 'recharts'

import { formatCurrency, formatMonth } from '../utils/dashboardHelpers'

function FinancialChart({ financial, reporting, period, setPeriod, overview }) {
    const { t, locale } = useLocale()
    const monthlyData = reporting.data?.months.map((row) => ({
        month: formatMonth(row.month, locale),
        revenue: Number(row.revenue),
        teacherEarnings: Number(row.teacher_earnings),
    }))

    const summary = [
        {
            label: 'المدفوعات الناجحة',
            value: financial?.total_payments,
        },
        {
            label: 'مستحقات المعلمين',
            value: financial?.total_teacher_earnings,
        },
        {
            label: 'عمولة المنصة',
            value: financial?.total_platform_earnings,
        },
        {
            label: 'المبالغ المستردة',
            value: financial?.total_refunds,
        },
    ]

    return (
        <section className="min-w-0 rounded-card border border-line bg-surface p-5">

            <div className="flex flex-wrap items-start justify-between gap-3">

                <div>
                    <h2 className="text-xl font-bold">
                        {t('الأداء المالي')}
                    </h2>

                    <p className="mt-1 text-xs text-muted">
                        {t('قيمة الحجوزات المستحقة للفترة')}
                    </p>

                    {reporting.data && <p className="mt-3 text-3xl font-extrabold text-forest">
                        <bdi>{formatCurrency(reporting.data.total_revenue)}</bdi> د.أ
                    </p>}
                </div>

                <select
                    value={period}
                    onChange={(event) =>
                        setPeriod(Number(event.target.value))
                    }
                    aria-label={t('الفترة المالية')}
                    className="min-h-11 rounded-control border border-line bg-surface px-3 py-2 text-sm text-muted"
                >
                    <option value={12}>{t('آخر 12 شهرًا')}</option>
                    <option value={6}>{t('آخر 6 أشهر')}</option>
                    <option value={3}>{t('آخر 3 أشهر')}</option>
                </select>

            </div>

            <SectionStatus request={reporting} loadingText={t('جارٍ تحميل الرسم المالي…')} errorText={t('تعذّر تحميل الرسم المالي.')} />
            {reporting.data?.is_complete === false && (
                <p role="alert" className="mt-3 text-sm">{t('إجمالي الفترة جزئي. تعذّر تسعير بعض الحجوزات المؤهلة.')}</p>
            )}
            {monthlyData && <div dir="ltr" className="mt-5 h-[240px] w-full">

                <ResponsiveContainer width="100%" height="100%">

                    <BarChart data={monthlyData}>

                        <CartesianGrid
                            strokeDasharray="3 4"
                            vertical={false}
                            stroke="#E2E7DD"
                        />

                        <XAxis
                            dataKey="month"
                            axisLine={false}
                            tickLine={false}
                            tick={{ fontSize: 11 }}
                        />

                        <YAxis
                            width={40}
                            axisLine={false}
                            tickLine={false}
                            tick={{ fontSize: 11 }}
                        />

                        <Tooltip
                            formatter={(value) =>
                                `${formatCurrency(value)} ${t('د.أ')}`
                            }
                        />

                        <Legend wrapperStyle={{ fontSize: 12 }} />

                        <Bar
                            dataKey="revenue"
                            name={t('قيمة الحجوزات المستحقة')}
                            fill="#244D3B"
                            radius={[4, 4, 0, 0]}
                            maxBarSize={20}
                            isAnimationActive={false}
                        />

                        <Bar
                            dataKey="teacherEarnings"
                            name={t('مستحقات المعلمين')}
                            fill="#DFCEAE"
                            radius={[4, 4, 0, 0]}
                            maxBarSize={20}
                            isAnimationActive={false}
                        />

                    </BarChart>

                </ResponsiveContainer>

            </div>}

            <div className="mt-5 border-t border-line pt-4">

                <p className="mb-3 text-xs text-muted">
                    {t('الملخص المالي الإجمالي')}
                </p>

                <SectionStatus
                    request={{ ...overview, error: overview.error || (overview.data && !financial) }}
                    loadingText={t('جارٍ تحميل الملخص المالي…')}
                    errorText={t('تعذّر تحميل الملخص المالي.')}
                />
                {financial?.earnings_is_complete === false && (
                    <p role="alert" className="mb-3 text-sm">{t('مستحقات الحجوزات جزئية. تعذّر تسعير بعض الحجوزات المؤهلة.')}</p>
                )}
                {financial && <div className="grid grid-cols-2 gap-4">

                    {summary.map((item) => (
                        <div key={t(item.label)}>

                            <p className="text-xs text-muted">
                                {t(item.label)}
                            </p>

                            <p className="mt-1 text-sm font-bold text-forest">
                                <bdi>{formatCurrency(item.value)}</bdi> د.أ
                            </p>

                        </div>
                    ))}

                </div>}

            </div>

        </section>
    )
}

export default FinancialChart