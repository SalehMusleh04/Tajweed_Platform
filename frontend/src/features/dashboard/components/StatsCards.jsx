import {
    GraduationCap,
    Users,
    CalendarDays,
    Layers,
} from 'lucide-react'

import StatCard from './StatCard'

function StatsCards({ data }) {
    const cards = [
        {
            title: 'إجمالي المعلمين',
            value: data.users.total_teachers,
            description: `بانتظار الاعتماد: ${data.requires_attention.pending_teachers}`,
            icon: GraduationCap,
            variant: 'forest',
        },
        {
            title: 'إجمالي الطلاب',
            value: data.users.total_students,
            description: `الطلاب النشطون: ${data.users.active_students}`,
            icon: Users,
            variant: 'sand',
        },
        {
            title: 'إجمالي الحجوزات',
            value: data.bookings.total_bookings,
            description: `الحجوزات المكتملة: ${data.bookings.completed_bookings}`,
            icon: CalendarDays,
            variant: 'white',
        },
        {
            title: 'الاشتراكات النشطة',
            value: data.subscriptions.active_subscriptions,
            description: 'اشتراكات نشطة حاليًا',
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