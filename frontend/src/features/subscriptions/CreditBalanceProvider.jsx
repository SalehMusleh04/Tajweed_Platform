import { createContext, useContext } from 'react'
import { Link } from 'react-router-dom'
import { Coins } from 'lucide-react'
import api from '../../shared/api/axiosClient'
import useRequest from '../../shared/api/useRequest'
import { useLocale } from '../../shared/i18n/locale'
import { subscriptionBalanceChannel } from './subscriptionUpdates'

const CreditBalanceContext = createContext(null)

async function loadBalance(signal, studentId) {
    if (!studentId) return null
    const response = await api.get('/api/student/subscriptions', { signal, skipSessionCheck: true })
    return response.data.data.current
}

export function CreditBalanceProvider({ student, children }) {
    const request = useRequest(loadBalance, student?.id ?? null, {
        refreshInterval: 60000,
        channel: subscriptionBalanceChannel,
    })
    const current = request.data
    const known = current === null || (current && (!current.is_active || (current.credits_consistent
        && current.credits_available !== null)))

    return <CreditBalanceContext.Provider value={{
        loading: Boolean(student) && request.loading,
        error: Boolean(student) && Boolean(request.error),
        available: current?.is_active ? current.credits_available : current === null ? '0.00' : null,
        known: Boolean(student) && known,
        refetch: request.refetch,
    }}>{children}</CreditBalanceContext.Provider>
}

export function CreditBalanceLink({ compact = false }) {
    const balance = useContext(CreditBalanceContext)
    const { locale, t } = useLocale()
    if (!balance) return null

    const number = balance.known
        ? new Intl.NumberFormat(locale, { minimumFractionDigits: 0, maximumFractionDigits: 2 }).format(balance.available)
        : null
    const label = balance.loading ? t('جارٍ تحميل الرصيد…')
        : balance.error || !balance.known ? t('تعذّر تحميل الرصيد')
            : locale === 'ar' ? `${number} ${t('رصيد تعلّم')}` : `${number} ${t('Credits')}`
    const shortLabel = balance.loading ? '…' : balance.error || !balance.known ? '—'
        : `${number} ${locale === 'ar' ? 'رصيد' : t('رصيد')}`

    return <Link to="/student/my-subscription" aria-label={label} title={label}
        className={'inline-flex min-h-8 min-w-0 items-center gap-1 rounded-control border border-line bg-soft-surface px-1.5 text-[11px] font-bold text-forest hover:bg-ivory sm:min-h-9 sm:gap-1.5 sm:px-2 sm:text-xs ' + (compact ? 'max-w-24' : 'max-w-44')}>
        <Coins size={15} aria-hidden="true" className="shrink-0" />
        <span className="truncate">{compact ? shortLabel : balance.loading ? t('جارٍ تحميل الرصيد…') : label}</span>
    </Link>
}

