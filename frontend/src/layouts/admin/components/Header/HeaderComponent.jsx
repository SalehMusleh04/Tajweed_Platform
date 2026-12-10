import { Link, useLocation } from 'react-router-dom'

import {
    Menu,
    PanelRightClose,
    PanelRightOpen,
    ChevronLeft,
    ChevronDown,
    Search,
    Bell,
    UserRound,
    LogOut,
} from 'lucide-react'

import { navigationGroups as adminNavigation } from '../Sidebar/sidebarNav'
import styles from './Header.module.css'

function HeaderComponent({
    collapsed = false,
    onToggle,
    onOpenMobile,
    onLogout,
    admin,
    account = admin,
    navigationGroups = adminNavigation,
    basePath = '/admin',
    dashboardTitle = 'لوحة الإدارة',
    accountTitle = 'حساب الإدارة',
    roleTitle = 'مدير النظام',
    showSearch = true,
    profilePath,
}) {
    const { pathname } = useLocation()

    const navigationItems = navigationGroups.flatMap(
        (group) => group.items
    )

    const currentPage = navigationItems.find((item) => {
        const path = item.path
            ? `${basePath}/${item.path}`
            : basePath

        return pathname === path ||
            (item.path && pathname.startsWith(`${path}/`))
    })

    const pageTitle = currentPage?.label || dashboardTitle

    return (
        <header className={styles.header}>

            <div className={styles.startSection}>

                <button
                    type="button"
                    className={`${styles.iconButton} hidden lg:flex`}
                    onClick={onToggle}
                    aria-label={
                        collapsed ? 'توسيع القائمة' : 'طي القائمة'
                    }
                    aria-expanded={!collapsed}
                >
                    {collapsed ? (
                        <PanelRightOpen size={21} />
                    ) : (
                        <PanelRightClose size={21} />
                    )}
                </button>

                <button
                    type="button"
                    className={`${styles.iconButton} flex lg:hidden`}
                    onClick={onOpenMobile}
                    aria-label="فتح القائمة"
                    aria-haspopup="dialog"
                >
                    <Menu size={22} />
                </button>

                <nav
                    className={styles.breadcrumb}
                    aria-label="مسار الصفحة"
                >
                    <Link
                        to={basePath}
                        className={styles.homeLink}
                    >
                        الرئيسية
                    </Link>

                    <ChevronLeft
                        size={15}
                        className={styles.breadcrumbSeparator}
                    />

                    <span
                        className={styles.currentPage}
                        aria-current="page"
                    >
                        {pageTitle}
                    </span>
                </nav>

            </div>

            {showSearch && <div className={styles.searchContainer}>

                <Search size={18} strokeWidth={1.8} />

                <input
                    type="search"
                    placeholder="ابحث في المنصة..."
                    aria-label="البحث في المنصة"
                    title="البحث غير متاح حاليًا"
                    disabled
                />

            </div>}

            <div className={styles.endSection}>

                <button
                    type="button"
                    className={`${styles.iconButton} ${styles.notificationButton}`}
                    aria-label="الإشعارات"
                    title="الإشعارات غير متاحة حاليًا"
                    disabled
                >
                    <Bell size={21} strokeWidth={1.8} />
                </button>

                <div className={styles.separator} />

                <details className={styles.profile}>

                    <summary
                        className={styles.profileTrigger}
                        aria-label="قائمة الحساب"
                    >

                        <div className={styles.avatar}>
                            {account?.profile_image ? (
                                <img
                                    src={account.profile_image}
                                    alt=""
                                />
                            ) : (
                                <UserRound size={22} />
                            )}
                        </div>

                        <div className={styles.profileInfo}>

                            <span className={styles.adminName}>
                                {account
                                    ? `${account.first_name} ${account.last_name}`
                                    : accountTitle}
                            </span>

                            <span className={styles.adminRole}>
                                {roleTitle}
                            </span>

                        </div>

                        <ChevronDown
                            size={16}
                            className={styles.profileArrow}
                        />

                    </summary>

                    <div className={styles.dropdown}>

                        <div className={styles.dropdownHeader}>
                            <span>{accountTitle}</span>
                            <small>
                                {account?.email || roleTitle}
                            </small>
                        </div>

                        {profilePath && (
                            <Link to={profilePath} className={styles.logoutButton}
                                onClick={(event) => { event.currentTarget.closest('details').open = false }}>
                                <UserRound size={18} />
                                <span>الملف الشخصي</span>
                            </Link>
                        )}

                        <button
                            type="button"
                            className={styles.logoutButton}
                            disabled={!onLogout}
                            onClick={(event) => {
                                event.currentTarget
                                    .closest('details').open = false

                                onLogout?.()
                            }}
                        >
                            <LogOut size={18} />
                            <span>تسجيل الخروج</span>
                        </button>

                    </div>

                </details>

            </div>

        </header>
    )
}

export default HeaderComponent
