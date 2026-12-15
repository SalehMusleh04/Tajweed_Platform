import { useEffect, useRef, useState } from 'react'
import { Link, Navigate, useLocation } from 'react-router-dom'
import api from '../../shared/api/axiosClient'
import useRequest from '../../shared/api/useRequest'
import FormFeedback from '../../shared/components/FormFeedback'
import ModalDialog from '../../shared/components/ModalDialog'
import { useLocale } from '../../shared/i18n/locale'
import { readFormValues } from '../../shared/utils/formValues'
import { announceAccountSessionChange } from '../auth/api/authApi'
import AuthInput from '../auth/components/AuthInput'
import PasswordInput from '../auth/components/PasswordInput'
import { button, panel, primary } from '../teacher-discovery/teacherProfile'
import AccountPassword from './AccountPassword'

const options = { skipSessionCheck: true }
const section = panel + ' grid min-w-0 gap-3'
const load = async (signal, resource) => resource ? (await api.get('/api/account/' + resource, { ...options, signal })).data.data : null
const labels = { first_name: 'الاسم الأول', last_name: 'اسم العائلة', timezone: 'المنطقة الزمنية',
    avatar: 'صورة الحساب', current_password: 'كلمة المرور الحالية' }
const expired = status => [401, 419].includes(status)

function useAction() {
    const running = useRef(false)
    const [busy, setBusy] = useState(false)
    const [error, setError] = useState('')
    const [signedOut, setSignedOut] = useState(false)
    const { t } = useLocale()
    async function submit(action, done) {
        if (running.current) return
        running.current = true
        setBusy(true)
        setError('')
        try {
            await api.get('/sanctum/csrf-cookie', options)
            const response = await action()
            done?.(response)
        } catch (failure) {
            const status = failure.response?.status
            const field = Object.keys(failure.response?.data?.errors ?? {})[0]
            if (expired(status)) setSignedOut(true)
            else setError(field === 'current_password' ? t('تحقّق من كلمة المرور الحالية.')
                : field === 'avatar' ? t('اختر صورة JPEG أو PNG حتى 5 ميغابايت.')
                    : labels[field] ? t(labels[field]) + ' · ' + t('تحقّق من القيمة.') : t(
                        status === 429 ? 'حاول لاحقًا.' : 'تعذّر حفظ التغييرات. حاول مرة أخرى.'))
        } finally {
            running.current = false
            setBusy(false)
        }
    }
    return { busy, error, submit, signedOut }
}

function State({ request }) {
    const { t } = useLocale()
    if (request.loading) return <p role="status">{t('جارٍ التحميل…')}</p>
    if (!request.error) return null
    return <div role="alert" className="flex flex-wrap items-center gap-2">
        <p>{t('تعذّر تحميل البيانات.')}</p>
        <button type="button" className={button} onClick={request.refetch}>{t('إعادة المحاولة')}</button>
    </div>
}

function Profile({ profile, refresh, saved }) {
    const { t } = useLocale()
    const form = useAction()
    const image = useAction()
    const [file, setFile] = useState(null)
    const [preview, setPreview] = useState(null)
    const [remove, setRemove] = useState(false)
    const location = useLocation()
    useEffect(() => () => { if (preview) URL.revokeObjectURL(preview) }, [preview])
    if (form.signedOut || image.signedOut) return <Navigate to="/login" replace state={{ from: location.pathname }} />

    const fullName = [profile.first_name, profile.last_name].filter(Boolean).join(' ')
    function submitNames(event) {
        event.preventDefault()
        const fields = readFormValues(event.currentTarget)
        void form.submit(() => api.patch('/api/account/profile', fields, options), refresh)
    }
    function upload(event) {
        event.preventDefault()
        if (!file) return
        const fields = new FormData()
        fields.append('avatar', file)
        void image.submit(() => api.post('/api/account/profile-image', fields, options), () => {
            setFile(null)
            setPreview(null)
            refresh()
        })
    }
    return <>
        <section className={section}>
            <div className="flex flex-wrap items-center gap-3">
                {(file && preview) || profile.avatar_url ? <img alt="" className="size-20 rounded-full object-cover" src={(file && preview) || profile.avatar_url} />
                    : <span aria-hidden="true" className="grid size-20 place-items-center rounded-full bg-soft-surface text-xl font-bold">{fullName.charAt(0)}</span>}
                <div className="min-w-0">
                    <h2 className="wrap-anywhere text-xl font-extrabold"><bdi>{fullName}</bdi></h2>
                    <p className="text-sm text-muted">{t('طالب')} · {t(profile.email_verified ? 'البريد موثّق' : 'البريد غير موثّق')}</p>
                </div>
            </div>
            <form onSubmit={upload} className="grid gap-2">
                <label className="grid gap-1 text-sm font-bold">{t('صورة الحساب')}
                    <input type="file" accept="image/jpeg,image/png" onChange={event => {
                        const chosen = event.target.files[0] ?? null
                        setFile(chosen)
                        setPreview(chosen ? URL.createObjectURL(chosen) : null)
                    }}
                        className="w-full min-w-0 max-w-full text-sm" disabled={image.busy} />
                </label>
                <div className="flex flex-wrap gap-2">
                    {file && <button type="submit" className={primary} disabled={image.busy}>{t('حفظ الصورة')}</button>}
                    {profile.avatar_url && <button type="button" className={button} disabled={image.busy} onClick={() => setRemove(true)}>{t('إزالة الصورة')}</button>}
                </div>
            </form>
            {!remove && <FormFeedback message={image.error} />}
        </section>
        <form className={section} onSubmit={submitNames}>
            <h2 className="text-xl font-extrabold">{t('المعلومات الشخصية')}</h2>
            <div className="grid gap-3 sm:grid-cols-2">
                {['first_name', 'last_name'].map(name => <AuthInput key={name} name={name} label={t(labels[name])}
                    defaultValue={profile[name]} maxLength={100} required disabled={form.busy} />)}
            </div>
            <dl className="grid gap-3 text-sm sm:grid-cols-2">
                <div><dt className="text-muted">{t('البريد الإلكتروني')}</dt><dd className="wrap-anywhere"><bdi>{profile.email}</bdi></dd></div>
                <div><dt className="text-muted">{t('تاريخ الميلاد')}</dt><dd><bdi>{profile.date_of_birth?.slice(0, 10) || '—'}</bdi></dd></div>
                {profile.gender && <div><dt className="text-muted">{t('الجنس')}</dt><dd>{t(profile.gender === 'female' ? 'أنثى' : 'ذكر')}</dd></div>}
            </dl>
            <button type="submit" className={primary + ' justify-self-start'} disabled={form.busy}>{t('حفظ التغييرات')}</button>
            <FormFeedback message={form.error} />
            {saved && <p role="status">{t('تم حفظ التغييرات.')}</p>}
        </form>
        {remove && <ModalDialog title={t('إزالة الصورة')} compact busy={image.busy} onClose={() => setRemove(false)}>
            <div className="grid gap-3">
                <p>{t('سيظهر الحرف الأول من اسمك بدل الصورة.')}</p>
                <button type="button" className={button + ' justify-self-start'} disabled={image.busy}
                    onClick={() => image.submit(() => api.delete('/api/account/profile-image', options), () => {
                        setRemove(false)
                        refresh()
                    })}>{t('إزالة الصورة')}</button>
                <FormFeedback message={image.error} />
            </div>
        </ModalDialog>}
    </>
}

function Sessions({ request }) {
    const { t, locale } = useLocale()
    const action = useAction()
    const location = useLocation()
    const [target, setTarget] = useState(null)
    const [done, setDone] = useState(false)
    const date = new Intl.DateTimeFormat(locale, { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Amman' })
    if (action.signedOut || expired(request.error?.response?.status)) return <Navigate to="/login" replace state={{ from: location.pathname }} />
    function revoke(event) {
        event.preventDefault()
        const values = readFormValues(event.currentTarget)
        void action.submit(() => api.delete('/api/account/sessions/' + target, { ...options, data: values }), () => {
            setTarget(null)
            setDone(true)
            request.refetch()
        })
    }
    return <section className={section}>
        <h2 className="text-xl font-extrabold">{t('الجلسات النشطة')}</h2>
        <State request={request} />
        {request.data?.length === 0 && <p>{t('لا توجد جلسات مسجّلة.')}</p>}
        {request.data?.length > 0 && <ul className="grid divide-y divide-line">
            {request.data.map(item => <li className="flex flex-wrap items-center justify-between gap-2 py-2" key={item.handle ?? 'current'}>
                <div className="text-sm"><strong>{t(item.current ? 'الجلسة الحالية' : 'جلسة أخرى')}</strong>
                    <p className="text-muted"><bdi>{date.format(new Date(item.last_activity))}</bdi></p></div>
                {!item.current && <button type="button" className={button} onClick={() => setTarget(item.handle)}>{t('إنهاء الجلسة')}</button>}
            </li>)}
        </ul>}
        {request.data?.some(item => !item.current) &&
            <button type="button" className={button + ' justify-self-start'} onClick={() => setTarget('others')}>{t('إنهاء الجلسات الأخرى')}</button>}
        {done && <p role="status">{t('تم إنهاء الجلسات المحددة.')}</p>}
        {target && <ModalDialog title={t(target === 'others' ? 'إنهاء الجلسات الأخرى' : 'إنهاء الجلسة')} compact
            busy={action.busy} onClose={() => setTarget(null)}>
            <form className="grid gap-3" onSubmit={revoke}>
                <PasswordInput name="current_password" label={t('كلمة المرور الحالية')} required disabled={action.busy} />
                <button type="submit" className={primary} disabled={action.busy}>{t('تأكيد')}</button>
                <FormFeedback message={action.error} />
            </form>
        </ModalDialog>}
    </section>
}

function Settings({ profile, refresh, saved }) {
    const { t, locale, setLocale } = useLocale()
    const action = useAction()
    const sessions = useRequest(load, 'sessions')
    const location = useLocation()
    if (action.signedOut) return <Navigate to="/login" replace state={{ from: location.pathname }} />
    function submitTimezone(event) {
        event.preventDefault()
        const values = readFormValues(event.currentTarget)
        void action.submit(() => api.patch('/api/account/profile', values, options), refresh)
    }
    return <>
        <section className={section}>
            <h2 className="text-xl font-extrabold">{t('إدارة البريد الإلكتروني')}</h2>
            <p className="wrap-anywhere"><bdi>{profile.email}</bdi> · {t(profile.email_verified ? 'البريد موثّق' : 'البريد غير موثّق')}</p>
            {!profile.email_verified && <Link className={button + ' justify-self-start'} to="/verify-email">{t('تحقّق من بريدك الإلكتروني')}</Link>}
        </section>
        <section className={section}>
            <AccountPassword tr={(ar, en) => locale === 'ar' ? ar : en} visibility onSaved={sessions.refetch} />
        </section>
        <Sessions request={sessions} />
        <section className={section}>
            <h2 className="text-xl font-extrabold">{t('التفضيلات')}</h2>
            <label className="grid max-w-md gap-2 text-sm font-bold">{t('لغة الواجهة')}
                <select className="min-h-11 rounded-control border border-line px-3" value={locale} onChange={event => setLocale(event.target.value)}>
                    <option value="ar" lang="ar">العربية</option><option value="en" lang="en">English</option>
                </select>
            </label>
            <form className="grid max-w-md gap-2" onSubmit={submitTimezone}>
                <AuthInput name="timezone" label={t('المنطقة الزمنية')} defaultValue={profile.timezone || 'Asia/Amman'}
                    list="student-timezones" dir="ltr" required disabled={action.busy} />
                <datalist id="student-timezones">{[...new Set(['Asia/Amman', ...(Intl.supportedValuesOf?.('timeZone') ?? [])])]
                    .map(zone => <option key={zone} value={zone} />)}</datalist>
                <button type="submit" className={primary + ' justify-self-start'} disabled={action.busy}>{t('حفظ التغييرات')}</button>
                <FormFeedback message={action.error} />
                {saved && <p role="status">{t('تم حفظ التغييرات.')}</p>}
            </form>
        </section>
        <section className={section}>
            <h2 className="text-xl font-extrabold">{t('الخصوصية وإدارة الحساب')}</h2>
            <p>{t('معلومات حسابك خاصة. يمكنك إدارة الوصول من قسم الجلسات النشطة.')}</p>
            <Link to="/student/support" className={button + ' justify-self-start'}>{t('مركز المساعدة')}</Link>
        </section>
    </>
}

export default function StudentAccountPage({ account, session, settings }) {
    const { t } = useLocale()
    const location = useLocation()
    const request = useRequest(load, account?.role === 'student' ? 'profile' : null)
    const [saved, setSaved] = useState(false)
    if (account === null || expired(request.error?.response?.status)) return <Navigate to="/login" replace state={{ from: location.pathname }} />
    function refresh() {
        setSaved(true)
        announceAccountSessionChange()
        session.refetch()
        request.refetch()
    }
    return <main className="mx-auto grid max-w-4xl gap-4 px-4 py-6 sm:px-6">
        <h1 className="text-3xl font-extrabold">{t(settings ? 'إعدادات الحساب' : 'ملفي الشخصي')}</h1>
        <Link className={button + ' justify-self-start'} to={settings ? '/student/profile' : '/student/settings'}>
            {t(settings ? 'ملفي الشخصي' : 'إعدادات الحساب')}
        </Link>
        {!account ? <State request={session} /> : account.role !== 'student' ? <p role="alert">{t('هذه الصفحة متاحة لحساب الطالب فقط.')}</p> :
            <>
                <State request={request} />
                {request.data && (settings ? <Settings profile={request.data} {...{ refresh, saved }} />
                    : <Profile profile={request.data} {...{ refresh, saved }} />)}
            </>}
    </main>
}
