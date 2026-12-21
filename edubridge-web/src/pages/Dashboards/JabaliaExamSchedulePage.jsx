import { useEffect, useRef, useState } from 'react'
import { request } from '../../api/core'
import { useSchoolResource } from '../../components/School/useSchoolResource'
import { useInstitution } from '../../institutionContext'
import '../../styles/institution-operations.css'
import '../../styles/jabalia-exams.css'

const PATH = '/institutions/jabalia/exam-schedule'
const EMPTY = { subject_id: '', exam_date: '', starts_at: '', ends_at: '' }
const clock = value => value.slice(0, 5)
const yearLabel = value => /^[\p{Number} ./–-]+$/u.test(value) ? `\u2066${value}\u2069` : value

function LoadStatus({ resource }) {
  if (resource.loading) return <p role="status" className="exam-note">جارِ التحميل…</p>
  if (!resource.error) return null
  return <div>
    <p role="alert" className="exam-note exam-error">تعذّر تحميل جدول الاختبارات.</p>
    <button type="button" className="btn outline" onClick={resource.reload}>إعادة المحاولة</button>
  </div>
}

function ExamList({ section, term, subjects, busy, setBusy, onDraft }) {
  const filter = new URLSearchParams({ section_id: section.id, academic_term_id: term.id })
  const resource = useSchoolResource(`${PATH}?${filter}`)
  const [form, setForm] = useState(EMPTY)
  const [editing, setEditing] = useState(null)
  const [removing, setRemoving] = useState(null)
  const [message, setMessage] = useState('')
  const [error, setError] = useState('')
  const subjectField = useRef(null)
  useEffect(() => { if (editing) subjectField.current?.focus() }, [editing])
  useEffect(() => { onDraft(Boolean(editing) || Object.values(form).some(Boolean)) }, [editing, form, onDraft])
  const loaded = !resource.loading && !resource.error && resource.data
  const disabled = busy || !loaded || Boolean(removing)
  const set = key => event => setForm(old => ({ ...old, [key]: event.target.value }))
  const clear = () => { setEditing(null); setForm(EMPTY); setError('') }
  const edit = row => {
    setMessage(''); setError(''); setEditing(row)
    setForm({ subject_id: String(row.subject_id), exam_date: row.exam_date, starts_at: clock(row.starts_at), ends_at: clock(row.ends_at) })
  }
  const resolveError = err => {
    const code = err.details?.code
    if (code === 'exam_stale') {
      clear(); setRemoving(null); resource.reload()
    }
    setError(['exam_stale', 'exam_overlap', 'exam_date_outside_term'].includes(code) ? err.message
      : 'تعذّر تأكيد العملية. حدّث جدول الاختبارات وتحقق من النتيجة قبل المحاولة مرة أخرى.')
  }
  const save = async event => {
    event.preventDefault()
    if (disabled || !form.subject_id) return
    setMessage(''); setError('')
    if (form.starts_at >= form.ends_at) {
      setError('يجب أن يكون وقت النهاية بعد وقت البداية.')
      return
    }
    setBusy(true)
    const data = { ...form, subject_id: Number(form.subject_id) }
    try {
      await request(editing ? `${PATH}/${editing.id}` : PATH, {
        method: editing ? 'PATCH' : 'POST', includeErrorDetails: true,
        body: JSON.stringify(editing ? { ...data, version: editing.version }
          : { ...data, section_id: section.id, academic_term_id: term.id }),
      })
      setMessage(editing ? 'تم حفظ التعديل.' : 'تمت إضافة الاختبار.')
      clear(); resource.reload()
    } catch (err) { resolveError(err) }
    finally { setBusy(false) }
  }
  const remove = async () => {
    if (!removing || busy || !loaded) return
    setBusy(true); setMessage(''); setError('')
    try {
      await request(`${PATH}/${removing.id}`, {
        method: 'DELETE', includeErrorDetails: true, body: JSON.stringify({ version: removing.version }),
      })
      setRemoving(null); setMessage('تم حذف الاختبار.'); resource.reload()
    } catch (err) { resolveError(err) }
    finally { setBusy(false) }
  }
  const reload = () => {
    if ((editing || Object.values(form).some(Boolean)) && !window.confirm('هل تريد تحديث الجدول وتجاهل التغييرات غير المحفوظة؟')) return
    clear(); setRemoving(null); setMessage(''); resource.reload()
  }
  return <>
    <LoadStatus resource={resource} />
    {message && <p className="exam-note exam-success" role="status">{message}</p>}
    {error && <p className="exam-note exam-error" role="alert">{error}</p>}
    {loaded && <>
      <section className="institution-panel" aria-labelledby="exam-list-heading">
        <div className="exam-list-head"><h2 id="exam-list-heading">الاختبارات المحفوظة</h2>
          <button type="button" className="btn outline" disabled={busy} onClick={reload}>تحديث الجدول</button></div>
        {!resource.data.exams.length ? <p>لا توجد اختبارات محفوظة لهذه الشعبة في هذا الفصل.</p>
          : <ul className="exam-cards">{resource.data.exams.map(row => <li key={row.id}>
            <strong>{row.subject_name}</strong>
            <div className="exam-when"><bdi dir="ltr">{row.exam_date}</bdi><bdi dir="ltr">{clock(row.starts_at)} – {clock(row.ends_at)}</bdi></div>
            {removing?.id === row.id ? <div className="exam-actions" role="group" aria-label={`تأكيد حذف اختبار ${row.subject_name}`}>
              <span>حذف هذا الاختبار؟</span>
              <button type="button" className="btn danger" disabled={busy} onClick={remove}>تأكيد الحذف</button>
              <button type="button" className="btn outline" disabled={busy} onClick={() => setRemoving(null)}>إلغاء</button>
            </div> : <div className="exam-actions">
              <button type="button" className="btn outline" disabled={disabled || Boolean(editing)} onClick={() => edit(row)}>تعديل</button>
              <button type="button" className="btn outline" disabled={disabled || Boolean(editing)} onClick={() => { setError(''); setRemoving(row) }}>حذف</button>
            </div>}
          </li>)}</ul>}
      </section>
      <section className="institution-panel" aria-labelledby="exam-form-heading">
        <h2 id="exam-form-heading">{editing ? 'تعديل الاختبار' : 'إضافة اختبار'}</h2>
        {!subjects.length ? <p>أضف مادة نشطة في إعدادات المدرسة أولًا.</p>
          : <form className="institution-school-form" onSubmit={save}>
            <fieldset disabled={disabled} className="exam-fields">
              <label>المادة<select ref={subjectField} required value={form.subject_id} onChange={set('subject_id')}>
                <option value="">اختر المادة</option>
                {editing && !subjects.some(row => String(row.id) === String(editing.subject_id)) &&
                  <option value={editing.subject_id} disabled>{editing.subject_name} (غير متاحة)</option>}
                {subjects.map(row => <option key={row.id} value={row.id}>{row.name}</option>)}
              </select></label>
              <label>التاريخ<input required type="date" dir="ltr" min={term.starts_on} max={term.ends_on} value={form.exam_date} onChange={set('exam_date')} /></label>
              <label>وقت البداية<input required type="time" dir="ltr" value={form.starts_at} onChange={set('starts_at')} /></label>
              <label>وقت النهاية<input required type="time" dir="ltr" value={form.ends_at} onChange={set('ends_at')} /></label>
              <div className="exam-actions">
                <button className="btn" type="submit" disabled={!subjects.some(row => String(row.id) === form.subject_id)}>{editing ? 'حفظ التعديل' : 'حفظ الاختبار'}</button>
                {editing && <button className="btn outline" type="button" onClick={clear}>إلغاء التعديل</button>}
              </div>
            </fieldset>
          </form>}
      </section>
    </>}
  </>
}

function DirectorExams() {
  const resource = useSchoolResource(PATH)
  const [sectionId, setSection] = useState('')
  const [termId, setTerm] = useState('')
  const [busy, setBusy] = useState(false)
  const [dirty, setDirty] = useState(false)
  const canLeave = () => !dirty || window.confirm('هل تريد تجاهل التغييرات غير المحفوظة؟')
  const sections = resource.data?.sections || []
  const section = sections.find(row => String(row.id) === sectionId)
  const terms = section ? resource.data.terms.filter(row => row.academic_year_id === section.academic_year_id) : []
  const term = terms.find(row => String(row.id) === termId)
  return <>
    <LoadStatus resource={resource} />
    {resource.data && <section className="institution-panel">
      <div className="institution-school-form exam-fields">
        <label>الصف والشعبة<select value={sectionId} disabled={busy || !sections.length} onChange={event => { if (canLeave()) { setSection(event.target.value); setTerm(''); setDirty(false) } }}>
          <option value="">اختر الصف والشعبة</option>
          {sections.map(row => <option key={row.id} value={row.id}>{row.grade_name} / {row.name} · {yearLabel(row.year_name)}</option>)}
        </select></label>
        <label>الفصل الدراسي<select value={termId} disabled={busy || !terms.length} onChange={event => { if (canLeave()) { setTerm(event.target.value); setDirty(false) } }}>
          <option value="">اختر الفصل الدراسي</option>
          {terms.map(row => <option key={row.id} value={row.id}>{row.name}</option>)}
        </select></label>
      </div>
      {!sections.length ? <p>لا توجد شعب في إعدادات المدرسة.</p> : section && !terms.length
        ? <p>لا توجد فصول دراسية في السنة المحددة.</p> : !term ? <p>اختر الشعبة والفصل لعرض جدول الاختبارات.</p> : null}
    </section>}
    {section && term && <ExamList key={`${section.id}/${term.id}`} section={section} term={term} subjects={resource.data.subjects} busy={busy} setBusy={setBusy} onDraft={setDirty} />}
  </>
}

export default function JabaliaExamSchedulePage() {
  const { slug, loading } = useInstitution()
  return <div className="role-page role-institution institution-operations-page jabalia-exams" dir="rtl">
    <section className="container container-wide role-dashboard" aria-label="جدول الاختبارات">
      <header className="jabalia-page-head"><h1>جدول الاختبارات</h1>
        <p>خاص بمدير المدرسة. لا يظهر للمعلمين أو العائلات ولا يغيّر جدول الحصص أو العلامات.</p></header>
      {loading ? <p role="status">جارِ تحديد المدرسة…</p> : slug !== 'jabalia' ? <p>هذه الصفحة متاحة من نطاق جباليا فقط.</p> : <DirectorExams />}
    </section>
  </div>
}
