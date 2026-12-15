import { useLocale } from '../i18n/locale'
import { useId, useLayoutEffect, useRef } from 'react'
import { X } from 'lucide-react'

import styles from '../styles/AdminDirectory.module.css'

export default function ModalDialog({ title, subtitle, closeLabel = 'إغلاق', compact = false, busy = false, direction, className = '', style, onClose, children }) {
    const { locale, t } = useLocale()
    const dialog = useRef(null)
    const backdropPressed = useRef(false)
    const titleId = useId()

    useLayoutEffect(() => {
        const element = dialog.current
        const opener = element.ownerDocument.activeElement
        element.showModal()
        return () => {
            element.close()
            if (opener instanceof HTMLElement && opener.isConnected) opener.focus({ preventScroll: true })
        }
    }, [])

    return <dialog ref={dialog} dir={direction ?? (locale === 'en' ? 'ltr' : 'rtl')} aria-labelledby={titleId}
        className={`${styles.dialog} ${compact ? styles.compactDialog : ''} ${className}`} style={style}
        onCancel={(event) => {
            event.preventDefault()
            if (!busy) onClose()
        }}
        onPointerDown={(event) => {
            backdropPressed.current = event.target === event.currentTarget
        }}
        onClick={(event) => {
            if (event.target === event.currentTarget && backdropPressed.current && !busy) onClose()
            backdropPressed.current = false
        }}>
        <header className={styles.dialogHeader}>
            <div className="min-w-0">
                <h2 id={titleId} className="wrap-anywhere text-xl font-extrabold text-forest sm:text-2xl">{title}</h2>
                {subtitle && <bdi className="wrap-anywhere text-sm text-muted">{subtitle}</bdi>}
            </div>
            <button type="button" onClick={onClose} disabled={busy}
                className={styles.iconButton} aria-label={t(closeLabel)}><X size={20} aria-hidden="true" /></button>
        </header>
        <div className={styles.dialogContent}>{children}</div>
    </dialog>
}
