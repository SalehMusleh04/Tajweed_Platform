import { useEffect, useState } from 'react'
import { NavLink, Link } from 'react-router-dom'
import { BookOpen, Menu, X, LogOut, Languages, ArrowRightLeft } from 'lucide-react'
import ModalDialog from '../../shared/components/ModalDialog'
import styles from '../../shared/styles/AdminDirectory.module.css'
import { ChildMode } from '../auth/components/FamilyAccount'
import { FEATURES } from '../../config/features'

export default function DashboardLayout({ mode, tabs, title, profile, locale, setLocale, refresh, signOut, children }) {
    const [menu, setMenu] = useState(false)
    const [pin, setPin] = useState(false)
    const [leaving, setLeaving] = useState(false)
    const [error, setError] = useState('')
    const en = locale === 'en'
    const tr = (ar, english) => en ? english : ar
    useEffect(() => {
        const previous = document.title
        document.title = title + ' | ' + (en ? 'Tajweed' : 'تجويد')
        return () => { document.title = previous }
    }, [title, en])

    async function exit() {
        setLeaving(true)
        setError('')
        try {
            await signOut()
        } catch {
            setError(tr('تعذّر تسجيل الخروج.', 'Could not sign out.'))
            setLeaving(false)
        }
    }

    return <div dir={en ? 'ltr' : 'rtl'} lang={locale} className="min-h-dvh bg-ivory text-forest">
        <a href="#dashboard-main" className="sr-only focus:not-sr-only">{tr('انتقل إلى المحتوى', 'Skip to content')}</a>
        <header className="sticky top-0 z-10 border-b border-line bg-surface">
            <div className="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-2 px-3 py-3 sm:px-5">
                <Link to={'/' + mode} className="flex items-center gap-2 text-lg font-bold">
                    <BookOpen size={22} aria-hidden="true" />{tr('تجويد', 'Tajweed')}
                </Link>
                <div className="flex flex-wrap items-center gap-2">
                    <span className="hidden text-sm sm:block" dir="auto">{profile?.first_name}</span>
                    <button type="button" className={styles.secondary} onClick={() => setLocale(en ? 'ar' : 'en')}>
                        <Languages size={17} aria-hidden="true" />{tr('English', 'العربية')}
                    </button>
                    {mode === 'child' && FEATURES.parentExperience ? <button type="button" className={styles.secondary} onClick={() => setPin(true)}>
                        <ArrowRightLeft size={17} aria-hidden="true" />{tr('وضع ولي الأمر', 'Parent mode')}
                    </button> : <button type="button" disabled={leaving} className={styles.secondary} onClick={exit}>
                        <LogOut size={17} aria-hidden="true" />{tr('خروج', 'Sign out')}
                    </button>}
                    <div className="lg:hidden"><button type="button" className={styles.secondary} aria-controls="account-navigation"
                        aria-expanded={menu} aria-label={tr('القائمة', 'Menu')} onClick={() => setMenu(!menu)}>
                        {menu ? <X size={18} /> : <Menu size={18} />}
                    </button></div>
                </div>
            </div>
        </header>
        <div className="mx-auto grid max-w-7xl items-start gap-4 px-3 py-4 sm:px-5 lg:grid-cols-[15rem_minmax(0,1fr)]">
            <nav id="account-navigation" aria-label={tr('القائمة الرئيسية', 'Main navigation')}
                onKeyDown={(event) => { if (event.key === 'Escape') setMenu(false) }}
                className={(menu ? 'grid' : 'hidden') + ' max-h-[65dvh] gap-1 overflow-y-auto rounded-control border border-line bg-surface p-2 lg:sticky lg:top-20 lg:grid lg:max-h-[80dvh]'}>
                {tabs.map(({ slug, ar, english, icon: Icon }) => <NavLink key={slug}
                    to={'/' + mode + (slug ? '/' + slug : '')} end={!slug} onClick={() => setMenu(false)}
                    className={({ isActive }) => 'flex min-h-11 items-center gap-2 rounded-control px-3 py-2 text-sm font-bold ' +
                        (isActive ? 'bg-forest text-white' : 'hover:bg-soft-surface')}>
                    <Icon size={18} aria-hidden="true" />{tr(ar, english)}
                </NavLink>)}
            </nav>
            <main id="dashboard-main" tabIndex={-1} className="min-w-0">
                <h1 className="mb-3 text-xl font-bold sm:text-2xl">{title}</h1>
                {error && <p role="alert" className="mb-2 text-danger">{error}</p>}
                {children}
            </main>
        </div>
        {pin && <ModalDialog direction={en ? 'ltr' : 'rtl'} closeLabel={tr('إغلاق', 'Close')} title={tr('الرجوع إلى وضع ولي الأمر', 'Return to parent mode')} onClose={() => setPin(false)}>
            <ChildMode view="exit" refresh={refresh} />
        </ModalDialog>}
    </div>
}
