import { BookOpen, CalendarClock, CalendarDays, LayoutDashboard, MessageSquare, Star, UserRound, UsersRound, Wallet } from 'lucide-react'

export const teacherNavigation = [
    { title: 'الرئيسية', items: [{ path: '', label: 'نظرة عامة', icon: LayoutDashboard }] },
    { title: 'إدارة التعليم', items: [
        { path: 'lessons', label: 'دروسي', icon: BookOpen },
        { path: 'availability', label: 'أوقات التوفر', icon: CalendarClock },
        { path: 'bookings', label: 'حجوزاتي', icon: CalendarDays },
        { path: 'students', label: 'طلابي', icon: UsersRound },
        { path: 'messages', label: 'الرسائل', icon: MessageSquare },
        { path: 'reviews', label: 'تقييماتي', icon: Star },
    ] },
    { title: 'الإدارة المالية', items: [{ path: 'earnings', label: 'مستحقاتي', icon: Wallet }] },
    { title: 'الحساب الشخصي', items: [{ path: 'profile', label: 'الملف الشخصي', icon: UserRound }] },
]
