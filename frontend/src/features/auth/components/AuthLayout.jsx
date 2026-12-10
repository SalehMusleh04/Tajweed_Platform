import { useEffect, useState } from 'react'
import { BookOpen, CircleCheck, X } from 'lucide-react'
import { useLocation } from 'react-router-dom'
import styles from './AuthLayout.module.css'

function RegistrationToast({ signInRequired }) {
    const [visible, setVisible] = useState(true)

    useEffect(() => {
        const timer = window.setTimeout(() => setVisible(false), 5500)
        return () => window.clearTimeout(timer)
    }, [])

    if (!visible) return null

    return (
        <div className={styles.toast}>
            <CircleCheck className="shrink-0 text-success" size={22} aria-hidden="true" />
            <div role="status" className="min-w-0 flex-1">
                <p className="font-bold text-forest">تم إنشاء حسابك</p>
                {signInRequired && <p className="text-sm text-muted">سجّل الدخول للمتابعة.</p>}
            </div>
            <button type="button" className="grid size-9 shrink-0 place-items-center rounded-control text-muted hover:bg-soft-surface"
                aria-label="إغلاق الإشعار" onClick={() => setVisible(false)}>
                <X size={18} aria-hidden="true" />
            </button>
        </div>
    )
}

export default function AuthLayout({ title, description, children }) {
    const location = useLocation()

    return (
        <main dir="rtl" className={styles.layout}>
            {location.state?.accountCreated && (
                <RegistrationToast key={location.key} signInRequired={location.pathname === '/login'} />
            )}
            <section className={styles.content} aria-labelledby="auth-title">
                <div className={styles.inner}>
                    <div className={styles.brand}>
                        <span className={styles.mark}><BookOpen size={24} aria-hidden="true" /></span>
                        <span>تجويد</span>
                    </div>
                    <header className={styles.heading}>
                        <h1 id="auth-title">{title}</h1>
                        <p>{description}</p>
                    </header>
                    {children}
                </div>
            </section>

            <aside className={styles.panel} aria-label="عن منصة تجويد">
                <div className={styles.motif} aria-hidden="true">
                    <span />
                    <span />
                </div>
                <div className={styles.panelCopy}>
                    <BookOpen size={38} strokeWidth={1.4} aria-hidden="true" />
                    <p>نرتقي بتلاوة القرآن</p>
                    <span>منصة لتعلّم التجويد ومتابعة رحلة التعلّم.</span>
                </div>
            </aside>
        </main>
    )
}
