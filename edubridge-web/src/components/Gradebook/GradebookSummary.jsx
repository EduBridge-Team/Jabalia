import { assessments } from './gradebookForm'

export default function GradebookSummary({ records, rowsBy = 'student' }) {
  if (!records.length) return <p className="state">لا توجد علامات مسجلة لهذا الاختيار.</p>
  return <div className="jabalia-marks-grid">
    {records.map(row => <article className="jabalia-mark-card" key={row.id ?? `${row.child_id}:${row.subject_id}`}>
      <h3>{rowsBy === 'student' ? row.subject_name : `${row.child_name} · ${row.subject_name}`}</h3>
      <dl>
        {assessments.map(([id, label, maximum]) => <div key={id}>
          <dt>{label} <bdi>/{maximum}</bdi></dt>
          <dd>{row.marks[id] === null ? 'لم تُدخل' : <bdi>{row.marks[id]}</bdi>}</dd>
        </div>)}
        <div><dt>المجموع <bdi>/100</bdi></dt><dd>{row.total === null ? 'غير مكتمل' : <bdi>{row.total}</bdi>}</dd></div>
      </dl>
    </article>)}
  </div>
}
