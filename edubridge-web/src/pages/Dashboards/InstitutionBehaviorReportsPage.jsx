import { useEffect, useState } from 'react'
import { useInstitution } from '../../institutionContext'
import { BehaviorClassChoice, BehaviorStatus, studentOptionLabel, useBehaviorRequest } from '../../components/Behavior/BehaviorRequests'
import '../../styles/jabalia-behavior.css'

const EMPTY = { section: '', student: '', page: 1 }

function Review({ resource, filters, setFilters }) {
  const records = resource.data?.reports
  return <>
    <BehaviorStatus resource={resource} loadingLabel="جارٍ تحميل التقارير السلوكية…" />
    {records && !records.data.length && <p>لا توجد تقارير تطابق البحث.</p>}
    {records?.data?.map(report => <article className="behavior-record" key={report.id}>
      <h3>{report.student_name}</h3>
      <p className="behavior-record-meta">
        {report.grade_name} / {report.section_name} ({report.year_name}) · {report.teacher_name} · <time className="behavior-date" dir="ltr" dateTime={report.observed_on}>{report.observed_on}</time>
      </p>
      <p className="behavior-observation">{report.observation}</p>
    </article>)}
    {records && records.last_page > 1 && <nav className="behavior-pages" aria-label="صفحات التقارير">
      <button type="button" className="btn outline" disabled={records.current_page <= 1}
        onClick={() => setFilters({ ...filters, page: records.current_page - 1 })}>السابق</button>
      <span>صفحة {records.current_page} من {records.last_page}</span>
      <button type="button" className="btn outline" disabled={records.current_page >= records.last_page}
        onClick={() => setFilters({ ...filters, page: records.current_page + 1 })}>التالي</button>
    </nav>}
  </>
}

function Reports({ path }) {
  const [draft, setDraft] = useState(EMPTY)
  const [filters, setFilters] = useState(EMPTY)
  const params = new URLSearchParams({ page: filters.page })
  if (filters.section) params.set('section_id', filters.section)
  if (filters.student) params.set('student_id', filters.student)
  const resource = useBehaviorRequest(`${path}?${params}`)
  const [options, setOptions] = useState(null)
  useEffect(() => {
    if (resource.data) setOptions({ classes: resource.data.sections, students: resource.data.students })
  }, [resource.data])
  const classes = options?.classes || []
  const matchingStudents = (options?.students || []).filter(student => !draft.section || String(student.section_id) === draft.section)
  const students = Array.from(new Map(matchingStudents.map(student => [student.student_id, student])).values())

  return <section className="institution-panel" aria-label="تقارير السلوك">
    {Boolean(classes.length) && <form className="behavior-filter" onSubmit={event => {
      event.preventDefault(); setFilters({ section: draft.section, student: draft.student, page: 1 })
    }}>
      {classes.length === 1 ? <p className="behavior-selected">الصف: {classes[0].grade_name}</p>
        : <BehaviorClassChoice rows={classes} name="الصف" value={draft.section} placeholder="جميع الصفوف"
          onChange={section => setDraft({ ...draft, section, student: '' })} />}
      <label>الطالب<select aria-label="الطالب" value={draft.student} onChange={event => setDraft({ ...draft, student: event.target.value })}>
        <option value="">جميع الطلاب</option>
        {students.map(student => <option value={student.student_id} key={student.student_id}>{studentOptionLabel(student, students, 'student_name', 'student_id')}</option>)}
      </select></label>
      <div className="behavior-filter-actions">
        <button type="submit" className="btn" disabled={resource.loading}>بحث</button>
        <button type="button" className="btn outline" disabled={resource.loading} onClick={() => { setDraft(EMPTY); setFilters(EMPTY) }}>مسح الفلاتر</button>
      </div>
    </form>}
    <Review resource={resource} filters={filters} setFilters={setFilters} />
  </section>
}

export default function InstitutionBehaviorReportsPage() {
  const { slug, loading, error } = useInstitution()
  return <div className="role-page role-institution behavior-page" dir="rtl">
    <div className="container container-wide role-dashboard">
      <header><h1>التقارير السلوكية</h1><p>تقارير داخلية للمدير، قابلة للبحث بالصف أو باسم الطالب.</p></header>
      {loading ? <p role="status">جارٍ تحديد المدرسة…</p> : !error && slug === 'jabalia'
        ? <Reports path="/institutions/jabalia/behavior-reports" /> : <p>هذه الصفحة لمدير مدرسة جباليا.</p>}
    </div>
  </div>
}
