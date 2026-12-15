import { useLocale } from '../../../shared/i18n/locale'
import { useRef, useState } from 'react'

import FormFeedback from '../../../shared/components/FormFeedback'
import ModalDialog from '../../../shared/components/ModalDialog'
import styles from '../../../shared/styles/AdminDirectory.module.css'
import { readFormValues } from '../../../shared/utils/formValues'
import { saveTeacherProfile } from '../api/teacherProfileApi'

const titles = {
    personal: 'تعديل الاسم', avatar: 'تغيير الصورة', professional: 'تعديل البيانات المهنية',
    qualifications: 'تحديث المؤهلات', documents: 'رفع المستندات', password: 'تغيير كلمة المرور',
}
const messages = {
    first_name: 'أدخل الاسم الأول.', last_name: 'أدخل اسم العائلة.', bio: 'النبذة طويلة.',
    experience_years: 'تحقّق من عدد سنوات الخبرة.', qualifications: 'تحقّق من نص المؤهلات.',
    avatar: 'اختر صورة JPEG أو PNG حتى 5 ميغابايت.', documents: 'اختر المستندات المطلوبة.',
    kind: 'اختر نوع المستند.', current_password: 'كلمة المرور الحالية غير صحيحة.',
    password: 'تحقّق من كلمة المرور الجديدة وتأكيدها.',
}
const fileTypes = '.pdf,.jpg,.jpeg,.png'

export default function TeacherProfileDialog({ section, data, onClose, onSaved }) {
    const { t } = useLocale()
    const saving = useRef(false)
    const [busy, setBusy] = useState(false)
    const [error, setError] = useState('')
    const [invalid, setInvalid] = useState('')
    const [documentKind, setDocumentKind] = useState('identity')

    const personal = data.personal
    const professional = data.professional
    const fields = (name) => ({ name, disabled: busy, 'aria-invalid': invalid === name || undefined })

    async function submit(event) {
        event.preventDefault()
        if (saving.current) return
        const form = event.currentTarget
        const payload = ['avatar', 'documents'].includes(section) ? new FormData(form) : readFormValues(form)
        if (section === 'professional') payload.offers_free_trial = Object.hasOwn(payload, 'offers_free_trial')
        const route = section === 'qualifications' ? 'professional' : section
        saving.current = true
        setBusy(true)
        setError('')
        setInvalid('')
        try {
            await saveTeacherProfile(route, payload)
            onSaved({
                password: 'تغيّرت كلمة المرور.',
                documents: 'حُفظت المستندات.',
            }[section] ?? 'تم الحفظ.')
        } catch (failure) {
            const response = failure.response
            const field = Object.keys(response?.data?.errors ?? {})[0]
            setInvalid(field?.startsWith('documents.') ? 'documents[]' : field ?? '')
            setError(field?.startsWith('documents.') ? 'اختر PDF أو JPEG أو PNG حتى 5 ميغابايت.'
                : messages[field] ?? (response?.status === 409 ? 'تغيّرت حالة الطلب.' : 'تعذّر الحفظ.'))
        } finally {
            saving.current = false
            setBusy(false)
        }
    }

    return <ModalDialog compact title={t(titles[section])} busy={busy} onClose={onClose}>
        <FormFeedback message={error} />
        <form onSubmit={submit} className="grid gap-4">
            {section === 'personal' && <>
                <label className="grid gap-1 text-sm font-bold">{t('الاسم الأول')}
                    <input {...fields('first_name')} className={styles.select} required maxLength={100} defaultValue={personal.first_name} />
                </label>
                <label className="grid gap-1 text-sm font-bold">{t('اسم العائلة')}
                    <input {...fields('last_name')} className={styles.select} required maxLength={100} defaultValue={personal.last_name} />
                </label>
            </>}
            {section === 'avatar' && <label className="grid gap-2 text-sm font-bold">{t('صورة JPEG أو PNG حتى 5 ميغابايت')}
                <input {...fields('avatar')} type="file" className={styles.select} accept=".jpg,.jpeg,.png" required />
            </label>}
            {section === 'professional' && <>
                <label className="grid gap-1 text-sm font-bold">{t('النبذة')}
                    <textarea {...fields('bio')} className={styles.reason} rows={4} maxLength={10000} defaultValue={professional.bio ?? ''} />
                </label>
                <label className="grid gap-1 text-sm font-bold">{t('سنوات الخبرة')}
                    <input {...fields('experience_years')} className={styles.select} type="number" min={0} max={65535}
                        defaultValue={professional.experience_years ?? ''} />
                </label>
                <label className="flex items-center gap-2 text-sm font-bold">
                    <input {...fields('offers_free_trial')} type="checkbox" defaultChecked={professional.offers_free_trial} />
                    تقديم درس تجريبي مجاني
                </label>
            </>}
            {section === 'qualifications' && <>
                <label className="grid gap-2 text-sm font-bold">{t('المؤهلات')}
                    <textarea {...fields('qualifications')} className={styles.reason} rows={4} required maxLength={5000}
                        defaultValue={professional.qualifications ?? ''} />
                </label>
                <p className="text-sm text-muted">{t('تغيير المؤهلات يعيد طلب الاعتماد للمراجعة.')}</p>
            </>}
            {section === 'documents' && <>
                <label className="grid gap-1 text-sm font-bold">{t('نوع المستند')}
                    <select {...fields('kind')} className={styles.select} value={documentKind}
                        onChange={(event) => setDocumentKind(event.target.value)}>
                        <option value="identity">{t('وثيقة الهوية')}</option>
                        <option value="qualifications">{t('مستندات المؤهلات')}</option>
                        <option value="certificates">{t('الشهادات')}</option>
                    </select>
                </label>
                <label className="grid gap-2 text-sm font-bold">PDF أو JPEG أو PNG حتى 5 ميغابايت لكل ملف
                    <input key={documentKind} {...fields('documents[]')} type="file" className={styles.select}
                        accept={fileTypes} multiple={documentKind !== 'identity'} required />
                </label>
            </>}
            {section === 'password' && [
                ['current_password', 'كلمة المرور الحالية'], ['password', 'كلمة المرور الجديدة'],
                ['password_confirmation', 'تأكيد كلمة المرور الجديدة'],
            ].map(([name, label]) => <label className="grid gap-2 text-sm font-bold" key={name}>{t(label)}
                <input {...fields(name)} className={styles.select} type="password" required
                    autoComplete={name === 'current_password' ? 'current-password' : 'new-password'}
                    minLength={name === 'current_password' ? undefined : 8} />
            </label>)}
            <div className="flex flex-wrap gap-2">
                <button type="submit" className={styles.primary} disabled={busy}>
                    {t(busy ? 'جارٍ الحفظ…' : section === 'documents' ? 'حفظ المستندات' : 'حفظ')}
                </button>
                <button type="button" className={styles.secondary} onClick={onClose} disabled={busy}>{t('إلغاء')}</button>
            </div>
        </form>
    </ModalDialog>
}
