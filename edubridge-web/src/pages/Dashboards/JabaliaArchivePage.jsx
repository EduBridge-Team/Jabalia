import { useState } from 'react'
import { useInstitution } from '../../institutionContext'
import { useSchoolResource } from '../../components/School/useSchoolResource'
import { assessments } from '../../components/Gradebook/gradebookForm'
import '../../styles/institution-operations.css'
import '../../styles/jabalia-archive.css'

const path = '/institutions/jabalia/archive'
const views = {
  students: 'سجل الطلاب', marks: 'العلامات', attendance: 'الحضور', timetable: 'الجداول', staff: 'المعلمون السابقون',
}
const statuses = {
  active: 'مسجل في تلك السنة', transferred: 'منقول / مُرفّع', withdrawn: 'منسحب', graduated: 'متخرج', promoted: 'مُرفّع',
  present: 'حاضر', absent: 'غائب', late: 'متأخر', excused: 'غياب بعذر',
}
const weekdays = ['', 'الاثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت', 'الأحد']
const dash = 'غير محدد'
const classLabel = row => [row.grade_name, row.section_name].filter(Boolean).join(' / ')
const displayDate = value => value ? <bdi>{value}</bdi> : dash

function Record({ row, view }) {
  const lines = view === 'marks' ? [
    ['المادة', row.subject_name], ['الفصل الدراسي', row.term_name],
    ...assessments.map(([key, label, max]) => [`${label} / ${max}`, row.marks[key] == null ? 'لم تُدخل' : <bdi key={key}>{row.marks[key]}</bdi>]),
    ['المجموع', row.total == null ? 'غير مكتمل' : <bdi key="total">{row.total}/100</bdi>],
  ] : view === 'attendance' ? [
    ['التاريخ', displayDate(row.date)], ['الحالة', statuses[row.status] || dash],
  ] : view === 'timetable' ? [
    ['المعلم', row.teacher_name || dash], ['الفصل الدراسي', row.term_name || 'جدول سنوي دون فصل محدد'],
    ['اليوم والحصة', `${weekdays[row.weekday] || dash}، الحصة ${row.period_number}`],
    ['الوقت', row.starts_at && row.ends_at ? <bdi key="time">{row.starts_at.slice(0, 5)}–{row.ends_at.slice(0, 5)}</bdi> : dash],
    ...(row.room ? [['الغرفة', row.room]] : []),
  ] : [
    ['السنة الدراسية', row.year_name || dash],
    ...(view === 'staff' ? [['المادة', row.subject_name || dash]] : [['حالة التسجيل', statuses[row.status] || dash]]),
    ['من', displayDate(row.starts_on)], ['إلى', displayDate(row.ends_on)],
  ]
  return <article className="jabalia-archive-card">
    <h3>{row.name}</h3>
    <p>{classLabel(row)}</p>
    <dl>{lines.map(([label, value]) => <div key={label}><dt>{label}</dt><dd>{value}</dd></div>)}</dl>
  </article>
}

function Result({ view, year, term }) {
  const [page, setPage] = useState(1)
  const query = new URLSearchParams({ page: String(page) })
  if (year) query.set('year_id', year)
  if (term) query.set('term_id', term)
  const data = useSchoolResource(`${path}/${view}?${query}`)
  if (data.loading) return <p role="status">جارِ تحميل السجلات المحفوظة…</p>
  if (data.error) return <p role="alert">تعذّر تحميل السجلات المحفوظة. <button className="btn outline" onClick={data.reload}>إعادة المحاولة</button></p>
  const result = data.data
  if (!result) return null
  return <section aria-label={`نتائج ${views[view]}`}>
    {result.records.length ? <div className="jabalia-archive-grid">{result.records.map(row => <Record key={row.id} row={row} view={view} />)}</div>
      : <p className="jabalia-archive-empty">لا توجد سجلات محفوظة لهذا الاختيار.</p>}
    {(page > 1 || result.last_page > 1) && <nav aria-label="صفحات الأرشيف" className="jabalia-archive-pagination">
      <button className="btn outline" disabled={page <= 1} type="button" onClick={() => setPage(old => old - 1)}>السابق</button>
      <span><bdi>{page} / {result.last_page}</bdi></span>
      <button className="btn outline" disabled={page >= result.last_page} type="button" onClick={() => setPage(old => old + 1)}>التالي</button>
    </nav>}
  </section>
}

function Filters({ archive }) {
  const [view, setView] = useState('students')
  const [yearChoice, setYearChoice] = useState('')
  const [term, setTerm] = useState('')
  const byTerm = ['marks', 'attendance', 'timetable'].includes(view)
  const years = archive.years.filter(y => !byTerm || y.closed || archive.terms.some(t => String(t.academic_year_id) === String(y.id)))
  const defaultYear = (view === 'students' && years.find(y => y.closed)) || years[0]
  const year = years.some(y => String(y.id) === yearChoice) ? yearChoice : view === 'staff' ? '' : String(defaultYear?.id || '')
  const terms = byTerm ? archive.terms.filter(t => String(t.academic_year_id) === year) : []
  return <>
    <div className="jabalia-archive-filters">
      <label>نوع السجل<select aria-label="نوع السجل" value={view} onChange={e => { setView(e.target.value); setTerm('') }}>
        {Object.entries(views).map(([id, label]) => <option key={id} value={id}>{label}</option>)}
      </select></label>
      <label>السنة الدراسية<select aria-label="السنة الدراسية" value={year} onChange={e => { setYearChoice(e.target.value); setTerm('') }}>
        {view === 'staff' && <option value="">جميع السنوات</option>}
        {!years.length && view !== 'staff' && <option value="">لا توجد سنوات متاحة</option>}
        {years.map(row => <option key={row.id} value={row.id}>{row.name}{row.closed ? ' (مغلقة)' : ''}</option>)}
      </select></label>
      {terms.length > 0 && <label>الفصل الدراسي<select aria-label="الفصل الدراسي" value={term} onChange={e => setTerm(e.target.value)}>
        <option value="">كل السجلات المحفوظة</option>
        {terms.map(row => <option key={row.id} value={row.id}>{row.name}</option>)}
      </select></label>}
    </div>
    {view === 'staff' || year ? <Result key={`${view}:${year}:${term}`} view={view} year={year} term={term} />
      : <p className="jabalia-archive-empty">لا توجد فترات محفوظة لهذا النوع من السجل بعد.</p>}
  </>
}

function Archive() {
  const archive = useSchoolResource(path)
  if (archive.loading) return <p role="status">جارِ فتح الأرشيف…</p>
  if (archive.error) return <p role="alert">تعذّر فتح الأرشيف. هذه الصفحة متاحة لمدير المدرسة المعيّن فقط.</p>
  if (!archive.data) return null
  return <><p><strong>{archive.data.school_name}</strong></p><Filters archive={archive.data} /></>
}

export default function JabaliaArchivePage() {
  const { slug, loading } = useInstitution()
  return <div className="role-page role-institution institution-operations-page jabalia-archive" dir="rtl">
    <main className="container container-wide role-dashboard">
      <header className="jabalia-page-head"><h1>أرشيف المدرسة</h1></header>
      <section className="institution-panel" aria-label="السجلات المحفوظة">
        <p>عرض للقراءة فقط. تبقى السجلات في مصدرها ولا يمكن حذفها من الأرشيف.</p>
        {loading ? <p role="status">جارِ تحديد المدرسة…</p> : slug === 'jabalia' ? <Archive /> : <p>الأرشيف متاح في نطاق جباليا فقط.</p>}
      </section>
    </main>
  </div>
}
