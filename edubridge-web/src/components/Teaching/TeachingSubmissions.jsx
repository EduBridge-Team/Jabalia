import { useSchoolResource } from '../School/useSchoolResource'
import { KINDS, PREP } from './submissionForm.js'
import '../../styles/teaching-submissions.css'

export function KindSelect({ kind, onChange, disabled }) {
  return <label>نوع الطلب
    <select value={kind} onChange={event => onChange(event.target.value)} disabled={disabled}>
      {KINDS.map(([key, label]) => <option key={key} value={key}>{label}</option>)}
    </select>
  </label>
}

export function SubmissionsList({ path, page, setPage, onApprove, busy }) {
  const { data, loading, error, reload } = useSchoolResource(path)
  const list = data?.submissions
  return <>
    {list && <button type="button" className="btn outline" disabled={busy} onClick={reload}>تحديث الطلبات</button>}
    {loading && <p role="status">جارٍ تحميل الطلبات…</p>}
    {error && <div><p role="alert">{error}</p><button type="button" className="btn outline" onClick={reload}>إعادة المحاولة</button></div>}
    {list && !list.data.length && <p>لا توجد طلبات بهذا الاختيار.</p>}
    {list?.data.map(item => <details className="teaching-record" key={item.id}>
      <summary><b>{item.title}</b><span>{item.approved_at ? 'معتمد' : 'بانتظار الاعتماد'}</span></summary>
      <div className="teaching-record-body">
        <p>{item.school_name} • {item.grade_name} / {item.section_name} • {item.subject_name}</p>
        {onApprove && <p>المعلم: {item.teacher_name}</p>}
        <p>{item.kind === PREP ? <>تاريخ الحصة: <bdi>{item.lesson_on}</bdi> • الحصة {item.period_number}</> : <>الفصل الدراسي: {item.term_name}</>}</p>
        <p className="teaching-record-content" dir="auto">{item.content}</p>
        {onApprove && !item.approved_at && <button type="button" className="btn primary" disabled={busy} onClick={() => onApprove(item.id)} aria-label={`اعتماد: ${item.title}`}>اعتماد هذا الطلب</button>}
      </div>
    </details>)}
    {list && (page > 1 || list.last_page > 1) && <nav className="teaching-pages" aria-label="صفحات الطلبات">
      <button type="button" className="btn outline" disabled={busy || page <= 1} onClick={() => setPage(page - 1)}>السابق</button>
      <span>الصفحة {page}</span>
      <button type="button" className="btn outline" disabled={busy || page >= list.last_page} onClick={() => setPage(page + 1)}>التالي</button>
    </nav>}
  </>
}
