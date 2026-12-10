import { useEffect, useRef, useState } from 'react'
import { Outlet, useOutletContext } from 'react-router-dom'

import Sidebar from './components/Sidebar/SidebarComponent'
import HeaderComponent from './components/Header/HeaderComponent'

function AdminLayout({ sidebarProps, headerProps } = {}) {
    const session = useOutletContext()
    const { admin, signOut, logoutError, loggingOut } = session
    const [collapsed, setCollapsed] = useState(false)

    const mobileDialog = useRef(null)

    const openMobileSidebar = () => {
        mobileDialog.current?.showModal()
    }

    const closeMobileSidebar = () => {
        mobileDialog.current?.close()
    }

    const handleLogout = loggingOut ? undefined : () => {
        closeMobileSidebar()
        void signOut()
    }

    useEffect(() => {
        const media = window.matchMedia('(min-width: 64rem)')

        const handleResize = (event) => {
            if (event.matches) {
                mobileDialog.current?.close()
            }
        }

        media.addEventListener('change', handleResize)

        return () => {
            media.removeEventListener('change', handleResize)
        }
    }, [])

    return (
        <div className="flex min-h-dvh bg-ivory">

            <div className="sticky top-0 hidden shrink-0 self-start lg:block">

                <Sidebar
                    {...sidebarProps}
                    collapsed={collapsed}
                    onLogout={handleLogout}
                />

            </div>

            <dialog
                ref={mobileDialog}
                aria-label="قائمة التنقل"
                className="fixed inset-y-0 start-0 end-auto m-0 h-dvh max-h-none w-[248px] max-w-[85vw] border-0 bg-transparent p-0 backdrop:bg-black/40"
                onClick={(event) => {
                    if (event.target === event.currentTarget) {
                        closeMobileSidebar()
                    }
                }}
            >

                <Sidebar
                    {...sidebarProps}
                    onClose={closeMobileSidebar}
                    onNavigate={closeMobileSidebar}
                    onLogout={handleLogout}
                />

            </dialog>

            <div className="min-w-0 flex-1">

                <HeaderComponent
                    {...headerProps}
                    collapsed={collapsed}
                    admin={admin}
                    onToggle={() => setCollapsed((prev) => !prev)}
                    onOpenMobile={openMobileSidebar}
                    onLogout={handleLogout}
                />

                <main className="p-4 md:p-6">
                    {logoutError && <p role="alert" className="mb-4">تعذّر تسجيل الخروج. حاول مرة أخرى.</p>}
                    <Outlet context={session} />
                </main>

            </div>

        </div>
    )
}

export default AdminLayout
