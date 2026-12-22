import {
  Archive,
  BarChart3,
  Bell,
  BookMarked,
  CalendarClock,
  CalendarDays,
  ClipboardCheck,
  FileText,
  GraduationCap,
  HeartPulse,
  Home,
  Layers3,
  MessageCircle,
  MessagesSquare,
  Search,
  Stethoscope,
  UserCog,
  Settings,
  UserRound,
  Users,
} from 'lucide-react'
import { healthNotesEnabled } from '../components/Institution/jabaliaHealthNotes'

// Jabalia portal navigation (docs/adr/0001). Only the school director
// (role "institution") and teachers sign in. Each entry maps to a route the
// API already authorizes for that role; hiding a link is never the control.
//
// Group shape: { key, title, Icon, items: [{ key, label, Icon, to, badge? }] }
// A group with a single item and no title (home) renders as a plain link.

const DIRECTOR_NAV = [
  { key: 'home', items: [{ key: 'home', label: 'الرئيسية', Icon: Home, to: '/institution' }] },
  {
    key: 'people',
    title: 'المعلمون والطلاب',
    Icon: Users,
    items: [
      { key: 'teachers', label: 'إدارة المعلمين', Icon: UserCog, to: '/institution/teachers' },
      { key: 'students', label: 'إدارة الطلاب', Icon: GraduationCap, to: '/institution/students' },
      { key: 'search', label: 'البحث عن طالب', Icon: Search, to: '/search' },
    ],
  },
  {
    key: 'academic',
    title: 'الشؤون الأكاديمية',
    Icon: BookMarked,
    items: [
      { key: 'academic', label: 'الصفوف والشعب والمواد', Icon: Layers3, to: '/institution/academic' },
      { key: 'archive', label: 'أرشيف المدرسة', Icon: Archive, to: '/institution/archive' },
      { key: 'marks', label: 'تقارير العلامات', Icon: FileText, to: '/institution/marks' },
      { key: 'exams', label: 'جدول الاختبارات', Icon: CalendarDays, to: '/institution/exams' },
      { key: 'timetable', label: 'الجدول المدرسي', Icon: CalendarDays, to: '/institution/timetable' },
      { key: 'substitutions', label: 'غياب المعلمين والبدائل', Icon: CalendarClock, to: '/institution/substitutions' },
    ],
  },
  {
    key: 'daily',
    title: 'الحضور والتقارير',
    Icon: ClipboardCheck,
    items: [
      { key: 'attendance', label: 'الحضور والغياب', Icon: ClipboardCheck, to: '/institution/attendance' },
      { key: 'director-behavior', label: 'التقارير السلوكية', Icon: FileText, to: '/institution/behavior-reports' },
      // Shown only in builds with VITE_JABALIA_HEALTH_NOTES_ENABLED=true; the API flag is the real gate.
      ...(healthNotesEnabled(import.meta.env) ? [{ key: 'health-notes', label: 'الملاحظات الصحية', Icon: HeartPulse, to: '/institution/health-notes' }] : []),
      { key: 'reports', label: 'التقارير والإحصائيات', Icon: BarChart3, to: '/institution/reports' },
    ],
  },
  {
    key: 'communication',
    title: 'التواصل والحساب',
    Icon: MessagesSquare,
    items: [
      { key: 'conversations', label: 'المحادثات', Icon: MessageCircle, to: '/conversations', badge: 'conversations' },
      { key: 'notifications', label: 'الإشعارات', Icon: Bell, to: '/notifications', badge: 'notifications' },
      { key: 'profile', label: 'الملف الشخصي', Icon: UserRound, to: '/profile' },
      { key: 'school-settings', label: 'إعدادات المدرسة', Icon: Settings, to: '/institution/settings' },
    ],
  },
]

const TEACHER_NAV = [
  { key: 'home', items: [{ key: 'home', label: 'الرئيسية', Icon: Home, to: '/teacher' }] },
  {
    key: 'day',
    title: 'يومي الدراسي',
    Icon: CalendarDays,
    items: [
      { key: 'my-timetable', label: 'جدولي الأسبوعي', Icon: CalendarDays, to: '/teacher/timetable' },
    ],
  },
  {
    key: 'students',
    title: 'الطلاب',
    Icon: GraduationCap,
    items: [
      { key: 'children', label: 'طلابي', Icon: Users, to: '/children' },
      { key: 'search', label: 'البحث عن طالب', Icon: Search, to: '/search' },
    ],
  },
  {
    key: 'followup',
    title: 'المتابعة',
    Icon: FileText,
    items: [
      { key: 'teacher-behavior', label: 'تقرير سلوكي', Icon: FileText, to: '/teacher/behavior-reports' },
      { key: 'teacher-marks', label: 'إدخال العلامات', Icon: FileText, to: '/teacher/gradebook' },
      { key: 'homeroom-marks', label: 'علامات طلاب فصلي', Icon: Layers3, to: '/teacher/homeroom-marks' },
      { key: 'weekly-reports', label: 'التقارير الأسبوعية', Icon: BarChart3, to: '/weekly-reports' },
      { key: 'case-discussions', label: 'دراسات الحالة', Icon: Stethoscope, to: '/case-discussions' },
    ],
  },
  {
    key: 'communication',
    title: 'التواصل والحساب',
    Icon: MessagesSquare,
    items: [
      { key: 'conversations', label: 'المحادثات', Icon: MessageCircle, to: '/conversations', badge: 'conversations' },
      { key: 'notifications', label: 'الإشعارات', Icon: Bell, to: '/notifications', badge: 'notifications' },
      { key: 'profile', label: 'الملف الشخصي', Icon: UserRound, to: '/profile' },
    ],
  },
]

export function jabaliaNavGroups(role) {
  if (role === 'institution') return DIRECTOR_NAV
  if (role === 'teacher') return TEACHER_NAV
  return []
}

/** Paths each role may open inside the portal shell. */
export function jabaliaNavPaths(role) {
  return jabaliaNavGroups(role).flatMap((group) => group.items.map((item) => item.to))
}

/** The nav item key that represents the current page (deepest match wins). */
export function jabaliaActiveKey(pathname, role) {
  let best = null
  for (const group of jabaliaNavGroups(role)) {
    for (const item of group.items) {
      const exact = pathname === item.to
      const nested = item.to !== '/institution' && item.to !== '/teacher' && pathname.startsWith(`${item.to}/`)
      if ((exact || nested) && (!best || item.to.length > best.to.length)) best = { ...item, group: group.key }
    }
  }
  // A student's own pages live under /children/:id.
  if (!best && pathname.startsWith('/children') && role === 'teacher') return { key: 'children', group: 'students' }
  return best ? { key: best.key, group: best.group } : { key: '', group: '' }
}

const STORAGE_PREFIX = 'jabalia-nav-open:'

export function readOpenGroups(role) {
  try {
    const value = JSON.parse(window.localStorage.getItem(STORAGE_PREFIX + role) || '[]')
    return Array.isArray(value) ? value.filter((key) => typeof key === 'string') : []
  } catch {
    return []
  }
}

export function writeOpenGroups(role, keys) {
  try {
    window.localStorage.setItem(STORAGE_PREFIX + role, JSON.stringify(keys))
  } catch {
    // Private browsing or a full quota: the menu still works, just unsaved.
  }
}
