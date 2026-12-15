import { useEffect, useState } from 'react'
import { ArrowLeft, BookOpen, CircleCheck, Globe2, Pause, Play, X } from 'lucide-react'
import { Link, useLocation } from 'react-router-dom'
import styles from './AuthLayout.module.css'
import { useLocale } from '../../../shared/i18n/locale'

function RegistrationToast({ signInRequired }) {
    const [visible, setVisible] = useState(true)
    const { t } = useLocale()

    useEffect(() => {
        const timer = window.setTimeout(() => setVisible(false), 5500)
        return () => window.clearTimeout(timer)
    }, [])

    if (!visible) return null

    return (
        <div className={styles.toast}>
            <CircleCheck className="shrink-0 text-success" size={22} aria-hidden="true" />
            <div role="status" className="min-w-0 flex-1">
                <p className="font-bold text-forest">{t('تم إنشاء حسابك')}</p>
                {signInRequired && <p className="text-sm text-muted">{t('سجّل الدخول للمتابعة.')}</p>}
            </div>
            <button type="button" className="grid size-9 shrink-0 place-items-center rounded-control text-muted hover:bg-soft-surface"
                aria-label={t('إغلاق الإشعار')} onClick={() => setVisible(false)}>
                <X size={18} aria-hidden="true" />
            </button>
        </div>
    )
}

export default function AuthLayout({ title, description, children, publicPage = false, wide = false }) {
    const location = useLocation()
    const [paused, setPaused] = useState(false)
    const MotionIcon = paused ? Play : Pause
    const { t, locale, setLocale } = useLocale()

    return (
        <main dir={publicPage && locale === 'en' ? 'ltr' : 'rtl'} className={styles.layout + (publicPage ? ' ' + styles.publicLayout : '')}>
            {location.state?.accountCreated && (
                <RegistrationToast key={location.key} signInRequired={location.pathname === '/login'} />
            )}
            {publicPage && <div className={styles.ambient} data-paused={paused} aria-hidden="true">
                <div className={styles.motif}><span /><span /></div>
            </div>}
            {publicPage && <header className={styles.toolbar}>
                <Link to="/" className={styles.brand}>
                    <span className={styles.mark}><BookOpen size={20} aria-hidden="true" /></span>
                    <span>{t('تجويد')}</span>
                </Link>
                <Link to="/" className={styles.home}>
                    <ArrowLeft size={17} className="rtl:rotate-180" aria-hidden="true" />
                    {t('الرئيسية')}
                </Link>
                <button type="button" className={styles.motion} onClick={() => setPaused(value => !value)}
                    aria-label={locale === 'en'
                        ? (paused ? 'Resume background motion' : 'Pause background motion')
                        : (paused ? 'استئناف حركة الخلفية' : 'إيقاف حركة الخلفية مؤقتًا')}>
                    <MotionIcon size={17} aria-hidden="true" />
                </button>
                <button type="button" className={styles.language} aria-label={t('تغيير اللغة')}
                    onClick={() => setLocale(locale === 'ar' ? 'en' : 'ar')}>
                    <Globe2 size={18} aria-hidden="true" />
                    <span lang={locale === 'ar' ? 'en' : 'ar'}>{locale === 'ar' ? 'English' : 'العربية'}</span>
                </button>
            </header>}
            <section className={styles.content} aria-labelledby="auth-title">
                <div className={styles.inner + (wide ? ' ' + styles.wide : '')}>
                    {!publicPage && <div className={styles.brand}>
                        <span className={styles.mark}><BookOpen size={24} aria-hidden="true" /></span>
                        <span>تجويد</span>
                    </div>}
                    <header className={styles.heading}>
                        <h1 id="auth-title">{publicPage ? t(title) : title}</h1>
                        <p>{publicPage ? t(description) : description}</p>
                    </header>
                    {children}
                </div>
            </section>

            {!publicPage && <aside className={styles.panel} aria-label="عن منصة تجويد">
                <div className={styles.motif} aria-hidden="true">
                    <span />
                    <span />
                </div>
                <div className={styles.panelCopy}>
                    <BookOpen size={38} strokeWidth={1.4} aria-hidden="true" />
                    <p>نرتقي بتلاوة القرآن</p>
                    <span>منصة لتعلّم التجويد ومتابعة رحلة التعلّم.</span>
                </div>
            </aside>}
        </main>
    )
}
