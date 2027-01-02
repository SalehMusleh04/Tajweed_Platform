import { useState } from 'react'
import { MessageSquare } from 'lucide-react'
import { useLocale } from '../../shared/i18n/locale'
import ChatPopup from './ChatPopup'
import useMessagingEnabled from './useMessagingEnabled'

export default function ContactTeacher({ teacher, canMessage = false }) {
    const { locale } = useLocale()
    const [open, setOpen] = useState(false)
    const enabled = useMessagingEnabled()
    if (!enabled || !canMessage || !teacher?.id) return null
    return <>
        <button type="button" className="inline-flex min-h-11 items-center gap-2 rounded-control border border-forest px-4 py-2 font-bold text-forest"
            onClick={() => setOpen(true)}>
            <MessageSquare size={16} aria-hidden="true" />
            {locale === 'en' ? 'Contact teacher' : 'تواصل مع المعلّم'}
        </button>
        {open && <ChatPopup teacher={teacher} onClose={() => setOpen(false)} />}
    </>
}
