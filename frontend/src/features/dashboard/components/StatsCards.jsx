import { useLocale } from '../../../shared/i18n/locale'
import {
    GraduationCap,
    Users,
    CalendarDays,
    Layers,
} from 'lucide-react'

import StatCard from './StatCard'

function StatsCards({ data }) {
    const { t } = useLocale()
    const cards = [
        {
            title: t('إجمالي المعلمين'),
            value: data.users.total_teachers,
            description: `${t('بانتظار الاعتماد')}: ${data.requires_attention.pending_teachers}`,
            icon: GraduationCap,
            variant: 'forest',
        },
        {
            title: t('إجمالي الطلاب'),
            value: data.users.total_students,
            description: `${t('الطلاب النشطون')}: ${data.users.active_students}`,
            icon: Users,
            variant: 'sand',
        },
        {
            title: t('إجمالي الحجوزات'),
            value: data.bookings.total_bookings,
            description: `${t('الحجوزات المكتملة')}: ${data.bookings.completed_bookings}`,
            icon: CalendarDays,
            variant: 'white',
        },
        {
            title: t('الاشتراكات النشطة'),
            value: data.subscriptions.active_subscriptions,
            description: t('اشتراكات نشطة حاليًا'),
            icon: Layers,
            variant: 'white',
        },
    ]

    return (
        <div className="grid grid-cols-[repeat(auto-fit,minmax(min(100%,160px),1fr))] gap-4">

            {cards.map((card) => (
                <StatCard key={card.title} {...card} />
            ))}

        </div>
    )
}

export default StatsCards