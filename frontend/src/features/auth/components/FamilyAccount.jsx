import { useLocale } from '../../../shared/i18n/locale'
import { useRef, useState } from 'react'

import { announceAccountSessionChange } from '../api/authApi'
import axiosClient from '../../../shared/api/axiosClient'
import useRequest from '../../../shared/api/useRequest'
import FormFeedback from '../../../shared/components/FormFeedback'
import ModalDialog from '../../../shared/components/ModalDialog'
import styles from '../../../shared/styles/AdminDirectory.module.css'
import { FEATURES } from '../../../config/features'

const api = '/api/account'
const config = { skipSessionCheck: true }

function changeMode(refresh) {
    announceAccountSessionChange()
    refresh()
}

async function getChildren(signal) {
    const { data } = await axiosClient.get(api + '/children', { ...config, signal })
    return data.data
}

async function getLessons(signal, selection) {
    if (!selection) return null
    const [mode, page] = selection.split(':')
    const { data } = await axiosClient.get(api + (mode === 'child' ? '/family-mode/lessons' : '/lessons'), { ...config, signal, params: { page } })
    return data
}

function canTransition(birthday) {
    const [year, month, day] = birthday.slice(0, 10).split('-').map(Number)
    const anniversary = new Date(Date.UTC(year + 11, month - 1,
        Math.min(day, new Date(Date.UTC(year + 11, month, 0)).getUTCDate()))).toISOString().slice(0, 10)
    return anniversary <= new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Amman' }).format(new Date())
}

function useAction() {
    const pending = useRef(false)
    const [busy, setBusy] = useState(false)
    const [error, setError] = useState('')

    async function run(action, success) {
        if (pending.current) return
        pending.current = true
        setBusy(true)
        setError('')
        try {
            await action()
            success()
        } catch (failure) {
            const response = failure.response
            const field = Object.values(response?.data?.errors ?? {})[0]?.[0]
            const message = response?.data?.message
            const arabic = (value) => typeof value === 'string' && /[\u0600-\u06ff]/.test(value)
            setError(arabic(field) ? field : arabic(message) ? message : ({
                403: 'العملية غير مسموحة.', 409: 'لا يمكن تنفيذ العملية في الحالة الحالية.',
                422: 'تحقّق من البيانات المدخلة.', 429: 'محاولات كثيرة. حاول لاحقًا.',
            })[response?.status] ?? 'تعذّر إتمام العملية.')
        } finally {
            pending.current = false
            setBusy(false)
        }
    }

    return { busy, error, run }
}

function PinInput() {
    const { t } = useLocale()
    return <label className="grid gap-1 text-sm font-bold">{t('رمز ولي الأمر')}
    <input name="pin" type="password" inputMode="numeric" pattern="[0-9]{6}" maxLength={6} required className={styles.select} />
</label>
}

function FamilyDialog({ dialog, context, onClose, onDone }) {
    const { t } = useLocale()
    const { busy, error, run } = useAction()
    const { child, kind } = dialog
    const path = api + '/children' + (child ? '/' + child.id : '')
    const titles = { add: 'إضافة طفل', edit: 'تعديل الملف', pin: 'رمز ولي الأمر', delete: 'حذف ملف الطفل',
        transition: 'تفعيل دخول مستقل' }

    function submit(event) {
        event.preventDefault()
        const data = new FormData(event.currentTarget)
        const fields = Object.fromEntries(data)
        if (kind === 'add' || kind === 'edit') {
            if (!data.get('photo')?.size) data.delete('photo')
            if (kind === 'edit') data.set('_method', 'PATCH')
            void run(() => axiosClient.post(path, data, config), () => onDone())
        } else if (kind === 'delete') {
            void run(() => axiosClient.delete(path, { ...config, data: fields }), () => onDone())
        } else if (kind === 'pin') {
            void run(() => axiosClient.put(api + '/family-mode/pin', fields, config), () => onDone())
        } else {
            void run(() => axiosClient.post(path + '/transition', fields, config), () => onDone('أُرسل رابط تفعيل الدخول المستقل.'))
        }
    }

    return <ModalDialog title={t(titles[kind])} compact busy={busy} onClose={onClose}>
        <form className="grid gap-3" onSubmit={submit}>
            {(kind === 'add' || kind === 'edit') && <>
                <label className="grid gap-1">{t('الاسم الأول')}<input name="first_name" className={styles.select} required maxLength={100} defaultValue={child?.first_name} /></label>
                <label className="grid gap-1">{t('اسم العائلة')}<input name="last_name" className={styles.select} required maxLength={100} defaultValue={child?.last_name} /></label>
                <label className="grid gap-1">{t('تاريخ الميلاد')}<input name="date_of_birth" className={styles.select} type="date" required
                    readOnly={kind === 'edit'} defaultValue={child?.date_of_birth?.slice(0, 10)} /></label>
                <label className="grid gap-1">{t('الجنس')}<select name="gender" className={styles.select} required defaultValue={child?.gender ?? ''}>
                    <option value="">{t('اختر')}</option><option value="male">{t('ذكر')}</option><option value="female">{t('أنثى')}</option>
                </select></label>
                <label className="grid gap-1">{t('صورة اختيارية')}<input name="photo" type="file" accept="image/jpeg,image/png" /></label>
            </>}
            {kind === 'pin' && <><p className="text-sm text-muted">{context.pin_configured
                ? 'أدخل كلمة مرورك ورمزًا جديدًا للتغيير أو إعادة الضبط.' : 'اختر رمزًا من ستة أرقام.'}</p><PinInput /></>}
            {kind === 'delete' && <p>حذف ملف {child.first_name}؟ تُحفظ السجلات التاريخية.</p>}
            {(kind === 'delete' || kind === 'pin' || kind === 'transition') && <label className="grid gap-1">
                كلمة مرور ولي الأمر<input name={kind === 'transition' ? 'parent_password' : 'password'} type="password"
                    autoComplete="current-password" className={styles.select} required />
            </label>}
            {kind === 'transition' && <>
                <label className="grid gap-1">{t('بريد الطالب')}<input name="email" type="email" className={styles.select} required /></label>
                <label className="flex gap-2"><input type="checkbox" value="1" name="approve_transition" required /> أوافق على تفعيل الدخول المستقل بعد تأكيد البريد.</label>
            </>}
            <div className="flex flex-wrap gap-2">
                <button className={kind === 'delete' ? styles.danger : styles.primary} disabled={busy}>{busy ? 'جارٍ التنفيذ…' : 'تأكيد'}</button>
                <button className={styles.secondary} type="button" disabled={busy} onClick={onClose}>{t('إلغاء')}</button>
            </div>
            <FormFeedback message={error} />
        </form>
    </ModalDialog>
}

export function ParentChildren({ context, refresh, pinOnly = false }) {
    const { t } = useLocale()
    const request = useRequest(getChildren)
    const [dialog, setDialog] = useState(null)
    const [notice, setNotice] = useState('')
    const { busy, error, run } = useAction()

    return <section id="children-progress" className="grid gap-3 border-t border-line pt-3" aria-label="حسابات الأطفال">
        <div className="flex flex-wrap gap-2">
            {!pinOnly && <button className={styles.primary} onClick={() => setDialog({ kind: 'add' })}
                disabled={busy || !request.data || request.data.length >= 4}>{t('إضافة طفل')}</button>}
            {FEATURES.childMode && <button className={styles.secondary} onClick={() => setDialog({ kind: 'pin' })} disabled={busy}>
                {t(context.pin_configured ? 'تغيير أو إعادة ضبط الرمز' : 'ضبط رمز ولي الأمر')}
            </button>}
        </div>
        {!pinOnly && <><p className="text-sm text-muted">{request.data?.length ?? '—'} / 4 ملفات أطفال</p>
        {request.loading && <p role="status">جارٍ تحميل الأطفال…</p>}
        {request.error && <button className={styles.secondary} onClick={request.refetch}>إعادة المحاولة</button>}
        {request.data?.length === 0 && <p className="text-muted">لا توجد ملفات أطفال مُدارة.</p>}
        {notice && <p role="status">{notice}</p>}
        {request.data?.map((child) => <article key={child.id} className="grid gap-2 rounded-control border border-line p-3">
            <div className="flex items-center gap-2">
                {child.has_photo && <img className="size-8 rounded-full object-cover" alt=""
                    src={axiosClient.getUri({ url: api + '/children/' + child.id + '/avatar' })} />}
                <strong>{child.first_name} {child.last_name}</strong>
            </div>
            {child.transition_pending && <p className="text-sm text-muted">الدخول المستقل بانتظار تأكيد البريد.</p>}
            <div className="flex flex-wrap gap-2">
                {FEATURES.childMode && <button className={styles.secondary} disabled={busy || !context.pin_configured || child.status !== 'active'}
                    onClick={() => run(() => axiosClient.post(api + '/family-mode/children/' + child.id, {}, config), () => changeMode(refresh))}>{t('وضع الطفل')}</button>}
                <button className={styles.secondary} disabled={busy} onClick={() => setDialog({ kind: 'edit', child })}>{t('تعديل')}</button>
                <button className={styles.secondary} onClick={() => setDialog({ kind: 'details', child })}>{t('التفاصيل')}</button>
                <button className={styles.secondary} disabled={busy} onClick={() => setDialog({ kind: 'delete', child })}>{t('حذف')}</button>
                {canTransition(child.date_of_birth) && child.status === 'active' &&
                    <button className={styles.secondary} disabled={busy} onClick={() => setDialog({ kind: 'transition', child })}>{t('تفعيل دخول مستقل')}</button>}
            </div>
        </article>)}</>}
        <FormFeedback message={error} />
        {dialog?.kind === 'details' && <ModalDialog title={dialog.child.first_name} onClose={() => setDialog(null)}>
            <dl className={styles.detailsGrid}>
                <div><dt>الاسم</dt><dd>{dialog.child.first_name} {dialog.child.last_name}</dd></div>
                <div><dt>{t('تاريخ الميلاد')}</dt><dd>{dialog.child.date_of_birth}</dd></div>
                <div><dt>الحالة</dt><dd>{dialog.child.status === 'active' ? 'نشط' : 'غير متاح'}</dd></div>
            </dl>
        </ModalDialog>}
        {dialog && dialog.kind !== 'details' && <FamilyDialog dialog={dialog} context={context} onClose={() => setDialog(null)} onDone={(message) => {
            setDialog(null)
            if (message) setNotice(message)
            if (dialog.kind === 'pin') refresh()
            else request.refetch()
        }} />}
    </section>
}

export function ChildMode({ child, refresh, view = 'lessons', mode = 'child' }) {
    const { t, locale } = useLocale()
    const [page, setPage] = useState(1)
    const lessons = useRequest(getLessons, child && view === 'lessons' ? mode + ':' + page : null)
    const { busy, error, run } = useAction()

    function exit(event) {
        event.preventDefault()
        const { pin } = Object.fromEntries(new FormData(event.currentTarget))
        void run(() => axiosClient.post(api + '/family-mode/exit', { pin }, config), () => changeMode(refresh))
    }

    return <div className="grid gap-4">
        {view === 'lessons' && (child ? <section className="grid gap-2" aria-label={t('دروسي')}>
            {lessons.loading && <p role="status">{t('جارٍ تحميل الدروس…')}</p>}
            {lessons.error && <button className={styles.secondary} onClick={lessons.refetch}>{t('إعادة تحميل الدروس')}</button>}
            {lessons.data?.data.length === 0 && <p className="text-muted">{t('لا توجد دروس.')}</p>}
            {lessons.data?.data.map((lesson) => <div key={lesson.id} className="grid gap-1 border-b border-line pb-2">
                <strong>{lesson.title}</strong>
                <p>{lesson.teacher?.first_name} {lesson.teacher?.last_name} · {lesson.duration_minutes} دقيقة</p>
                <p className="text-sm text-muted">{t({ confirmed: 'قادم', awaiting_approval: 'بانتظار اعتماد الإتمام', completed: 'مكتمل' }[lesson.status])}</p>
                <time dateTime={lesson.starts_at}>{new Date(lesson.starts_at).toLocaleString(locale === 'en' ? 'en-GB' : 'ar-JO', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Amman' })}</time>
                {lesson.meeting_url && <a href={lesson.meeting_url} target="_blank" rel="noopener noreferrer" className="font-bold underline">{t('فتح رابط الدرس')}</a>}
            </div>)}
            {lessons.data?.meta.last_page > 1 && <div className="flex gap-2">
                <button type="button" className={styles.secondary} disabled={page <= 1} onClick={() => setPage(page - 1)}>{t('السابق')}</button>
                <button type="button" className={styles.secondary} disabled={page >= lessons.data.meta.last_page} onClick={() => setPage(page + 1)}>{t('التالي')}</button>
            </div>}
        </section> : <p>ملف الطفل غير متاح. ارجع إلى وضع ولي الأمر.</p>)}
        {view === 'exit' && <form onSubmit={exit} className="grid gap-2">
            <PinInput />
            <button className={styles.primary} disabled={busy}>{t('الرجوع إلى وضع ولي الأمر')}</button>
        </form>}
        <FormFeedback message={error} />
    </div>
}
