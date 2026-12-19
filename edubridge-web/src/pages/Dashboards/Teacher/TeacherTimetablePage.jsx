import { useEffect, useState } from 'react'
import { CalendarDays, LoaderCircle, RefreshCw } from 'lucide-react'
import { fetchMyTimetable } from '../../../api'
import '../../../styles/jabalia-pages.css'

// ISO weekday numbers used by the API: Sunday = 7, Monday = 1 … Saturday = 6.
const WEEK = [
  { iso: 7, name: 'الأحد' },
  { iso: 1, name: 'الاثنين' },
  { iso: 2, name: 'الثلاثاء' },
  { iso: 3, name: 'الأربعاء' },
  { iso: 4, name: 'الخميس' },
  { iso: 5, name: 'الجمعة' },
  { iso: 6, name: 'السبت' },
]

const time = (value) => (value ? String(value).slice(0, 5) : '')

export function groupByWeekday(entries) {
  return WEEK
    .map((day) => ({
      ...day,
      periods: entries
        .filter((entry) => Number(entry.weekday) === day.iso)
        .sort((a, b) => Number(a.period_number) - Number(b.period_number)),
    }))
    .filter((day) => day.periods.length > 0)
}

function WeeklyLessons({ entries, showTeacher = false, emptyText = 'لا توجد حصص مسندة إليك في الجدول الحالي.' }) {
  const days = groupByWeekday(entries)
  if (!days.length) return <p className="state">{emptyText}</p>
  return (
    <div className="jabalia-week">
      {days.map((day) => (
        <section className="jabalia-day" key={day.iso} aria-label={`حصص يوم ${day.name}`}>
          <h2>{day.name}</h2>
          <ol>
            {day.periods.map((entry) => (
              <li key={entry.id}>
                <span className="jabalia-period-number">الحصة {entry.period_number}</span>
                <strong>{entry.subject_name}</strong>
                {showTeacher && <span>المعلم: {entry.teacher_name || 'لم يحدد'}</span>}
                <span>{entry.grade_name} — {entry.section_name}</span>
                {(entry.starts_at || entry.room) && (
                  <small dir="rtl">
                    {entry.starts_at && <span dir="ltr">{time(entry.starts_at)}–{time(entry.ends_at)}</span>}
                    {entry.room && <span> · قاعة {entry.room}</span>}
                  </small>
                )}
              </li>
            ))}
          </ol>
        </section>
      ))}
    </div>
  )
}

export default function TeacherTimetablePage() {
  const [data, setData] = useState({ timetable: [], substitutions: [], homeroomSections: [] })
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')

  const load = () => {
    setLoading(true)
    setError('')
    fetchMyTimetable()
      .then((result) => setData({
        timetable: result?.timetable || [],
        substitutions: result?.substitutions || [],
        homeroomSections: result?.homeroom_sections || [],
      }))
      .catch((err) => setError(err.message || 'تعذر تحميل الجدول'))
      .finally(() => setLoading(false))
  }

  useEffect(load, [])

  return (
    <div className="role-page role-teacher jabalia-page">
      <main className="container container-wide">
        <header className="jabalia-page-head">
          <div>
            <span className="role-eyebrow"><CalendarDays size={17} aria-hidden="true" /> يومي الدراسي</span>
            <h1>جدولي الأسبوعي</h1>
            <p>الحصص المسندة إليك في الجدول الدراسي الحالي. يعدّل مدير المدرسة الجدول عند الحاجة.</p>
          </div>
          <button className="btn outline" type="button" onClick={load} disabled={loading}>
            <RefreshCw size={16} aria-hidden="true" /> تحديث
          </button>
        </header>

        {loading && <p className="state" role="status"><LoaderCircle className="spin" size={18} aria-hidden="true" /> جارِ تحميل الجدول…</p>}
        {error && <p className="state error" role="alert">{error}</p>}

        {!loading && !error && <WeeklyLessons entries={data.timetable} />}

        {!loading && !error && data.homeroomSections.map((section) => (
          <section className="institution-panel" key={section.section_id} aria-labelledby={`homeroom-${section.section_id}`}>
            <h2 id={`homeroom-${section.section_id}`}>جدول شعبة الإشراف: {section.grade_name} / {section.section_name}</h2>
            <p>{section.school_name}</p>
            <WeeklyLessons entries={section.timetable || []} showTeacher emptyText="لا توجد حصص محفوظة لهذه الشعبة في الجدول الحالي." />
          </section>
        ))}

        {!loading && !error && data.substitutions.length > 0 && (
          <section className="institution-panel jabalia-substitutions" aria-label="حصص الإشغال القادمة">
            <h2>حصص الإشغال القادمة</h2>
            <ul>
              {data.substitutions.map((item) => (
                <li key={item.id}>
                  <strong dir="ltr">{item.class_date}</strong>
                  <span>الحصة {item.period_number} — {item.subject_name}</span>
                  <span>{item.grade_name} — {item.section_name}</span>
                </li>
              ))}
            </ul>
          </section>
        )}
      </main>
    </div>
  )
}
