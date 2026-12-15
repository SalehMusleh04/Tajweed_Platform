import { useLocale } from '../../../shared/i18n/locale'
import { formatCurrency } from '../utils/dashboardHelpers'

function EarningsDistribution({ financial }) {
    const { t } = useLocale()
    const teacherAmount = Number(
        financial.total_teacher_earnings
    )

    const platformAmount = Number(
        financial.total_platform_earnings
    )

    const total = Number(financial.total_lesson_revenue)

    const teacherPercent = total > 0
        ? teacherAmount / total * 100
        : 0

    const platformPercent = total > 0
        ? platformAmount / total * 100
        : 0

    return (
        <section className="rounded-card border border-line bg-surface p-5">

            <div className="flex flex-wrap items-center justify-between gap-3">

                <h2 className="text-lg font-bold">
                    {t('توزيع المستحقات')}
                </h2>

                <span className="text-xs text-muted">
                    {t('من قيمة الحجوزات المستحقة')} {formatCurrency(total)} د.أ
                </span>

            </div>

            {financial.earnings_is_complete === false && (
                <p role="alert" className="mt-3 text-sm">{t('يعرض التوزيع الحجوزات التي أمكن تسعيرها فقط.')}</p>
            )}

            <div className="mt-4 flex h-2.5 overflow-hidden rounded-full bg-soft-surface">

                <div
                    className="bg-forest"
                    style={{ width: `${teacherPercent}%` }}
                />

                <div
                    className="bg-sand"
                    style={{ width: `${platformPercent}%` }}
                />

            </div>

            <div className="mt-3 flex flex-wrap justify-between gap-3 text-xs">

                <div className="flex items-center gap-2">
                    <span className="size-2 rounded-full bg-forest" />
                    <span>{t('المعلمون')}</span>
                    <strong>{Math.round(Number(financial.teacher_rate) * 100)}%</strong>
                    <strong>{formatCurrency(teacherAmount)} {t('د.أ')}</strong>
                </div>

                <div className="flex items-center gap-2">
                    <span className="size-2 rounded-full bg-sand" />
                    <span>{t('المنصة')}</span>
                    <strong>{Math.round(Number(financial.platform_rate) * 100)}%</strong>
                    <strong>{formatCurrency(platformAmount)} {t('د.أ')}</strong>
                </div>

            </div>

        </section>
    )
}

export default EarningsDistribution