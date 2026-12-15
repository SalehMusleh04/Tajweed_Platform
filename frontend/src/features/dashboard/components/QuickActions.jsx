import { useLocale } from '../../../shared/i18n/locale'
import { Link } from 'react-router-dom'

import {
    FilePlus,
    Plus,
    UserCheck,
    BookOpen,
    CalendarDays,
    MessageSquareWarning,
} from 'lucide-react'

const actions = [
    {
        label: 'إضافة موضوع',
        icon: FilePlus,
        path: '/admin/topics?action=create',
    },
    {
        label: 'إنشاء خطة اشتراك',
        icon: Plus,
        path: '/admin/subscription-plans?action=create',
    },
    {
        label: 'مراجعة المعلمين',
        icon: UserCheck,
        path: '/admin/teachers?approval_status=pending',
    },
    {
        label: 'مراجعة الدروس',
        icon: BookOpen,
        path: '/admin/lessons?status=pending',
    },
    {
        label: 'إدارة الحجوزات',
        icon: CalendarDays,
        path: '/admin/bookings',
    },
    {
        label: 'حل النزاعات',
        icon: MessageSquareWarning,
        path: '/admin/bookings?status=disputed',
    },
]

function QuickActions() {
    const { t } = useLocale()
    return (
        <section className="rounded-card border border-line bg-surface p-5">

            <h2 className="text-lg font-bold">
                {t('إجراءات سريعة')}
            </h2>

            <div className="mt-4 grid grid-cols-2 gap-3 md:grid-cols-3 2xl:grid-cols-6">

                {actions.map(({ label, icon: Icon, path }) => (
                    <Link
                        key={label}
                        to={path}
                        className="flex min-h-12 items-center gap-2 rounded-control border border-line bg-ivory px-3 py-3 text-sm font-bold transition-colors hover:bg-soft-surface"
                    >

                        <Icon
                            size={19}
                            className="shrink-0 text-forest"
                        />

                        <span>{t(label)}</span>

                    </Link>
                ))}

            </div>

        </section>
    )
}

export default QuickActions
