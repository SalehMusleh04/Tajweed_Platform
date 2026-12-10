import { NavLink } from 'react-router-dom'
import { BookOpen, LogOut, X } from 'lucide-react'

import { navigationGroups } from './sidebarNav'
import styles from './Sidebar.module.css'

function Sidebar({
    collapsed = false,
    logoSrc,
    onNavigate,
    onClose,
    onLogout,
}) {
    return (
        <aside
            className={`${styles.sidebar} ${
                collapsed ? styles.collapsed : ''
            }`}
        >
            <div className={styles.brand}>

                {onClose && (
                    <button
                        type="button"
                        className={styles.closeButton}
                        onClick={onClose}
                        aria-label="إغلاق القائمة"
                    >
                        <X size={22} />
                    </button>
                )}

                <div className={styles.logo}>
                    {logoSrc ? (
                        <img src={logoSrc} alt="منصة تجويد" />
                    ) : (
                        <BookOpen
                            size={36}
                            strokeWidth={1.5}
                            aria-label="مكان شعار منصة تجويد"
                        />
                    )}
                </div>

                {!collapsed && (
                    <p className={styles.brandSubtitle}>
                        لوحة الإدارة
                    </p>
                )}

            </div>

            <nav
                className={styles.navigation}
                aria-label="القائمة الرئيسية"
            >
                {navigationGroups.map((group) => (
                    <div
                        key={group.title}
                        className={styles.group}
                    >
                        {!collapsed && (
                            <h2 className={styles.groupTitle}>
                                {group.title}
                            </h2>
                        )}

                        <div className={styles.groupItems}>
                            {group.items.map((item) => {
                                const Icon = item.icon

                                const link = item.path
                                    ? `/admin/${item.path}`
                                    : '/admin'

                                return (
                                    <NavLink
                                        key={item.path}
                                        to={link}
                                        end={!item.path}
                                        onClick={onNavigate}
                                        title={
                                            collapsed
                                                ? item.label
                                                : undefined
                                        }
                                        aria-label={item.label}
                                        className={({ isActive }) =>
                                            `${styles.navLink} ${
                                                isActive
                                                    ? styles.active
                                                    : ''
                                            }`
                                        }
                                    >
                                        <Icon
                                            size={21}
                                            strokeWidth={1.8}
                                            className={styles.navIcon}
                                            aria-hidden="true"
                                        />

                                        {!collapsed && (
                                            <span>{item.label}</span>
                                        )}
                                    </NavLink>
                                )
                            })}
                        </div>
                    </div>
                ))}
            </nav>

            <div className={styles.footer}>
                <button
                    type="button"
                    className={styles.logoutButton}
                    onClick={onLogout}
                    disabled={!onLogout}
                    aria-label="تسجيل الخروج"
                    title={
                        onLogout
                            ? 'تسجيل الخروج'
                            : 'يتاح بعد ربط المصادقة'
                    }
                >
                    <LogOut size={21} strokeWidth={1.8} />

                    {!collapsed && (
                        <span>تسجيل الخروج</span>
                    )}
                </button>
            </div>
        </aside>
    )
}

export default Sidebar