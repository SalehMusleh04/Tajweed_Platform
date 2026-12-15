import { Link } from 'react-router-dom'
import { useState } from 'react'
import { useLocale } from '../../shared/i18n/locale'

const groups = [
    [['استكشف', 'Explore'], [
        ['ابحث عن معلم', 'Find Teachers', '/find-teachers'],
        ['المنهج التعليمي', 'Curriculum', '/curriculum'],
        ['كيف تعمل المنصة؟', 'How It Works', '/how-it-works'],
        ['الاشتراكات', 'Pricing', '/pricing'],
    ]],
    [['المساعدة', 'Support'], [
        ['مركز المساعدة', 'Help Center', '/help-center'],
        ['الأسئلة الشائعة', 'FAQ', '/faq'],
        ['تواصل معنا', 'Contact Us', '/contact'],
    ]],
    [['عن المنصة والسياسات', 'About & policies'], [
        ['من نحن', 'About Us', '/about'],
        ['الشروط والأحكام', 'Terms & Conditions', '/terms'],
        ['سياسة الخصوصية', 'Privacy Policy', '/privacy'],
    ]],
]
const link = 'inline-flex min-h-8 items-center rounded-sm text-sm text-ivory underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2'

export default function WebsiteFooter({ brand, language }) {
    const { locale } = useLocale()
    const [today] = useState(() => new Date())
    const en = locale === 'en'
    return <footer className="bg-forest text-ivory">
        <div className="mx-auto max-w-7xl px-4 sm:px-6">
            <div className="grid grid-cols-2 items-start gap-x-4 gap-y-5 py-6 sm:grid-cols-3 md:grid-cols-[1.3fr_1fr_1fr_1fr] md:gap-6">
                <div className="col-span-full grid justify-items-start gap-2 md:col-span-1">
                    {brand}
                    <p className="max-w-64 text-sm leading-relaxed text-soft-surface">{en
                        ? 'One-to-one online Quran and Tajweed lessons with a structured curriculum.'
                        : 'دروس فردية في القرآن والتجويد عبر الإنترنت، ضمن منهج تعليمي متدرّج.'}</p>
                </div>
                {groups.map(([heading, links]) => <nav key={heading[1]} aria-label={heading[Number(en)]} className="grid gap-1">
                    <h2 className="font-extrabold">{heading[Number(en)]}</h2>
                    <ul>{links.map(([ar, english, to]) => <li key={to}><Link className={link} to={to}>{en ? english : ar}</Link></li>)}</ul>
                </nav>)}
            </div>
            <div className="flex flex-wrap items-center justify-between gap-x-4 border-t border-white/20 py-2 text-sm text-soft-surface">
                <p>© <bdi>{new Intl.DateTimeFormat(locale, { year: 'numeric' }).format(today)}</bdi> {en ? 'Tajweed' : 'تجويد'}</p>
                {language}
            </div>
        </div>
    </footer>
}
