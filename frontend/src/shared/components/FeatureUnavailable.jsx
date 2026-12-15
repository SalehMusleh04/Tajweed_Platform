import { useState } from 'react'
import { Link } from 'react-router-dom'
import { featureUnavailableMessage } from '../../config/features'
import { useLocale } from '../i18n/locale'
import FormFeedback from './FormFeedback'

export default function FeatureUnavailable({ signOut }) {
    const { t } = useLocale()
    const [busy, setBusy] = useState(false)
    const [error, setError] = useState(false)

    async function leave() {
        setBusy(true)
        setError(false)
        try {
            await signOut()
        } catch {
            setError(true)
        } finally {
            setBusy(false)
        }
    }

    const action = 'inline-flex min-h-11 items-center rounded-control bg-forest px-4 font-bold text-white focus-visible:outline-2 focus-visible:outline-offset-2 disabled:opacity-60'
    return <section className="mx-auto grid w-full max-w-2xl justify-items-start gap-3 px-4 py-6 sm:px-6" aria-label={t('غير متاح حاليًا')}>
        <h1 className="text-2xl font-extrabold text-forest">{t('غير متاح حاليًا')}</h1>
        <p className="text-muted">{t(featureUnavailableMessage)}</p>
        {signOut ? <button type="button" className={action} disabled={busy} onClick={leave}>{t('تسجيل الخروج')}</button>
            : <Link to="/" className={action}>{t('الرئيسية')}</Link>}
        <FormFeedback message={error ? t('تعذّر تسجيل الخروج.') : undefined} />
    </section>
}
