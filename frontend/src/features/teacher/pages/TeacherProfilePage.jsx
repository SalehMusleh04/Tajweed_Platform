import { useLocale } from '../../../shared/i18n/locale'
import { useEffect, useRef, useState } from 'react'
import { Trash2, UserRound } from 'lucide-react'
import { useLocation, useOutletContext } from 'react-router-dom'

import downloadTeacherDocument from '../../../shared/api/downloadTeacherDocument'
import useRequest from '../../../shared/api/useRequest'
import { announceTeacherReviewChange, teacherReviewChannel } from '../../../shared/api/teacherReviewUpdates'
import FormFeedback from '../../../shared/components/FormFeedback'
import ModalDialog from '../../../shared/components/ModalDialog'
import styles from '../../../shared/styles/AdminDirectory.module.css'
import SectionStatus from '../../dashboard/components/SectionStatus'
import { getTeacherProfile, removeTeacherDraft, saveTeacherProfile, teacherProfilePath } from '../api/teacherProfileApi'
import TeacherProfileDialog from '../components/TeacherProfileDialog'

const statuses = { draft: 'لم يُرسل', pending: 'قيد المراجعة', approved: 'معتمد', rejected: 'مرفوض' }
const kinds = { identity: 'وثيقة الهوية', qualifications: 'مستند المؤهلات', certificates: 'شهادة' }

function DocumentsList({ files, onDownload, onRemove }) {
    const { t } = useLocale()
    return <ul className="grid gap-2">
        {files.map((file) => {
            const label = file.kind === 'identity' ? t(kinds[file.kind]) : `${t(kinds[file.kind])} ${file.index + 1}`
            return <li key={file.draft_id ?? `${file.kind}:${file.index}`} className="flex items-center justify-between gap-2">
                <button type="button" className={styles.rowAction} onClick={() => onDownload(file)}>{t('تنزيل')} {label}</button>
                {onRemove && <button type="button" className={`${styles.iconButton} shrink-0 text-danger`}
                    aria-label={`إزالة ${label}`} onClick={() => onRemove(file)}>
                    <Trash2 size={17} aria-hidden="true" />
                </button>}
            </li>
        })}
    </ul>
}

function ProfileCard({ title, id, children }) {
    return <section id={id} tabIndex={id ? -1 : undefined} aria-label={title}
        className="grid min-w-0 scroll-mt-6 content-start gap-4 rounded-card border border-line bg-surface p-5">
        <h2 className="text-xl font-bold text-forest">{title}</h2>
        {children}
    </section>
}

export default function TeacherProfilePage() {
    const { t } = useLocale()
    const request = useRequest(getTeacherProfile, undefined, { refreshInterval: 5000, channel: teacherReviewChannel })
    const { setTeacherUpdates } = useOutletContext()
    const { hash, key } = useLocation()
    const focusedLocation = useRef(null)
    const [section, setSection] = useState(null)
    const [notice, setNotice] = useState('')
    const [error, setError] = useState('')
    const [submitting, setSubmitting] = useState(false)
    const [pendingRemoval, setPendingRemoval] = useState(null)
    const [removing, setRemoving] = useState(false)
    const data = request.data
    const approved = data?.verification.status === 'approved'

    useEffect(() => {
        if (!data) return
        setTeacherUpdates({
            first_name: data.personal.first_name,
            last_name: data.personal.last_name,
            approval_status: data.verification.status,
            profile_image: data.personal.profile_image,
        })
    }, [data, setTeacherUpdates])

    useEffect(() => {
        if (!data || hash !== '#verification' || focusedLocation.current === key) return
        const verification = document.getElementById('verification')
        if (!verification) return
        focusedLocation.current = key
        verification.focus({ preventScroll: true })
        verification.scrollIntoView({ block: 'start' })
    }, [data, hash, key])

    function edit(section) {
        setNotice('')
        setError('')
        setSection(section)
    }

    async function downloadDraft(file) {
        setError('')
        try {
            await downloadTeacherDocument(`${teacherProfilePath}/drafts`, file)
        } catch {
            setError('تعذّر تنزيل المستند.')
        }
    }

    async function submitVerification() {
        setError('')
        if (!data.verification.draft_documents.length) {
            setError('لم ترفع أي وثيقة.')
            return
        }
        setSubmitting(true)
        try {
            await saveTeacherProfile('documents/submit')
            announceTeacherReviewChange()
            setNotice(approved ? 'أُرسل تحديث المستندات للمراجعة.' : 'أُرسل طلب الاعتماد للمراجعة.')
            request.refetch()
        } catch (failure) {
            setError(failure.response?.data?.errors?.documents?.[0] ?? 'تعذّر إرسال الطلب.')
        } finally {
            setSubmitting(false)
        }
    }

    async function confirmRemoval() {
        if (!pendingRemoval || removing) return
        setError('')
        setRemoving(true)
        try {
            await removeTeacherDraft(pendingRemoval)
            setPendingRemoval(null)
            setNotice('أُزيل المستند المحفوظ.')
            request.refetch()
        } catch {
            setError('تعذّر إزالة المستند.')
        } finally {
            setRemoving(false)
        }
    }

    return <section className={styles.page}>
        <div className={styles.heading}>
            <div className={styles.headingIcon}><UserRound size={25} aria-hidden="true" /></div>
            <h1 className="text-3xl font-extrabold text-forest">{t('الملف الشخصي')}</h1>
        </div>
        {!pendingRemoval && <FormFeedback message={error} />}
        {notice && <p role="status" className={styles.notice}>{notice}</p>}
        <SectionStatus request={request} loadingText={t('جارٍ تحميل الملف…')} errorText={t('تعذّر تحميل الملف.')} />
        {data && <div className="grid items-start gap-5 lg:grid-cols-2">
            <ProfileCard title={t('البيانات الشخصية')}>
                <div className="flex flex-wrap items-center gap-3">
                    <div className="grid size-14 place-items-center rounded-full bg-soft-surface text-forest">
                        {data.personal.profile_image ? <img alt="" src={data.personal.profile_image} className="size-14 rounded-full object-cover" />
                            : <UserRound size={23} aria-hidden="true" />}
                    </div>
                    <button type="button" className={styles.secondary} onClick={() => edit('avatar')}>{t('تغيير الصورة')}</button>
                </div>
                <dl className={styles.detailsGrid}>
                    <div><dt>{t('الاسم')}</dt><dd className="wrap-anywhere">{data.personal.first_name} {data.personal.last_name}</dd></div>
                    <div><dt>{t('البريد الإلكتروني')}</dt><dd className="wrap-anywhere"><bdi>{data.personal.email}</bdi></dd></div>
                    <div><dt>{t('تاريخ الميلاد')}</dt><dd><bdi>{data.personal.date_of_birth ?? '—'}</bdi></dd></div>
                    <div><dt>{t('الجنس')}</dt><dd>{t({ male: 'ذكر', female: 'أنثى' }[data.personal.gender] ?? '—')}</dd></div>
                </dl>
                <button type="button" className={`${styles.secondary} justify-self-start`} onClick={() => edit('personal')}>{t('تعديل الاسم')}</button>
            </ProfileCard>
            <ProfileCard title={t('البيانات المهنية')}>
                <dl className={styles.detailsGrid}>
                    <div><dt>{t('سنوات الخبرة')}</dt><dd>{data.professional.experience_years ?? '—'}</dd></div>
                    <div><dt>{t('درس تجريبي مجاني')}</dt><dd>{t(data.professional.offers_free_trial ? 'متاح' : 'غير متاح')}</dd></div>
                </dl>
                <section className={styles.detailsText}><h3>{t('النبذة')}</h3><p dir="auto">{data.professional.bio ?? '—'}</p></section>
                <section className={styles.detailsText}><h3>{t('المؤهلات')}</h3><p dir="auto">{data.professional.qualifications ?? '—'}</p></section>
                <div className="flex flex-wrap gap-2">
                    <button type="button" className={styles.secondary} onClick={() => edit('professional')}>{t('تعديل البيانات المهنية')}</button>
                    <button type="button" className={styles.secondary} onClick={() => edit('qualifications')}>{t('تحديث المؤهلات')}</button>
                </div>
            </ProfileCard>
            <ProfileCard id="verification" title={t('المستندات والاعتماد')}>
                <p className="text-sm">{t('حالة الاعتماد')} <span className={styles.badge} data-status={data.verification.status}>
                    {t(statuses[data.verification.status])}
                </span></p>
                {data.verification.status === 'pending' && <p className="text-sm text-muted">{t('الطلب بانتظار مراجعة الإدارة.')}</p>}
                {data.verification.rejection_reason && <section className={styles.detailsText}>
                    <h3>{t('سبب الرفض')}</h3><p>{data.verification.rejection_reason}</p>
                    <p className="mt-2 text-muted">{t('ارفع المستندات المطلوبة ثم أرسل طلب اعتماد جديدًا.')}</p>
                </section>}
                {data.verification.draft_documents.length > 0 && <div className="grid gap-2">
                    <h3 className="text-sm font-bold text-forest">{t('مستندات محفوظة')}</h3>
                    <DocumentsList files={data.verification.draft_documents} onDownload={downloadDraft}
                        onRemove={(file) => {
                            setNotice('')
                            setError('')
                            setPendingRemoval(file)
                        }} />
                </div>}
                {!approved && data.verification.draft_documents.length === 0
                    && <p className="text-sm text-muted">{t('لا توجد مستندات محفوظة للإرسال.')}</p>}
                <div className="flex flex-wrap gap-2">
                    <button type="button" className={styles.secondary} disabled={submitting} onClick={() => edit('documents')}>
                        {t(approved ? 'تحديث المستندات' : 'رفع المستندات')}
                    </button>
                    {(!approved || data.verification.draft_documents.length > 0) && (
                        <button type="button" className={styles.primary} disabled={submitting} onClick={submitVerification}>
                            {t(approved ? 'إرسال التحديث للمراجعة' : 'إرسال طلب اعتماد')}
                        </button>
                    )}
                </div>
            </ProfileCard>
            <ProfileCard title={t('أمان الحساب')}>
                <button type="button" className={`${styles.secondary} justify-self-start`} onClick={() => edit('password')}>{t('تغيير كلمة المرور')}</button>
            </ProfileCard>
        </div>}
        {data && section && <TeacherProfileDialog section={section} data={data} onClose={() => setSection(null)}
            onSaved={(message) => {
                if (section === 'qualifications') announceTeacherReviewChange()
                setSection(null)
                setNotice(message)
                request.refetch()
            }} />}
        {pendingRemoval && <ModalDialog compact title={t('إزالة المستند')} busy={removing} onClose={() => {
            setError('')
            setPendingRemoval(null)
        }}>
            <FormFeedback message={error} />
            <p className="text-sm">إزالة {kinds[pendingRemoval.kind]} من المستندات المحفوظة؟</p>
            <div className="flex flex-wrap gap-2">
                <button type="button" className={styles.danger} disabled={removing} onClick={confirmRemoval}>
                    {removing ? 'جارٍ الحذف…' : 'تأكيد الإزالة'}
                </button>
                <button type="button" className={styles.secondary} disabled={removing} onClick={() => {
                    setError('')
                    setPendingRemoval(null)
                }}>{t('إلغاء')}</button>
            </div>
        </ModalDialog>}
    </section>
}
