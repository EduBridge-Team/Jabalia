import { useCallback, useEffect, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import {
  ArrowLeft,
  BarChart3,
  Building2,
  CalendarClock,
  CalendarDays,
  ClipboardCheck,
  ClipboardPenLine,
  GraduationCap,
  Layers3,
  RefreshCw,
  Search,
  UserCog,
} from 'lucide-react'
import { getUser, fetchInstitutionManagementReport } from '../../api'
import { useInstitution } from '../../institutionContext'
import { hebronToday } from '../../utils/jabaliaDate.js'
import '../../styles/jabalia-pages.css'

// Director home (docs/adr/0001). Every number comes from the management
// report endpoint; nothing here is estimated or sample data.

const SHORTCUTS = [
  { Icon: ClipboardPenLine, title: 'مراجعة التحضير والخطط', text: 'قراءة طلبات المعلمين واعتمادها', to: '/institution/teaching-submissions' },
  { Icon: ClipboardCheck, title: 'الحضور والغياب', text: 'تسجيل حضور الطلاب اليومي', to: '/institution/attendance' },
  { Icon: UserCog, title: 'إدارة المعلمين', text: 'الحسابات والتكليفات والوثائق', to: '/institution/teachers' },
  { Icon: GraduationCap, title: 'إدارة الطلاب', text: 'ملفات الطلاب وتوزيعهم على الشعب', to: '/institution/students' },
  { Icon: CalendarDays, title: 'الجدول المدرسي', text: 'الحصص الأسبوعية للشعب والمعلمين', to: '/institution/timetable' },
  { Icon: CalendarClock, title: 'غياب المعلمين والبدائل', text: 'تغطية حصص المعلمين الغائبين', to: '/institution/substitutions' },
  { Icon: Layers3, title: 'الصفوف والشعب والمواد', text: 'الهيكل الأكاديمي للمدرسة', to: '/institution/academic' },
  { Icon: BarChart3, title: 'التقارير والإحصائيات', text: 'مؤشرات الحضور والتسجيل', to: '/institution/reports' },
  { Icon: Search, title: 'البحث عن طالب', text: 'البحث برقم الهوية', to: '/search' },
]

/** Follow-up items derived only from real counts. */
export function directorAlerts(summary, today, isSchoolDay) {
  if (!summary) return []
  const alerts = []
  const sections = (summary.schools || []).reduce((total, school) => total + Number(school.current_sections ?? school.sections ?? 0), 0)
  const timetable = (summary.schools || []).reduce((total, school) => total + Number(school.timetable_entries || 0), 0)
  if (Number(summary.active_teachers || 0) === 0) alerts.push({ key: 'teachers', text: 'لا توجد حسابات معلمين مفعّلة بعد.', to: '/institution/teachers', action: 'إدارة المعلمين' })
  if (sections === 0) alerts.push({ key: 'sections', text: 'لم تُسجّل شعب دراسية بعد.', to: '/institution/academic', action: 'إضافة الصفوف والشعب' })
  if (sections > 0 && timetable === 0) alerts.push({ key: 'timetable', text: 'الجدول المدرسي فارغ.', to: '/institution/timetable', action: 'فتح الجدول' })
  if (isSchoolDay && sections > 0 && today) {
    const missing = Math.max(0, sections - Number(today.sections_with_attendance || 0))
    if (missing > 0) alerts.push({ key: 'attendance', text: `لم يُسجَّل حضور اليوم لـ ${missing} من ${sections} شعبة حتى الآن.`, to: '/institution/attendance', action: 'تسجيل الحضور' })
  }
  const absent = Number(today?.absent || 0)
  if (absent > 0) alerts.push({ key: 'absent', text: `${absent} حالة غياب طلاب مسجّلة اليوم.`, to: '/institution/attendance', action: 'عرض التفاصيل' })
  return alerts
}

function todayTotals(report) {
  if (!report) return null
  const schools = report.schools || []
  return {
    sections_with_attendance: schools.reduce((total, school) => total + Number(school.sections_with_attendance ?? 0), 0),
    absent: schools.reduce((total, school) => total + Number(school.attendance?.absent || 0), 0),
    present: schools.reduce((total, school) => total + Number(school.attendance?.present || 0), 0),
  }
}

export default function InstitutionDashboard() {
  const navigate = useNavigate()
  const user = getUser()
  const { slug, loading: institutionLoading } = useInstitution()
  const [summary, setSummary] = useState(null)
  const [today, setToday] = useState(null)
  const [loading, setLoading] = useState(false)
  const [error, setError] = useState('')
  const { date, weekday } = hebronToday()
  const isSchoolDay = !['Fri', 'Sat'].includes(weekday)

  const load = useCallback(() => {
    if (!slug) return undefined
    let active = true
    setLoading(true)
    setError('')
    Promise.all([
      fetchInstitutionManagementReport(slug),
      fetchInstitutionManagementReport(slug, { from: date, to: date }),
    ])
      .then(([all, todayReport]) => {
        if (!active) return
        setSummary(all?.summary ? { ...all.summary, schools: all.schools || [] } : null)
        setToday(todayTotals(todayReport))
      })
      .catch((err) => { if (active) setError(err.message || 'تعذر تحميل مؤشرات المدرسة') })
      .finally(() => { if (active) setLoading(false) })
    return () => { active = false }
  }, [slug, date])

  useEffect(load, [load])

  const alerts = directorAlerts(summary, today, isSchoolDay)
  const sections = (summary?.schools || []).reduce((total, school) => total + Number(school.current_sections ?? school.sections ?? 0), 0)
  const stats = summary ? [
    { label: 'معلمون مفعّلون', value: summary.active_teachers },
    { label: 'ملفات الطلاب', value: summary.student_files },
    { label: 'تسجيلات نشطة في الشعب', value: summary.active_enrollments },
    { label: 'الشعب الدراسية', value: sections },
    { label: 'حضور اليوم (حاضر)', value: today?.present ?? 0 },
    { label: 'غياب اليوم', value: today?.absent ?? 0 },
  ] : []

  return (
    <div className="role-page role-institution jabalia-page">
      <main className="container container-wide role-dashboard">
        <header className="jabalia-page-head">
          <div>
            <span className="role-eyebrow"><Building2 size={17} aria-hidden="true" /> لوحة مدير المدرسة</span>
            <h1>أهلاً، {user?.name || 'مدير المدرسة'}</h1>
            <p>ملخص اليوم الدراسي والمهام التي تحتاج متابعة.</p>
          </div>
          <button className="btn outline" type="button" onClick={load} disabled={loading || institutionLoading}>
            <RefreshCw size={16} aria-hidden="true" /> تحديث
          </button>
        </header>

        <section className="institution-panel" aria-labelledby="summary-heading">
          <h2 id="summary-heading">ملخص المدرسة</h2>
          {loading && <p role="status">جارِ تحميل الإحصائيات…</p>}
          {error && <p className="state error" role="alert">{error}</p>}
          {!loading && !error && summary && (
            <div className="jabalia-stats">
              {stats.map((stat) => (
                <div className="jabalia-stat" key={stat.label}>
                  <b>{stat.value ?? '—'}</b>
                  <small>{stat.label}</small>
                </div>
              ))}
            </div>
          )}
          {!loading && !error && !summary && <p>لا توجد مؤشرات متاحة حالياً.</p>}
        </section>

        {!loading && !error && summary && (
          <section className="institution-panel" aria-labelledby="alerts-heading">
            <h2 id="alerts-heading">تحتاج متابعة</h2>
            <ul className="jabalia-alerts">
              {alerts.length === 0 && <li className="is-ok">لا توجد مهام معلّقة حالياً.</li>}
              {alerts.map((alert) => (
                <li key={alert.key}>
                  <span>{alert.text}</span>
                  <button className="btn outline" type="button" onClick={() => navigate(alert.to)}>{alert.action}</button>
                </li>
              ))}
            </ul>
          </section>
        )}

        <section className="institution-panel" aria-labelledby="shortcuts-heading">
          <h2 id="shortcuts-heading">اختصارات</h2>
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
      </main>
    </div>
  )
}
