import { useRef, useState } from 'react'
import { request } from '../../../api/core'
import { useInstitution } from '../../../institutionContext'
import { BehaviorClassChoice, BehaviorStatus, studentOptionLabel, useBehaviorRequest } from '../../../components/Behavior/BehaviorRequests'
import '../../../styles/jabalia-behavior.css'

function ObservationForm({ path, sectionId, today }) {
  const roster = useBehaviorRequest(`${path}/sections/${sectionId}/students`)
  const [childId, setChildId] = useState('')
  const [date, setDate] = useState(today)
  const [observation, setObservation] = useState('')
  const [busy, setBusy] = useState(false)
  const [status, setStatus] = useState(null)
  const inFlight = useRef(false)

  async function submit(event) {
    event.preventDefault()
    if (inFlight.current || !roster.data?.students?.some(student => String(student.id) === childId)) return
    inFlight.current = true
    setBusy(true); setStatus(null)
    try {
      await request(path, { method: 'POST', body: JSON.stringify({
        section_id: Number(sectionId), child_id: Number(childId), observed_on: date, observation: observation.trim(),
      }) })
      setChildId(''); setDate(today); setObservation('')
      setStatus({ ok: true, text: 'تم إرسال التقرير إلى مدير المدرسة.' })
    } catch {
      setStatus({ ok: false, text: 'تعذّر تأكيد حفظ التقرير. تحقق من أنك ما زلت مكلّفًا بالصف وأن الطالب مسجّل فيه.' })
    } finally { inFlight.current = false; setBusy(false) }
  }

  return <>
    <BehaviorStatus resource={roster} loadingLabel="جارٍ تحميل طلاب الصف…" />
    {roster.data && !roster.data.students.length && <p>لا يوجد طلاب مسجّلون في هذا الصف.</p>}
    {Boolean(roster.data?.students.length) && <form onSubmit={submit} className="behavior-form">
      <fieldset disabled={busy}>
        <label>الطالب<select aria-label="الطالب" required value={childId} onChange={event => setChildId(event.target.value)}>
          <option value="">اختر الطالب</option>
          {roster.data.students.map(student => <option key={student.id} value={student.id}>{studentOptionLabel(student, roster.data.students, 'name', 'id')}</option>)}
        </select></label>
        <label>تاريخ الملاحظة<input required type="date" max={today} value={date} onChange={event => setDate(event.target.value)} /></label>
        <label className="behavior-note-field">الملاحظة السلوكية<textarea required rows={5} maxLength={500} minLength={3}
          value={observation} onChange={event => setObservation(event.target.value)} aria-describedby="behavior-note-help" /></label>
        <p id="behavior-note-help">صف ما حدث دون معلومات صحية أو طبية. التقرير لمدير المدرسة فقط ولا يمكن تعديله بعد الإرسال.</p>
        <button type="submit" className="btn" disabled={busy || !childId || observation.trim().length < 3}>
          {busy ? 'جارٍ الإرسال…' : 'إرسال التقرير'}
        </button>
      </fieldset>
    </form>}
    {status && <p role={status.ok ? 'status' : 'alert'}>{status.text}</p>}
  </>
}

export default function TeacherBehaviorReportsPage() {
  const { slug, loading, error } = useInstitution()
  const path = slug === 'jabalia' ? '/institutions/jabalia/my-behavior-reports' : null
  const resource = useBehaviorRequest(path && `${path}/sections`)
  const [sectionId, setSectionId] = useState('')
  const rows = resource.data?.sections || []
  const choice = rows.find(row => String(row.section_id) === sectionId)

  return <div className="role-page role-teacher behavior-page" dir="rtl">
    <div className="container container-wide role-dashboard">
      <header><h1>تقرير سلوكي</h1><p>أرسل ملاحظة عن طالب في صف تدرّسه.</p></header>
      <section className="institution-panel" aria-label="إرسال تقرير سلوكي">
        {loading && <p role="status">جارٍ تحديد المدرسة…</p>}
        {!loading && (error || !path) && <p>هذه الصفحة لمعلمي مدرسة جباليا.</p>}
        {!loading && path && <>
          <BehaviorStatus resource={resource} loadingLabel="جارٍ تحميل الصفوف المكلّف بها…" />
          {resource.data && !rows.length && <p>لا توجد صفوف مكلّف بتدريسها حاليًا.</p>}
          {rows.length === 1 && <p className="behavior-selected">الصف: {rows[0].grade_name}</p>}
          {rows.length > 1 && <BehaviorClassChoice rows={rows} name="الصف" value={sectionId}
            onChange={setSectionId} placeholder="اختر الصف" />}
          {(rows.length === 1 || choice) && <ObservationForm key={choice?.section_id ?? rows[0].section_id}
            path={path} sectionId={choice?.section_id ?? rows[0].section_id} today={resource.data.today} />}
        </>}
      </section>
    </div>
  </div>
}
