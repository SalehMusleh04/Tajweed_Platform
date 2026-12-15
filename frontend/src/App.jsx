import { useEffect, useState } from 'react'
import AppRoutes from './app/routes/AppRoutes'
import { LocaleContext } from './shared/i18n/locale'

function App() {
    const [locale, setLocale] = useState(() => localStorage.getItem('tajweed-language') === 'en' ? 'en' : 'ar')

    useEffect(() => {
        document.documentElement.lang = locale
        document.documentElement.dir = locale === 'en' ? 'ltr' : 'rtl'
        localStorage.setItem('tajweed-language', locale)
    }, [locale])

    return <LocaleContext.Provider value={{ locale, setLocale }}><AppRoutes /></LocaleContext.Provider>
}

export default App
