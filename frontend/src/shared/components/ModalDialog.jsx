import { useEffect, useId, useRef } from 'react'
import { X } from 'lucide-react'

import styles from '../styles/AdminDirectory.module.css'

export default function ModalDialog({ title, subtitle, closeLabel = 'إغلاق', compact = false, busy = false, onClose, children }) {
    const dialog = useRef(null)
    const backdropPressed = useRef(false)
    const titleId = useId()

    useEffect(() => {
        const element = dialog.current
        element.showModal()
        return () => element.close()
    }, [])

    return <dialog ref={dialog} dir="rtl" aria-labelledby={titleId}
        className={`${styles.dialog} ${compact ? styles.compactDialog : ''}`}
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
                className={styles.iconButton} aria-label={closeLabel}><X size={20} aria-hidden="true" /></button>
        </header>
        <div className={styles.dialogContent}>{children}</div>
    </dialog>
}
