import { useLocale } from '../../../shared/i18n/locale'
import { CalendarDays } from 'lucide-react'
import { formatDate } from '../utils/dashboardHelpers'

function WelcomeSection({ date }) {
    const { t, locale } = useLocale()
    return (
        <section className="flex flex-wrap items-center justify-between gap-4">

            <div>
                <h1 className="text-3xl font-extrabold text-forest">
                    {t('أهلًا بك في منصة تجويد')}
                </h1>

                <p className="mt-2 text-sm text-muted">
                    {t('نظرة شاملة على أداء المنصة ونشاطها التعليمي والمالي.')}
                </p>
            </div>

            <div className="flex items-center gap-2 rounded-control border border-line bg-surface px-4 py-3 text-sm text-muted">
                <CalendarDays size={18} className="text-forest" />
                <span>{formatDate(date, locale)}</span>
            </div>

        </section>
    )
}

export default WelcomeSection