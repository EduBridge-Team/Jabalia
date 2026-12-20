import { weeklyGridRows } from './institutionWeeklyGrid.js'

export default function InstitutionWeeklyGrid({ entries, days, sectionId, periodCount, periods = [] }) {
  if (!sectionId) return <p>اختر صفًا أو شعبة من الفلتر لعرض جدولها الأسبوعي.</p>
  const sectionEntries = entries.filter(entry => String(entry.section_id) === String(sectionId))
  const rows = weeklyGridRows(sectionEntries, days, periodCount)
  if (!rows.length) return <p>لا توجد فترات دوام محددة لهذا الجدول.</p>
  return <div className="institution-timetable-scroll" role="region" aria-label="تمرير الجدول الأسبوعي" tabIndex={0}>
    <table className="institution-weekly-grid" aria-label="الجدول الأسبوعي للشعبة المحددة">
      <thead><tr><th scope="col">الحصة</th>{days.map(day => <th scope="col" key={day.value}>{day.name}</th>)}</tr></thead>
      <tbody>{rows.map(row => <tr key={row.period}>
        <th scope="row">الحصة {row.period}{periods[row.period - 1] ? <small> ({periods[row.period - 1].starts_at}–{periods[row.period - 1].ends_at})</small> : null}</th>
        {row.cells.map(cell => <td key={cell.weekday}>
          {!cell.lessons.length ? <span className="institution-weekly-empty">غير مجدولة</span> : cell.lessons.map(entry =>
            <div className="institution-weekly-lesson" key={entry.id}>
              <strong>{entry.subject_name}</strong>{' '}
              <small>{entry.teacher_name || 'دون معلم'}</small>
              {entry.intentional_teacher_overlap && <span className="institution-overlap-badge">تداخل مؤكد</span>}
              {entry.room ? <small>، الغرفة: {entry.room}</small> : null}
              {entry.starts_at && entry.ends_at && (
                periods[row.period - 1]?.starts_at !== String(entry.starts_at).slice(0, 5)
                || periods[row.period - 1]?.ends_at !== String(entry.ends_at).slice(0, 5)
              ) ? <small dir="ltr">{String(entry.starts_at).slice(0, 5)}–{String(entry.ends_at).slice(0, 5)}</small> : null}
            </div>)}
        </td>)}
      </tr>)}</tbody>
    </table>
    <p>الخانات غير المجدولة لا تعني وجود نصاب معتمد لها، ولن تُنشأ أي حصص تلقائيًا.</p>
  </div>
}
