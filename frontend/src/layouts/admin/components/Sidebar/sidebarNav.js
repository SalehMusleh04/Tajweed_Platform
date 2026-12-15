import {
    LayoutDashboard,
    GraduationCap,
    Users,
    Library,
    BookOpen,
    CalendarDays,
    Star,
    Layers,
    CreditCard,
    Coins,
    ListChecks,
} from 'lucide-react'
import { adminResourceUnavailable } from '../../../../config/features'

export const navigationGroups = [
    {
        title: 'الرئيسية',
        items: [
            {
                label: 'نظرة عامة',
                path: '',
                icon: LayoutDashboard,
            },
        ],
    },
    {
        title: 'إدارة المستخدمين',
        items: [
            { label: 'بلاغات السلامة', path: 'safety-reports', icon: ListChecks, supportOnly: true },
            { label: 'تقارير التعلّم', path: 'progress-reports', icon: Users },
            { label: 'اعتماد أولياء الأمور', path: 'parent-verifications', icon: Users },
            {
                label: 'المعلمون',
                path: 'teachers',
                icon: GraduationCap,
            },
            {
                label: 'الطلاب',
                path: 'students',
                icon: Users,
            },
        ],
    },
    {
        title: 'إدارة التعليم',
        items: [
            {
                label: 'مواضيع التجويد',
                path: 'topics',
                icon: Library,
            },
            {
                label: 'الدروس',
                path: 'lessons',
                icon: BookOpen,
            },
            {
                label: 'الحجوزات',
                path: 'bookings',
                icon: CalendarDays,
            },
            {
                label: 'التقييمات',
                path: 'reviews',
                icon: Star,
            },
        ],
    },
    {
        title: 'الإدارة المالية',
        items: [
            {
                label: 'الاشتراكات',
                path: 'subscriptions',
                icon: Layers,
            },
            {
                label: 'المدفوعات',
                path: 'payments',
                icon: CreditCard,
            },
            {
                label: 'خطط الاشتراك',
                path: 'subscription-plans',
                icon: ListChecks,
            },
            {
                label: 'المستحقات',
                path: 'earnings',
                icon: Coins,
            },
        ],
    },
].map(group => ({ ...group, items: group.items.filter(item => !adminResourceUnavailable(item.path)) }))
