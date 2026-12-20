import { useEffect, useState } from 'react'
import { useInstitution } from '../../institutionContext'
import { useSchoolResource } from '../../components/School/useSchoolResource'
import TeacherMarksEditor from '../../components/Gradebook/TeacherMarksEditor'
import GradebookSummary from '../../components/Gradebook/GradebookSummary'
import { courseKey, courseLabel, reviewLabel } from '../../components/Gradebook/gradebookForm'
import '../../styles/institution-operations.css'
import '../../styles/jabalia-gradebook.css'

const BASE = '/institutions/jabalia'

function Status({ resource }) {
  if (resource.loading) return <p role="status" className="state">جارِ تحميل العلامات…</p>
  if (!resource.error) return null
  return <div><p className="state error" role="alert">تعذّر تحميل العلامات.</p><button type="button" className="btn outline" onClick={resource.reload}>إعادة المحاولة</button></div>
}

function TeacherCourse({ path, onDirty }) {
  const roster = useSchoolResource(path)
  return <>
    <Status resource={roster} />
    {roster.data && <><button className="btn outline" type="button" onClick={() => {
      if (!window.confirm('إعادة تحميل العلامات؟ لن تُحفظ التغييرات غير المحفوظة.')) return
      onDirty(false); roster.reload()
    }}>إعادة تحميل العلامات</button>
    <TeacherMarksEditor initial={roster.data} endpoint={path} onDirty={onDirty} /></>}
  </>
}

function TeacherEntry() {
  const optionResource = useSchoolResource(`${BASE}/my-gradebook/options`)
  const [selected, setSelected] = useState('')
  const [dirty, setDirty] = useState(false)
  const options = optionResource.data?.options || []
  const course = options.find(row => courseKey(row) === selected) || (!selected && options.length === 1 ? options[0] : null)
  const key = course ? courseKey(course) : ''
  return <section className="institution-panel">
    <Status resource={optionResource} />
    {optionResource.data && !options.length && <p>لا توجد تكليفات مؤهّلة مرتبطة بفصل دراسي.</p>}
    {options.length === 1 && course && <p><strong>{courseLabel(course)}</strong></p>}
    {options.length > 1 && <label className="jabalia-marks-filters">الصف والمادة والفصل الدراسي
      <select aria-label="الصف والمادة والفصل الدراسي" value={selected} onChange={event => {
        if (dirty && !window.confirm('هناك تغييرات غير محفوظة. هل تريد الانتقال؟')) return
        setDirty(false); setSelected(event.target.value)
      }}><option value="">اختر من تكليفاتك</option>
        {options.map(row => <option key={courseKey(row)} value={courseKey(row)}>{courseLabel(row)}</option>)}
      </select>
    </label>}
    {course && <TeacherCourse key={key} path={`${BASE}/my-gradebook/${key}`} onDirty={setDirty} />}
  </section>
}

function SelectedReport({ basePath, course }) {
  const [child, setChild] = useState('')
  const [page, setPage] = useState(1)
  const [studentOptions, setStudentOptions] = useState([])
  const query = new URLSearchParams({ section_id: course.section_id, term_id: course.academic_term_id, page })
  if (child) query.set('child_id', child)
  const report = useSchoolResource(`${basePath}?${query}`)
  useEffect(() => {
    if (report.data) setStudentOptions(report.data.students)
    else if (report.error) setStudentOptions([])
  }, [report.data, report.error])
  const students = report.data?.students || studentOptions
  return <>
    <Status resource={report} />
    {Boolean(students.length) && <label className="jabalia-marks-filters">الطالب
      <select aria-label="الطالب" value={child} disabled={report.loading} onChange={event => { setChild(event.target.value); setPage(1) }}>
        <option value="">جميع الطلاب</option>
        {students.map(row => <option key={row.child_id} value={row.child_id}>{reviewLabel(students, row)}</option>)}
      </select>
    </label>}
    {report.data && <>
      <GradebookSummary records={report.data.records} rowsBy={child ? 'student' : 'class'} />
      {report.data.last_page > 1 && <nav className="role-hero-actions" aria-label="صفحات العلامات">
        <button className="btn outline" type="button" disabled={page <= 1} onClick={() => setPage(value => value - 1)}>السابق</button>
        <span>{page} / {report.data.last_page}</span>
        <button className="btn outline" type="button" disabled={page >= report.data.last_page} onClick={() => setPage(value => value + 1)}>التالي</button>
      </nav>}
    </>}
  </>
}

const reviewKey = row => `${row.section_id}/${row.academic_term_id}`
function Review({ mode }) {
  const basePath = `${BASE}/${mode === 'homeroom' ? 'homeroom/marks-reports' : 'marks-reports'}`
  const resource = useSchoolResource(basePath)
  const [choice, setChoice] = useState('')
  const options = resource.data?.options || []
  const course = options.find(row => reviewKey(row) === choice) || (!choice && options.length === 1 ? options[0] : null)
  const label = row => [row.grade_name, row.section_name, row.term_name, row.year_name, row.school_name].join(' · ')
  return <section className="institution-panel">
    <Status resource={resource} />
    <p>عرض داخلي للقراءة فقط، وليس كشف درجات رسميًا.</p>
    {resource.data && !options.length && <p>لا توجد فصول دراسية متاحة في الصفوف المسموح لك بالاطلاع عليها.</p>}
    {options.length === 1 && course && <p><strong>{label(course)}</strong></p>}
    {options.length > 1 && <label className="jabalia-marks-filters">الصف والفصل الدراسي
      <select aria-label="الصف والفصل الدراسي" value={choice} onChange={event => setChoice(event.target.value)}>
        <option value="">اختر الصف والفصل</option>
        {options.map(row => <option key={reviewKey(row)} value={reviewKey(row)}>{label(row)}</option>)}
      </select>
    </label>}
    {course && <SelectedReport key={reviewKey(course)} basePath={basePath} course={course} />}
  </section>
}

const titles = { teacher: 'إدخال العلامات', homeroom: 'علامات طلاب فصلي', director: 'تقارير العلامات' }
export default function JabaliaGradebookPage({ mode }) {
  const { slug, loading } = useInstitution()
  return <div className={`role-page role-${mode === 'director' ? 'institution' : 'teacher'} jabalia-gradebook institution-operations-page`} dir="rtl">
    <main className="container container-wide role-dashboard">
      <header className="jabalia-page-head"><h1>{titles[mode]}</h1></header>
      {loading ? <p role="status">جارِ تحديد المدرسة…</p> : slug !== 'jabalia' ? <p>هذه الصفحة متاحة من نطاق جباليا فقط.</p>
        : mode === 'teacher' ? <TeacherEntry /> : <Review mode={mode} />}
    </main>
  </div>
}
