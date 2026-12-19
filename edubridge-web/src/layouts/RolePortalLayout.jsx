import { useCallback, useEffect, useRef, useState } from 'react'
import { useLocation, useNavigate } from 'react-router-dom'
import { Bell, ChevronDown, ChevronLeft, Menu, Moon, Search, Sun, X } from 'lucide-react'
import {
  fetchConversations,
  fetchUnreadNotificationsCount,
  getUser,
} from '../api'
import { ROLE_NAMES } from '../roles'
import { dashboardFor } from '../roleRoutes'
import { useTheme } from '../theme'
import { useUserSettings } from '../userSettings'
import { useMobileNavigation } from '../components/useMobileNavigation'
import BrandLogo from '../components/BrandLogo/BrandLogo'
import { jabaliaActiveKey, jabaliaNavGroups, readOpenGroups, writeOpenGroups } from './jabaliaNavigation.jsx'
import { portalSearchFor } from './portalSearch.js'

// Must match the drawer breakpoint in styles/role-portal/jabalia-navigation.css.
export const PORTAL_DRAWER_QUERY = '(max-width: 1100px)'

function NavLinkButton({ item, active, badge, onNavigate }) {
  const { Icon } = item
  return (
    <button
      type="button"
      className={active ? 'active' : ''}
      onClick={() => onNavigate(item.to)}
      aria-current={active ? 'page' : undefined}
    >
      <Icon size={20} aria-hidden="true" /><span>{item.label}</span>
      {badge > 0 && <em aria-label={`${badge} جديد`}>{Math.min(badge, 99)}</em>}
    </button>
  )
}

export default function RolePortalLayout({ children }) {
  const navigate = useNavigate()
  const location = useLocation()
  const user = getUser()
  const role = user?.role || ''
  const roleName = ROLE_NAMES[role] || role
  const homePath = dashboardFor(user)
  const { dark, toggleTheme } = useTheme()
  const { settings, updateSettings } = useUserSettings()
  const profileImage = user?.avatar_url || user?.avatar || user?.photo_url || user?.profile_photo_url || ''
  const profileInitial = String(user?.name || roleName || '؟').trim().charAt(0) || '؟'

  const [drawerOpen, setDrawerOpen] = useState(false)
  const drawerRef = useRef(null)
  const menuTriggerRef = useRef(null)
  const mobile = useMobileNavigation({
    open: drawerOpen, setOpen: setDrawerOpen, panelRef: drawerRef, triggerRef: menuTriggerRef,
    query: PORTAL_DRAWER_QUERY, focusOnOpen: true,
  })
  const [unread, setUnread] = useState(0)
  const [conversationCount, setConversationCount] = useState(0)

  const navGroups = jabaliaNavGroups(role)
  const current = jabaliaActiveKey(location.pathname, role)
  const [openGroups, setOpenGroups] = useState(() => readOpenGroups(role))

  // The group holding the current page is always expanded.
  useEffect(() => {
    if (!current.group) return
    setOpenGroups((keys) => (keys.includes(current.group) ? keys : [...keys, current.group]))
  }, [current.group])

  useEffect(() => { writeOpenGroups(role, openGroups) }, [role, openGroups])

  const toggleGroup = (key) => {
    setOpenGroups((keys) => (keys.includes(key) ? keys.filter((k) => k !== key) : [...keys, key]))
  }

  useEffect(() => {
    Promise.all([
      settings.notifications_enabled
        ? fetchUnreadNotificationsCount().catch(() => ({ count: 0 }))
        : Promise.resolve({ count: 0 }),
      fetchConversations().catch(() => ({ conversations: [] })),
    ]).then(([notificationData, conversationData]) => {
      setUnread(Number(notificationData?.count || 0))
      setConversationCount((conversationData?.conversations || []).length)
    })
  }, [location.pathname, role, settings.notifications_enabled])

  useEffect(() => {
    if (!settings.notifications_enabled) return undefined

    let active = true
    const refreshUnread = () => {
      if (document.visibilityState === 'hidden') return
      fetchUnreadNotificationsCount()
        .then((data) => {
          if (active) setUnread(Number(data?.count || 0))
        })
        .catch(() => {})
    }

    const timer = window.setInterval(refreshUnread, 10000)
    const onVisibility = () => {
      if (document.visibilityState === 'visible') refreshUnread()
    }
    document.addEventListener('visibilitychange', onVisibility)

    return () => {
      active = false
      window.clearInterval(timer)
      document.removeEventListener('visibilitychange', onVisibility)
    }
  }, [settings.notifications_enabled])

  useEffect(() => {
    setDrawerOpen(false)
  }, [location.pathname])

  useEffect(() => {
    const root = document.documentElement
    const body = document.body
    root.classList.toggle('role-portal-drawer-open', drawerOpen)
    body.classList.toggle('role-portal-drawer-open', drawerOpen)

    return () => {
      root.classList.remove('role-portal-drawer-open')
      body.classList.remove('role-portal-drawer-open')
    }
  }, [drawerOpen])

  useEffect(() => {
    const root = document.documentElement
    const body = document.body
    const roleClass = `role-portal-${role}`

    root.classList.add('role-portal-active', roleClass)
    body.classList.add('role-portal-active', roleClass)

    return () => {
      root.classList.remove('role-portal-active', roleClass)
      body.classList.remove('role-portal-active', roleClass)
    }
  }, [role])

  const goTo = useCallback((to) => {
    setDrawerOpen(false)
    navigate(to)
  }, [navigate])

  const search = portalSearchFor(role)
  const submitSearch = (event) => {
    event.preventDefault()
    navigate(search.path, { state: { focusSearch: true } })
  }

  const badgeFor = (item) => {
    if (item.badge === 'conversations') return conversationCount
    if (item.badge === 'notifications') return unread
    return 0
  }

  return (
    <div className={`pp-shell pp-role-${role}`} dir="rtl">
      {drawerOpen && (
        <button
          className="pp-drawer-backdrop"
          aria-label="إغلاق القائمة"
          onClick={() => setDrawerOpen(false)}
        />
      )}

      <aside
        id="portal-navigation"
        ref={drawerRef}
        inert={mobile && !drawerOpen}
        className={`pp-sidebar jabalia-sidebar ${drawerOpen ? 'is-open' : ''}`}
        aria-label={`قائمة ${roleName}`}
      >
        <div className="pp-sidebar-head">
          <button className="pp-brand" onClick={() => goTo(homePath)} aria-label="الصفحة الرئيسية">
            <BrandLogo className="pp-brand-logo" />
          </button>

          <button className="pp-drawer-close" onClick={() => setDrawerOpen(false)} aria-label="إغلاق القائمة">
            <X size={20} />
          </button>
        </div>

        <nav className="pp-nav jabalia-nav" aria-label="التنقل الرئيسي">
          {navGroups.map((group) => {
            if (!group.title) {
              return (
                <div className="jabalia-nav-single" key={group.key}>
                  {group.items.map((item) => (
                    <NavLinkButton key={item.key} item={item} active={current.key === item.key} badge={badgeFor(item)} onNavigate={goTo} />
                  ))}
                </div>
              )
            }
            const expanded = openGroups.includes(group.key)
            const panelId = `jabalia-nav-${group.key}`
            const GroupIcon = group.Icon
            const groupBadge = group.items.reduce((total, item) => total + badgeFor(item), 0)
            return (
              <section
                className={`jabalia-nav-group${current.group === group.key ? ' has-active' : ''}`}
                key={group.key}
              >
                <button
                  type="button"
                  className="jabalia-nav-group-toggle"
                  aria-expanded={expanded}
                  aria-controls={panelId}
                  onClick={() => toggleGroup(group.key)}
                >
                  <GroupIcon size={19} aria-hidden="true" />
                  <span>{group.title}</span>
                  {!expanded && groupBadge > 0 && <em aria-label={`${groupBadge} جديد`}>{Math.min(groupBadge, 99)}</em>}
                  <ChevronLeft size={17} aria-hidden="true" className={`jabalia-nav-chevron${expanded ? ' is-expanded' : ''}`} />
                </button>
                <div className="jabalia-nav-group-items" id={panelId} hidden={!expanded}>
                  {group.items.map((item) => (
                    <NavLinkButton key={item.key} item={item} active={current.key === item.key} badge={badgeFor(item)} onNavigate={goTo} />
                  ))}
                </div>
              </section>
            )
          })}
        </nav>
      </aside>

      <section className="pp-body">
        <header className="pp-toolbar">
          <button ref={menuTriggerRef} aria-controls="portal-navigation" aria-expanded={drawerOpen} className="pp-menu-button" onClick={() => setDrawerOpen(true)} aria-label="فتح القائمة">
            <Menu size={21} />
          </button>

          <button
            className="pp-mobile-brand"
            type="button"
            onClick={() => navigate(homePath)}
            aria-label="العودة إلى الصفحة الرئيسية"
          >
            <BrandLogo className="pp-mobile-brand-logo" />
          </button>

          <button
            type="button"
            className="pp-mobile-profile"
            onClick={() => navigate('/profile')}
            aria-label="فتح الملف الشخصي"
            title="الملف الشخصي"
          >
            <span className="pp-profile-avatar">
              {profileImage ? <img src={profileImage} alt="" /> : profileInitial}
            </span>
          </button>

          <form className="pp-global-search" onSubmit={submitSearch}>
            <Search size={19} />
            <button type="submit">{search.placeholder}</button>
          </form>

          <button
            className="pp-theme-toggle"
            onClick={() => {
              const next = dark ? 'light' : 'dark'
              toggleTheme()
              updateSettings({ theme_mode: next }).catch(() => {})
            }}
            title={dark ? 'الوضع الفاتح' : 'الوضع الليلي'}
            aria-label={dark ? 'تفعيل الوضع الفاتح' : 'تفعيل الوضع الليلي'}
          >
            {dark ? <Sun size={19} /> : <Moon size={19} />}
          </button>

          <button className="pp-notification" onClick={() => navigate('/notifications')} aria-label="الإشعارات">
            <Bell size={20} />
            {unread > 0 && <span>{Math.min(unread, 99)}</span>}
          </button>

          <button className="pp-profile" onClick={() => navigate('/profile')} aria-label="الملف الشخصي">
            <span className="pp-profile-avatar">
              {profileImage ? <img src={profileImage} alt="" /> : profileInitial}
            </span>
            <span className="pp-profile-copy">
              <strong>أهلاً {user?.name || roleName}</strong>
              <small>{roleName}</small>
            </span>
            <ChevronDown size={16} />
          </button>
        </header>

        <main className="pp-content">{children}</main>
      </section>

    </div>
  )
}
