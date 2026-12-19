// لوحة المعلّم في جباليا — حصص اليوم، حضور الشعبة، الطلاب، واختصارات العمل اليومي.
import { useCallback, useEffect, useMemo, useState } from 'react'
import { Navigate, useNavigate } from 'react-router-dom'
import {
  ArrowLeft,
  BarChart3,
  CalendarDays,
  ClipboardPenLine,
  MessageCircle,
  RefreshCw,
  Search,
  Stethoscope,
  Users,
} from 'lucide-react'
import { getUser, fetchChildren, fetchMyTimetable } from '../../../api'
import TeacherChildrenSection from './TeacherChildrenSection'
import JabaliaHomeroomAttendancePanel from '../../../components/Teacher/JabaliaHomeroomAttendancePanel'
import { hebronToday } from '../../../utils/jabaliaDate.js'
import '../../../styles/jabalia-pages.css'

const ISO_BY_SHORT_DAY = { Mon: 1, Tue: 2, Wed: 3, Thu: 4, Fri: 5, Sat: 6, Sun: 7 }

const SHORTCUTS = [
  { Icon: ClipboardPenLine, title: 'التحضير والخطط التدريسية', text: 'إرسال الطلبات ومتابعة اعتمادها', to: '/teacher/teaching-submissions' },
  { Icon: CalendarDays, title: 'جدولي الأسبوعي', text: 'حصصك في الأسبوع الحالي', to: '/teacher/timetable' },
  { Icon: Users, title: 'طلابي', text: 'ملفات الطلاب الذين تتابعهم', to: '/children' },
  { Icon: BarChart3, title: 'التقارير الأسبوعية', text: 'متابعة تقدّم الطلاب', to: '/weekly-reports' },
  { Icon: Stethoscope, title: 'دراسات الحالة', text: 'النقاشات المهنية حول الطلاب', to: '/case-discussions' },
  { Icon: Search, title: 'البحث عن طالب', text: 'البحث برقم الهوية', to: '/search' },
  { Icon: MessageCircle, title: 'المحادثات', text: 'التواصل مع مدير المدرسة', to: '/conversations' },
]

export default function TeacherDashboard() {
  const me = getUser()
  const navigate = useNavigate()
  const [children, setChildren] = useState([])
  const [timetable, setTimetable] = useState([])
  const [substitutions, setSubstitutions] = useState([])
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState(null)
  const { date, weekday } = hebronToday()
  const todayIso = ISO_BY_SHORT_DAY[weekday]

  const load = useCallback(async () => {
    setLoading(true)
    setError(null)
    const [childrenResult, timetableResult] = await Promise.allSettled([fetchChildren(), fetchMyTimetable()])
    if (childrenResult.status === 'fulfilled') setChildren(childrenResult.value?.children || [])
    if (timetableResult.status === 'fulfilled') {
      setTimetable(timetableResult.value?.timetable || [])
      setSubstitutions(timetableResult.value?.substitutions || [])
    }
    const failed = [childrenResult, timetableResult].filter((result) => result.status === 'rejected')
    if (failed.length) setError(failed[0].reason?.message || 'تعذر تحميل بعض البيانات')
    setLoading(false)
  }, [])

  useEffect(() => {
    if (me?.role === 'teacher') load()
  }, [load, me?.role])

  const todayPeriods = useMemo(
    () => timetable.filter((entry) => Number(entry.weekday) === todayIso)
      .sort((a, b) => Number(a.period_number) - Number(b.period_number)),
    [timetable, todayIso],
  )
  const todaySubstitutions = substitutions.filter((item) => item.class_date === date)

  if (!me || me.role !== 'teacher') {
    return <Navigate to="/" replace />
  }

  return (
    <div className="role-page role-teacher jabalia-page">
      <main className="container container-wide role-dashboard">
        <header className="jabalia-page-head">
          <div>
            <span className="role-eyebrow">لوحة المعلّم</span>
            <h1>مرحباً {me.name}</h1>
            <p>حصص اليوم وحضور شعبتك وطلابك في مكان واحد.</p>
          </div>
          <button className="btn outline" type="button" onClick={load} disabled={loading}>
            <RefreshCw size={16} aria-hidden="true" /> تحديث
          </button>
        </header>

        <section className="institution-panel" aria-labelledby="teacher-summary">
          <h2 id="teacher-summary">ملخص اليوم</h2>
          {error && <p className="state error" role="alert">{error}</p>}
          <div className="jabalia-stats">
            <div className="jabalia-stat"><b>{loading ? '…' : todayPeriods.length}</b><small>حصص اليوم</small></div>
            <div className="jabalia-stat"><b>{loading ? '…' : todaySubstitutions.length}</b><small>حصص إشغال اليوم</small></div>
            <div className="jabalia-stat"><b>{loading ? '…' : timetable.length}</b><small>حصص الأسبوع</small></div>
            <div className="jabalia-stat"><b>{loading ? '…' : children.length}</b><small>طلاب متابَعون</small></div>
          </div>
        </section>

        <section className="institution-panel" aria-labelledby="today-periods">
          <h2 id="today-periods">حصصي اليوم</h2>
          {!loading && todayPeriods.length === 0 && todaySubstitutions.length === 0 && (
            <p className="state">لا توجد حصص مسندة إليك اليوم.</p>
          )}
          {(todayPeriods.length > 0 || todaySubstitutions.length > 0) && (
            <ul className="jabalia-alerts">
              {todayPeriods.map((entry) => (
                <li key={`p-${entry.id}`} className="is-ok">
                  <span>الحصة {entry.period_number}: <b>{entry.subject_name}</b> — {entry.grade_name} / {entry.section_name}</span>
                </li>
              ))}
              {todaySubstitutions.map((item) => (
                <li key={`s-${item.id}`}>
                  <span>إشغال — الحصة {item.period_number}: <b>{item.subject_name}</b> — {item.grade_name} / {item.section_name}</span>
                </li>
              ))}
            </ul>
          )}
        </section>

        <JabaliaHomeroomAttendancePanel />

        <section className="institution-panel" aria-labelledby="teacher-shortcuts">
          <h2 id="teacher-shortcuts">اختصارات</h2>
          <div className="jabalia-shortcuts">
            {SHORTCUTS.map(({ Icon, title, text, to }) => (
              <button key={to} type="button" onClick={() => navigate(to)}>
                <span><Icon size={20} aria-hidden="true" /></span>
                <span><b>{title}</b><small>{text}</small></span>
                <ArrowLeft size={18} aria-hidden="true" />
              </button>
            ))}
          </div>
        </section>

        {!loading && (
          <TeacherChildrenSection
            children={children}
            onOpenChild={(child) => navigate(`/children/${child.id}`, { state: { childName: child.name } })}
          />
        )}
      </main>
    </div>
  )
}
