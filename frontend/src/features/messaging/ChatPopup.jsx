import { Link } from 'react-router-dom'
import { MessagesSquare } from 'lucide-react'
import ModalDialog from '../../shared/components/ModalDialog'
import { useLocale } from '../../shared/i18n/locale'
import MessageThread from './MessageThread'

export default function ChatPopup({ teacher, onClose }) {
    const { locale } = useLocale()
    return <ModalDialog title={teacher.name} onClose={onClose} compact>
        <div className="grid gap-3">
            <Link className="inline-flex min-h-10 items-center gap-2 justify-self-start rounded-control border border-line px-3 text-sm font-bold text-forest hover:bg-soft-surface" to={'/student/messages?participant=' + teacher.id}>
                <MessagesSquare size={16} aria-hidden="true" />
                {locale === 'en' ? 'Open Messages' : 'افتح صفحة الرسائل'}
            </Link>
            <MessageThread id={teacher.id} student />
        </div>
    </ModalDialog>
}
