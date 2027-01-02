import { Link } from 'react-router-dom'
import { MessageSquare } from 'lucide-react'
import useRequest from '../../shared/api/useRequest'
import api from '../../shared/api/axiosClient'
import { useLocale } from '../../shared/i18n/locale'
import useMessagingEnabled from './useMessagingEnabled'

async function loadCount(signal) {
    return (await api.get('/api/messages/unread-count', { signal, skipSessionCheck: true })).data.data.count
}

function Badge({ basePath }) {
    const { locale } = useLocale()
    const { data } = useRequest(loadCount, basePath, { refreshInterval: 30000, channel: 'tajweed-messaging' })
    if (data == null) return null
    return <Link to={basePath + '/messages'} className="relative inline-flex min-h-11 items-center gap-1 px-2"
        aria-label={locale === 'en' ? 'Messages' : 'الرسائل'}>
        <MessageSquare size={20} aria-hidden="true" />
        {data > 0 && <span className="rounded-full bg-forest px-2 text-xs text-white">{data}</span>}
    </Link>
}

export default function MessagingBadge(props) {
    return useMessagingEnabled() ? <Badge {...props} /> : null
}
